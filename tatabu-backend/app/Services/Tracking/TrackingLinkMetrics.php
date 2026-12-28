<?php

namespace App\Services\Tracking;

use App\Models\Order;
use App\Models\Store;
use App\Models\TrackingLink;
use App\Models\TrackingSession;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TrackingLinkMetrics
{
    public function __construct(
        private TrackingLinkMatcher $links,
        private VisitAccounting $accounting,
        private OrderEligibility $eligibility,
        private FirstKnownSourceAttribution $attribution,
        private VisitFunnelMetrics $funnel,
    ) {}

    /**
     * @return array{summary: array<string, int|float>, data: list<array<string, mixed>>}
     */
    public function report(Store $store, string $from, string $to, string $status = 'all', ?string $query = null): array
    {
        [$fromAt, $toAt] = VisitReportPeriod::bounds($from, $to);

        $links = TrackingLink::query()
            ->where('store_id', $store->id)
            ->when($status === 'active', fn ($builder) => $builder->where('status', 'active'))
            ->when($status === 'archived', fn ($builder) => $builder->where('status', 'archived'))
            ->orderByDesc('id')
            ->get();

        if (filled($query)) {
            $needle = mb_strtolower(trim((string) $query));
            $links = $links->filter(function (TrackingLink $link) use ($needle) {
                $url = mb_strtolower($this->links->appendCode($link->destination_url, $link->code));

                return str_contains(mb_strtolower($link->name), $needle)
                    || str_contains($url, $needle)
                    || str_contains(rawurldecode($url), rawurldecode($needle));
            })->values();
        }

        $stats = $this->stats($store, $links, $fromAt, $toAt);
        $buyers = [];
        $visitors = [];
        $sales = 0.0;

        $data = $links->map(function (TrackingLink $link) use ($stats, &$buyers, &$visitors, &$sales) {
            $row = $stats[$link->id] ?? ['visitors' => [], 'buyers' => [], 'sales' => 0.0];
            foreach ($row['visitors'] as $id => $_) {
                $visitors[$id] = true;
            }
            foreach ($row['buyers'] as $id => $_) {
                $buyers[$id] = true;
            }
            $sales += $row['sales'];
            $unique = count($row['visitors']);

            return [
                'id' => $link->id,
                'code' => $link->code,
                'name' => $link->name,
                'destination_url' => $link->destination_url,
                'url' => $this->links->appendCode($link->destination_url, $link->code),
                'status' => $link->status,
                'created_at' => $link->created_at?->toIso8601String(),
                'unique_visitors' => $unique,
                'buyers' => count($row['buyers']),
                'sales' => round($row['sales'], 2),
                'conversion_rate' => $unique > 0 ? round((count($row['buyers']) / $unique) * 100, 2) : null,
            ];
        })->values()->all();

        return [
            'summary' => [
                'link_count' => count($data),
                'unique_visitors' => count($visitors),
                'buyers' => count($buyers),
                'sales' => round($sales, 2),
            ],
            'data' => $data,
        ];
    }

    /**
     * @param  Collection<int, TrackingLink>  $links
     * @return array<int, array{visitors: array<int, true>, buyers: array<int, true>, sales: float}>
     */
    private function stats(Store $store, Collection $links, Carbon $fromAt, Carbon $toAt): array
    {
        $empty = [];
        foreach ($links as $link) {
            $empty[$link->id] = ['visitors' => [], 'buyers' => [], 'sales' => 0.0];
        }
        if ($links->isEmpty()) {
            return $empty;
        }

        $sessions = TrackingSession::query()
            ->where('store_id', $store->id)
            ->whereIn('tracking_link_id', $links->pluck('id'))
            ->whereBetween('started_at', [$fromAt, $toAt])
            ->get(['id', 'visitor_id', 'identity_id', 'tracking_link_id', 'started_at']);

        foreach ($sessions as $session) {
            $identity = $this->accounting->identity($session);
            if ($identity) {
                $empty[(int) $session->tracking_link_id]['visitors'][$identity] = true;
            }
        }

        $identityIds = $sessions->map(fn (TrackingSession $session) => $this->accounting->identity($session))->filter()->unique()->values();
        if ($identityIds->isEmpty()) {
            return $empty;
        }

        $history = $this->historyForIdentities($store, $sessions);
        $orders = $this->ordersForIdentities($store, $sessions);

        $counted = [];
        foreach ($orders as $order) {
            if (! $this->eligibility->isEligiblePurchase($order) || ! $order->ordered_at) {
                continue;
            }
            $orderIdentity = $this->accounting->orderIdentity($order);
            $first = $this->attribution->firstTouch($order, ($history->get($orderIdentity) ?? collect())->all());

            if (! $first?->tracking_link_id || ! isset($empty[$first->tracking_link_id])) {
                continue;
            }
            if (! $this->attribution->inPeriod($first, $fromAt, $toAt)) {
                continue;
            }
            if (isset($counted[$order->id])) {
                continue;
            }
            $counted[$order->id] = true;
            $linkId = (int) $first->tracking_link_id;
            $empty[$linkId]['buyers'][(int) $orderIdentity] = true;
            $empty[$linkId]['sales'] += $this->eligibility->netOrderSales($order);
        }

        return $empty;
    }

    /**
     * Behavior for one tracking link. Sessions are those carrying this link, not every visit to the destination page.
     *
     * @return array<string, mixed>
     */
    public function behavior(Store $store, TrackingLink $link, string $from, string $to): array
    {
        [$fromAt, $toAt] = VisitReportPeriod::bounds($from, $to);
        $url = $this->links->appendCode($link->destination_url, $link->code);
        $sessions = TrackingSession::query()
            ->where('store_id', $store->id)
            ->where('tracking_link_id', $link->id)
            ->whereBetween('started_at', [$fromAt, $toAt])
            ->with(['eventLogs', 'pageViews'])
            ->get();

        $sessionIds = $sessions->pluck('id')->filter()->values();
        $purchased = [];
        $sameSessionOrders = 0;
        if ($sessionIds->isNotEmpty()) {
            $same = Order::query()
                ->where('store_id', $store->id)
                ->whereIn('tracking_session_id', $sessionIds)
                ->get(['tracking_session_id']);
            $sameSessionOrders = $same->count();
            foreach ($same as $order) {
                $purchased[(int) $order->tracking_session_id] = true;
            }
        }

        $summary = $this->accounting->summarize($sessions, $purchased);
        $cart = $sessions->filter(fn (TrackingSession $session) => $session->eventLogs->contains('type', 'add_to_cart'))->count();
        $attributed = $this->attributedOrders($store, $link->id, $sessions, $fromAt, $toAt);
        $visits = $summary['visits'];

        return [
            'entry_url' => $url,
            'page_title' => $link->name,
            'visits' => $visits,
            'unique_visitors' => $summary['unique_visitors'],
            'buyers' => $attributed['buyers'],
            'sales' => $attributed['sales'],
            'conversion_rate' => $summary['unique_visitors'] > 0
                ? round(($attributed['buyers'] / $summary['unique_visitors']) * 100, 2)
                : 0,
            'bounce_count' => $summary['bounce'],
            'bounce_rate' => $summary['bounce_rate'] ?? 0,
            'stayed_10s' => $summary['stayed_10s'],
            'scroll_50' => $summary['scroll_50'],
            'engaged_count' => $summary['engaged'],
            'engaged_rate' => $summary['engaged_rate'] ?? 0,
            'whatsapp_clicks' => $summary['whatsapp'],
            'add_to_cart' => $cart,
            'checkout_reached' => $summary['checkout'],
            'orders_same_session' => $sameSessionOrders,
            'orders_30_days' => $attributed['orders'],
            'orders' => $attributed['orders'],
            'funnel' => $this->funnel->build(
                $sessions,
                $attributed['same_session_buyer_ids'],
                $attributed['later_buyer_ids']
            ),
            'sources' => [],
            'lcp_p75' => null,
            'lcp_rating' => null,
        ];
    }

    /**
     * First known source for the identity, with no lookback window. The attributed visit must be this link and inside the report period.
     *
     * @param  Collection<int, TrackingSession>  $periodSessions
     * @return array{orders: int, buyers: int, sales: float, same_session_buyer_ids: list<int>, later_buyer_ids: list<int>}
     */
    private function attributedOrders(Store $store, int $linkId, Collection $periodSessions, Carbon $fromAt, Carbon $toAt): array
    {
        $empty = [
            'orders' => 0,
            'buyers' => 0,
            'sales' => 0.0,
            'same_session_buyer_ids' => [],
            'later_buyer_ids' => [],
        ];
        $identityIds = $periodSessions->map(fn (TrackingSession $session) => $this->accounting->identity($session))->filter()->unique()->values();
        if ($identityIds->isEmpty()) {
            return $empty;
        }

        $history = $this->historyForIdentities($store, $periodSessions);
        $orders = $this->ordersForIdentities($store, $periodSessions);

        $buyers = [];
        $sameSession = [];
        $later = [];
        $count = 0;
        $sales = 0.0;
        foreach ($orders as $order) {
            if (! $this->eligibility->isEligiblePurchase($order) || ! $order->ordered_at) {
                continue;
            }
            $orderIdentity = $this->accounting->orderIdentity($order);
            $first = $this->attribution->firstTouch($order, ($history->get($orderIdentity) ?? collect())->all());

            if ((int) $first?->tracking_link_id !== $linkId) {
                continue;
            }
            if (! $this->attribution->inPeriod($first, $fromAt, $toAt)) {
                continue;
            }
            $count++;
            $buyers[(int) $orderIdentity] = true;
            if ($this->funnel->purchasedInSession($order, $first)) {
                $sameSession[(int) $orderIdentity] = true;
            } else {
                $later[(int) $orderIdentity] = true;
            }
            $sales += $this->eligibility->netOrderSales($order);
        }

        foreach (array_keys($sameSession) as $identity) {
            unset($later[$identity]);
        }

        return [
            'orders' => $count,
            'buyers' => count($buyers),
            'sales' => round($sales, 2),
            'same_session_buyer_ids' => array_map('intval', array_keys($sameSession)),
            'later_buyer_ids' => array_map('intval', array_keys($later)),
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $periodSessions
     * @return Collection<int|string, Collection<int, TrackingSession>>
     */
    private function historyForIdentities(Store $store, Collection $periodSessions): Collection
    {
        $identityIds = $periodSessions->map(fn (TrackingSession $session) => $this->accounting->identity($session))->filter()->unique()->values();
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();

        return TrackingSession::query()
            ->where('store_id', $store->id)
            ->where(function ($query) use ($identityIds, $visitorIds) {
                if ($identityIds->isNotEmpty()) {
                    $query->whereIn('identity_id', $identityIds->all());
                }
                if ($visitorIds->isNotEmpty()) {
                    $query->orWhere(function ($fallback) use ($visitorIds) {
                        $fallback->whereNull('identity_id')->whereIn('visitor_id', $visitorIds->all());
                    });
                }
            })
            ->orderBy('started_at')
            ->orderBy('id')
            ->get(['id', 'visitor_id', 'identity_id', 'tracking_link_id', 'started_at', 'last_activity_at', 'ended_at', 'source_name'])
            ->groupBy(fn (TrackingSession $session) => $this->accounting->identity($session));
    }

    /**
     * @param  Collection<int, TrackingSession>  $periodSessions
     * @return Collection<int, Order>
     */
    private function ordersForIdentities(Store $store, Collection $periodSessions): Collection
    {
        $identityIds = $periodSessions->map(fn (TrackingSession $session) => $this->accounting->identity($session))->filter()->unique()->values();
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();

        return Order::query()
            ->where('store_id', $store->id)
            ->where(function ($query) use ($identityIds, $visitorIds) {
                if ($identityIds->isNotEmpty()) {
                    $query->whereIn('identity_id', $identityIds->all());
                }
                if ($visitorIds->isNotEmpty()) {
                    $query->orWhere(function ($fallback) use ($visitorIds) {
                        $fallback->whereNull('identity_id')->whereIn('visitor_id', $visitorIds->all());
                    });
                }
            })
            ->whereNotNull('ordered_at')
            ->with('items')
            ->get();
    }
}
