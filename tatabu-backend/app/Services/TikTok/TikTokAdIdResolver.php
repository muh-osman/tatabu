<?php

namespace App\Services\TikTok;

use App\Models\Store;
use App\Models\TiktokCatalogItem;
use App\Services\Tracking\TrackingLinkMatcher;

class TikTokAdIdResolver
{
    public function __construct(
        private TrackingLinkMatcher $trackingLinks,
    ) {}

    /**
     * @return array{
     *   campaign_id: ?string,
     *   adgroup_id: ?string,
     *   ad_id: ?string,
     *   mapping_status: string,
     *   mapping_evidence: ?string,
     *   advertiser_id: ?string
     * }|null
     */
    public function resolve(Store $store, string $url): ?array
    {
        $ids = $this->extractIds($url);
        if ($ids === null) {
            return null;
        }

        $catalog = $this->catalogForStore($store);
        $campaignId = $ids['campaign_id'];
        $adgroupId = $ids['adgroup_id'];
        $adId = $ids['ad_id'];
        $creativeId = $ids['creative_id'];

        if ($catalog['ads']->isEmpty() && $catalog['adgroups']->isEmpty() && $catalog['campaigns']->isEmpty()) {
            return [
                'campaign_id' => $campaignId,
                'adgroup_id' => $adgroupId,
                'ad_id' => $adId,
                'mapping_status' => $adId || $adgroupId ? 'pending' : ($campaignId ? 'partial' : 'unmatched'),
                'mapping_evidence' => 'ids_without_catalog',
                'advertiser_id' => $catalog['advertiser_id'],
            ];
        }

        if ($campaignId && ! $catalog['campaigns']->has($campaignId)) {
            return $this->missingCatalogId($catalog, $campaignId, $adgroupId, $adId, 'campaign_not_in_catalog');
        }

        if ($adgroupId) {
            $group = $catalog['adgroups']->get($adgroupId);
            if (! $group) {
                return $this->missingCatalogId($catalog, $campaignId, $adgroupId, $adId, 'adgroup_not_in_catalog');
            }
            if ($campaignId && $group->campaign_id && $group->campaign_id !== $campaignId) {
                return $this->conflict($catalog['advertiser_id'], 'adgroup_campaign_mismatch');
            }
            $campaignId = $campaignId ?: $group->campaign_id;
        }

        if ($adId) {
            $ad = $catalog['ads']->get($adId);
            if (! $ad) {
                return $this->missingCatalogId($catalog, $campaignId, $adgroupId, $adId, 'ad_not_in_catalog');
            }
            if ($adgroupId && $ad->parent_id && $ad->parent_id !== $adgroupId) {
                return $this->conflict($catalog['advertiser_id'], 'ad_adgroup_mismatch');
            }
            if ($campaignId && $ad->campaign_id && $ad->campaign_id !== $campaignId) {
                return $this->conflict($catalog['advertiser_id'], 'ad_campaign_mismatch');
            }
            $adgroupId = $adgroupId ?: $ad->parent_id;
            $campaignId = $campaignId ?: $ad->campaign_id;
            $adId = $ad->ad_id_v2 ?: $ad->external_id;
        } elseif ($creativeId) {
            $creative = ($catalog['creatives'] ?? collect())->get($creativeId);
            $matches = $catalog['ads']->filter(function (TiktokCatalogItem $ad) use ($creativeId) {
                return $ad->external_id === $creativeId
                    || $ad->creative_id === $creativeId
                    || $ad->parent_id === $creativeId;
            });
            if ($creative && filled($creative->parent_id) && $catalog['ads']->has($creative->parent_id)) {
                $ad = $catalog['ads']->get($creative->parent_id);
                $adId = $ad->ad_id_v2 ?: $ad->external_id;
                $adgroupId = $adgroupId ?: $ad->parent_id;
                $campaignId = $campaignId ?: $ad->campaign_id;
            } elseif ($matches->count() === 1) {
                $ad = $matches->first();
                $adId = $ad->ad_id_v2 ?: $ad->external_id;
                $adgroupId = $adgroupId ?: $ad->parent_id;
                $campaignId = $campaignId ?: $ad->campaign_id;
            } elseif ($matches->count() > 1) {
                return [
                    'campaign_id' => $campaignId,
                    'adgroup_id' => $adgroupId,
                    'ad_id' => null,
                    'mapping_status' => $campaignId || $adgroupId ? 'partial' : 'conflict',
                    'mapping_evidence' => 'creative_maps_to_many_ads',
                    'advertiser_id' => $catalog['advertiser_id'],
                ];
            }
        }

        $status = 'unmatched';
        if ($campaignId && $adgroupId && $adId) {
            $status = 'complete';
        } elseif ($campaignId) {
            $status = 'partial';
        }

        return [
            'campaign_id' => $campaignId,
            'adgroup_id' => $adgroupId,
            'ad_id' => $adId,
            'mapping_status' => $status,
            'mapping_evidence' => $ids['evidence'],
            'advertiser_id' => $catalog['advertiser_id'],
        ];
    }

