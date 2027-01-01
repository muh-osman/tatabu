<?php

namespace App\Services\TikTok;

use App\Jobs\ReprocessTikTokTouchesJob;
use App\Jobs\SyncTikTokInsightsJob;
use App\Models\TiktokAdInsight;
use App\Models\TiktokCatalogItem;
use App\Models\TiktokConnection;
use App\Models\TiktokStoreBinding;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TikTokInsightsService
{
    public const CACHE_MINUTES = 15;

    public const MAX_PAGES = 500;

    /** @var list<string> */
    protected const FULL_METRICS = [
        'spend', 'cpm', 'impressions', 'clicks', 'cpc', 'ctr',
        'total_landing_page_view',
        'web_event_add_to_cart', 'initiate_checkout', 'complete_payment',
        'total_complete_payment_rate', 'complete_payment_roas', 'cost_per_complete_payment',
    ];

    /** @var list<list<string>> */
    protected const METRIC_GROUPS = [
        ['spend', 'cpm', 'impressions', 'clicks', 'cpc', 'ctr', 'total_landing_page_view'],
        ['web_event_add_to_cart', 'initiate_checkout'],
        ['complete_payment', 'total_complete_payment_rate', 'complete_payment_roas', 'cost_per_complete_payment'],
    ];

    public function __construct(
        private readonly TikTokOAuthService $oauth,
        private readonly TikTokStoreBindingService $bindings,
        private readonly TikTokClient $client = new TikTokClient,
    ) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function adsForRange(TiktokConnection $connection, string $from, string $to, bool $forceRefresh = false): Collection
    {
        $advertiserId = $this->bindings->advertiserId($connection);
        $merged = collect();
        $incomplete = false;
        $needsSync = false;

        foreach ($this->windows($from, $to) as [$windowFrom, $windowTo]) {
            $window = $this->adsForWindow($connection, $advertiserId, $windowFrom, $windowTo, $forceRefresh, false);
            $merged = $merged->concat($window['rows']);
            $incomplete = $incomplete || $window['incomplete'];
            $needsSync = $needsSync || ($window['needs_sync'] ?? false);
        }

        if ($needsSync) {
            $this->dispatchSync($connection, $advertiserId, $from, $to, $forceRefresh);
        }

        $connection->setAttribute('range_incomplete', $incomplete);

        return $this->mergeAdRows($merged);
    }

    public function syncNow(TiktokConnection $connection, string $advertiserId, string $from, string $to): bool
    {
        $lock = Cache::lock($this->lockKey($connection, $advertiserId), 180);
        if (! $lock->get()) {
            if ($connection->sync_status !== 'running') {
                $connection->update(['sync_status' => 'pending']);
            }

            return false;
        }

        try {
            $this->rememberAttempt($connection, $advertiserId, $from, $to);
            $connection->update(['sync_status' => 'running']);
            $this->refreshAdvertiserProfile($connection, $advertiserId);
            $catalog = $this->syncCatalog($connection, $advertiserId);
            foreach ($this->windows($from, $to) as [$windowFrom, $windowTo]) {
                $this->syncReportWindow($connection, $advertiserId, $windowFrom, $windowTo, $catalog);
            }

            $catalogOk = ($catalog['status'] ?? '') === 'complete';
            $reportOk = $connection->report_sync_status === 'complete';
            $connection->update([
                'sync_status' => $catalogOk && $reportOk ? 'complete' : 'partial',
                'sync_error' => $catalogOk && $reportOk ? null : ($connection->sync_error ?: 'المزامنة غير مكتملة.'),
                'last_success_at' => $catalogOk && $reportOk ? now() : $connection->last_success_at,
            ]);

            if ($catalogOk) {
                $storeIds = TiktokStoreBinding::query()
                    ->where('tiktok_connection_id', $connection->id)
                    ->where('advertiser_id', $advertiserId)
                    ->where('status', 'active')
                    ->pluck('store_id');
                foreach ($storeIds as $storeId) {
                    ReprocessTikTokTouchesJob::dispatch((int) $storeId, true);
                }
            }

            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, incomplete: bool}
     */
    protected function adsForWindow(
        TiktokConnection $connection,
        string $advertiserId,
        string $from,
        string $to,
        bool $forceRefresh,
        bool $dispatch = true
    ): array {
        [$from, $to] = $this->clampWindow($from, $to);
        $stored = $this->storedInsights($connection, $advertiserId, $from, $to);
        $fresh = $stored->isNotEmpty() && $stored->min('fetched_at') >= now()->subMinutes(self::CACHE_MINUTES);

        if (! $forceRefresh && $fresh) {
            return [
                'rows' => $stored->map(fn (TiktokAdInsight $row) => $this->insightToArray($row)),
                'incomplete' => $connection->report_sync_status === 'partial',
                'needs_sync' => false,
            ];
        }

        if ($dispatch) {
            $this->dispatchSync($connection, $advertiserId, $from, $to);
        }
        $bound = [
            'bound_advertiser_id' => $connection->getAttribute('bound_advertiser_id'),
            'bound_advertiser_name' => $connection->getAttribute('bound_advertiser_name'),
            'binding_version' => $connection->getAttribute('binding_version'),
            'binding_id' => $connection->getAttribute('binding_id'),
        ];
        $connection->refresh();
        foreach ($bound as $key => $value) {
            if ($value !== null) {
                $connection->setAttribute($key, $value);
            }
        }
        $connection->syncOriginal();
        $stored = $this->storedInsights($connection, $advertiserId, $from, $to);

        return [
            'rows' => $stored->map(fn (TiktokAdInsight $row) => $this->insightToArray($row)),
            'incomplete' => $stored->isEmpty() || $connection->report_sync_status !== 'complete',
            'needs_sync' => true,
        ];
    }

    protected function dispatchSync(TiktokConnection $connection, string $advertiserId, string $from, string $to, bool $force = false): void
    {
        $connection->refresh();
        $syncing = in_array($connection->sync_status, ['pending', 'running'], true)
            && $connection->updated_at
            && $connection->updated_at->gt(now()->subMinutes(3));
        if ($syncing) {
            return;
        }

        $staleWait = in_array($connection->sync_status, ['pending', 'running'], true);
        if (! $force && ! $staleWait && Cache::has($this->attemptKey($connection, $advertiserId, $from, $to))) {
            return;
        }

        $connection->update(['sync_status' => 'pending']);
        SyncTikTokInsightsJob::dispatch($connection->id, $advertiserId, $from, $to);
    }

    public function forgetAttempt(TiktokConnection $connection, string $advertiserId, string $from, string $to): void
    {
        Cache::forget($this->attemptKey($connection, $advertiserId, $from, $to));
    }

    protected function rememberAttempt(TiktokConnection $connection, string $advertiserId, string $from, string $to): void
    {
        Cache::put($this->attemptKey($connection, $advertiserId, $from, $to), true, now()->addMinutes(self::CACHE_MINUTES));
    }

    protected function attemptKey(TiktokConnection $connection, string $advertiserId, string $from, string $to): string
    {
        return 'tiktok-sync-attempt:'.$connection->id.':'.$advertiserId.':'.$from.':'.$to;
    }

    /**
     * @return Collection<int, TiktokAdInsight>
     */
    protected function storedInsights(TiktokConnection $connection, string $advertiserId, string $from, string $to): Collection
    {
        return TiktokAdInsight::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $advertiserId)
            ->whereDate('report_from', $from)
            ->whereDate('report_to', $to)
            ->get();
    }

    /**
     * @return array{status: string, campaigns: Collection, adgroups: Collection, ads: Collection, errors: list<string>}
     */
    protected function syncCatalog(TiktokConnection $connection, string $advertiserId): array
    {
        $token = $this->oauth->validAccessToken($connection);
        $client = $this->client->withToken($token);
        $errors = [];

        $campaigns = $this->fetchLevel($client, 'campaign/get/', $advertiserId, ['campaign_id', 'campaign_name', 'objective_type', 'operation_status', 'campaign_type']);
        $adgroups = $this->fetchLevel($client, 'adgroup/get/', $advertiserId, ['adgroup_id', 'adgroup_name', 'campaign_id', 'operation_status']);
        $ads = $this->fetchAds($client, $advertiserId);

        if ($campaigns['ok'] && $campaigns['complete']) {
            $this->upsertCatalogLevel($connection, $advertiserId, 'campaign', $campaigns['items'], true);
        } else {
            $errors[] = $campaigns['error'] ?? 'تعذّر تحديث الحملات.';
        }

        if ($adgroups['ok'] && $adgroups['complete']) {
            $this->upsertCatalogLevel($connection, $advertiserId, 'adgroup', $adgroups['items'], true);
        } else {
            $errors[] = $adgroups['error'] ?? 'تعذّر تحديث المجموعات الإعلانية.';
        }

        if ($ads['ok']) {
            $this->upsertCatalogLevel($connection, $advertiserId, 'ad', $ads['items'], (bool) $ads['complete']);
            if (($ads['creatives'] ?? []) !== []) {
                $this->upsertCatalogLevel($connection, $advertiserId, 'creative', $ads['creatives'], (bool) $ads['complete']);
            }
        }
        if (! $ads['ok'] || ! $ads['complete']) {
            $errors[] = $ads['error'] ?? 'تعذّر تحديث الإعلانات.';
        }

        $status = $errors === [] ? 'complete' : (($campaigns['ok'] || $adgroups['ok'] || $ads['ok']) ? 'partial' : 'failed');
        $connection->update([
            'catalog_sync_status' => $status,
            'sync_error' => $errors === [] ? $connection->sync_error : implode(' ', $errors),
        ]);

        return [
            'status' => $status,
            'campaigns' => collect($campaigns['ok'] ? $campaigns['items'] : $this->catalogFallback($connection, $advertiserId, 'campaign')),
            'adgroups' => collect($adgroups['ok'] ? $adgroups['items'] : $this->catalogFallback($connection, $advertiserId, 'adgroup')),
            'ads' => collect($ads['ok'] ? $ads['items'] : $this->catalogFallback($connection, $advertiserId, 'ad')),
            'errors' => $errors,
        ];
    }

    /**
     * @param  array{status: string, campaigns: Collection, adgroups: Collection, ads: Collection, errors: list<string>}  $catalog
     */
    protected function syncReportWindow(
        TiktokConnection $connection,
        string $advertiserId,
        string $from,
        string $to,
        array $catalog
    ): void {
        [$from, $to] = $this->clampWindow($from, $to);
        $token = $this->oauth->validAccessToken($connection);
        $client = $this->client->withToken($token);

        try {
            $report = $this->fetchReport($client, $advertiserId, $from, $to);
        } catch (TikTokApiException $e) {
            $connection->update([
                'report_sync_status' => 'failed',
                'sync_error' => $e->getMessage(),
            ]);

            return;
        }

        $campaigns = $catalog['campaigns']->keyBy(fn (array $item) => (string) ($item['campaign_id'] ?? $item['external_id'] ?? ''));
        $adgroups = $catalog['adgroups']->keyBy(fn (array $item) => (string) ($item['adgroup_id'] ?? $item['external_id'] ?? ''));
        $ads = $catalog['ads'];
        $rows = [];

        foreach ($ads as $ad) {
            $adId = (string) ($ad['ad_id'] ?? $ad['external_id'] ?? '');
            if ($adId === '') {
                continue;
            }
            $campaignId = (string) ($ad['campaign_id'] ?? '');
            $stat = $report['rows'][$adId]
                ?? $report['rows'][(string) ($ad['ad_id_v2'] ?? '')]
                ?? $report['rows'][(string) ($ad['creative_id'] ?? '')]
                ?? [];
            $campaign = $campaigns->get($campaignId, []);
            $adgroup = $adgroups->get((string) ($ad['adgroup_id'] ?? $ad['parent_id'] ?? ''), []);
            $rows[] = $this->rowFrom($ad, $campaign, $adgroup, $stat);
        }

        foreach ($report['rows'] as $adId => $stat) {
            $known = collect($rows)->contains(function (array $row) use ($adId, $ads) {
                if ($row['ad_id'] === (string) $adId) {
                    return true;
                }
                foreach ($ads as $ad) {
                    $aliases = array_filter([
                        (string) ($ad['ad_id'] ?? $ad['external_id'] ?? ''),
                        (string) ($ad['ad_id_v2'] ?? ''),
                        (string) ($ad['creative_id'] ?? ''),
                    ]);
                    if (in_array((string) $adId, $aliases, true) && in_array($row['ad_id'], $aliases, true)) {
                        return true;
                    }
                }

                return false;
            });
            if ($known) {
                continue;
            }
            $campaignId = (string) ($stat['campaign_id'] ?? '');
            $campaign = $campaigns->get($campaignId, []);
            $rows[] = $this->rowFrom([
                'ad_id' => (string) $adId,
                'ad_name' => '',
                'campaign_id' => $campaignId,
                'adgroup_id' => (string) ($stat['adgroup_id'] ?? ''),
                'landing_page_url' => '',
                'operation_status' => null,
            ], $campaign, [], $stat);
        }

        $complete = $report['complete'] && ($catalog['status'] === 'complete');
        $this->persist($connection, $advertiserId, $from, $to, $rows, $complete);
        $connection->update([
            'report_sync_status' => $complete ? 'complete' : 'partial',
            'sync_error' => $complete ? $connection->sync_error : ($report['error'] ?? $connection->sync_error),
        ]);
    }

    /**
     * @param  array<string, mixed>  $ad
     * @param  array<string, mixed>  $campaign
     * @param  array<string, mixed>  $adgroup
     * @param  array<string, mixed>  $stat
     * @return array<string, mixed>
     */
    protected function rowFrom(array $ad, array $campaign, array $adgroup, array $stat): array
    {
        $cart = $this->metricInt($stat, 'web_event_add_to_cart');

        return [
            'ad_id' => (string) ($ad['ad_id'] ?? $ad['external_id'] ?? ''),
            'ad_name' => (string) ($ad['ad_name'] ?? $ad['name'] ?? ''),
            'campaign_id' => (string) ($ad['campaign_id'] ?? ''),
            'campaign_name' => (string) ($campaign['campaign_name'] ?? $campaign['name'] ?? $stat['campaign_name'] ?? ''),
            'adgroup_id' => (string) ($ad['adgroup_id'] ?? $ad['parent_id'] ?? $stat['adgroup_id'] ?? ''),
            'adgroup_name' => (string) ($adgroup['adgroup_name'] ?? $adgroup['name'] ?? ''),
            'objective_type' => (string) ($campaign['objective_type'] ?? ''),
            'campaign_status' => $campaign['operation_status'] ?? null,
            'adgroup_status' => $adgroup['operation_status'] ?? null,
            'ad_status' => $ad['operation_status'] ?? null,
            'landing_page_url' => (string) ($ad['landing_page_url'] ?? ''),
            'spend' => $this->metricFloat($stat, 'spend'),
            'cpm' => $this->metricFloat($stat, 'cpm'),
            'impressions' => $this->metricInt($stat, 'impressions'),
            'clicks' => $this->metricInt($stat, 'clicks'),
            'landing_page_views' => $this->metricInt($stat, 'total_landing_page_view') ?? $this->metricInt($stat, 'landing_page_views'),
            'cpc' => $this->metricFloat($stat, 'cpc'),
            'ctr' => $this->metricFloat($stat, 'ctr'),
            'add_to_cart' => $cart,
            'initiate_checkout' => $this->metricInt($stat, 'initiate_checkout'),
            'complete_payment' => $this->metricInt($stat, 'complete_payment'),
            'purchase_value' => $this->metricFloat($stat, 'total_complete_payment_rate'),
            'complete_payment_roas' => $this->metricFloat($stat, 'complete_payment_roas'),
            'cost_per_complete_payment' => $this->metricFloat($stat, 'cost_per_complete_payment'),
        ];
    }

    /**
     * @param  list<string>  $fields
     * @return array{ok: bool, complete: bool, items: list<array<string, mixed>>, error: ?string}
     */
    protected function fetchLevel(TikTokClient $client, string $path, string $advertiserId, array $fields): array
    {
        try {
            $paged = $this->paginate($client, $path, [
                'advertiser_id' => $advertiserId,
                'fields' => json_encode($fields),
            ]);
        } catch (TikTokApiException $e) {
            return ['ok' => false, 'complete' => false, 'items' => [], 'error' => $e->getMessage()];
        }

        $items = [];
        foreach ($paged['rows'] as $item) {
            $items[] = $item;
        }

        return [
            'ok' => true,
            'complete' => $paged['complete'],
            'items' => $items,
            'error' => $paged['complete'] ? null : 'لم تكتمل صفحات الاستيراد.',
        ];
    }

    /**
     * @return array{ok: bool, complete: bool, items: list<array<string, mixed>>, creatives: list<array<string, mixed>>, error: ?string}
     */
    protected function fetchAds(TikTokClient $client, string $advertiserId): array
    {
        $primary = $this->fetchLevel($client, 'ad/get/', $advertiserId, ['ad_id', 'ad_name', 'campaign_id', 'adgroup_id', 'landing_page_url', 'operation_status', 'smart_plus_ad_id']);
        $smart = $this->fetchLevel($client, 'smart_plus/ad/get/', $advertiserId, ['smart_plus_ad_id', 'ad_name', 'campaign_id', 'adgroup_id', 'landing_page_url_list', 'operation_status']);

        if (! $primary['ok'] && ! $smart['ok']) {
            return [
                'ok' => false,
                'complete' => false,
                'items' => [],
                'creatives' => [],
                'error' => $primary['error'] ?? $smart['error'],
            ];
        }

        $merged = [];
        foreach (array_merge($primary['ok'] ? $primary['items'] : [], $smart['ok'] ? $smart['items'] : []) as $item) {
            $adIdV2 = (string) ($item['ad_id_v2'] ?? $item['smart_plus_ad_id'] ?? '');
            $adId = $adIdV2 !== '' ? $adIdV2 : (string) ($item['ad_id'] ?? '');
            if ($adId === '') {
                continue;
            }
            $merged[$adId] = [
                'ad_id' => $adId,
                'ad_id_v2' => $adIdV2 !== '' ? $adIdV2 : null,
                'creative_id' => $adIdV2 !== '' ? (string) ($item['ad_id'] ?? '') : null,
                'ad_name' => (string) ($item['ad_name'] ?? ''),
                'campaign_id' => (string) ($item['campaign_id'] ?? ''),
                'adgroup_id' => (string) ($item['adgroup_id'] ?? ''),
                'landing_page_url' => $this->landingPageUrl($item),
                'operation_status' => $item['operation_status'] ?? null,
            ];
        }

        $creatives = [];
        foreach ($merged as $ad) {
            if (filled($ad['creative_id'] ?? null) && $ad['creative_id'] !== $ad['ad_id']) {
                $creatives[] = [
                    'external_id' => $ad['creative_id'],
                    'parent_id' => $ad['ad_id'],
                    'campaign_id' => $ad['campaign_id'],
                    'name' => $ad['ad_name'],
                    'operation_status' => $ad['operation_status'],
                ];
            }
        }

        $complete = $primary['ok'] && $primary['complete'] && $smart['ok'] && $smart['complete'];

        return [
            'ok' => $primary['ok'] || $smart['ok'],
            'complete' => $complete,
            'items' => array_values($merged),
            'creatives' => $creatives,
            'error' => $complete ? null : ($smart['error'] ?? $primary['error'] ?? 'لم تكتمل صفحات الإعلانات.'),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function upsertCatalogLevel(
        TiktokConnection $connection,
        string $advertiserId,
        string $level,
        array $items,
        bool $pruneMissing
    ): void {
        $seen = [];

        DB::transaction(function () use ($connection, $advertiserId, $level, $items, $pruneMissing, &$seen) {
            foreach ($items as $item) {
                $externalId = (string) match ($level) {
                    'campaign' => $item['campaign_id'] ?? $item['external_id'] ?? '',
                    'adgroup' => $item['adgroup_id'] ?? $item['external_id'] ?? '',
                    'ad' => $item['ad_id'] ?? $item['external_id'] ?? '',
                    default => $item['external_id'] ?? $item['ad_id'] ?? '',
                };
                if ($externalId === '') {
                    continue;
                }
                $seen[] = $externalId;
                $parent = $item['parent_id'] ?? $item['campaign_id'] ?? $item['adgroup_id'] ?? null;
                if ($level === 'adgroup') {
                    $parent = $item['campaign_id'] ?? $parent;
                }
                if ($level === 'ad') {
                    $parent = $item['adgroup_id'] ?? $parent;
                }

                TiktokCatalogItem::query()->updateOrCreate(
                    [
                        'tiktok_connection_id' => $connection->id,
                        'advertiser_id' => $advertiserId,
                        'level' => $level,
                        'external_id' => $externalId,
                    ],
                    [
                        'parent_id' => $parent ?: null,
                        'campaign_id' => $item['campaign_id'] ?? ($level === 'campaign' ? $externalId : null),
                        'name' => ($item['name'] ?? $item['campaign_name'] ?? $item['adgroup_name'] ?? $item['ad_name'] ?? null) ?: null,
                        'operation_status' => $item['operation_status'] ?? null,
                        'creative_id' => $item['creative_id'] ?? null,
                        'ad_id_v2' => $item['ad_id_v2'] ?? null,
                    ]
                );
            }

            if ($pruneMissing) {
                TiktokCatalogItem::query()
                    ->where('tiktok_connection_id', $connection->id)
                    ->where('advertiser_id', $advertiserId)
                    ->where('level', $level)
                    ->when($seen !== [], fn ($query) => $query->whereNotIn('external_id', $seen))
                    ->when($seen === [], fn ($query) => $query)
                    ->get()
                    ->each(function (TiktokCatalogItem $item) {
                        $item->update(['operation_status' => $item->operation_status ?: 'DISABLE']);
                    });
            }
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function catalogFallback(TiktokConnection $connection, string $advertiserId, string $level): array
    {
        return TiktokCatalogItem::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $advertiserId)
            ->where('level', $level)
            ->get()
            ->map(fn (TiktokCatalogItem $item) => [
                'external_id' => $item->external_id,
                'campaign_id' => $item->campaign_id,
                'adgroup_id' => $level === 'ad' ? $item->parent_id : ($level === 'adgroup' ? $item->external_id : null),
                'ad_id' => $level === 'ad' ? $item->external_id : null,
                'campaign_name' => $level === 'campaign' ? $item->name : null,
                'adgroup_name' => $level === 'adgroup' ? $item->name : null,
                'ad_name' => $level === 'ad' ? $item->name : null,
                'name' => $item->name,
                'parent_id' => $item->parent_id,
                'operation_status' => $item->operation_status,
                'objective_type' => null,
                'landing_page_url' => null,
            ])
            ->all();
    }

    /**
     * @return array{rows: array<string, array<string, mixed>>, complete: bool, error: ?string}
     */
    protected function fetchReport(TikTokClient $client, string $advertiserId, string $from, string $to): array
    {
        try {
            $rows = $this->fetchReportWithMetrics($client, $advertiserId, $from, $to, self::FULL_METRICS);

            return ['rows' => $rows['rows'], 'complete' => $rows['complete'], 'error' => $rows['complete'] ? null : 'لم تكتمل صفحات التقرير.'];
        } catch (TikTokApiException $fullError) {
            $merged = [];
            $complete = true;
            $errors = [$fullError->getMessage()];
            $any = false;

            foreach (self::METRIC_GROUPS as $group) {
                try {
                    $part = $this->fetchReportWithMetrics($client, $advertiserId, $from, $to, $group);
                    $any = true;
                    $complete = $complete && $part['complete'];
                    foreach ($part['rows'] as $adId => $stat) {
                        $merged[$adId] = array_merge($merged[$adId] ?? [], $stat);
                    }
                } catch (TikTokApiException $e) {
                    $complete = false;
                    foreach ($group as $metric) {
                        try {
                            $single = $this->fetchReportWithMetrics($client, $advertiserId, $from, $to, [$metric]);
                            $any = true;
                            foreach ($single['rows'] as $adId => $stat) {
                                $merged[$adId] = array_merge($merged[$adId] ?? [], $stat);
                            }
                        } catch (TikTokApiException $singleError) {
                            $errors[] = $singleError->getMessage();
                        }
                    }
                }
            }

            if (! $any) {
                throw $fullError;
            }

            return [
                'rows' => $merged,
                'complete' => $complete,
                'error' => $complete ? null : implode(' ', array_unique($errors)),
            ];
        }
    }

    /**
     * @param  list<string>  $metrics
     * @return array{rows: array<string, array<string, mixed>>, complete: bool}
     */
    protected function fetchReportWithMetrics(
        TikTokClient $client,
        string $advertiserId,
        string $from,
        string $to,
        array $metrics
    ): array {
        $paged = $this->paginate($client, 'report/integrated/get/', [
            'advertiser_id' => $advertiserId,
            'service_type' => 'AUCTION',
            'report_type' => 'BASIC',
            'data_level' => 'AUCTION_AD',
            'dimensions' => json_encode(['ad_id']),
            'metrics' => json_encode($metrics),
            'start_date' => $from,
            'end_date' => $to,
        ], pageSize: 1000);

        $keyed = [];
        foreach ($paged['rows'] as $item) {
            $dimensions = $item['dimensions'] ?? $item;
            $stats = $item['metrics'] ?? $item;
            $adId = (string) ($dimensions['ad_id'] ?? $item['ad_id'] ?? '');
            if ($adId === '') {
                continue;
            }

            $keyed[$adId] = array_merge($stats, [
                'campaign_id' => (string) ($dimensions['campaign_id'] ?? $stats['campaign_id'] ?? ''),
                'campaign_name' => (string) ($dimensions['campaign_name'] ?? $stats['campaign_name'] ?? ''),
                'adgroup_id' => (string) ($dimensions['adgroup_id'] ?? $stats['adgroup_id'] ?? ''),
            ]);
        }

        return ['rows' => $keyed, 'complete' => $paged['complete']];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, complete: bool}
     */
    protected function paginate(TikTokClient $client, string $path, array $query, int $pageSize = 100): array
    {
        $page = 1;
        $rows = [];
        $seenPages = [];
        $complete = true;

        do {
            if (isset($seenPages[$page]) || $page > self::MAX_PAGES) {
                $complete = false;
                break;
            }
            $seenPages[$page] = true;

            $data = $client->get($path, array_merge($query, [
                'page' => $page,
                'page_size' => $pageSize,
            ]));

            $list = $data['list'] ?? [];
            foreach ($list as $item) {
                $rows[] = $item;
            }

            $pageInfo = $data['page_info'] ?? [];
            $totalPage = (int) ($pageInfo['total_page'] ?? 1);
            if ($page >= $totalPage) {
                break;
            }
            $page++;
        } while (true);

        return ['rows' => $rows, 'complete' => $complete];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    protected function persist(
        TiktokConnection $connection,
        string $advertiserId,
        string $from,
        string $to,
        array $rows,
        bool $complete
    ): void {
        $now = now();
        $existing = TiktokAdInsight::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $advertiserId)
            ->whereDate('report_from', $from)
            ->whereDate('report_to', $to)
            ->get()
            ->keyBy('ad_id');

        DB::transaction(function () use ($connection, $advertiserId, $from, $to, $rows, $complete, $now, $existing) {
            foreach ($rows as $row) {
                $previous = $existing->get($row['ad_id']);
                $payload = [
                    'tiktok_connection_id' => $connection->id,
                    'advertiser_id' => $advertiserId,
                    'report_from' => $from,
                    'report_to' => $to,
                    'ad_id' => $row['ad_id'],
                    'ad_name' => $row['ad_name'] ?: ($previous?->ad_name),
                    'campaign_id' => $row['campaign_id'] ?: ($previous?->campaign_id),
                    'campaign_name' => $row['campaign_name'] ?: ($previous?->campaign_name),
                    'adgroup_id' => $row['adgroup_id'] ?: ($previous?->adgroup_id),
                    'adgroup_name' => $row['adgroup_name'] ?: ($previous?->adgroup_name),
                    'objective_type' => $row['objective_type'] ?: ($previous?->objective_type),
                    'campaign_status' => $row['campaign_status'] ?? $previous?->campaign_status,
                    'adgroup_status' => $row['adgroup_status'] ?? $previous?->adgroup_status,
                    'ad_status' => $row['ad_status'] ?? $previous?->ad_status,
                    'landing_page_url' => $row['landing_page_url'] ?: ($previous?->landing_page_url),
                    'spend' => $row['spend'] ?? $previous?->spend,
                    'cpm' => $row['cpm'] ?? $previous?->cpm,
                    'impressions' => $row['impressions'] ?? $previous?->impressions,
                    'clicks' => $row['clicks'] ?? $previous?->clicks,
                    'landing_page_views' => $row['landing_page_views'] ?? $previous?->landing_page_views,
                    'cpc' => $row['cpc'] ?? $previous?->cpc,
                    'ctr' => $row['ctr'] ?? $previous?->ctr,
                    'add_to_cart' => $row['add_to_cart'] ?? $previous?->add_to_cart,
                    'initiate_checkout' => $row['initiate_checkout'] ?? $previous?->initiate_checkout,
                    'complete_payment' => $row['complete_payment'] ?? $previous?->complete_payment,
                    'purchase_value' => $row['purchase_value'] ?? $previous?->purchase_value,
                    'complete_payment_roas' => $row['complete_payment_roas'] ?? $previous?->complete_payment_roas,
                    'cost_per_complete_payment' => $row['cost_per_complete_payment'] ?? $previous?->cost_per_complete_payment,
                    'fetched_at' => $complete ? $now : ($previous?->fetched_at ?? $now),
                ];

                if ($previous) {
                    $previous->fill($payload)->save();
                } else {
                    TiktokAdInsight::query()->create($payload);
                }
            }
        });
    }

    protected function refreshAdvertiserProfile(TiktokConnection $connection, string $advertiserId): void
    {
        try {
            $token = $this->oauth->validAccessToken($connection);
            $profiles = $this->oauth->advertiserProfiles($token, [$advertiserId]);
            if ($profiles === []) {
                return;
            }
            $merged = array_merge($connection->advertiser_profiles ?? [], $profiles);
            $profile = $profiles[$advertiserId] ?? [];
            $connection->update([
                'advertiser_profiles' => $merged,
                'currency' => $profile['currency'] ?? $connection->currency,
                'timezone' => $profile['timezone'] ?? $connection->timezone,
            ]);
        } catch (TikTokApiException) {
            // Keep last confirmed currency/timezone.
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function windows(string $from, string $to): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        $earliest = Carbon::parse('2012-01-01');
        if ($start->lt($earliest)) {
            $start = $earliest->copy();
        }
        if ($end->lt($start)) {
            $end = $start->copy();
        }

        $windows = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $windowEnd = $cursor->copy()->addDays(364);
            if ($windowEnd->gt($end)) {
                $windowEnd = $end->copy();
            }
            $windows[] = [$cursor->toDateString(), $windowEnd->toDateString()];
            $cursor = $windowEnd->copy()->addDay();
        }

        return $windows === [] ? [[$start->toDateString(), $end->toDateString()]] : $windows;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function clampWindow(string $from, string $to): array
    {
        $start = strtotime($from) ?: strtotime('2012-01-01');
        $end = strtotime($to) ?: time();
        $earliest = strtotime('2012-01-01');

        if ($end < $earliest) {
            $end = $earliest;
        }
        if ($start < $earliest) {
            $start = $earliest;
        }
        if (($end - $start) > 364 * 86400) {
            $start = $end - (364 * 86400);
        }

        return [date('Y-m-d', $start), date('Y-m-d', $end)];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    protected function mergeAdRows(Collection $rows): Collection
    {
        return $rows->groupBy('ad_id')->map(function (Collection $group) {
            $named = $group->first(fn (array $row) => filled($row['ad_name'] ?? null) || filled($row['campaign_name'] ?? null)) ?? $group->first();
            $first = $named;
            $spend = $this->sumComplete($group, 'spend');
            $impressions = $this->sumComplete($group, 'impressions');
            $clicks = $this->sumComplete($group, 'clicks');
            $lpv = $this->sumComplete($group, 'landing_page_views');
            $purchases = $this->sumComplete($group, 'complete_payment');
            $purchaseValue = $this->sumComplete($group, 'purchase_value');

            $first['spend'] = $spend;
            $first['impressions'] = $impressions;
            $first['clicks'] = $clicks;
            $first['landing_page_views'] = $lpv;
            $first['add_to_cart'] = $this->sumComplete($group, 'add_to_cart');
            $first['initiate_checkout'] = $this->sumComplete($group, 'initiate_checkout');
            $first['complete_payment'] = $purchases;
            $first['purchase_value'] = $purchaseValue;
            $first['cpm'] = ($spend !== null && $impressions) ? ($spend / $impressions) * 1000 : null;
            $first['cpc'] = ($spend !== null && $clicks) ? $spend / $clicks : null;
            $first['ctr'] = ($clicks !== null && $impressions) ? ($clicks / $impressions) * 100 : null;
            $first['complete_payment_roas'] = ($purchaseValue !== null && $spend) ? $purchaseValue / $spend : null;
            $first['cost_per_complete_payment'] = ($spend !== null && $purchases) ? $spend / $purchases : null;

            return $first;
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $group
     */
    protected function sumComplete(Collection $group, string $key): int|float|null
    {
        if ($group->contains(fn (array $row) => ! array_key_exists($key, $row) || $row[$key] === null)) {
            return null;
        }

        return $group->sum($key);
    }

    protected function metricFloat(array $stat, string $key): ?float
    {
        if (! array_key_exists($key, $stat) || $stat[$key] === '' || $stat[$key] === null) {
            return null;
        }

        return (float) $stat[$key];
    }

    protected function metricInt(array $stat, string $key): ?int
    {
        if (! array_key_exists($key, $stat) || $stat[$key] === '' || $stat[$key] === null) {
            return null;
        }

        return (int) $stat[$key];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function landingPageUrl(array $item): string
    {
        if (filled($item['landing_page_url'] ?? null)) {
            return (string) $item['landing_page_url'];
        }

        $list = $item['landing_page_url_list'] ?? null;
        if (! is_array($list) || $list === []) {
            return '';
        }

        $first = $list[0];
        if (is_string($first)) {
            return $first;
        }

        return is_array($first) ? (string) ($first['landing_page_url'] ?? '') : '';
    }

    protected function lockKey(TiktokConnection $connection, string $advertiserId): string
    {
        return 'tiktok_sync:'.$connection->id.':'.$advertiserId;
    }

    /**
     * @return array<string, mixed>
     */
    protected function insightToArray(TiktokAdInsight $row): array
    {
        return [
            'ad_id' => $row->ad_id,
            'ad_name' => (string) $row->ad_name,
            'campaign_id' => (string) $row->campaign_id,
            'campaign_name' => (string) $row->campaign_name,
            'adgroup_id' => (string) $row->adgroup_id,
            'adgroup_name' => (string) $row->adgroup_name,
            'objective_type' => (string) $row->objective_type,
            'campaign_status' => $row->campaign_status,
            'adgroup_status' => $row->adgroup_status,
            'ad_status' => $row->ad_status,
            'landing_page_url' => (string) $row->landing_page_url,
            'spend' => $row->spend !== null ? (float) $row->spend : null,
            'cpm' => $row->cpm !== null ? (float) $row->cpm : null,
            'impressions' => $row->impressions !== null ? (int) $row->impressions : null,
            'clicks' => $row->clicks !== null ? (int) $row->clicks : null,
            'landing_page_views' => $row->landing_page_views !== null ? (int) $row->landing_page_views : null,
            'cpc' => $row->cpc !== null ? (float) $row->cpc : null,
            'ctr' => $row->ctr !== null ? (float) $row->ctr : null,
            'add_to_cart' => $row->add_to_cart !== null ? (int) $row->add_to_cart : null,
            'initiate_checkout' => $row->initiate_checkout !== null ? (int) $row->initiate_checkout : null,
            'complete_payment' => $row->complete_payment !== null ? (int) $row->complete_payment : null,
            'purchase_value' => $row->purchase_value !== null ? (float) $row->purchase_value : null,
            'complete_payment_roas' => $row->complete_payment_roas !== null ? (float) $row->complete_payment_roas : null,
            'cost_per_complete_payment' => $row->cost_per_complete_payment !== null ? (float) $row->cost_per_complete_payment : null,
        ];
    }
}
