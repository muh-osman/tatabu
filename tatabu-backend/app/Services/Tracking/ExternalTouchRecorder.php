<?php

namespace App\Services\Tracking;

use App\Models\ExternalTouch;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Services\TikTok\TikTokAdIdResolver;
use Carbon\Carbon;

class ExternalTouchRecorder
{
    public function __construct(
        private TikTokAdIdResolver $resolver,
        private TrackingLinkMatcher $trackingLinks,
        private TrafficClassifier $trafficClassifier,
    ) {}

    public function record(Store $store, TrackingSession $session, string $url, Carbon $occurredAt, ?string $referrer = null): ?ExternalTouch
    {
        $resolved = $this->resolver->resolve($store, $url);
        if ($resolved === null) {
            return null;
        }

        $last = ExternalTouch::query()
            ->where('tracking_session_id', $session->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();

        if ($last && $this->sameTouch($last, $resolved, $url)) {
            return $last;
        }

        $sourceEventId = hash('sha256', implode('|', [
            $session->id,
            $url,
            $occurredAt->toIso8601String(),
            $resolved['campaign_id'] ?? '',
            $resolved['adgroup_id'] ?? '',
            $resolved['ad_id'] ?? '',
        ]));

        $existing = ExternalTouch::query()
            ->where('store_id', $store->id)
            ->where('source_event_id', $sourceEventId)
            ->first();
        if ($existing) {
            return $existing;
        }

        $pending = ExternalTouch::query()
            ->where('store_id', $store->id)
            ->where('tracking_session_id', $session->id)
            ->where('original_entry_url', $url)
            ->whereIn('mapping_status', ['pending', 'partial'])
            ->orderBy('id')
            ->first();
        if ($pending) {
            $pending->update([
                'identity_id' => $session->identity_id,
                'advertiser_id' => $resolved['advertiser_id'],
                'campaign_id' => $resolved['campaign_id'],
                'adgroup_id' => $resolved['adgroup_id'],
                'ad_id' => $resolved['ad_id'],
                'mapping_status' => $resolved['mapping_status'],
                'mapping_evidence' => $resolved['mapping_evidence'],
            ]);

            return $pending->fresh();
        }

        $classification = $this->trafficClassifier->attributesFor($url, $referrer, $store->domain);
        $trackingLinkId = $this->trackingLinks->idFor($store, $url);

        return ExternalTouch::query()->create([
            'store_id' => $store->id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'occurred_at' => $occurredAt,
            'original_entry_url' => $url,
            'tracking_link_id' => $trackingLinkId,
            'source_name' => $trackingLinkId ? TrafficClassifier::TRACKING_LINK_SOURCE : ($classification['source_name'] ?? null),
            'is_paid' => ($classification['visit_type'] ?? null) === 'ad' || (bool) $trackingLinkId,
            'advertiser_id' => $resolved['advertiser_id'],
            'campaign_id' => $resolved['campaign_id'],
            'adgroup_id' => $resolved['adgroup_id'],
            'ad_id' => $resolved['ad_id'],
            'mapping_status' => $resolved['mapping_status'],
            'mapping_evidence' => $resolved['mapping_evidence'],
            'source_event_id' => $sourceEventId,
        ]);
    }

    /**
     * @param  array{campaign_id: ?string, adgroup_id: ?string, ad_id: ?string}  $resolved
     */
    private function sameTouch(ExternalTouch $last, array $resolved, string $url): bool
    {
        return (string) $last->campaign_id === (string) ($resolved['campaign_id'] ?? '')
            && (string) $last->adgroup_id === (string) ($resolved['adgroup_id'] ?? '')
            && (string) $last->ad_id === (string) ($resolved['ad_id'] ?? '')
            && $last->original_entry_url === $url;
    }
}