    /**
     * @return array{campaign_id: ?string, adgroup_id: ?string, ad_id: ?string, creative_id: ?string, evidence: string}|null
     */
    public function extractIds(string $url): ?array
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (! is_string($query) || $query === '') {
            return null;
        }

        parse_str($query, $params);
        $campaignId = $this->realId($params['utm_id'] ?? null);
        $adgroupId = $this->realId($params['tatabu_group'] ?? null);
        $creativeId = $this->realId($params['tatabu_creative'] ?? null);
        $adId = $this->realId($params['tatabu_ad'] ?? null) ?: $creativeId;

        if (! $campaignId && ! $adgroupId && ! $adId && ! $creativeId) {
            return null;
        }

        $evidence = [];
        if ($campaignId) {
            $evidence[] = 'utm_id';
        }
        if ($adgroupId) {
            $evidence[] = 'tatabu_group';
        }
        if ($this->realId($params['tatabu_ad'] ?? null)) {
            $evidence[] = 'tatabu_ad';
        } elseif ($creativeId) {
            $evidence[] = 'tatabu_creative';
        }
        if ($this->trackingLinks->codeFrom($url)) {
            $evidence[] = 'tracking_link';
        }

        return [
            'campaign_id' => $campaignId,
            'adgroup_id' => $adgroupId,
            'ad_id' => $this->realId($params['tatabu_ad'] ?? null),
            'creative_id' => $creativeId,
            'evidence' => implode(',', $evidence),
        ];
    }

    public function realId(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $id = trim((string) $value);
        if ($id === '' || preg_match('/^__.+__$/', $id)) {
            return null;
        }

        return $id;
    }

    /**
     * @return array{advertiser_id: ?string, campaigns: \Illuminate\Support\Collection, adgroups: \Illuminate\Support\Collection, ads: \Illuminate\Support\Collection, creatives: \Illuminate\Support\Collection}
     */
    public function catalogForStore(Store $store): array
    {
        $binding = app(TikTokStoreBindingService::class)->bindingForStore($store);
        $connection = $binding?->connection;

        if (! $binding || ! $connection?->isActive()) {
            return [
                'advertiser_id' => null,
                'campaigns' => collect(),
                'adgroups' => collect(),
                'ads' => collect(),
                'creatives' => collect(),
                'complete' => false,
            ];
        }

        $items = TiktokCatalogItem::query()
            ->where('tiktok_connection_id', $connection->id)
            ->where('advertiser_id', $binding->advertiser_id)
            ->get();

        $ads = $items->where('level', 'ad')->keyBy('external_id');
        foreach ($items->where('level', 'ad') as $ad) {
            if (filled($ad->ad_id_v2) && ! $ads->has($ad->ad_id_v2)) {
                $ads->put($ad->ad_id_v2, $ad);
            }
        }

        return [
            'advertiser_id' => (string) $binding->advertiser_id,
            'campaigns' => $items->where('level', 'campaign')->keyBy('external_id'),
            'adgroups' => $items->where('level', 'adgroup')->keyBy('external_id'),
            'ads' => $ads,
            'creatives' => $items->where('level', 'creative')->keyBy('external_id'),
            'complete' => $connection->catalog_sync_status === 'complete',
        ];
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @return array{campaign_id: ?string, adgroup_id: ?string, ad_id: ?string, mapping_status: string, mapping_evidence: string, advertiser_id: ?string}
     */
    private function missingCatalogId(array $catalog, ?string $campaignId, ?string $adgroupId, ?string $adId, string $reason): array
    {
        if (! ($catalog['complete'] ?? false)) {
            $confirmedCampaign = $campaignId && $catalog['campaigns']->has($campaignId) ? $campaignId : null;
            $confirmedGroup = $adgroupId && $catalog['adgroups']->has($adgroupId) ? $adgroupId : null;

            return [
                'campaign_id' => $confirmedCampaign,
                'adgroup_id' => $confirmedGroup,
                'ad_id' => null,
                'mapping_status' => $confirmedCampaign || $confirmedGroup ? 'partial' : 'pending',
                'mapping_evidence' => $reason,
                'advertiser_id' => $catalog['advertiser_id'],
            ];
        }

        return $this->conflict($catalog['advertiser_id'], $reason);
    }

    /**
     * @return array{campaign_id: null, adgroup_id: null, ad_id: null, mapping_status: string, mapping_evidence: string, advertiser_id: ?string}
     */
    private function conflict(?string $advertiserId, string $reason): array
    {
        return [
            'campaign_id' => null,
            'adgroup_id' => null,
            'ad_id' => null,
            'mapping_status' => 'conflict',
            'mapping_evidence' => $reason,
            'advertiser_id' => $advertiserId,
        ];
    }
}
