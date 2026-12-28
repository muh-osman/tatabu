<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\TiktokConnection;
use App\Services\TikTok\TikTokApiException;
use App\Services\TikTok\TikTokOAuthService;
use App\Services\TikTok\TikTokStoreBindingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TikTokIntegrationController extends Controller
{
    public function __construct(
        private readonly TikTokOAuthService $oauth,
        private readonly TikTokStoreBindingService $bindings,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $connection = $this->connectionFor($request);
        $store = $this->trackingStore($request);
        $binding = $this->bindings->bindingForStore($store);
        $advertiserId = $binding?->advertiser_id;
        $profile = $connection && $advertiserId
            ? $this->bindings->profileFor($connection, $advertiserId)
            : ['currency' => $connection?->currency, 'timezone' => $connection?->timezone];

        return response()->json([
            'configured' => $this->oauth->isConfigured(),
            'connected' => (bool) $connection?->isActive(),
            'store_bound' => (bool) $binding?->isActive(),
            'status' => $connection?->status,
            'advertiser_id' => $advertiserId,
            'advertiser_name' => $binding?->advertiser_name,
            'advertisers' => $this->advertiserOptions($connection),
            'currency' => $profile['currency'],
            'timezone' => $profile['timezone'],
            'store_currency' => $store ? $this->bindings->storeCurrency($store) : null,
            'binding_version' => $binding?->binding_version,
            'last_success_at' => $connection?->last_success_at?->toIso8601String(),
            'sync_status' => $connection?->sync_status,
            'catalog_sync_status' => $connection?->catalog_sync_status,
            'report_sync_status' => $connection?->report_sync_status,
            'sync_error' => $connection?->sync_error,
            'needs_store_binding' => (bool) $connection?->isActive() && ! $binding,
        ]);
    }

    public function connect(Request $request): JsonResponse
    {
        try {
            $url = $this->oauth->authorizationUrl($request->user());
        } catch (TikTokApiException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['url' => $url]);
    }

    public function update(Request $request): JsonResponse
    {
        $connection = $this->connectionFor($request);
        if (! $connection) {
            abort(404);
        }

        $store = $this->trackingStore($request);
        if (! $store || ! $this->bindings->userCanUseStore($request->user(), $store)) {
            abort(403, 'لا توجد صلاحية على هذا المتجر.');
        }

        $validated = $request->validate([
            'advertiser_id' => ['required', 'string'],
        ]);

        $selected = $this->bindings->authorizedAdvertiser($connection, $validated['advertiser_id']);
        if (! $selected) {
            return response()->json(['message' => 'الحساب الإعلاني غير مصرّح به.'], 422);
        }

        $profile = $this->bindings->profileFor($connection, $validated['advertiser_id']);
        $binding = $this->bindings->bind(
            $store,
            $connection,
            $validated['advertiser_id'],
            $selected['name'] ?? $connection->advertiser_name
        );

        $connection->update([
            'advertiser_id' => $validated['advertiser_id'],
            'advertiser_name' => $selected['name'] ?? $connection->advertiser_name,
            'currency' => $profile['currency'] ?? $connection->currency,
            'timezone' => $profile['timezone'] ?? $connection->timezone,
        ]);

        return response()->json([
            'connected' => $connection->isActive(),
            'store_bound' => true,
            'advertiser_id' => $binding->advertiser_id,
            'advertiser_name' => $binding->advertiser_name,
            'advertisers' => $this->advertiserOptions($connection),
            'currency' => $profile['currency'],
            'timezone' => $profile['timezone'],
            'binding_version' => $binding->binding_version,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $connection = $this->connectionFor($request);
        $store = $this->trackingStore($request);

        if ($store && $this->bindings->userCanUseStore($request->user(), $store)) {
            $this->bindings->unbind($store);
        }

        if ($connection && ! $this->bindings->connectionStillUsed($connection)) {
            $connection->delete();
        }

        return response()->json(['ok' => true, 'connected' => (bool) $this->connectionFor($request)?->isActive()]);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    protected function advertiserOptions(?TiktokConnection $connection): array
    {
        $advertisers = $connection?->advertisers ?? [];
        if ($advertisers !== [] || ! filled($connection?->advertiser_id)) {
            return $advertisers;
        }

        return [[
            'id' => (string) $connection->advertiser_id,
            'name' => (string) ($connection->advertiser_name ?: $connection->advertiser_id),
        ]];
    }

    protected function connectionFor(Request $request): ?TiktokConnection
    {
        return TiktokConnection::query()->where('user_id', $request->user()->id)->first();
    }

    protected function trackingStore(Request $request): ?Store
    {
        $storeId = $request->integer('store_id') ?: (int) $request->header('X-Store-Id');
        if ($storeId <= 0) {
            return null;
        }

        $user = $request->user();
        if ($user->isAdmin()) {
            return Store::query()->whereKey($storeId)->where('status', 'active')->first();
        }

        return $user->stores()->where('stores.id', $storeId)->where('status', 'active')->first();
    }
}
