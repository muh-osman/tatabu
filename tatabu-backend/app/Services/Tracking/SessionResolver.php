<?php

namespace App\Services\Tracking;

use App\Models\EventLog;
use App\Models\PageView;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\Visitor;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionResolver
{
    public const SESSION_TIMEOUT_MINUTES = 30;

    public function __construct(
        private TrafficClassifier $trafficClassifier,
        private TrackingLinkMatcher $trackingLinks,
        private IdentityResolver $identities,
    ) {}

    public function resolve(
        Store $store,
        string $visitorUuid,
        string $currentUrl,
        ?Carbon $now = null,
        ?string $referrer = null,
        ?string $customerId = null,
        bool $canCreateSession = true,
        bool $createOnAccountSwitch = true,
    ): array {
        $now = $now ?? now();
        $lock = Cache::lock('tracking-session:'.$store->id.':'.$visitorUuid, 15);

        return $lock->block(10, function () use ($store, $visitorUuid, $currentUrl, $now, $referrer, $customerId, $canCreateSession, $createOnAccountSwitch) {
            return $this->resolveWithinLock($store, $visitorUuid, $currentUrl, $now, $referrer, $customerId, $canCreateSession, $createOnAccountSwitch);
        });
    }

    /**
     * @return array{visitor: Visitor, session: TrackingSession|null}
     */
    private function resolveWithinLock(
        Store $store,
        string $visitorUuid,
        string $currentUrl,
        Carbon $now,
        ?string $referrer,
        ?string $customerId,
        bool $canCreateSession,
        bool $createOnAccountSwitch,
    ): array {
        return DB::transaction(function () use ($store, $visitorUuid, $currentUrl, $now, $referrer, $customerId, $canCreateSession, $createOnAccountSwitch) {
            $visitor = $this->visitorFor($store, $visitorUuid, $now);
            Visitor::query()->whereKey($visitor->id)->lockForUpdate()->first();
            $visitor->refresh();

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
                ->lockForUpdate()
                ->first();

            if ($session && $session->last_activity_at->diffInMinutes($now) >= self::SESSION_TIMEOUT_MINUTES) {
                $session->update(['ended_at' => $session->last_activity_at]);
                $session = null;
            }

            if ($session && $switchedAccount && filled($session->customer_id) && (string) $session->customer_id !== $normalizedCustomerId) {
                $session->update(['ended_at' => $session->last_activity_at]);
                $session = null;
            }

            if (! $session && ($canCreateSession || ($switchedAccount && $createOnAccountSwitch))) {
                $session = TrackingSession::query()->create([
                    'session_id' => (string) Str::uuid(),
                    'visitor_id' => $visitor->id,
                    'identity_id' => $identity->id,
                    'customer_id' => $sessionCustomerId,
                    'store_id' => $store->id,
                    'started_at' => $now,
                    'last_activity_at' => $now,
                    ...$this->entryAttributes($store, $currentUrl, $referrer),
                ]);
            } elseif ($session) {
                $session->update([
                    'last_activity_at' => $now,
                    'identity_id' => $identity->id,
                    'customer_id' => $sessionCustomerId ?? $session->customer_id,
                ]);
            }

            return ['visitor' => $visitor, 'session' => $session];
        });
    }

    private function visitorFor(Store $store, string $visitorUuid, Carbon $now): Visitor
    {
        try {
            return Visitor::query()->firstOrCreate(
                ['visitor_id' => $visitorUuid, 'store_id' => $store->id],
                ['first_seen_at' => $now]
            );
        } catch (QueryException) {
            return Visitor::query()
                ->where('visitor_id', $visitorUuid)
                ->where('store_id', $store->id)
                ->firstOrFail();
        }
    }

    public function recordPageView(TrackingSession $session, string $url, Carbon $viewedAt, ?int $lcpMs = null, ?string $title = null): PageView
    {
        $title = is_string($title) ? trim($title) : '';
        $normalized = $this->normalizeUrl($url);

        if ($lcpMs !== null) {
            $open = PageView::query()
                ->where('tracking_session_id', $session->id)
                ->where('url', $normalized)
                ->whereNull('lcp_ms')
                ->latest('viewed_at')
                ->first();

            if ($open && $open->viewed_at->diffInSeconds($viewedAt) <= 15) {
                $open->update([
                    'lcp_ms' => $lcpMs,
                    'title' => $open->title ?: ($title === '' ? null : mb_substr($title, 0, 255)),
                ]);

                return $open->refresh();
            }
        }

        $previous = PageView::query()
            ->where('tracking_session_id', $session->id)
            ->whereNull('duration_seconds')
            ->latest('viewed_at')
            ->first();

        if ($previous) {
            $duration = max(0, $previous->viewed_at->diffInSeconds($viewedAt));
            $previous->update(['duration_seconds' => $duration]);
        }

        return PageView::query()->create([
            'tracking_session_id' => $session->id,
            'url' => $normalized,
            'title' => $title === '' ? null : mb_substr($title, 0, 255),
            'viewed_at' => $viewedAt,
            'lcp_ms' => $lcpMs,
        ]);
    }

    public function adoptFirstPageView(TrackingSession $session, Store $store, string $url, ?string $referrer = null): void
    {
        if (PageView::query()->where('tracking_session_id', $session->id)->count() !== 1) {
            return;
        }

        $entry = $this->entryAttributes($store, $url, $referrer);
        if ($session->entry_url === $entry['entry_url']) {
            return;
        }

        $session->update($entry);
    }

    /**
     * @return array<string, mixed>
     */
    private function entryAttributes(Store $store, string $url, ?string $referrer): array
    {
        $entryUrl = $this->normalizeUrl($url);
        $trackingLinkId = $this->trackingLinks->idFor($store, $url);
        $classification = $this->trafficClassifier->attributesFor($entryUrl, $referrer, $store->domain);
        if ($trackingLinkId) {
            $classification['original_source_method'] = $classification['source_method'];
            $classification['original_source_name'] = $classification['source_name'];
            $classification['source_method'] = TrafficClassifier::TRACKING_LINK_METHOD;
            $classification['source_name'] = TrafficClassifier::TRACKING_LINK_SOURCE;
        }

        return [
            'tracking_link_id' => $trackingLinkId,
            'entry_url' => $entryUrl,
            ...$classification,
        ];
    }

    public function recordEvent(TrackingSession $session, string $type, ?array $meta, Carbon $occurredAt): EventLog
    {
        $existing = $this->existingIntentEvent($session, $type, $meta);
        if ($existing) {
            if ($type === 'checkout_reached') {
                $this->mergeCheckoutMeta($existing, $meta, $occurredAt);
            }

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

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function mergeCheckoutMeta(EventLog $event, ?array $meta, Carbon $occurredAt): void
    {
        $incoming = $this->checkoutProductIds($meta);
        if ($incoming === []) {
            return;
        }

        $current = is_array($event->meta) ? $event->meta : [];
        $checkouts = is_array($current['checkouts'] ?? null) ? $current['checkouts'] : [];
        $checkouts[] = [
            'occurred_at' => $occurredAt->toIso8601String(),
            'product_ids' => $incoming,
        ];
        $merged = array_values(array_unique(array_merge($this->checkoutProductIds($current), $incoming)));
        $current['product_ids'] = $merged;
        $current['checkouts'] = $checkouts;
        $event->forceFill(['meta' => $current])->save();
    }

    /**
     * @param  array<string, mixed>|null  $meta
     * @return list<string>
     */
    private function checkoutProductIds(?array $meta): array
    {
        $meta = $meta ?? [];
        $ids = [];
        foreach (['product_ids', 'products'] as $key) {
            if (! isset($meta[$key]) || ! is_array($meta[$key])) {
                continue;
            }
            foreach ($meta[$key] as $item) {
                $id = is_array($item) ? (string) ($item['product_id'] ?? '') : (string) $item;
                if ($id !== '') {
                    $ids[] = $id;
                }
            }
        }

        return array_values(array_unique($ids));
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
