<?php

namespace App\Services\TikTok;

use App\Models\ExternalTouch;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Services\Tracking\ExternalTouchRecorder;

class TikTokTouchReprocessor
{
    public function __construct(
        private TikTokAdIdResolver $resolver,
        private ExternalTouchRecorder $recorder,
        private TikTokStoreBindingService $bindings,
    ) {}

    public function reprocessPending(Store $store): int
    {
        $updated = 0;
        ExternalTouch::query()
            ->where('store_id', $store->id)
            ->where(function ($query) {
                $query->whereIn('mapping_status', ['pending', 'partial'])
                    ->orWhere(function ($conflict) {
                        $conflict->where('mapping_status', 'conflict')
                            ->whereIn('mapping_evidence', [
                                'campaign_not_in_catalog',
                                'adgroup_not_in_catalog',
                                'ad_not_in_catalog',
                            ]);
                    });
            })
            ->orderBy('id')
            ->chunkById(200, function ($touches) use ($store, &$updated) {
                foreach ($touches as $touch) {
                    if ($this->remapTouch($store, $touch)) {
                        $updated++;
                    }
                }
            });

        return $updated;
    }

    public function reprocessHistorical(Store $store): int
    {
        $created = 0;
        TrackingSession::query()
            ->where('store_id', $store->id)
            ->whereNotNull('entry_url')
            ->orderBy('id')
            ->chunkById(200, function ($sessions) use ($store, &$created) {
                foreach ($sessions as $session) {
                    $url = (string) $session->entry_url;
                    if ($this->resolver->extractIds($url) === null) {
                        continue;
                    }
                    $exists = ExternalTouch::query()
                        ->where('store_id', $store->id)
                        ->where('tracking_session_id', $session->id)
                        ->where('original_entry_url', $url)
                        ->exists();
                    if ($exists) {
                        continue;
                    }
                    $touch = $this->recorder->record($store, $session, $url, $session->started_at ?? now());
                    if ($touch) {
                        $created++;
                    }
                }
            });

        return $created;
    }

    public function repairTouchIdentities(Store $store): int
    {
        $updated = 0;
        ExternalTouch::query()
            ->where('store_id', $store->id)
            ->orderBy('id')
            ->chunkById(200, function ($touches) use ($store, &$updated) {
                $sessionIds = $touches->pluck('tracking_session_id')->unique()->filter()->all();
                $sessions = TrackingSession::query()
                    ->where('store_id', $store->id)
                    ->whereIn('id', $sessionIds)
                    ->get()
                    ->keyBy('id');

                foreach ($touches as $touch) {
                    $session = $sessions->get($touch->tracking_session_id);
                    if (! $session?->identity_id) {
                        continue;
                    }
                    if ((int) $touch->identity_id === (int) $session->identity_id) {
                        continue;
                    }
                    $touch->update(['identity_id' => $session->identity_id]);
                    $updated++;
                }
            });

        return $updated;
    }

    protected function remapTouch(Store $store, ExternalTouch $touch): bool
    {
        $catalogGap = in_array($touch->mapping_evidence, [
            'campaign_not_in_catalog',
            'adgroup_not_in_catalog',
            'ad_not_in_catalog',
        ], true);
        if ($touch->mapping_status === 'conflict' && ! $catalogGap) {
            return false;
        }

        $resolved = $this->resolver->resolve($store, (string) $touch->original_entry_url);
        if ($resolved === null) {
            return false;
        }

        if (in_array($resolved['mapping_status'], ['conflict', 'unmatched'], true)) {
            return false;
        }

        $binding = $this->bindings->bindingForStore($store);
        if ($binding && filled($resolved['advertiser_id']) && (string) $resolved['advertiser_id'] !== (string) $binding->advertiser_id) {
            return false;
        }

        $touch->update([
            'advertiser_id' => $resolved['advertiser_id'] ?? $touch->advertiser_id,
            'campaign_id' => $resolved['campaign_id'],
            'adgroup_id' => $resolved['adgroup_id'],
            'ad_id' => $resolved['ad_id'],
            'mapping_status' => $resolved['mapping_status'],
            'mapping_evidence' => $resolved['mapping_evidence'],
            'identity_id' => $touch->session?->identity_id ?? $touch->identity_id,
        ]);

        return true;
    }
}
