<?php

namespace App\Services\TikTok;

use App\Models\EventLog;
use App\Models\ExternalTouch;
use App\Models\Order;
use App\Models\Store;
use App\Models\TiktokCatalogItem;
use App\Models\TiktokConnection;
use App\Models\TrackingSession;
use App\Services\Tracking\FirstKnownSourceAttribution;
use App\Services\Tracking\OrderEligibility;
use App\Services\Tracking\VisitAccounting;
use App\Services\Tracking\VisitReportPeriod;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TikTokCampaignReport
{
    /** @var list<string> */
    public const SORT_KEYS = [
        'spend', 'cpm', 'impressions', 'landing_page_views', 'landing_page_view_rate',
        'cost_per_landing_page_view', 'purchase_value', 'sales', 'tiktok_add_to_cart',
        'tiktok_initiate_checkout', 'complete_payment', 'tiktok_conversion_rate',
        'tiktok_cpa', 'tiktok_roas', 'engaged_rate', 'unique_visitors', 'bounce_rate',
        'stayed_10s_unique_visitors', 'scroll_50_unique_visitors', 'whatsapp_clicks',
        'add_to_cart', 'checkout_reached', 'buyers', 'orders', 'conversion_rate', 'cpa', 'roas',
        'name', 'status',
    ];

    public function __construct(
        private TikTokInsightsService $insights,
        private VisitAccounting $accounting,
        private OrderEligibility $eligibility,
        private FirstKnownSourceAttribution $attribution,
        private TikTokStoreBindingService $bindings,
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
                if (str_contains(mb_strtolower((string) $row['name']), $needle)
                    || str_contains(mb_strtolower((string) $row['id']), $needle)) {
                    return true;
                }
                foreach ($row['landing_page_urls'] ?? [] as $url) {
                    if (str_contains(mb_strtolower((string) $url), $needle)) {
                        return true;
                    }
                }

                return str_contains(mb_strtolower((string) ($row['landing_page_url'] ?? '')), $needle);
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
        if (! in_array($sortBy, self::SORT_KEYS, true)) {
            $sortBy = 'spend';
        }
        $sortDir = (string) ($filters['sort_dir'] ?? 'desc');
        $rows = $this->sortRows($rows, $sortBy, $sortDir);

        $limit = (int) ($filters['limit'] ?? 10);
        $offset = (int) ($filters['offset'] ?? 0);
        $page = $rows->slice($offset, $limit)->values();
        $filteredTouches = $built['touches']->filter(
            fn (ExternalTouch $touch) => $rows->contains(fn (array $row) => $this->touchInScope($touch, $row))
        );

        return [
            'data' => $page->map(fn (array $row) => $this->publicRow($row))->all(),
            'rows' => $rows->all(),
            'total' => $rows->count(),
            'has_more' => $rows->count() > ($offset + $limit),
            'summary' => $this->summarize($store, $rows, $filteredTouches, $built, $filters),
            'connected' => true,
            'warning' => $built['warning'],
            'level' => $level,
            'from' => $filters['from'],
            'to' => $filters['to'],
            'sync' => $built['sync'],
            'coverage' => $built['coverage'],
            'currency' => $built['currency'],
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
            return [
                'data' => null,
                'connected' => true,
                'warning' => $built['warning'],
                'sync' => $built['sync'],
                'coverage' => $built['coverage'],
                'currency' => $built['currency'],
            ];
        }

        $scopeTouches = $built['touches']->filter(fn (ExternalTouch $touch) => $this->touchInScope($touch, $row));
        $contribution = $this->contribution($store, $scopeTouches, $built);

        return [
            'data' => $this->publicRow($row),
            'products' => $contribution['products'],
            'customers' => $contribution['customers'],
            'connected' => true,
            'warning' => $built['warning'],
            'sync' => $built['sync'],
            'coverage' => $built['coverage'],
            'currency' => $built['currency'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function build(?Store $store, TiktokConnection $connection, array $filters): array
    {
        $from = (string) $filters['from'];
        $to = (string) $filters['to'];
        $level = (string) ($filters['level'] ?? 'campaign');
        $warning = null;
        $advertiserId = $this->bindings->advertiserId($connection);

        try {
            $ads = $this->insights->adsForRange($connection, $from, $to, (bool) ($filters['refresh'] ?? false));
        } catch (TikTokApiException $e) {
            $ads = collect();
            $warning = $e->getMessage();
        }
        $connection->refresh();

        if ($ads->isEmpty() && $warning === null && $connection->sync_error) {
            $warning = $connection->sync_error;
        }
        if ($connection->range_incomplete ?? false) {
            $warning = $warning ?: 'التحديث غير مكتمل. تُعرض آخر بيانات مؤكدة.';
        }

        [$fromAt, $toAt] = VisitReportPeriod::bounds($from, $to);

        $touches = $store
            ? ExternalTouch::query()
                ->where('store_id', $store->id)
                ->where(function ($query) use ($advertiserId) {
                    $query->where('advertiser_id', $advertiserId)
                        ->orWhereNull('advertiser_id');
                })
                ->whereBetween('occurred_at', [$fromAt, $toAt])
                ->whereIn('mapping_status', ['complete', 'partial', 'pending'])
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->get()
            : collect();

        $context = $this->loadContext($store, $touches, $fromAt, $toAt, $advertiserId);
        $entities = $this->entities($ads, $level, $connection, (string) $advertiserId);
        $currency = $this->currencyPayload($store, $connection, $advertiserId);
        $coverage = $this->coveragePayload($store, $connection, $from, $to, $advertiserId);
        $sharedSpend = $store ? $this->bindings->advertiserSharedAcrossStores($advertiserId, $store->id) : false;

        $rows = $entities->map(function (array $entity) use ($store, $ads, $touches, $context, $fromAt, $toAt, $currency, $coverage, $sharedSpend) {
            return $this->rowFor($store, $entity, $ads, $touches, $context, $fromAt, $toAt, $currency, $coverage, $sharedSpend);
        })->values();

        return [
            'rows' => $rows,
            'touches' => $touches,
            'context' => $context,
            'warning' => $warning,
            'sync' => [
                'status' => $connection->sync_status,
                'catalog_status' => $connection->catalog_sync_status,
                'report_status' => $connection->report_sync_status,
                'last_success_at' => $connection->last_success_at?->toIso8601String(),
                'error' => $connection->sync_error,
                'incomplete' => (bool) ($connection->range_incomplete ?? false) || in_array($connection->sync_status, ['partial', 'failed', 'pending'], true),
            ],
            'coverage' => $coverage,
            'currency' => $currency,
            'shared_spend' => $sharedSpend,
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @return array<string, mixed>
     */
    protected function loadContext(?Store $store, Collection $touches, Carbon $fromAt, Carbon $toAt, string $advertiserId): array
    {
        $empty = [
            'sessions' => collect(),
            'allTouchesBySession' => collect(),
            'eventsBySession' => collect(),
            'orders' => collect(),
            'history' => collect(),
            'orderSessionIds' => [],
            'attribution' => [],
            'trackingAvailable' => false,
        ];
        if (! $store) {
            return $empty;
        }

        $sessionIds = $touches->pluck('tracking_session_id')->unique()->filter()->values();
        $sessions = $sessionIds->isEmpty()
            ? collect()
            : TrackingSession::query()
                ->where('store_id', $store->id)
                ->whereIn('id', $sessionIds)
                ->with(['eventLogs', 'pageViews'])
                ->get()
                ->keyBy('id');

        $allTouchesBySession = $sessionIds->isEmpty()
            ? collect()
            : ExternalTouch::query()
                ->where('store_id', $store->id)
                ->whereIn('tracking_session_id', $sessionIds)
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->get()
                ->groupBy('tracking_session_id');

        $eventsBySession = $sessionIds->isEmpty()
            ? collect()
            : EventLog::query()
                ->whereIn('tracking_session_id', $sessionIds)
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->get()
                ->groupBy('tracking_session_id');

        $identityIds = $touches->pluck('identity_id')->filter()->unique()->values();
        $history = $identityIds->isEmpty()
            ? collect()
            : TrackingSession::query()
                ->where('store_id', $store->id)
                ->whereIn('identity_id', $identityIds)
                ->orderBy('started_at')
                ->orderBy('id')
                ->get()
                ->groupBy('identity_id');

        $historySessionIds = $history->flatten(1)->pluck('id')->unique()->values();
        $historyTouches = $historySessionIds->isEmpty()
            ? collect()
            : ExternalTouch::query()
                ->where('store_id', $store->id)
                ->whereIn('tracking_session_id', $historySessionIds)
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->get()
                ->groupBy('tracking_session_id');

        $orders = $identityIds->isEmpty()
            ? collect()
            : Order::query()
                ->where('store_id', $store->id)
                ->whereIn('identity_id', $identityIds)
                ->whereNotNull('ordered_at')
                ->with('items')
                ->get();

        $orderSessionIds = [];
        foreach ($orders as $order) {
            if ($order->tracking_session_id && $this->eligibility->isEligiblePurchase($order)) {
                $orderSessionIds[(int) $order->tracking_session_id] = true;
            }
        }

        $attribution = [];
        foreach ($orders as $order) {
            if (! $this->eligibility->isEligiblePurchase($order)) {
                continue;
            }
            $sessionsForIdentity = ($history->get($order->identity_id) ?? collect())->all();
            $first = $this->attribution->firstTouch($order, $sessionsForIdentity);
            if (! $first) {
                continue;
            }
            $winner = $this->winningTouch($historyTouches->get($first->id) ?? collect(), $order->ordered_at);
            $attribution[$order->id] = [
                'order' => $order,
                'session' => $first,
                'touch' => $winner,
                'in_period' => $this->attribution->inPeriod($first, $fromAt, $toAt),
            ];
        }

        $trackingStarted = $store->tracking_started_at
            ?? TrackingSession::query()->where('store_id', $store->id)->min('started_at');

        return [
            'sessions' => $sessions,
            'allTouchesBySession' => $allTouchesBySession,
            'historyTouches' => $historyTouches,
            'eventsBySession' => $eventsBySession,
            'orders' => $orders,
            'history' => $history,
            'orderSessionIds' => $orderSessionIds,
            'attribution' => $attribution,
            'trackingAvailable' => $trackingStarted !== null,
            'trackingStarted' => $trackingStarted,
            'advertiserId' => $advertiserId,
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $sessionTouches
     */
    protected function winningTouch(Collection $sessionTouches, mixed $orderedAt): ?ExternalTouch
    {
        $eligible = $sessionTouches
            ->filter(function (ExternalTouch $touch) use ($orderedAt) {
                if (in_array($touch->mapping_status, ['conflict', 'unmatched'], true)) {
                    return false;
                }
                if (! $touch->occurred_at || ! $orderedAt) {
                    return false;
                }

                return $touch->occurred_at->lte($orderedAt);
            })
            ->sortBy([
                ['occurred_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        return $eligible->first();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $ads
     * @return Collection<int, array<string, mixed>>
     */
    protected function entities(Collection $ads, string $level, TiktokConnection $connection, string $advertiserId): Collection
    {
        $fromAds = $this->entitiesFromAds($ads, $level)->keyBy('id');
        $fromCatalog = $this->entitiesFromCatalog($connection, $advertiserId, $level, $ads)->keyBy('id');

        return $fromCatalog->union($fromAds)->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $ads
     * @return Collection<int, array<string, mixed>>
     */
    protected function entitiesFromAds(Collection $ads, string $level): Collection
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
                'landing_page_urls' => array_values(array_filter([(string) ($ad['landing_page_url'] ?? '')])),
            ])->values();
        }

        if ($level === 'adgroup') {
            return $ads->groupBy('adgroup_id')->map(function (Collection $group, $adgroupId) {
                $first = $group->first();
                $urls = $group->pluck('landing_page_url')->filter()->unique()->values()->all();

                return [
                    'id' => (string) $adgroupId,
                    'name' => (string) ($first['adgroup_name'] ?: $adgroupId),
                    'level' => 'adgroup',
                    'campaign_id' => (string) $first['campaign_id'],
                    'adgroup_id' => (string) $adgroupId,
                    'ad_id' => null,
                    'status' => $first['adgroup_status'] ?? null,
                    'landing_page_url' => $urls[0] ?? null,
                    'landing_page_urls' => $urls,
                ];
            })->filter(fn (array $row) => $row['id'] !== '')->values();
        }

        return $ads->groupBy('campaign_id')->map(function (Collection $group, $campaignId) {
            $first = $group->first();
            $urls = $group->pluck('landing_page_url')->filter()->unique()->values()->all();

            return [
                'id' => (string) $campaignId,
                'name' => (string) ($first['campaign_name'] ?: $campaignId),
                'level' => 'campaign',
                'campaign_id' => (string) $campaignId,
                'adgroup_id' => null,
                'ad_id' => null,
                'status' => $first['campaign_status'] ?? null,
                'landing_page_url' => $urls[0] ?? null,
                'landing_page_urls' => $urls,
            ];
        })->filter(fn (array $row) => $row['id'] !== '')->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $ads
     * @return Collection<int, array<string, mixed>>
     */
    protected function entitiesFromCatalog(TiktokConnection $connection, string $advertiserId, string $level, Collection $ads): Collection
    {
        $items = TiktokCatalogItem::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $advertiserId)
            ->get();

        if ($items->isEmpty()) {
            return collect();
        }

        $urlsBy = [
            'campaign' => $ads->groupBy('campaign_id'),
            'adgroup' => $ads->groupBy('adgroup_id'),
            'ad' => $ads->groupBy('ad_id'),
        ];

        return $items->where('level', $level)->map(function (TiktokCatalogItem $item) use ($level, $urlsBy) {
            $id = (string) $item->external_id;
            $related = $urlsBy[$level]->get($id, collect());
            $urls = $related->pluck('landing_page_url')->filter()->unique()->values()->all();

            return [
                'id' => $id,
                'name' => (string) ($item->name ?: $id),
                'level' => $level,
                'campaign_id' => (string) ($item->campaign_id ?: ($level === 'campaign' ? $id : '')),
                'adgroup_id' => $level === 'campaign' ? null : (string) ($level === 'adgroup' ? $id : ($item->parent_id ?: '')),
                'ad_id' => $level === 'ad' ? $id : null,
                'status' => $item->operation_status,
                'landing_page_url' => $urls[0] ?? null,
                'landing_page_urls' => $urls,
            ];
        })->filter(fn (array $row) => $row['id'] !== '')->values();
    }

    /**
     * @param  array<string, mixed>  $entity
     * @param  Collection<int, array<string, mixed>>  $ads
     * @param  Collection<int, ExternalTouch>  $touches
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $currency
     * @param  array<string, mixed>  $coverage
     * @return array<string, mixed>
     */
    protected function rowFor(
        ?Store $store,
        array $entity,
        Collection $ads,
        Collection $touches,
        array $context,
        Carbon $fromAt,
        Carbon $toAt,
        array $currency,
        array $coverage,
        bool $sharedSpend
    ): array {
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
        $tracking = $this->trackingTotals($store, $scopeTouches, $entity, $context, $fromAt, $toAt, $coverage);
        $spend = $sharedSpend ? null : $tiktok['spend'];
        $trackingSpend = $this->trackingSpend($spend, $coverage, $currency, $sharedSpend);
        $tracking['cpa'] = ($trackingSpend !== null && $tracking['orders']) ? round($trackingSpend / $tracking['orders'], 4) : null;
        $sameCurrency = $currency['compatible'] ?? false;
        $tracking['roas'] = ($sameCurrency && $trackingSpend && $tracking['sales'] !== null)
            ? round($tracking['sales'] / $trackingSpend, 4)
            : null;
        $tracking['cpa_currency'] = $currency['advertiser'];
        $tracking['unavailable'] = $tracking['unavailable'] ?? [];
        if ($sharedSpend) {
            $tracking['unavailable']['cpa'] = 'shared_spend';
            $tracking['unavailable']['roas'] = 'shared_spend';
        } elseif (! $sameCurrency) {
            $tracking['unavailable']['roas'] = 'currency_mismatch';
        }

        return array_merge($entity, $tracking, [
            'status_key' => $this->statusKey($entity['status'] ?? null),
            'status_label' => $entity['status'],
            'tiktok' => $tiktok,
            'spend' => $tiktok['spend'],
            'impressions' => $tiktok['impressions'],
            'clicks' => $tiktok['clicks'],
            'landing_page_views' => $tiktok['landing_page_views'],
            'landing_page_view_rate' => $tiktok['landing_page_view_rate'],
            'cost_per_landing_page_view' => $tiktok['cost_per_landing_page_view'],
            'purchase_value' => $tiktok['purchase_value'],
            'tiktok_add_to_cart' => $tiktok['add_to_cart'],
            'tiktok_initiate_checkout' => $tiktok['initiate_checkout'],
            'complete_payment' => $tiktok['complete_payment'],
            'tiktok_conversion_rate' => $tiktok['tiktok_conversion_rate'],
            'tiktok_cpa' => $tiktok['cost_per_complete_payment'],
            'tiktok_roas' => $tiktok['roas'],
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
        $lpv = $this->sumNullable($ads, 'landing_page_views');
        $purchases = $this->sumNullable($ads, 'complete_payment');
        $purchaseValue = $this->sumNullable($ads, 'purchase_value');
        $cart = $this->sumNullable($ads, 'add_to_cart');
        $checkout = $this->sumNullable($ads, 'initiate_checkout');

        return [
            'spend' => $spend,
            'cpm' => ($spend !== null && $impressions) ? round(($spend / $impressions) * 1000, 4) : null,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'landing_page_views' => $lpv,
            'landing_page_view_rate' => ($lpv !== null && $impressions) ? round(($lpv / $impressions) * 100, 4) : null,
            'cost_per_landing_page_view' => ($spend !== null && $lpv) ? round($spend / $lpv, 4) : null,
            'cpc' => ($spend !== null && $clicks) ? round($spend / $clicks, 4) : null,
            'ctr' => ($clicks !== null && $impressions) ? round(($clicks / $impressions) * 100, 4) : null,
            'add_to_cart' => $cart,
            'initiate_checkout' => $checkout,
            'complete_payment' => $purchases,
            'purchase_value' => $purchaseValue,
            'conversion_rate' => ($purchases !== null && $lpv) ? round(($purchases / $lpv) * 100, 4) : null,
            'tiktok_conversion_rate' => ($purchases !== null && $lpv) ? round(($purchases / $lpv) * 100, 4) : null,
            'cost_per_complete_payment' => ($spend !== null && $purchases) ? round($spend / $purchases, 4) : null,
            'roas' => ($purchaseValue !== null && $spend) ? round($purchaseValue / $spend, 4) : null,
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @param  array<string, mixed>  $entity
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $coverage
     * @return array<string, mixed>
     */
    protected function trackingTotals(
        ?Store $store,
        Collection $touches,
        array $entity,
        array $context,
        Carbon $fromAt,
        Carbon $toAt,
        array $coverage
    ): array {
        $unavailable = ! $store || ! ($context['trackingAvailable'] ?? false) || ($coverage['tracking_unavailable'] ?? false);
        $emptyValue = $unavailable ? null : 0;
        $empty = [
            'unique_visitors' => $emptyValue,
            'visits' => $emptyValue,
            'engaged_count' => $emptyValue,
            'engaged_rate' => null,
            'bounce_rate' => null,
            'stayed_10s' => $emptyValue,
            'scroll_50' => $emptyValue,
            'stayed_10s_unique_visitors' => $emptyValue,
            'scroll_50_unique_visitors' => $emptyValue,
            'whatsapp_clicks' => $emptyValue,
            'add_to_cart' => $emptyValue,
            'checkout_reached' => $emptyValue,
            'buyers' => $emptyValue,
            'orders' => $emptyValue,
            'conversion_rate' => null,
            'sales' => $unavailable ? null : 0.0,
            'cpa' => null,
            'roas' => null,
            'order_ids' => [],
            'identity_ids' => [],
            'session_ids' => [],
            'engaged_session_ids' => [],
            'buyer_ids' => [],
            'stayed_ids' => [],
            'scroll_ids' => [],
            'whatsapp_ids' => [],
            'cart_ids' => [],
            'checkout_ids' => [],
            'unavailable' => $unavailable ? ['tracking' => 'unavailable'] : [],
        ];
        if (! $store || $unavailable) {
            return $empty;
        }
        if ($touches->isEmpty()) {
            return $empty;
        }

        $sessionIds = $touches->pluck('tracking_session_id')->unique()->filter()->values();
        $sessions = $sessionIds->map(fn ($id) => $context['sessions']->get($id))->filter();
        $identityIds = $touches->pluck('identity_id')->filter()->unique()->values();
        $unique = $identityIds->count();
        $visits = $sessions->count();

        $engagedIds = [];
        $stayedIds = [];
        $scrollIds = [];
        foreach ($sessions as $session) {
            $scope = $this->scopeWindow($session, $entity, $context);
            if ($this->isCampaignEngaged($session, $scope, $context)) {
                $engagedIds[(int) $session->id] = true;
            }
            if ($this->stayedInScope($session, $scope) && $session->identity_id) {
                $stayedIds[(int) $session->identity_id] = true;
            }
            if ($this->scrolledInScope($session, $scope, $context) && $session->identity_id) {
                $scrollIds[(int) $session->identity_id] = true;
            }
        }

        $whatsappIds = $this->distinctIdentitiesForEvent($touches, $entity, $context, 'whatsapp_click');
        $cartIds = $this->distinctIdentitiesForEvent($touches, $entity, $context, 'add_to_cart');
        $checkoutIds = $this->distinctIdentitiesForEvent($touches, $entity, $context, 'checkout_reached');
        $sales = $this->attributedSales($touches, $entity, $context);

        $engaged = count($engagedIds);

        return [
            'unique_visitors' => $unique,
            'visits' => $visits,
            'engaged_count' => $engaged,
            'engaged_rate' => $visits > 0 ? round(($engaged / $visits) * 100, 2) : null,
            'bounce_rate' => $visits > 0 ? round((($visits - $engaged) / $visits) * 100, 2) : null,
            'stayed_10s' => count($stayedIds),
            'scroll_50' => count($scrollIds),
            'stayed_10s_unique_visitors' => count($stayedIds),
            'scroll_50_unique_visitors' => count($scrollIds),
            'whatsapp_clicks' => count($whatsappIds),
            'add_to_cart' => count($cartIds),
            'checkout_reached' => count($checkoutIds),
            'buyers' => $sales['buyers'],
            'orders' => $sales['orders'],
            'conversion_rate' => $unique > 0 ? round(($sales['buyers'] / $unique) * 100, 2) : null,
            'sales' => $sales['sales'],
            'cpa' => null,
            'roas' => null,
            'order_ids' => $sales['order_ids'],
            'identity_ids' => $identityIds->all(),
            'session_ids' => $sessionIds->all(),
            'engaged_session_ids' => array_keys($engagedIds),
            'buyer_ids' => $sales['buyer_ids'],
            'stayed_ids' => array_keys($stayedIds),
            'scroll_ids' => array_keys($scrollIds),
            'whatsapp_ids' => array_keys($whatsappIds),
            'cart_ids' => array_keys($cartIds),
            'checkout_ids' => array_keys($checkoutIds),
            'unavailable' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $entity
     * @param  array<string, mixed>  $context
     * @return array{start: ?Carbon, end: ?Carbon, complete: bool}
     */
    protected function scopeWindow(TrackingSession $session, array $entity, array $context): array
    {
        $sessionTouches = ($context['allTouchesBySession']->get($session->id) ?? collect())->values();
        $inScope = $sessionTouches->filter(fn (ExternalTouch $touch) => $this->touchInScope($touch, $entity))->values();
        if ($inScope->isEmpty()) {
            return ['start' => null, 'end' => null, 'complete' => false];
        }

        $segments = [];
        $currentStart = null;
        foreach ($sessionTouches as $index => $touch) {
            $inScopeTouch = $this->touchInScope($touch, $entity);
            if ($inScopeTouch && $currentStart === null) {
                $currentStart = $touch->occurred_at;
            }
            $next = $sessionTouches->get($index + 1);
            $nextOut = $next && ! $this->touchInScope($next, $entity);
            if ($currentStart && ($nextOut || ! $next)) {
                $segments[] = [
                    'start' => $currentStart,
                    'end' => $nextOut ? $next->occurred_at : null,
                ];
                $currentStart = null;
            }
        }

        $start = $inScope->first()->occurred_at;
        $laterOutOfScope = $sessionTouches->contains(function (ExternalTouch $touch) use ($entity, $start) {
            return $touch->occurred_at && $start && $touch->occurred_at->gte($start) && ! $this->touchInScope($touch, $entity);
        });

        return [
            'start' => $start,
            'end' => $segments[0]['end'] ?? null,
            'segments' => $segments,
            'complete' => true,
            'mixed' => $laterOutOfScope || $sessionTouches->count() > $inScope->count(),
        ];
    }

    /**
     * @param  array{start: ?Carbon, end: ?Carbon, segments?: list<array{start: ?Carbon, end: ?Carbon}>}  $scope
     */
    protected function inScopeTime($at, array $scope): bool
    {
        if (! $at) {
            return false;
        }

        $segments = $scope['segments'] ?? [['start' => $scope['start'] ?? null, 'end' => $scope['end'] ?? null]];
        foreach ($segments as $segment) {
            if (! ($segment['start'] ?? null) || $at->lt($segment['start'])) {
                continue;
            }
            if (($segment['end'] ?? null) && $at->gte($segment['end'])) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param  array{start: ?Carbon, end: ?Carbon, complete: bool, mixed?: bool}  $scope
     * @param  array<string, mixed>  $context
     */
    protected function isCampaignEngaged(TrackingSession $session, array $scope, array $context): bool
    {
        if (! ($scope['complete'] ?? false)) {
            return false;
        }

        $events = $context['eventsBySession']->get($session->id) ?? $session->eventLogs;
        $inWindow = fn ($at) => $this->inScopeTime($at, $scope);

        if ($events->contains(fn ($event) => $event->type === 'whatsapp_click' && $inWindow($event->occurred_at))) {
            return true;
        }
        if ($events->contains(fn ($event) => $event->type === 'add_to_cart' && $inWindow($event->occurred_at))) {
            return true;
        }
        if (($context['orderSessionIds'][(int) $session->id] ?? false) === true) {
            $order = $context['orders']->first(fn (Order $item) => (int) $item->tracking_session_id === (int) $session->id);
            if ($order && $inWindow($order->ordered_at)) {
                return true;
            }
        }

        return $this->stayedInScope($session, $scope) && $this->scrolledInScope($session, $scope, $context);
    }

    /**
     * @param  array{start: ?Carbon, end: ?Carbon, mixed?: bool}  $scope
     */
    protected function stayedInScope(TrackingSession $session, array $scope): bool
    {
        if (! ($scope['mixed'] ?? false)) {
            return $this->accounting->visibleDurationSeconds($session) >= 10;
        }

        $seconds = 0;
        foreach ($session->pageViews as $pageView) {
            if (! $this->inScopeTime($pageView->viewed_at, $scope)) {
                continue;
            }
            $seconds += (int) ($pageView->duration_seconds ?? 0);
        }

        return $seconds >= 10;
    }

    /**
     * @param  array{start: ?Carbon, end: ?Carbon, mixed?: bool}  $scope
     * @param  array<string, mixed>  $context
     */
    protected function scrolledInScope(TrackingSession $session, array $scope, array $context): bool
    {
        $events = $context['eventsBySession']->get($session->id) ?? $session->eventLogs;
        if (! ($scope['mixed'] ?? false)) {
            return $events->contains('type', 'scroll_50');
        }

        return $events->contains(function ($event) use ($scope) {
            if ($event->type !== 'scroll_50' || ! $event->occurred_at) {
                return false;
            }

            return $this->inScopeTime($event->occurred_at, $scope);
        });
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @param  array<string, mixed>  $entity
     * @param  array<string, mixed>  $context
     * @return array{orders: int, buyers: int, sales: float, order_ids: list<int>, buyer_ids: list<int>}
     */
    protected function attributedSales(Collection $touches, array $entity, array $context): array
    {
        $buyers = [];
        $sales = 0.0;
        $orderIds = [];
        $scopeTouchIds = $touches->pluck('id')->all();

        foreach ($context['attribution'] as $item) {
            if (! ($item['in_period'] ?? false)) {
                continue;
            }
            $winner = $item['touch'] ?? null;
            if (! $winner || ! in_array($winner->id, $scopeTouchIds, true)) {
                continue;
            }
            if (! $this->touchInScope($winner, $entity) && ! $touches->contains('id', $winner->id)) {
                continue;
            }
            if (! $this->touchInScope($winner, $entity)) {
                continue;
            }
            $order = $item['order'];
            $orderIds[] = $order->id;
            $buyers[(int) $order->identity_id] = true;
            $sales += $this->eligibility->netOrderSales($order);
        }

        return [
            'orders' => count($orderIds),
            'buyers' => count($buyers),
            'sales' => round($sales, 2),
            'order_ids' => $orderIds,
            'buyer_ids' => array_map('intval', array_keys($buyers)),
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @param  array<string, mixed>  $entity
     * @param  array<string, mixed>  $context
     * @return array<int, true>
     */
    protected function distinctIdentitiesForEvent(Collection $touches, array $entity, array $context, string $type): array
    {
        $identities = [];
        $sessionIds = $touches->pluck('tracking_session_id')->unique()->values();

        foreach ($sessionIds as $sessionId) {
            $events = ($context['eventsBySession']->get($sessionId) ?? collect())
                ->filter(fn ($event) => $event->type === $type);
            $allTouches = $context['allTouchesBySession']->get($sessionId) ?? collect();
            foreach ($events as $event) {
                $active = $allTouches
                    ->filter(fn (ExternalTouch $touch) => $touch->occurred_at && $event->occurred_at && $touch->occurred_at->lte($event->occurred_at))
                    ->sortBy([
                        ['occurred_at', 'desc'],
                        ['id', 'desc'],
                    ])
                    ->first();
                if (! $active || ! $this->touchInScope($active, $entity)) {
                    continue;
                }
                if ($active->identity_id) {
                    $identities[(int) $active->identity_id] = true;
                }
            }
        }

        return $identities;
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
     * @return Collection<int, array<string, mixed>>
     */
    protected function sortRows(Collection $rows, string $sortBy, string $sortDir): Collection
    {
        $desc = $sortDir === 'desc';

        return $rows->sort(function (array $left, array $right) use ($sortBy, $desc) {
            $a = $this->sortValue($left, $sortBy);
            $b = $this->sortValue($right, $sortBy);
            $aMissing = $a === null || $a === '';
            $bMissing = $b === null || $b === '';
            if ($aMissing && $bMissing) {
                return strcmp((string) $left['id'], (string) $right['id']);
            }
            if ($aMissing) {
                return 1;
            }
            if ($bMissing) {
                return -1;
            }
            if ($a == $b) {
                return strcmp((string) $left['id'], (string) $right['id']);
            }
            $cmp = $a <=> $b;

            return $desc ? -$cmp : $cmp;
        })->values();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function sortValue(array $row, string $sortBy): mixed
    {
        if (array_key_exists($sortBy, $row) && ! is_array($row[$sortBy])) {
            return $row[$sortBy];
        }

        return $row['tiktok'][$sortBy] ?? null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<int, ExternalTouch>  $touches
     * @param  array<string, mixed>  $built
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function summarize(?Store $store, Collection $rows, Collection $touches, array $built, array $filters): array
    {
        $spend = $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['spend'] ?? null);
        $impressions = $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['impressions'] ?? null);
        $lpv = $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['landing_page_views'] ?? null);
        $purchaseValue = $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['purchase_value'] ?? null);
        $purchases = $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['complete_payment'] ?? null);
        $tiktokCart = $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['add_to_cart'] ?? null);
        $tiktokCheckout = $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['initiate_checkout'] ?? null);

        $union = $this->unionFromRows($rows, $built['coverage']);
        $currency = $built['currency'];
        $shared = $built['shared_spend'] ?? false;
        $trackingSpend = $this->trackingSpend($shared ? null : $spend, $built['coverage'], $currency, $shared);

        return [
            'spend' => $spend,
            'impressions' => $impressions,
            'clicks' => $this->sumCompleteRows($rows, fn (array $row) => $row['tiktok']['clicks'] ?? null),
            'landing_page_views' => $lpv,
            'cpm' => ($spend !== null && $impressions) ? round(($spend / $impressions) * 1000, 4) : null,
            'landing_page_view_rate' => ($lpv !== null && $impressions) ? round(($lpv / $impressions) * 100, 4) : null,
            'cost_per_landing_page_view' => ($spend !== null && $lpv) ? round($spend / $lpv, 4) : null,
            'cpc' => null,
            'ctr' => null,
            'purchase_value' => $purchaseValue,
            'complete_payment' => $purchases,
            'tiktok_add_to_cart' => $tiktokCart,
            'tiktok_initiate_checkout' => $tiktokCheckout,
            'tiktok_conversion_rate' => ($purchases !== null && $lpv) ? round(($purchases / $lpv) * 100, 4) : null,
            'tiktok_cpa' => ($spend !== null && $purchases) ? round($spend / $purchases, 4) : null,
            'tiktok_roas' => ($purchaseValue !== null && $spend) ? round($purchaseValue / $spend, 4) : null,
            'unique_visitors' => $union['unique_visitors'],
            'visits' => $union['visits'],
            'engaged_count' => $union['engaged_count'],
            'engaged_rate' => $union['engaged_rate'],
            'bounce_rate' => $union['bounce_rate'],
            'stayed_10s_unique_visitors' => $union['stayed_10s_unique_visitors'],
            'scroll_50_unique_visitors' => $union['scroll_50_unique_visitors'],
            'stayed_10s' => $union['stayed_10s_unique_visitors'],
            'scroll_50' => $union['scroll_50_unique_visitors'],
            'whatsapp_clicks' => $union['whatsapp_clicks'],
            'add_to_cart' => $union['add_to_cart'],
            'checkout_reached' => $union['checkout_reached'],
            'buyers' => $union['buyers'],
            'orders' => $union['orders'],
            'sales' => $union['sales'],
            'conversion_rate' => $union['conversion_rate'],
            'cpa' => ($trackingSpend !== null && $union['orders']) ? round($trackingSpend / $union['orders'], 4) : null,
            'roas' => (($currency['compatible'] ?? false) && $trackingSpend && $union['sales'] !== null)
                ? round($union['sales'] / $trackingSpend, 4)
                : null,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $coverage
     * @return array<string, mixed>
     */
    protected function unionFromRows(Collection $rows, array $coverage): array
    {
        if ($coverage['tracking_unavailable'] ?? false) {
            return [
                'unique_visitors' => null,
                'visits' => null,
                'engaged_count' => null,
                'engaged_rate' => null,
                'bounce_rate' => null,
                'stayed_10s_unique_visitors' => null,
                'scroll_50_unique_visitors' => null,
                'whatsapp_clicks' => null,
                'add_to_cart' => null,
                'checkout_reached' => null,
                'buyers' => null,
                'orders' => null,
                'sales' => null,
                'conversion_rate' => null,
            ];
        }

        $identities = [];
        $sessions = [];
        $engaged = [];
        $stayed = [];
        $scroll = [];
        $whatsapp = [];
        $cart = [];
        $checkout = [];
        $buyers = [];
        $orders = [];
        $sales = 0.0;
        $salesKnown = true;

        foreach ($rows as $row) {
            foreach ($row['identity_ids'] ?? [] as $id) {
                $identities[(int) $id] = true;
            }
            foreach ($row['session_ids'] ?? [] as $id) {
                $sessions[(int) $id] = true;
            }
            foreach ($row['engaged_session_ids'] ?? [] as $id) {
                $engaged[(int) $id] = true;
            }
            foreach ($row['stayed_ids'] ?? [] as $id) {
                $stayed[(int) $id] = true;
            }
            foreach ($row['scroll_ids'] ?? [] as $id) {
                $scroll[(int) $id] = true;
            }
            foreach ($row['whatsapp_ids'] ?? [] as $id) {
                $whatsapp[(int) $id] = true;
            }
            foreach ($row['cart_ids'] ?? [] as $id) {
                $cart[(int) $id] = true;
            }
            foreach ($row['checkout_ids'] ?? [] as $id) {
                $checkout[(int) $id] = true;
            }
            foreach ($row['buyer_ids'] ?? [] as $id) {
                $buyers[(int) $id] = true;
            }
            foreach ($row['order_ids'] ?? [] as $id) {
                $orders[(int) $id] = true;
            }
            if ($row['sales'] === null) {
                $salesKnown = false;
            }
        }

        $seenOrders = [];
        $sales = 0.0;
        foreach ($rows as $row) {
            foreach ($row['order_ids'] ?? [] as $orderId) {
                $seenOrders[(int) $orderId] = true;
            }
        }
        // Sales are unique by order; summing row sales is valid after attribution fix.
        $sales = $salesKnown ? round($rows->sum(fn (array $row) => (float) ($row['sales'] ?? 0)), 2) : null;
        $visitCount = count($sessions);
        $engagedCount = count($engaged);
        $unique = count($identities);
        $buyerCount = count($buyers);

        return [
            'unique_visitors' => $unique,
            'visits' => $visitCount,
            'engaged_count' => $engagedCount,
            'engaged_rate' => $visitCount > 0 ? round(($engagedCount / $visitCount) * 100, 2) : null,
            'bounce_rate' => $visitCount > 0 ? round((($visitCount - $engagedCount) / $visitCount) * 100, 2) : null,
            'stayed_10s_unique_visitors' => count($stayed),
            'scroll_50_unique_visitors' => count($scroll),
            'whatsapp_clicks' => count($whatsapp),
            'add_to_cart' => count($cart),
            'checkout_reached' => count($checkout),
            'buyers' => $buyerCount,
            'orders' => count($orders),
            'sales' => $sales,
            'conversion_rate' => $unique > 0 ? round(($buyerCount / $unique) * 100, 2) : null,
        ];
    }

    /**
     * @param  Collection<int, ExternalTouch>  $touches
     * @param  array<string, mixed>  $built
     * @return array{products: list<array<string, mixed>>, customers: list<array<string, mixed>>}
     */
    protected function contribution(?Store $store, Collection $touches, array $built): array
    {
        if (! $store || $touches->isEmpty()) {
            return ['products' => [], 'customers' => []];
        }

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
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function publicRow(array $row): array
    {
        unset(
            $row['identity_ids'],
            $row['session_ids'],
            $row['engaged_session_ids'],
            $row['buyer_ids'],
            $row['stayed_ids'],
            $row['scroll_ids'],
            $row['whatsapp_ids'],
            $row['cart_ids'],
            $row['checkout_ids'],
            $row['order_ids'],
            $row['landing_page_urls']
        );

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    protected function currencyPayload(?Store $store, TiktokConnection $connection, string $advertiserId): array
    {
        $profile = $this->bindings->profileFor($connection, $advertiserId);
        $storeCurrency = $store ? $this->bindings->storeCurrency($store) : null;
        $advertiser = $profile['currency'] ? strtoupper((string) $profile['currency']) : null;
        $compatible = $advertiser !== null && $storeCurrency !== null && $advertiser === $storeCurrency;

        return [
            'advertiser' => $advertiser,
            'store' => $storeCurrency,
            'compatible' => $compatible,
            'timezone' => $profile['timezone'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function coveragePayload(?Store $store, TiktokConnection $connection, string $from, string $to, string $advertiserId): array
    {
        $trackingStarted = $store?->tracking_started_at
            ?? ($store ? TrackingSession::query()->where('store_id', $store->id)->min('started_at') : null);
        $tiktokFrom = TiktokAdInsightDate::earliest($connection, $advertiserId);
        $trackingFrom = $trackingStarted ? Carbon::parse($trackingStarted)->timezone(config('tatabu.analytics_timezone', 'Asia/Riyadh'))->toDateString() : null;
        [$fromAt] = VisitReportPeriod::bounds($from, $to);
        $trackingUnavailable = $trackingFrom === null || Carbon::parse($to, config('tatabu.analytics_timezone', 'Asia/Riyadh'))->endOfDay()->lt(Carbon::parse($trackingFrom));

        return [
            'tiktok_from' => $tiktokFrom,
            'tracking_from' => $trackingFrom,
            'tracking_unavailable' => $trackingUnavailable && $store !== null && $trackingFrom === null,
            'overlap_from' => $trackingFrom && $from < $trackingFrom ? $trackingFrom : $from,
            'requested_from' => $from,
            'timezone_mismatch' => filled($connection->timezone) && $connection->timezone !== config('tatabu.analytics_timezone', 'Asia/Riyadh'),
            'from_at' => $fromAt->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $coverage
     * @param  array<string, mixed>  $currency
     */
    protected function trackingSpend(?float $spend, array $coverage, array $currency, bool $sharedSpend): ?float
    {
        if ($sharedSpend || $spend === null) {
            return null;
        }
        if (($coverage['timezone_mismatch'] ?? false) === true) {
            return null;
        }
        $requested = (string) ($coverage['requested_from'] ?? '');
        $overlap = (string) ($coverage['overlap_from'] ?? '');
        if ($requested !== '' && $overlap !== '' && $overlap > $requested) {
            return null;
        }

        return $spend;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    protected function sumNullable(Collection $rows, string $key): int|float|null
    {
        if ($rows->isEmpty()) {
            return null;
        }
        if ($rows->contains(fn (array $row) => ! array_key_exists($key, $row) || $row[$key] === null)) {
            return $rows->every(fn (array $row) => ($row[$key] ?? null) === null) ? null : null;
        }

        $values = $rows->pluck($key)->filter(fn ($value) => $value !== null);
        if ($values->isEmpty()) {
            return null;
        }

        return $values->sum();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): mixed  $getter
     */
    protected function sumCompleteRows(Collection $rows, callable $getter): int|float|null
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $sum = 0;
        foreach ($rows as $row) {
            $value = $getter($row);
            if ($value === null) {
                return null;
            }
            $sum += $value;
        }

        return $sum;
    }
}

class TiktokAdInsightDate
{
    public static function earliest(TiktokConnection $connection, string $advertiserId): ?string
    {
        $value = \App\Models\TiktokAdInsight::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $advertiserId)
            ->min('report_from');

        return $value ? substr((string) $value, 0, 10) : null;
    }
}
