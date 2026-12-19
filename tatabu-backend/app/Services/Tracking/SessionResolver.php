<?php

namespace App\Services\Tracking;

use App\Models\EventLog;
use App\Models\PageView;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\Visitor;
use Carbon\Carbon;
use Illuminate\Support\Str;

class SessionResolver
{
    public const SESSION_TIMEOUT_MINUTES = 30;

    public function __construct(
        private TrafficClassifier $trafficClassifier,
        private TrackingLinkMatcher $trackingLinks,
        private IdentityResolver $identities,
    ) {}

    public function resolve(Store $store, string $visitorUuid, string $currentUrl, ?Carbon $now = null, ?string $referrer = null, ?string $customerId = null): array
    {
        $now = $now ?? now();

        $visitor = Visitor::query()->firstOrCreate(
            ['visitor_id' => $visitorUuid, 'store_id' => $store->id],
            ['first_seen_at' => $now]
        );

        $normalizedCustomerId = $this->identities->normalizeCustomerId($customerId);
        $previousCustomerId = filled($visitor->last_customer_id) ? (string) $visitor->last_customer_id : null;
        $identity = $this->identities->resolve($store, $visitor, $normalizedCustomerId, $now);
        $visitor->refresh();

        $sessionCustomerId = $normalizedCustomerId ?? (filled($visitor->last_customer_id) ? (string) $visitor->last_customer_id : null);
        $switchedAccount = $normalizedCustomerId !== null
            && $previousCustomerId !== null
            && $previousCustomerId !== $normalizedCustomerId;

        $session = TrackingSession::query()
            ->where('store_id', $store->id)
            ->where('visitor_id', $visitor->id)
            ->whereNull('ended_at')
            ->latest('last_activity_at')
            ->first();

        if ($session && $session->last_activity_at->diffInMinutes($now) >= self::SESSION_TIMEOUT_MINUTES) {
            $session->update(['ended_at' => $session->last_activity_at]);
            $session = null;
        }

        if ($session && $switchedAccount && filled($session->customer_id) && (string) $session->customer_id !== $normalizedCustomerId) {
            $session->update(['ended_at' => $session->last_activity_at]);
            $session = null;
        }

        if (! $session) {
            $entryUrl = $this->normalizeUrl($currentUrl);
            $trackingLinkId = $this->trackingLinks->idFor($store, $currentUrl);
            $classification = $this->trafficClassifier->attributesFor($entryUrl, $referrer, $store->domain);
            if ($trackingLinkId) {
                $classification['original_source_method'] = $classification['source_method'];
                $classification['original_source_name'] = $classification['source_name'];
                $classification['source_method'] = TrafficClassifier::TRACKING_LINK_METHOD;
                $classification['source_name'] = TrafficClassifier::TRACKING_LINK_SOURCE;
            }
            $session = TrackingSession::query()->create([
                'session_id' => (string) Str::uuid(),
                'visitor_id' => $visitor->id,
                'identity_id' => $identity->id,
                'customer_id' => $sessionCustomerId,
                'store_id' => $store->id,
                'tracking_link_id' => $trackingLinkId,
                'entry_url' => $entryUrl,
                'started_at' => $now,
                'last_activity_at' => $now,
                ...$classification,
            ]);
        } else {
            $session->update([
                'last_activity_at' => $now,
                'identity_id' => $identity->id,
                'customer_id' => $sessionCustomerId ?? $session->customer_id,
            ]);
        }

        return ['visitor' => $visitor, 'session' => $session];
    }

    public function recordPageView(TrackingSession $session, string $url, Carbon $viewedAt, ?int $lcpMs = null, ?string $title = null): PageView
    {
        $previous = PageView::query()
            ->where('tracking_session_id', $session->id)
            ->whereNull('duration_seconds')
            ->latest('viewed_at')
            ->first();

        if ($previous) {
            $duration = max(0, $previous->viewed_at->diffInSeconds($viewedAt));
            $previous->update(['duration_seconds' => $duration]);
        }

        $title = is_string($title) ? trim($title) : '';

        return PageView::query()->create([
            'tracking_session_id' => $session->id,
            'url' => $this->normalizeUrl($url),
            'title' => $title === '' ? null : mb_substr($title, 0, 255),
            'viewed_at' => $viewedAt,
            'lcp_ms' => $lcpMs,
        ]);
    }

    public function recordEvent(TrackingSession $session, string $type, ?array $meta, Carbon $occurredAt): EventLog
    {
        $existing = $this->existingIntentEvent($session, $type, $meta);
        if ($existing) {
            return $existing;
        }

        return EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => $type,
            'meta' => $meta,
            'occurred_at' => $occurredAt,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function existingIntentEvent(TrackingSession $session, string $type, ?array $meta): ?EventLog
    {
        if (! in_array($type, ['scroll_50', 'whatsapp_click', 'add_to_cart', 'checkout_reached'], true)) {
            return null;
        }

        $events = EventLog::query()
            ->where('tracking_session_id', $session->id)
            ->where('type', $type)
            ->get();

        if ($type === 'checkout_reached') {
            return $events->first();
        }

        if ($type === 'add_to_cart') {
            $productId = (string) (($meta ?? [])['product_id'] ?? '');
            foreach ($events as $event) {
                $eventMeta = is_array($event->meta) ? $event->meta : [];
                if ((string) ($eventMeta['product_id'] ?? '') === $productId) {
                    return $event;
                }
            }

            return null;
        }

        $url = (string) (($meta ?? [])['url'] ?? '');
        foreach ($events as $event) {
            $eventMeta = is_array($event->meta) ? $event->meta : [];
            $eventUrl = (string) ($eventMeta['url'] ?? '');
            if ($url === '' || $eventUrl === '' || $eventUrl === $url) {
                return $event;
            }
        }

        return null;
    }

    public function recordActivityPause(TrackingSession $session, Carbon $pausedAt): void
    {
        $lastPageView = PageView::query()
            ->where('tracking_session_id', $session->id)
            ->whereNull('duration_seconds')
            ->latest('viewed_at')
            ->first();

        if ($lastPageView) {
            $duration = max(0, $lastPageView->viewed_at->diffInSeconds($pausedAt));
            $lastPageView->update(['duration_seconds' => $duration]);
        }

        $session->update(['last_activity_at' => $pausedAt]);
    }

    public function finalizeSession(TrackingSession $session, Carbon $endedAt): void
    {
        $lastPageView = PageView::query()
            ->where('tracking_session_id', $session->id)
            ->whereNull('duration_seconds')
            ->latest('viewed_at')
            ->first();

        if ($lastPageView) {
            $duration = max(0, $lastPageView->viewed_at->diffInSeconds($endedAt));
            $lastPageView->update(['duration_seconds' => $duration]);
        }

        $session->update([
            'ended_at' => $endedAt,
            'last_activity_at' => $endedAt,
        ]);
    }

    protected function normalizeUrl(string $url): string
    {
        $parsed = parse_url($url);

        if (! $parsed) {
            return Str::limit($url, 2000);
        }

        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $path = $parsed['path'] ?? '/';
        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

        return Str::limit("{$scheme}://{$host}{$path}{$query}", 2000);
    }
}
