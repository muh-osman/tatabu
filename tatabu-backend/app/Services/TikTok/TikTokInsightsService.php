<?php

namespace App\Services\TikTok;

use App\Models\TiktokAdInsight;
use App\Models\TiktokConnection;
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
        [$from, $to] = $this->reportWindow($from, $to);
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
        $ads = $this->fetchAds($client, $advertiserId);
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

            $rows[] = [
                'ad_id' => (string) $ad['ad_id'],
                'campaign_id' => $campaignId,
                'campaign_name' => (string) ($campaign['campaign_name'] ?? $stat['campaign_name'] ?? ''),
                'objective_type' => (string) ($campaign['objective_type'] ?? ''),
                'landing_page_url' => (string) ($ad['landing_page_url'] ?? ''),
                'spend' => (float) ($stat['spend'] ?? 0),
                'cpm' => (float) ($stat['cpm'] ?? 0),
                'impressions' => (int) ($stat['impressions'] ?? 0),
                'clicks' => (int) ($stat['clicks'] ?? 0),
                'cpc' => (float) ($stat['cpc'] ?? 0),
                'ctr' => (float) ($stat['ctr'] ?? 0),
                'add_to_cart' => (int) ($stat['add_to_cart'] ?? $stat['web_event_add_to_cart'] ?? 0),
                'initiate_checkout' => (int) ($stat['initiate_checkout'] ?? 0),
                'complete_payment' => (int) ($stat['complete_payment'] ?? 0),
                'complete_payment_roas' => (float) ($stat['complete_payment_roas'] ?? 0),
                'cost_per_complete_payment' => (float) ($stat['cost_per_complete_payment'] ?? 0),
            ];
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

            $rows[] = [
                'ad_id' => (string) $adId,
                'campaign_id' => $campaignId,
                'campaign_name' => (string) ($campaign['campaign_name'] ?? $stat['campaign_name'] ?? ''),
                'objective_type' => (string) ($campaign['objective_type'] ?? ''),
                'landing_page_url' => '',
                'spend' => (float) ($stat['spend'] ?? 0),
                'cpm' => (float) ($stat['cpm'] ?? 0),
                'impressions' => (int) ($stat['impressions'] ?? 0),
                'clicks' => (int) ($stat['clicks'] ?? 0),
                'cpc' => (float) ($stat['cpc'] ?? 0),
                'ctr' => (float) ($stat['ctr'] ?? 0),
                'add_to_cart' => (int) ($stat['add_to_cart'] ?? $stat['web_event_add_to_cart'] ?? 0),
                'initiate_checkout' => (int) ($stat['initiate_checkout'] ?? 0),
                'complete_payment' => (int) ($stat['complete_payment'] ?? 0),
                'complete_payment_roas' => (float) ($stat['complete_payment_roas'] ?? 0),
                'cost_per_complete_payment' => (float) ($stat['cost_per_complete_payment'] ?? 0),
            ];
        }

        $this->persist($connection, $advertiserId, $from, $to, $rows);
        Cache::put($cacheKey, true, now()->addMinutes(self::CACHE_MINUTES));

        return collect($rows)->values();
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
        ])->filter(fn (array $item) => $item['campaign_id'] !== '')->keyBy('campaign_id');
    }

    /**
     * @return list<array{ad_id: string, campaign_id: string, landing_page_url: string}>
     */
    protected function fetchAds(TikTokClient $client, string $advertiserId): array
    {
        try {
            $list = $this->paginate($client, 'ad/get/', [
                'advertiser_id' => $advertiserId,
                'fields' => json_encode(['ad_id', 'ad_name', 'campaign_id', 'landing_page_url', 'operation_status']),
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
                'campaign_id' => (string) ($item['campaign_id'] ?? ''),
                'landing_page_url' => (string) ($item['landing_page_url'] ?? ''),
            ];
        }

        return $ads;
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
                'campaign_id' => $row['campaign_id'] ?: null,
                'campaign_name' => $row['campaign_name'] ?: null,
                'objective_type' => $row['objective_type'] ?: null,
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
                'complete_payment_roas' => $row['complete_payment_roas'],
                'cost_per_complete_payment' => $row['cost_per_complete_payment'],
                'fetched_at' => $now,
            ]);
        }
    }

    /**
     * TikTok rejects a start date before 2012-01-01 and a span longer than 365 days.
     *
     * @return array{0: string, 1: string}
     */
    protected function reportWindow(string $from, string $to): array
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
            'campaign_id' => (string) $row->campaign_id,
            'campaign_name' => (string) $row->campaign_name,
            'objective_type' => (string) $row->objective_type,
            'landing_page_url' => (string) $row->landing_page_url,
            'spend' => (float) $row->spend,
            'cpm' => (float) $row->cpm,
            'impressions' => (int) $row->impressions,
            'clicks' => (int) $row->clicks,
            'cpc' => (float) $row->cpc,
            'ctr' => (float) $row->ctr,
            'add_to_cart' => (int) $row->add_to_cart,
            'initiate_checkout' => (int) $row->initiate_checkout,
            'complete_payment' => (int) $row->complete_payment,
            'complete_payment_roas' => (float) $row->complete_payment_roas,
            'cost_per_complete_payment' => (float) $row->cost_per_complete_payment,
        ];
    }
}
