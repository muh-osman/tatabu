<?php

namespace App\Services\TikTok;

use App\Models\EventLog;
use App\Models\ExternalTouch;
use App\Models\Order;
use App\Models\Store;
use App\Models\TiktokConnection;
use App\Models\TrackingSession;
use App\Services\Tracking\FirstKnownSourceAttribution;
use App\Services\Tracking\OrderEligibility;
use App\Services\Tracking\VisitAccounting;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TikTokCampaignReport
{
    public function __construct(
        private TikTokInsightsService $insights,
        private VisitAccounting $accounting,
        private OrderEligibility $eligibility,
        private FirstKnownSourceAttribution $attribution,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(?Store $store, TiktokConnection $connection, array $filters): array
    {
        $built = $this->build($store, $connection, $filters);
        $rows = $built['rows'];
        $level = $filters['level'] ?? 'campaign';
        $status = $filters['status'] ?? 'on';
        $search = trim((string) ($filters['q'] ?? ''));
        $ids = array_values(array_filter(array_map('strval', $filters['ids'] ?? [])));

        if ($status !== 'all') {
            $rows = $rows->filter(function (array $row) use ($status) {
                $state = $row['status_key'];
                if ($status === 'on') {
                    return $state === 'on';
                }
                if ($status === 'off') {
                    return $state === 'off';
                }

                return true;
            })->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function (array $row) use ($needle) {
                return str_contains(mb_strtolower((string) $row['name']), $needle)
                    || str_contains(mb_strtolower((string) $row['id']), $needle)
                    || str_contains(mb_strtolower((string) ($row['landing_page_url'] ?? '')), $needle);
            })->values();
        }

        if (($filters['campaign_id'] ?? null) && $level !== 'campaign') {
            $rows = $rows->filter(fn (array $row) => (string) $row['campaign_id'] === (string) $filters['campaign_id'])->values();
        }
        if (($filters['adgroup_id'] ?? null) && $level === 'ad') {
            $rows = $rows->filter(fn (array $row) => (string) $row['adgroup_id'] === (string) $filters['adgroup_id'])->values();
        }
        if ($ids !== []) {
            $rows = $rows->filter(fn (array $row) => in_array((string) $row['id'], $ids, true))->values();
        }

        $sortBy = (string) ($filters['sort_by'] ?? 'spend');
        $sortDir = (string) ($filters['sort_dir'] ?? 'desc');
        $rows = $rows->sortBy(fn (array $row) => $row[$sortBy] ?? $row['tiktok'][$sortBy] ?? 0, SORT_REGULAR, $sortDir === 'desc')->values();

        $limit = (int) ($filters['limit'] ?? 10);
        $offset = (int) ($filters['offset'] ?? 0);
        $page = $rows->slice($offset, $limit)->values();
        $filteredTouches = $built['touches']->filter(
            fn (ExternalTouch $touch) => $rows->contains(fn (array $row) => $this->touchInScope($touch, $row))
        );

        return [
            'data' => $page->all(),
            'rows' => $rows->all(),
            'total' => $rows->count(),
            'has_more' => $rows->count() > ($offset + $limit),
            'summary' => $this->summarize($rows, $this->unionMetrics($store, $filteredTouches, $filters['from'], $filters['to'])),
            'connected' => true,
            'warning' => $built['warning'],
            'level' => $level,
            'from' => $filters['from'],
            'to' => $filters['to'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function analysis(?Store $store, TiktokConnection $connection, array $filters): array
    {
        $built = $this->build($store, $connection, $filters);
        $id = (string) ($filters['id'] ?? '');
        $row = $built['rows']->first(fn (array $item) => (string) $item['id'] === $id);
        if (! $row) {
            return ['data' => null, 'connected' => true, 'warning' => $built['warning']];
        }

        $scopeTouches = $built['touches']->filter(fn (ExternalTouch $touch) => $this->touchInScope($touch, $row));
        $contribution = $this->contribution($store, $scopeTouches, $filters['from'], $filters['to']);

        return [
            'data' => $row,
            'products' => $contribution['products'],
            'customers' => $contribution['customers'],
            'connected' => true,
            'warning' => $built['warning'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: Collection<int, array<string, mixed>>, touches: Collection<int, ExternalTouch>, union: array<string, mixed>, warning: ?string}
     */
    protected function build(?Store $store, TiktokConnection $connection, array $filters): array
    {
        $from = (string) $filters['from'];
        $to = (string) $filters['to'];
        $level = (string) ($filters['level'] ?? 'campaign');
        $warning = null;

        try {
            $ads = $this->insights->adsForRange($connection, $from, $to);
        } catch (TikTokApiException $e) {
            $ads = collect();
            $warning = $e->getMessage();
        }

        $touches = $store
            ? ExternalTouch::query()
                ->where('store_id', $store->id)
                ->whereBetween('occurred_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
                ->whereIn('mapping_status', ['complete', 'partial', 'pending'])
                ->orderBy('occurred_at')
                ->get()
            : collect();

        $entities = $this->entities($ads, $level);
        $rows = $entities->map(fn (array $entity) => $this->rowFor($store, $entity, $ads, $touches, $from, $to))->values();

        return [
            'rows' => $rows,
            'touches' => $touches,
            'union' => $this->unionMetrics($store, $touches, $from, $to),
            'warning' => $warning,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $ads
     * @return Collection<int, array<string, mixed>>
     */
    protected function entities(Collection $ads, string $level): Collection
    {
        if ($level === 'ad') {
            return $ads->map(fn (array $ad) => [
                'id' => (string) $ad['ad_id'],
                'name' => (string) ($ad['ad_name'] ?: $ad['ad_id']),
                'level' => 'ad',
                'campaign_id' => (string) $ad['campaign_id'],
                'adgroup_id' => (string) $ad['adgroup_id'],
                'ad_id' => (string) $ad['ad_id'],
                'status' => $ad['ad_status'] ?? null,
                'landing_page_url' => $ad['landing_page_url'] ?? null,
            ])->values();
        }

        if ($level === 'adgroup') {
            return $ads->groupBy('adgroup_id')->map(function (Collection $group, $adgroupId) {
                $first = $group->first();

                return [
                    'id' => (string) $adgroupId,
                    'name' => (string) ($first['adgroup_name'] ?: $adgroupId),
                    'level' => 'adgroup',
                    'campaign_id' => (string) $first['campaign_id'],
                    'adgroup_id' => (string) $adgroupId,
                    'ad_id' => null,
                    'status' => $first['adgroup_status'] ?? null,
                    'landing_page_url' => $first['landing_page_url'] ?? null,
                ];
            })->filter(fn (array $row) => $row['id'] !== '')->values();
        }

        return $ads->groupBy('campaign_id')->map(function (Collection $group, $campaignId) {
            $first = $group->first();

            return [
                'id' => (string) $campaignId,
                'name' => (string) ($first['campaign_name'] ?: $campaignId),
                'level' => 'campaign',
                'campaign_id' => (string) $campaignId,
                'adgroup_id' => null,
                'ad_id' => null,
                'status' => $first['campaign_status'] ?? null,
                'landing_page_url' => $first['landing_page_url'] ?? null,
            ];
        })->filter(fn (array $row) => $row['id'] !== '')->values();
    }

    /**
     * @param  array<string, mixed>  $entity
     * @param  Collection<int, array<string, mixed>>  $ads
     * @param  Collection<int, ExternalTouch>  $touches
     * @return array<string, mixed>
     */
    protected function rowFor(?Store $store, array $entity, Collection $ads, Collection $touches, string $from, string $to): array
    {
        $scopeAds = $ads->filter(function (array $ad) use ($entity) {
            if ($entity['level'] === 'ad') {
                return (string) $ad['ad_id'] === (string) $entity['ad_id'];
            }
            if ($entity['level'] === 'adgroup') {
                return (string) $ad['adgroup_id'] === (string) $entity['adgroup_id'];
            }

            return (string) $ad['campaign_id'] === (string) $entity['campaign_id'];
        });

        $tiktok = $this->tiktokTotals($scopeAds);
        $scopeTouches = $touches->filter(fn (ExternalTouch $touch) => $this->touchInScope($touch, $entity));
        $tracking = $this->trackingTotals($store, $scopeTouches, $from, $to);
        $spend = $tiktok['spend'];
        $tracking['cpa'] = ($spend !== null && $tracking['orders']) ? round($spend / $tracking['orders'], 4) : null;
        $tracking['roas'] = ($spend) ? round($tracking['sales'] / $spend, 4) : null;

        return array_merge($entity, $tracking, [
            'status_key' => $this->statusKey($entity['status'] ?? null),
            'status_label' => $entity['status'],
            'tiktok' => $tiktok,
            'spend' => $tiktok['spend'],
            'impressions' => $tiktok['impressions'],
            'clicks' => $tiktok['clicks'],
            'sales' => $tracking['sales'],
            'orders' => $tracking['orders'],
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $ads
     * @return array<string, mixed>
     */
    protected function tiktokTotals(Collection $ads): array
    {
        $spend = $this->sumNullable($ads, 'spend');
        $impressions = $this->sumNullable($ads, 'impressions');
        $clicks = $this->sumNullable($ads, 'clicks');
        $purchases = $this->sumNullable($ads, 'complete_payment');
        $purchaseValue = $this->sumNullable($ads, 'purchase_value');

        return [
            'spend' => $spend,
            'cpm' => ($spend !== null && $impressions) ? round(($spend / $impressions) * 1000, 4) : null,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'cpc' => ($spend !== null && $clicks) ? round($spend / $clicks, 4) : null,
            'ctr' => ($clicks !== null && $impressions) ? round(($clicks / $impressions) * 100, 4) : null,
            'add_to_cart' => $this->sumNullable($ads, 'add_to_cart'),
            'initiate_checkout' => $this->sumNullable($ads, 'initiate_checkout'),
            'complete_payment' => $purchases,
            'purchase_value' => $purchaseValue,
            'conversion_rate' => ($purchases !== null && $clicks) ? round(($purchases / $clicks) * 100, 4) : null,
            'cost_per_complete_payment' => ($spend !== null && $purchases) ? round($spend / $purchases, 4) : null,
            'roas' => ($purchaseValue !== null && $spend) ? round($purchaseValue / $spend, 4) : null,
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @return array<string, mixed>
     */
    protected function trackingTotals(?Store $store, Collection $touches, string $from, string $to): array
    {
        $empty = [
            'unique_visitors' => 0,
            'visits' => 0,
            'engaged_count' => 0,
            'engaged_rate' => null,
            'bounce_rate' => null,
            'stayed_10s' => 0,
            'scroll_50' => 0,
            'whatsapp_clicks' => 0,
            'add_to_cart' => 0,
            'checkout_reached' => 0,
            'buyers' => 0,
            'orders' => 0,
            'conversion_rate' => null,
            'sales' => 0.0,
            'cpa' => null,
            'roas' => null,
        ];
        if (! $store || $touches->isEmpty()) {
            return $empty;
        }

        $sessionIds = $touches->pluck('tracking_session_id')->unique()->filter()->values();
        $sessions = TrackingSession::query()
            ->whereIn('id', $sessionIds)
            ->with(['eventLogs', 'pageViews'])
            ->get();
        $identityIds = $touches->pluck('identity_id')->filter()->unique()->values();
        $unique = $identityIds->count();
        $visits = $sessions->count();
        $engaged = $sessions->filter(fn (TrackingSession $session) => $this->isCampaignEngaged($session))->count();
        $stayed = $sessions->filter(fn (TrackingSession $session) => $this->accounting->visibleDurationSeconds($session) >= 10)->count();
        $scroll = $sessions->filter(fn (TrackingSession $session) => $session->eventLogs->contains('type', 'scroll_50'))->count();

        $whatsapp = $this->distinctIdentitiesForEvent($store, $touches, 'whatsapp_click');
        $cart = $this->distinctIdentitiesForEvent($store, $touches, 'add_to_cart');
        $checkout = $this->distinctIdentitiesForEvent($store, $touches, 'checkout_reached');
        $sales = $this->attributedSales($store, $touches, $from, $to);

        return [
            'unique_visitors' => $unique,
            'visits' => $visits,
            'engaged_count' => $engaged,
            'engaged_rate' => $visits > 0 ? round(($engaged / $visits) * 100, 2) : null,
            'bounce_rate' => $visits > 0 ? round((($visits - $engaged) / $visits) * 100, 2) : null,
            'stayed_10s' => $stayed,
            'scroll_50' => $scroll,
            'whatsapp_clicks' => $whatsapp,
            'add_to_cart' => $cart,
            'checkout_reached' => $checkout,
            'buyers' => $sales['buyers'],
            'orders' => $sales['orders'],
            'conversion_rate' => $unique > 0 ? round(($sales['buyers'] / $unique) * 100, 2) : null,
            'sales' => $sales['sales'],
            'cpa' => null,
            'roas' => null,
            'order_ids' => $sales['order_ids'],
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @return array{orders: int, buyers: int, sales: float, order_ids: list<int>}
     */
    protected function attributedSales(?Store $store, Collection $touches, string $from, string $to): array
    {
        $empty = ['orders' => 0, 'buyers' => 0, 'sales' => 0.0, 'order_ids' => []];
        if (! $store) {
            return $empty;
        }

        $fromAt = Carbon::parse($from)->startOfDay();
        $toAt = Carbon::parse($to)->endOfDay();
        $identityIds = $touches->pluck('identity_id')->filter()->unique()->values();
        if ($identityIds->isEmpty()) {
            return $empty;
        }

        $orders = Order::query()
            ->where('store_id', $store->id)
            ->whereIn('identity_id', $identityIds)
            ->whereNotNull('ordered_at')
            ->with('items')
            ->get();

        $history = TrackingSession::query()
            ->where('store_id', $store->id)
            ->whereIn('identity_id', $identityIds)
            ->orderBy('started_at')
            ->orderBy('id')
            ->get()
            ->groupBy('identity_id');

        $touchBySession = ExternalTouch::query()
            ->where('store_id', $store->id)
            ->whereIn('identity_id', $identityIds)
            ->orderBy('occurred_at')
            ->get()
            ->groupBy('tracking_session_id');

        $buyers = [];
        $sales = 0.0;
        $orderIds = [];
        foreach ($orders as $order) {
            if (! $this->eligibility->isEligiblePurchase($order)) {
                continue;
            }
            $sessions = ($history->get($order->identity_id) ?? collect())->all();
            $first = $this->attribution->firstTouch($order, $sessions);
            if (! $first || ! $this->attribution->inPeriod($first, $fromAt, $toAt)) {
                continue;
            }
            $firstTouches = $touchBySession->get($first->id) ?? collect();
            $matched = $firstTouches->first(fn (ExternalTouch $touch) => $touches->contains('id', $touch->id));
            if (! $matched) {
                continue;
            }
            $orderIds[] = $order->id;
            $buyers[(int) $order->identity_id] = true;
            $sales += $this->eligibility->netOrderSales($order);
        }

        return [
            'orders' => count($orderIds),
            'buyers' => count($buyers),
            'sales' => round($sales, 2),
            'order_ids' => $orderIds,
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     */
    protected function distinctIdentitiesForEvent(Store $store, Collection $touches, string $type): int
    {
        $sessionIds = $touches->pluck('tracking_session_id')->unique()->values();
        if ($sessionIds->isEmpty()) {
            return 0;
        }

        $events = EventLog::query()
            ->whereIn('tracking_session_id', $sessionIds)
            ->where('type', $type)
            ->orderBy('occurred_at')
            ->get();

        $identities = [];
        foreach ($events as $event) {
            $active = $touches
                ->filter(fn (ExternalTouch $touch) => (int) $touch->tracking_session_id === (int) $event->tracking_session_id
                    && $touch->occurred_at->lte($event->occurred_at))
                ->sortByDesc('occurred_at')
                ->first();
            if ($active?->identity_id) {
                $identities[(int) $active->identity_id] = true;
            }
        }

        return count($identities);
    }

    protected function isCampaignEngaged(TrackingSession $session): bool
    {
        if ($session->eventLogs->contains('type', 'whatsapp_click') || $session->eventLogs->contains('type', 'add_to_cart')) {
            return true;
        }
        if ($session->orders()->exists()) {
            return true;
        }

        return $this->accounting->visibleDurationSeconds($session) >= 10
            && $session->eventLogs->contains('type', 'scroll_50');
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    protected function touchInScope(ExternalTouch $touch, array $entity): bool
    {
        if (in_array($touch->mapping_status, ['conflict', 'unmatched'], true)) {
            return false;
        }
        if ($entity['level'] === 'ad') {
            return $touch->mapping_status === 'complete' && (string) $touch->ad_id === (string) $entity['ad_id'];
        }
        if ($entity['level'] === 'adgroup') {
            return filled($touch->adgroup_id) && (string) $touch->adgroup_id === (string) $entity['adgroup_id'];
        }

        return filled($touch->campaign_id) && (string) $touch->campaign_id === (string) $entity['campaign_id'];
    }

    protected function statusKey(mixed $status): string
    {
        $value = strtoupper(trim((string) $status));
        if ($value === '') {
            return 'unknown';
        }
        if (in_array($value, ['ENABLE', 'ENABLED', 'ACTIVE', 'ON'], true)) {
            return 'on';
        }
        if (in_array($value, ['DISABLE', 'DISABLED', 'OFF'], true)) {
            return 'off';
        }

        return 'unknown';
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $union
     * @return array<string, mixed>
     */
    protected function summarize(Collection $rows, array $union): array
    {
        $spend = $this->sumNullable($rows->map(fn (array $row) => ['spend' => $row['tiktok']['spend'] ?? null]), 'spend');
        $impressions = $this->sumNullable($rows->map(fn (array $row) => ['impressions' => $row['tiktok']['impressions'] ?? null]), 'impressions');
        $clicks = $this->sumNullable($rows->map(fn (array $row) => ['clicks' => $row['tiktok']['clicks'] ?? null]), 'clicks');
        $purchaseValue = $this->sumNullable($rows->map(fn (array $row) => ['purchase_value' => $row['tiktok']['purchase_value'] ?? null]), 'purchase_value');
        $purchases = $this->sumNullable($rows->map(fn (array $row) => ['complete_payment' => $row['tiktok']['complete_payment'] ?? null]), 'complete_payment');

        return [
            'spend' => $spend,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'cpm' => ($spend !== null && $impressions) ? round(($spend / $impressions) * 1000, 4) : null,
            'cpc' => ($spend !== null && $clicks) ? round($spend / $clicks, 4) : null,
            'ctr' => ($clicks !== null && $impressions) ? round(($clicks / $impressions) * 100, 4) : null,
            'purchase_value' => $purchaseValue,
            'complete_payment' => $purchases,
            'tiktok_roas' => ($purchaseValue !== null && $spend) ? round($purchaseValue / $spend, 4) : null,
            'unique_visitors' => $union['unique_visitors'],
            'buyers' => $union['buyers'],
            'orders' => $union['orders'],
            'sales' => $union['sales'],
            'conversion_rate' => $union['unique_visitors'] > 0 ? round(($union['buyers'] / $union['unique_visitors']) * 100, 2) : null,
            'cpa' => ($spend !== null && $union['orders']) ? round($spend / $union['orders'], 4) : null,
            'roas' => ($union['sales'] !== null && $spend) ? round($union['sales'] / $spend, 4) : null,
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @return array<string, mixed>
     */
    protected function unionMetrics(?Store $store, Collection $touches, string $from, string $to): array
    {
        $tracking = $this->trackingTotals($store, $touches, $from, $to);

        return [
            'unique_visitors' => $tracking['unique_visitors'],
            'buyers' => $tracking['buyers'],
            'orders' => $tracking['orders'],
            'sales' => $tracking['sales'],
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @return array{products: list<array<string, mixed>>, customers: list<array<string, mixed>>}
     */
    protected function contribution(?Store $store, Collection $touches, string $from, string $to): array
    {
        if (! $store || $touches->isEmpty()) {
            return ['products' => [], 'customers' => []];
        }

        $fromAt = Carbon::parse($from)->startOfDay();
        $identityIds = $touches->pluck('identity_id')->filter()->unique()->values();
        $orders = Order::query()
            ->where('store_id', $store->id)
            ->whereIn('identity_id', $identityIds)
            ->whereNotNull('ordered_at')
            ->with(['items.product'])
            ->get()
            ->filter(fn (Order $order) => $this->eligibility->isEligiblePurchase($order));

        $sessions = TrackingSession::query()
            ->where('store_id', $store->id)
            ->whereIn('identity_id', $identityIds)
            ->orderBy('started_at')
            ->get()
            ->groupBy('identity_id');

        $customers = [];
        $products = [];
        foreach ($orders as $order) {
            $identityTouches = $touches->filter(
                fn (ExternalTouch $touch) => (int) $touch->identity_id === (int) $order->identity_id
                    && $touch->occurred_at->lte($order->ordered_at)
            );
            if ($identityTouches->isEmpty()) {
                continue;
            }

            $journey = ($sessions->get($order->identity_id) ?? collect())
                ->filter(fn (TrackingSession $session) => $session->started_at && $session->started_at->lte($order->ordered_at))
                ->values();
            $positions = $this->positions($identityTouches, $journey);
            $firstTouch = $identityTouches->sortBy('occurred_at')->first();

            $customers[$order->identity_id] ??= [
                'identity_id' => (int) $order->identity_id,
                'name' => $order->customer_name,
                'sales' => 0.0,
                'positions' => [],
                'first_touch_at' => $firstTouch?->occurred_at?->toIso8601String(),
                'order_id' => $order->id,
            ];
            $customers[$order->identity_id]['sales'] += $this->eligibility->netOrderSales($order);
            $customers[$order->identity_id]['positions'] = array_values(array_unique(array_merge(
                $customers[$order->identity_id]['positions'],
                $positions
            )));
            if (! $customers[$order->identity_id]['name'] && $order->customer_name) {
                $customers[$order->identity_id]['name'] = $order->customer_name;
            }

            foreach ($order->items as $item) {
                $qty = $this->eligibility->netQuantity($item);
                if ($qty <= 0) {
                    continue;
                }
                $key = (string) ($item->external_product_id ?: $item->product_id ?: $item->name);
                $products[$key] ??= [
                    'name' => $item->name ?: $item->product?->name,
                    'image_url' => $item->product?->image_url,
                    'quantity' => 0,
                ];
                $products[$key]['quantity'] += $qty;
            }
        }

        return [
            'products' => array_values($products),
            'customers' => array_values(array_map(function (array $row) {
                $row['sales'] = round($row['sales'], 2);

                return $row;
            }, $customers)),
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @param  Collection<int, TrackingSession>  $journey
     * @return list<string>
     */
    protected function positions(Collection $touches, Collection $journey): array
    {
        if ($journey->isEmpty()) {
            return [];
        }

        $sessionIds = $touches->pluck('tracking_session_id')->all();
        $indexes = [];
        foreach ($journey as $index => $session) {
            if (in_array($session->id, $sessionIds, true)) {
                $indexes[] = $index;
            }
        }
        if ($indexes === []) {
            return [];
        }

        $labels = [];
        $lastIndex = $journey->count() - 1;
        if (in_array(0, $indexes, true)) {
            $labels[] = 'first';
        }
        if (collect($indexes)->contains(fn (int $index) => $index > 0 && $index < $lastIndex)) {
            $labels[] = 'middle';
        }
        if (in_array($lastIndex, $indexes, true)) {
            $labels[] = 'last';
        }
        if ($journey->count() === 1) {
            $labels = ['first', 'last'];
        }

        return $labels;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    protected function sumNullable(Collection $rows, string $key): int|float|null
    {
        $values = $rows->pluck($key)->filter(fn ($value) => $value !== null);
        if ($values->isEmpty()) {
            return null;
        }

        return $values->sum();
    }
}
