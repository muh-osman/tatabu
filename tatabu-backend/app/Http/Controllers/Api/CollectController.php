<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\Tracking\ExternalTouchRecorder;
use App\Services\Tracking\SessionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectController extends Controller
{
    public function __construct(
        protected SessionResolver $sessionResolver,
        protected ExternalTouchRecorder $touches,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => ['nullable', 'integer'],
            'external_store_id' => ['nullable', 'string', 'max:80'],
            'platform' => ['nullable', 'in:salla,zid'],
            'visitor_id' => ['required', 'uuid'],
            'customer_id' => ['nullable'],
            'url' => ['required', 'string', 'max:2000'],
            'type' => ['required', 'in:page_view,event,session_end,identity'],
            'event_type' => ['nullable', 'string', 'max:100'],
            'meta' => ['nullable', 'array'],
            'lcp_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
            'title' => ['nullable', 'string', 'max:255'],
            'timestamp' => ['nullable', 'date'],
            'referrer' => ['nullable', 'string', 'max:2000'],
        ]);

        $platform = $validated['platform'] ?? 'salla';
        if (empty($validated['store_id']) && empty($validated['external_store_id']) && $platform !== 'zid') {
            return response()->json([
                'message' => 'معرّف المتجر مطلوب.',
                'errors' => ['store_id' => ['معرّف المتجر مطلوب.']],
            ], 422);
        }

        $store = $this->resolveStore($validated);

        if (! $store) {
            return response()->json(['error' => 'Store not found'], 404);
        }

        app(\App\Services\Zid\ProductDataCoverage::class)->markTrackingStarted($store, isset($validated['timestamp']) ? \Carbon\Carbon::parse($validated['timestamp']) : now());

        if (! $this->isAllowedOrigin($request, $store)) {
            return response()->json(['error' => 'Origin not allowed'], 403);
        }

        $now = isset($validated['timestamp']) ? \Carbon\Carbon::parse($validated['timestamp']) : now();

        $referrer = $validated['referrer'] ?? null;
        if ($referrer === '') {
            $referrer = null;
        }

        $customerId = $validated['customer_id'] ?? null;
        if (is_int($customerId) || is_float($customerId)) {
            $customerId = (string) $customerId;
        } elseif (! is_string($customerId)) {
            $customerId = null;
        }

        $type = $validated['type'];
        $canCreateSession = in_array($type, ['page_view', 'event'], true);
        $createOnAccountSwitch = $type !== 'session_end';

        ['visitor' => $visitor, 'session' => $session] = $this->sessionResolver->resolve(
            $store,
            $validated['visitor_id'],
            $validated['url'],
            $now,
            $referrer,
            $customerId,
            $canCreateSession,
            $createOnAccountSwitch
        );

        if ($type === 'page_view' && $session) {
            $this->sessionResolver->recordPageView(
                $session,
                $validated['url'],
                $now,
                isset($validated['lcp_ms']) ? (int) $validated['lcp_ms'] : null,
                $validated['title'] ?? null
            );
            $this->sessionResolver->adoptFirstPageView($session->fresh(), $store, $validated['url'], $referrer);
            $this->touches->record($store, $session->fresh(), $validated['url'], $now, $referrer);
        }

        if ($type === 'event' && $session && ! empty($validated['event_type'])) {
            $meta = is_array($validated['meta'] ?? null) ? $validated['meta'] : [];
            if (! isset($meta['url']) || $meta['url'] === '') {
                $meta['url'] = $validated['url'];
            }
            $this->sessionResolver->recordEvent(
                $session,
                $validated['event_type'],
                $meta,
                $now
            );
            $this->touches->record($store, $session->fresh(), $validated['url'], $now, $referrer);
        }

        if ($type === 'session_end' && $session) {
            $this->sessionResolver->recordActivityPause($session, $now);
        }

        return response()->json([
            'ok' => true,
            'session_id' => $session?->session_id,
            'visitor_id' => $visitor->visitor_id,
        ]);
    }

    protected function isAllowedOrigin(Request $request, Store $store): bool
    {
        if (app()->environment('local', 'testing')) {
            return true;
        }

        $origin = $request->header('Origin') ?? $request->header('Referer');

        if (! $origin) {
            return true;
        }

        $host = parse_url($origin, PHP_URL_HOST);

        if (! $host) {
            return false;
        }

        if ($store->domain && str_contains($host, parse_url($store->domain, PHP_URL_HOST) ?: $store->domain)) {
            return true;
        }

        return str_ends_with($host, '.salla.sa')
            || str_ends_with($host, '.salla.dev')
            || str_ends_with($host, '.zid.store')
            || $host === 'zid.store';
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function resolveStore(array $validated): ?Store
    {
        $platform = $validated['platform'] ?? null;
        $externalId = $validated['external_store_id'] ?? null;

        if (($platform === 'zid' || filled($externalId)) && filled($externalId)) {
            $store = Store::query()
                ->where('platform', 'zid')
                ->where('external_store_id', $externalId)
                ->where('status', 'active')
                ->first();

            if ($store) {
                return $store;
            }
        }

        if (! empty($validated['store_id'])) {
            $store = Store::query()
                ->where('salla_store_id', $validated['store_id'])
                ->where('status', 'active')
                ->first();

            if ($store) {
                return $store;
            }
        }

        if ($platform === 'zid' || filled($externalId)) {
            return $this->storeByPageHost($validated['url'] ?? '');
        }

        return null;
    }

    protected function storeByPageHost(string $url): ?Store
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower($host);

        return Store::query()
            ->where('platform', 'zid')
            ->where('status', 'active')
            ->whereNotNull('domain')
            ->get()
            ->first(function (Store $store) use ($host) {
                $domainHost = parse_url((string) $store->domain, PHP_URL_HOST) ?: $store->domain;

                return is_string($domainHost) && strtolower($domainHost) === $host;
            });
    }
}
