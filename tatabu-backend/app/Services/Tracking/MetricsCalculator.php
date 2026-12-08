<?php

namespace App\Services\Tracking;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\TrackingSession;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MetricsCalculator
{
    public function campaignMetrics(
        int $storeId,
        ?string $entryUrl,
        string $from,
        string $to,
        int $limit = 10,
        int $offset = 0,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        bool $exact = false
    ): array {
        $sorted = $this->campaignRows($storeId, $entryUrl, $from, $to, $sortBy, $sortDir, $exact);

        return [
            'data' => $sorted->slice($offset, $limit)->values()->all(),
            'total' => $sorted->count(),
            'has_more' => $sorted->count() > ($offset + $limit),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function allCampaignRows(
        int $storeId,
        ?string $entryUrl,
        string $from,
        string $to,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        bool $exact = false
    ): Collection {
        return $this->campaignRows($storeId, $entryUrl, $from, $to, $sortBy, $sortDir, $exact);
    }

    /**
     * @return array<string, mixed>
     */
    public function emptyMetricsRow(string $entryUrl): array
    {
        return [
            'entry_url' => $entryUrl,
            'visits' => 0,
            'lcp_p75' => null,
            'lcp_rating' => null,
            'bounce_count' => 0,
            'bounce_rate' => 0,
            'stayed_10s' => 0,
            'stayed_10s_rate' => 0,
            'scroll_50' => 0,
            'scroll_50_rate' => 0,
            'engaged_count' => 0,
            'engaged_rate' => 0,
            'whatsapp_clicks' => 0,
            'whatsapp_rate' => 0,
            'add_to_cart' => 0,
            'add_to_cart_rate' => 0,
            'checkout_reached' => 0,
            'checkout_rate' => 0,
            'orders_same_session' => 0,
            'orders_same_session_rate' => 0,
            'orders_30_days' => 0,
            'orders_30_days_rate' => 0,
            'orders' => 0,
            'conversion_rate' => 0,
            'last_visit_at' => null,
            'badge' => null,
        ];
    }

    public function entryLinks(
        int $storeId,
        string $from,
        string $to,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        int $limit = 20,
        int $offset = 0,
        int $minVisits = 0
    ): array {
        $rows = $this->campaignRows($storeId, null, $from, $to, $sortBy, $sortDir);

        if ($minVisits > 0) {
            $rows = $rows->filter(fn (array $row) => ($row['visits'] ?? 0) > $minVisits)->values();
        }

        $summary = $this->weightedSummary($rows);

        return [
            'summary' => $summary,
            'data' => $rows->slice($offset, $limit)->values()->all(),
            'total' => $rows->count(),
            'has_more' => $rows->count() > ($offset + $limit),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function campaignRows(
        int $storeId,
        ?string $entryUrl,
        string $from,
        string $to,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        bool $exact = false
    ): Collection {
        $sessions = $this->baseSessionsQuery($storeId, $entryUrl, $from, $to, $exact)->get();
        $grouped = $sessions->groupBy('entry_url');

        $rows = $grouped->map(function (Collection $group, string $url) use ($storeId) {
            return $this->buildMetricsRow($storeId, $url, $group);
        })->values();

        $sorted = $this->sortRows($rows, $sortBy, $sortDir);
        $this->assignBadges($sorted);

        return $sorted;
    }

    protected function baseSessionsQuery(int $storeId, ?string $entryUrl, string $from, string $to, bool $exact = false)
    {
        [$fromAt, $toAt] = $this->dateRangeBounds($from, $to);

        $query = TrackingSession::query()
            ->where('store_id', $storeId)
            ->whereBetween('started_at', [$fromAt, $toAt]);

        if ($entryUrl) {
            if ($exact) {
                $query->where('entry_url', $entryUrl);
            } else {
                $query->where('entry_url', 'like', '%'.addcslashes($entryUrl, '%_\\').'%');
            }
        }

        return $query->with(['eventLogs', 'pageViews']);
    }

    protected function buildMetricsRow(int $storeId, string $entryUrl, Collection $sessions): array
    {
        $sessionIds = $sessions->pluck('id');
        $visits = $sessions->count();

        $stayed10 = $sessions->filter(fn (TrackingSession $session) => $this->visibleDurationSeconds($session) >= 10)->count();
        $bounced = $sessions->filter(fn (TrackingSession $session) => $this->visibleDurationSeconds($session) < 10)->count();
        $scrolled = $this->countEventType($sessionIds, 'scroll_50');
        $engaged = $sessions->filter(fn (TrackingSession $session) => $this->isQualifiedVisit($session))->count();

        $whatsapp = $this->countEventType($sessionIds, 'whatsapp_click');
        $addToCart = $this->countEventType($sessionIds, 'add_to_cart');
        $checkout = $this->countEventType($sessionIds, 'checkout_reached');

        $sameSessionOrders = Order::query()
            ->where('store_id', $storeId)
            ->whereIn('tracking_session_id', $sessionIds)
            ->count();

        $orders30Days = $this->ordersWithin30DaysOfFirstVisit($storeId, $entryUrl, $sessions);

        $lastVisit = $sessions->max('started_at');
        $lcpP75 = $this->lcpP75Seconds($sessions);

        return [
            'entry_url' => $entryUrl,
            'visits' => $visits,
            'lcp_p75' => $lcpP75,
            'lcp_rating' => $this->lcpRating($lcpP75),
            'bounce_count' => $bounced,
            'bounce_rate' => $this->rate($bounced, $visits),
            'stayed_10s' => $stayed10,
            'stayed_10s_rate' => $this->rate($stayed10, $visits),
            'scroll_50' => $scrolled,
            'scroll_50_rate' => $this->rate($scrolled, $visits),
            'engaged_count' => $engaged,
            'engaged_rate' => $this->rate($engaged, $visits),
            'whatsapp_clicks' => $whatsapp,
            'whatsapp_rate' => $this->rate($whatsapp, $visits),
            'add_to_cart' => $addToCart,
            'add_to_cart_rate' => $this->rate($addToCart, $visits),
            'checkout_reached' => $checkout,
            'checkout_rate' => $this->rate($checkout, $visits),
            'orders_same_session' => $sameSessionOrders,
            'orders_same_session_rate' => $this->rate($sameSessionOrders, $visits),
            'orders_30_days' => $orders30Days,
            'orders_30_days_rate' => $this->rate($orders30Days, $visits),
            'orders' => $orders30Days,
            'conversion_rate' => $this->rate($orders30Days, $visits),
            'last_visit_at' => $lastVisit instanceof Carbon ? $lastVisit->toIso8601String() : ($lastVisit ? Carbon::parse($lastVisit)->toIso8601String() : null),
            'badge' => null,
        ];
    }

    protected function isQualifiedVisit(TrackingSession $session): bool
    {
        return $this->visibleDurationSeconds($session) >= 10
            && $session->eventLogs->contains('type', 'scroll_50');
    }

    protected function visibleDurationSeconds(TrackingSession $session): int
    {
        $fromPageViews = $session->pageViews
            ->sum(fn ($pageView) => (int) ($pageView->duration_seconds ?? 0));

        if ($fromPageViews > 0) {
            return $fromPageViews;
        }

        return $session->durationSeconds();
    }

    protected function ordersWithin30DaysOfFirstVisit(int $storeId, string $entryUrl, Collection $periodSessions): int
    {
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();

        if ($visitorIds->isEmpty()) {
            return 0;
        }

        $firstVisits = TrackingSession::query()
            ->where('store_id', $storeId)
            ->where('entry_url', $entryUrl)
            ->whereIn('visitor_id', $visitorIds)
            ->selectRaw('visitor_id, MIN(started_at) as first_visit_at')
            ->groupBy('visitor_id')
            ->get()
            ->keyBy('visitor_id');

        return Order::query()
            ->where('store_id', $storeId)
            ->where('first_entry_url', $entryUrl)
            ->whereIn('visitor_id', $visitorIds)
            ->whereNotNull('ordered_at')
            ->get(['id', 'visitor_id', 'ordered_at'])
            ->filter(function (Order $order) use ($firstVisits) {
                $first = $firstVisits->get($order->visitor_id);
                if (! $first?->first_visit_at) {
                    return false;
                }

                $start = Carbon::parse($first->first_visit_at);

                return $order->ordered_at->betweenIncluded($start, $start->copy()->addDays(30));
            })
            ->count();
    }

    protected function lcpP75Seconds(Collection $sessions): ?float
    {
        $values = $sessions
            ->map(fn (TrackingSession $session) => $session->pageViews->sortBy('viewed_at')->first()?->lcp_ms)
            ->filter()
            ->sort()
            ->values();

        if ($values->isEmpty()) {
            return null;
        }

        $index = max(0, (int) ceil(0.75 * $values->count()) - 1);

        return round($values[$index] / 1000, 1);
    }

    protected function lcpRating(?float $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        if ($seconds <= 2.5) {
            return 'good';
        }

        if ($seconds <= 4) {
            return 'needs_improvement';
        }

        return 'poor';
    }

    protected function countEventType(Collection $sessionIds, string $type): int
    {
        if ($sessionIds->isEmpty()) {
            return 0;
        }

        return EventLog::query()
            ->whereIn('tracking_session_id', $sessionIds)
            ->where('type', $type)
            ->distinct('tracking_session_id')
            ->count('tracking_session_id');
    }

    protected function sortRows(Collection $rows, string $sortBy, string $sortDir): Collection
    {
        $allowed = ['visits', 'last_visit_at', 'orders', 'conversion_rate', 'orders_30_days', 'engaged_rate'];
        if (! in_array($sortBy, $allowed, true)) {
            $sortBy = 'visits';
        }

        return $rows->sortBy(function (array $row) use ($sortBy) {
            return $row[$sortBy] ?? 0;
        }, SORT_REGULAR, $sortDir === 'desc')->values();
    }

    protected function assignBadges(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $bestSeller = $rows->sortByDesc('orders')->first();
        $topConversion = $rows->sortByDesc('conversion_rate')->first();

        $rows->transform(function (array $row) use ($bestSeller, $topConversion) {
            if ($bestSeller && $row['entry_url'] === $bestSeller['entry_url'] && ($bestSeller['orders'] ?? 0) > 0) {
                $row['badge'] = 'best_seller';
            } elseif ($topConversion && $row['entry_url'] === $topConversion['entry_url'] && ($topConversion['conversion_rate'] ?? 0) > 0) {
                $row['badge'] = 'top_conversion';
            }

            return $row;
        });
    }

    protected function weightedSummary(Collection $rows): array
    {
        $visits = (int) $rows->sum('visits');
        $orders = (int) $rows->sum('orders');
        $addToCart = (int) $rows->sum('add_to_cart');
        $engaged = (int) $rows->sum('engaged_count');
        $bounced = (int) $rows->sum('bounce_count');
        $stayed = (int) $rows->sum('stayed_10s');
        $scroll = (int) $rows->sum('scroll_50');
        $whatsapp = (int) $rows->sum('whatsapp_clicks');
        $checkout = (int) $rows->sum('checkout_reached');
        $sameSession = (int) $rows->sum('orders_same_session');
        $orders30 = (int) $rows->sum('orders_30_days');

        $engagedRate = $this->rate($engaged, $visits);

        return [
            'link_count' => $rows->count(),
            'total_visits' => $visits,
            'total_add_to_cart' => $addToCart,
            'total_orders' => $orders,
            'total_bounce' => $bounced,
            'total_stayed_10s' => $stayed,
            'total_scroll_50' => $scroll,
            'total_engaged' => $engaged,
            'total_whatsapp' => $whatsapp,
            'total_checkout' => $checkout,
            'total_orders_same_session' => $sameSession,
            'total_orders_30_days' => $orders30,
            'bounce_rate' => $this->rate($bounced, $visits),
            'stayed_10s_rate' => $this->rate($stayed, $visits),
            'scroll_50_rate' => $this->rate($scroll, $visits),
            'engaged_rate' => $engagedRate,
            'whatsapp_rate' => $this->rate($whatsapp, $visits),
            'add_to_cart_rate' => $this->rate($addToCart, $visits),
            'checkout_rate' => $this->rate($checkout, $visits),
            'orders_same_session_rate' => $this->rate($sameSession, $visits),
            'conversion_rate' => $this->rate($orders, $visits),
            'avg_engagement_rate' => $engagedRate,
        ];
    }

    protected function rate(int $part, int $total): float
    {
        if ($total <= 0) {
            return 0;
        }

        return round(($part / $total) * 100, 2);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function dateRangeBounds(string $from, string $to): array
    {
        return [
            Carbon::parse($from)->startOfDay(),
            Carbon::parse($to)->endOfDay(),
        ];
    }
}
