<?php

namespace App\Services\TikTok;

use App\Models\TiktokAdInsight;
use App\Models\TiktokCatalogItem;
use App\Models\TiktokConnection;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class TikTokInsightsService
{
    public const CACHE_MINUTES = 15;

    /** @var list<string> */
    protected const SHOP_OBJECTIVES = ['PRODUCT_SALES'];

    /** @var list<list<string>> */
    protected const METRIC_SETS = [
        [
            'spend', 'cpm', 'impressions', 'clicks', 'cpc', 'ctr',
            'web_event_add_to_cart', 'initiate_checkout', 'complete_payment',
            'total_complete_payment_rate', 'complete_payment_roas', 'cost_per_complete_payment',
        ],
        [
            'spend', 'cpm', 'impressions', 'clicks', 'cpc', 'ctr',
            'web_event_add_to_cart', 'initiate_checkout', 'complete_payment',
            'complete_payment_roas', 'cost_per_complete_payment',
        ],
        [
            'spend', 'cpm', 'impressions', 'clicks', 'cpc', 'ctr',
            'add_to_cart', 'initiate_checkout', 'complete_payment',
            'complete_payment_roas', 'cost_per_complete_payment',
        ],
        [
            'spend', 'cpm', 'impressions', 'clicks', 'cpc', 'ctr',
        ],
    ];

    public function __construct(
        private readonly TikTokOAuthService $oauth,
        private readonly TikTokClient $client = new TikTokClient,
    ) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function adsForRange(TiktokConnection $connection, string $from, string $to): Collection
    {
        $merged = collect();
        foreach ($this->windows($from, $to) as [$windowFrom, $windowTo]) {
            $merged = $merged->concat($this->adsForWindow($connection, $windowFrom, $windowTo));
        }

        return $this->mergeAdRows($merged);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function adsForWindow(TiktokConnection $connection, string $from, string $to): Collection
    {
        [$from, $to] = $this->clampWindow($from, $to);
        $cacheKey = $this->cacheKey($connection, $from, $to);

        $fresh = TiktokAdInsight::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $connection->advertiser_id)
            ->whereDate('report_from', $from)
            ->whereDate('report_to', $to)
            ->where('fetched_at', '>=', now()->subMinutes(self::CACHE_MINUTES))
            ->get();

        if ($fresh->isNotEmpty()) {
            return $fresh->map(fn (TiktokAdInsight $row) => $this->insightToArray($row));
        }

        if (Cache::get($cacheKey)) {
            return collect();
        }

        $token = $this->oauth->validAccessToken($connection);
        $client = $this->client->withToken($token);
        $advertiserId = (string) $connection->advertiser_id;

        $campaigns = $this->fetchCampaigns($client, $advertiserId);
        $adgroups = $this->fetchAdgroups($client, $advertiserId);
        $ads = $this->fetchAds($client, $advertiserId);
        $this->persistCatalog($connection, $advertiserId, $campaigns, $adgroups, $ads);
        $metrics = $this->fetchReport($client, $advertiserId, $from, $to);

        $allowedCampaigns = $campaigns
            ->filter(fn (array $campaign) => ! in_array($campaign['objective_type'] ?? '', self::SHOP_OBJECTIVES, true))
            ->keyBy('campaign_id');

        $rows = [];

        foreach ($ads as $ad) {
            $campaignId = (string) ($ad['campaign_id'] ?? '');
            if ($allowedCampaigns->isNotEmpty() && $campaignId !== '' && ! $allowedCampaigns->has($campaignId)) {
                continue;
            }

            $stat = $metrics[$ad['ad_id']] ?? [];
            $campaign = $allowedCampaigns->get($campaignId, []);
            $adgroup = $adgroups->get((string) ($ad['adgroup_id'] ?? ''), []);

            $rows[] = $this->rowFrom($ad, $campaign, $adgroup, $stat);
        }

        foreach ($metrics as $adId => $stat) {
            if (collect($rows)->contains(fn (array $row) => $row['ad_id'] === (string) $adId)) {
                continue;
            }

            $campaignId = (string) ($stat['campaign_id'] ?? '');
            if ($allowedCampaigns->isNotEmpty() && $campaignId !== '' && ! $allowedCampaigns->has($campaignId)) {
                continue;
            }

            $campaign = $allowedCampaigns->get($campaignId, []);
            $rows[] = $this->rowFrom([
                'ad_id' => (string) $adId,
                'ad_name' => '',
                'campaign_id' => $campaignId,
                'adgroup_id' => (string) ($stat['adgroup_id'] ?? ''),
                'landing_page_url' => '',
                'operation_status' => null,
            ], $campaign, [], $stat);
        }

        $this->persist($connection, $advertiserId, $from, $to, $rows);
        Cache::put($cacheKey, true, now()->addMinutes(self::CACHE_MINUTES));

        return collect($rows)->values();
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
        return [
            'ad_id' => (string) $ad['ad_id'],
            'ad_name' => (string) ($ad['ad_name'] ?? ''),
            'campaign_id' => (string) ($ad['campaign_id'] ?? ''),
            'campaign_name' => (string) ($campaign['campaign_name'] ?? $stat['campaign_name'] ?? ''),
            'adgroup_id' => (string) ($ad['adgroup_id'] ?? $stat['adgroup_id'] ?? ''),
            'adgroup_name' => (string) ($adgroup['adgroup_name'] ?? ''),
            'objective_type' => (string) ($campaign['objective_type'] ?? ''),
            'campaign_status' => $campaign['operation_status'] ?? null,
            'adgroup_status' => $adgroup['operation_status'] ?? null,
            'ad_status' => $ad['operation_status'] ?? null,
            'landing_page_url' => (string) ($ad['landing_page_url'] ?? ''),
            'spend' => $this->metricFloat($stat, 'spend'),
            'cpm' => $this->metricFloat($stat, 'cpm'),
            'impressions' => $this->metricInt($stat, 'impressions'),
            'clicks' => $this->metricInt($stat, 'clicks'),
            'cpc' => $this->metricFloat($stat, 'cpc'),
            'ctr' => $this->metricFloat($stat, 'ctr'),
            'add_to_cart' => $this->metricInt($stat, 'add_to_cart') ?? $this->metricInt($stat, 'web_event_add_to_cart'),
            'initiate_checkout' => $this->metricInt($stat, 'initiate_checkout'),
            'complete_payment' => $this->metricInt($stat, 'complete_payment'),
            'purchase_value' => $this->metricFloat($stat, 'total_complete_payment_rate'),
            'complete_payment_roas' => $this->metricFloat($stat, 'complete_payment_roas'),
            'cost_per_complete_payment' => $this->metricFloat($stat, 'cost_per_complete_payment'),
        ];
    }

    /**
     * @return Collection<string, array<string, mixed>>
     */
    protected function fetchCampaigns(TikTokClient $client, string $advertiserId): Collection
    {
        try {
            $list = $this->paginate($client, 'campaign/get/', [
                'advertiser_id' => $advertiserId,
                'fields' => json_encode(['campaign_id', 'campaign_name', 'objective_type', 'operation_status']),
            ]);
        } catch (TikTokApiException) {
            return collect();
        }

        return collect($list)->map(fn (array $item) => [
            'campaign_id' => (string) ($item['campaign_id'] ?? ''),
            'campaign_name' => (string) ($item['campaign_name'] ?? ''),
            'objective_type' => (string) ($item['objective_type'] ?? ''),
            'operation_status' => $item['operation_status'] ?? null,
        ])->filter(fn (array $item) => $item['campaign_id'] !== '')->keyBy('campaign_id');
    }

    /**
     * @return Collection<string, array<string, mixed>>
     */
    protected function fetchAdgroups(TikTokClient $client, string $advertiserId): Collection
    {
        try {
            $list = $this->paginate($client, 'adgroup/get/', [
                'advertiser_id' => $advertiserId,
                'fields' => json_encode(['adgroup_id', 'adgroup_name', 'campaign_id', 'operation_status']),
            ]);
        } catch (TikTokApiException) {
            return collect();
        }

        return collect($list)->map(fn (array $item) => [
            'adgroup_id' => (string) ($item['adgroup_id'] ?? ''),
            'adgroup_name' => (string) ($item['adgroup_name'] ?? ''),
            'campaign_id' => (string) ($item['campaign_id'] ?? ''),
            'operation_status' => $item['operation_status'] ?? null,
        ])->filter(fn (array $item) => $item['adgroup_id'] !== '')->keyBy('adgroup_id');
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function fetchAds(TikTokClient $client, string $advertiserId): array
    {
        try {
            $list = $this->paginate($client, 'ad/get/', [
                'advertiser_id' => $advertiserId,
                'fields' => json_encode(['ad_id', 'ad_name', 'campaign_id', 'adgroup_id', 'landing_page_url', 'operation_status']),
            ]);
        } catch (TikTokApiException) {
            return [];
        }

        $ads = [];
        foreach ($list as $item) {
            $adId = (string) ($item['ad_id'] ?? '');
            if ($adId === '') {
                continue;
            }

            $ads[] = [
                'ad_id' => $adId,
                'ad_name' => (string) ($item['ad_name'] ?? ''),
                'campaign_id' => (string) ($item['campaign_id'] ?? ''),
                'adgroup_id' => (string) ($item['adgroup_id'] ?? ''),
                'landing_page_url' => (string) ($item['landing_page_url'] ?? ''),
                'operation_status' => $item['operation_status'] ?? null,
            ];
        }

        return $ads;
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $campaigns
     * @param  Collection<string, array<string, mixed>>  $adgroups
     * @param  list<array<string, mixed>>  $ads
     */
    protected function persistCatalog(
        TiktokConnection $connection,
        string $advertiserId,
        Collection $campaigns,
        Collection $adgroups,
        array $ads
    ): void {
        TiktokCatalogItem::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $advertiserId)
            ->delete();

        foreach ($campaigns as $campaign) {
            TiktokCatalogItem::query()->create([
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => $advertiserId,
                'level' => 'campaign',
                'external_id' => $campaign['campaign_id'],
                'campaign_id' => $campaign['campaign_id'],
                'name' => $campaign['campaign_name'] ?: null,
                'operation_status' => $campaign['operation_status'],
            ]);
        }

        foreach ($adgroups as $adgroup) {
            TiktokCatalogItem::query()->create([
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => $advertiserId,
                'level' => 'adgroup',
                'external_id' => $adgroup['adgroup_id'],
                'parent_id' => $adgroup['campaign_id'] ?: null,
                'campaign_id' => $adgroup['campaign_id'] ?: null,
                'name' => $adgroup['adgroup_name'] ?: null,
                'operation_status' => $adgroup['operation_status'],
            ]);
        }

        foreach ($ads as $ad) {
            TiktokCatalogItem::query()->create([
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => $advertiserId,
                'level' => 'ad',
                'external_id' => $ad['ad_id'],
                'parent_id' => $ad['adgroup_id'] ?: null,
                'campaign_id' => $ad['campaign_id'] ?: null,
                'name' => $ad['ad_name'] ?: null,
                'operation_status' => $ad['operation_status'],
            ]);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function fetchReport(TikTokClient $client, string $advertiserId, string $from, string $to): array
    {
        $lastError = null;

        foreach (self::METRIC_SETS as $metrics) {
            try {
                return $this->fetchReportWithMetrics($client, $advertiserId, $from, $to, $metrics);
            } catch (TikTokApiException $e) {
                $lastError = $e;
            }
        }

        if ($lastError) {
            throw $lastError;
        }

        return [];
    }

    /**
     * @param  list<string>  $metrics
     * @return array<string, array<string, mixed>>
     */
    protected function fetchReportWithMetrics(
        TikTokClient $client,
        string $advertiserId,
        string $from,
        string $to,
        array $metrics
    ): array {
        $list = $this->paginate($client, 'report/integrated/get/', [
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
        foreach ($list as $item) {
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

        return $keyed;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function paginate(TikTokClient $client, string $path, array $query, int $pageSize = 100): array
    {
        $page = 1;
        $rows = [];

        do {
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
            $page++;
        } while ($page <= $totalPage && $page <= 20);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    protected function persist(TiktokConnection $connection, string $advertiserId, string $from, string $to, array $rows): void
    {
        TiktokAdInsight::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $advertiserId)
            ->whereDate('report_from', $from)
            ->whereDate('report_to', $to)
            ->delete();

        $now = now();

        foreach ($rows as $row) {
            TiktokAdInsight::query()->create([
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => $advertiserId,
                'report_from' => $from,
                'report_to' => $to,
                'ad_id' => $row['ad_id'],
                'ad_name' => $row['ad_name'] ?: null,
                'campaign_id' => $row['campaign_id'] ?: null,
                'campaign_name' => $row['campaign_name'] ?: null,
                'adgroup_id' => $row['adgroup_id'] ?: null,
                'adgroup_name' => $row['adgroup_name'] ?: null,
                'objective_type' => $row['objective_type'] ?: null,
                'campaign_status' => $row['campaign_status'],
                'adgroup_status' => $row['adgroup_status'],
                'ad_status' => $row['ad_status'],
                'landing_page_url' => $row['landing_page_url'] ?: null,
                'spend' => $row['spend'],
                'cpm' => $row['cpm'],
                'impressions' => $row['impressions'],
                'clicks' => $row['clicks'],
                'cpc' => $row['cpc'],
                'ctr' => $row['ctr'],
                'add_to_cart' => $row['add_to_cart'],
                'initiate_checkout' => $row['initiate_checkout'],
                'complete_payment' => $row['complete_payment'],
                'purchase_value' => $row['purchase_value'],
                'complete_payment_roas' => $row['complete_payment_roas'],
                'cost_per_complete_payment' => $row['cost_per_complete_payment'],
                'fetched_at' => $now,
            ]);
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    protected function windows(string $from, string $to): array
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
            $first = $group->first();
            $spend = $this->sumNullable($group, 'spend');
            $impressions = $this->sumNullable($group, 'impressions');
            $clicks = $this->sumNullable($group, 'clicks');
            $purchases = $this->sumNullable($group, 'complete_payment');
            $purchaseValue = $this->sumNullable($group, 'purchase_value');

            $first['spend'] = $spend;
            $first['impressions'] = $impressions;
            $first['clicks'] = $clicks;
            $first['add_to_cart'] = $this->sumNullable($group, 'add_to_cart');
            $first['initiate_checkout'] = $this->sumNullable($group, 'initiate_checkout');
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
    protected function sumNullable(Collection $group, string $key): int|float|null
    {
        $values = $group->pluck($key)->filter(fn ($value) => $value !== null);
        if ($values->isEmpty()) {
            return null;
        }

        return $values->sum();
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

    protected function cacheKey(TiktokConnection $connection, string $from, string $to): string
    {
        return implode(':', [
            'tiktok_insights',
            $connection->id,
            $connection->advertiser_id,
            $from,
            $to,
        ]);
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
