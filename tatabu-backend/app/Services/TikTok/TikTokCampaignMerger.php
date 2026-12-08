<?php

namespace App\Services\TikTok;

use App\Models\Store;
use App\Models\TiktokConnection;
use App\Services\Tracking\MetricsCalculator;
use Illuminate\Support\Collection;

class TikTokCampaignMerger
{
    public function __construct(
        private readonly MetricsCalculator $metrics,
        private readonly TikTokInsightsService $insights,
        private readonly TikTokUrlMatcher $matcher = new TikTokUrlMatcher,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, total: int, has_more: bool, connected: bool, warning?: string}
     */
    public function merge(
        ?Store $store,
        TiktokConnection $connection,
        ?string $entryUrl,
        string $from,
        string $to,
        int $limit = 10,
        int $offset = 0,
        string $sortBy = 'spend',
        string $sortDir = 'desc',
        bool $exact = false,
        ?string $search = null
    ): array {
        $tracking = $store
            ? $this->metrics->allCampaignRows($store->id, $exact ? $entryUrl : $search, $from, $to, 'visits', 'desc', $exact)
            : collect();

        $warning = null;
        try {
            $ads = $this->insights->adsForRange($connection, $from, $to);
        } catch (TikTokApiException $e) {
            $ads = collect();
            $warning = $e->getMessage();
        }

        $rows = $this->combine($tracking, $ads);

        if ($exact && $entryUrl) {
            $rows = $rows->filter(fn (array $row) => $row['entry_url'] === $entryUrl)->values();
        } elseif ($search) {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function (array $row) use ($needle) {
                return str_contains(mb_strtolower($row['entry_url']), $needle)
                    || str_contains(mb_strtolower((string) ($row['campaign_name'] ?? '')), $needle);
            })->values();
        }

        $sorted = $this->sortRows($rows, $sortBy, $sortDir);

        return [
            'data' => $sorted->slice($offset, $limit)->values()->all(),
            'total' => $sorted->count(),
            'has_more' => $sorted->count() > ($offset + $limit),
            'connected' => true,
            'warning' => $warning,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $tracking
     * @param  Collection<int, array<string, mixed>>  $ads
     * @return Collection<int, array<string, mixed>>
     */
    protected function combine(Collection $tracking, Collection $ads): Collection
    {
        $tiktokTracking = $tracking->filter(
            fn (array $row) => $this->matcher->isTikTokTraffic($row['entry_url'])
        )->values();

        $assignments = [];
        foreach ($ads as $index => $ad) {
            $bestUrl = null;
            $bestScore = 0;

            foreach ($tiktokTracking as $row) {
                $score = $this->matcher->score($row['entry_url'], $ad);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestUrl = $row['entry_url'];
                }
            }

            if ($bestScore >= 60 && $bestUrl) {
                $assignments[$index] = $bestUrl;
            }
        }

        $usedUrls = [];
        $combined = collect();

        foreach ($tiktokTracking as $row) {
            $matchedAds = $ads->filter(
                fn (array $ad, int $index) => ($assignments[$index] ?? null) === $row['entry_url']
            );
            $usedUrls[$row['entry_url']] = true;
            $combined->push($this->withTikTok($row, $matchedAds));
        }

        $unmatched = $ads->filter(
            fn (array $ad, int $index) => ! isset($assignments[$index])
        );

        $groupedUnmatched = $unmatched->groupBy(function (array $ad) {
            $landing = (string) ($ad['landing_page_url'] ?? '');
            if ($landing !== '') {
                return $this->matcher->identityKey($landing);
            }

            return 'campaign:'.($ad['campaign_id'] ?: $ad['ad_id']);
        });

        foreach ($groupedUnmatched as $group) {
            $first = $group->first();
            $url = (string) ($first['landing_page_url'] ?? '');
            if ($url === '') {
                $url = 'tiktok://campaign/'.($first['campaign_id'] ?: $first['ad_id']);
            }

            if (isset($usedUrls[$url])) {
                continue;
            }

            $combined->push($this->withTikTok($this->metrics->emptyMetricsRow($url), $group, $first));
        }

        return $combined->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $ads
     * @return array<string, mixed>
     */
    protected function withTikTok(array $row, Collection $ads, ?array $fallbackAd = null): array
    {
        $spend = (float) $ads->sum('spend');
        $impressions = (int) $ads->sum('impressions');
        $clicks = (int) $ads->sum('clicks');
        $addToCart = (int) $ads->sum('add_to_cart');
        $checkout = (int) $ads->sum('initiate_checkout');
        $purchases = (int) $ads->sum('complete_payment');
        $weightedRoas = $ads->sum(fn (array $ad) => ((float) $ad['spend']) * ((float) $ad['complete_payment_roas']));

        $names = $ads->pluck('campaign_name')->filter()->unique()->values();
        $ids = $ads->pluck('campaign_id')->filter()->unique()->values();

        $row['campaign_name'] = $names->implode(' / ') ?: ($fallbackAd['campaign_name'] ?? null);
        $row['campaign_id'] = $ids->implode(',') ?: ($fallbackAd['campaign_id'] ?? null);
        $row['tiktok'] = [
            'spend' => round($spend, 2),
            'cpm' => $impressions > 0 ? round(($spend / $impressions) * 1000, 2) : 0,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'cpc' => $clicks > 0 ? round($spend / $clicks, 2) : 0,
            'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0,
            'add_to_cart' => $addToCart,
            'initiate_checkout' => $checkout,
            'complete_payment' => $purchases,
            'complete_payment_roas' => $spend > 0 ? round($weightedRoas / $spend, 2) : 0,
            'cost_per_complete_payment' => $purchases > 0 ? round($spend / $purchases, 2) : 0,
            'matched' => $ads->isNotEmpty(),
        ];

        return $row;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    protected function sortRows(Collection $rows, string $sortBy, string $sortDir): Collection
    {
        $allowed = ['visits', 'last_visit_at', 'orders', 'conversion_rate', 'spend', 'impressions', 'clicks'];
        if (! in_array($sortBy, $allowed, true)) {
            $sortBy = 'spend';
        }

        return $rows->sortBy(function (array $row) use ($sortBy) {
            if (in_array($sortBy, ['spend', 'impressions', 'clicks'], true)) {
                return $row['tiktok'][$sortBy] ?? 0;
            }

            return $row[$sortBy] ?? 0;
        }, SORT_REGULAR, $sortDir === 'desc')->values();
    }
}
