<?php

namespace App\Services\TikTok;

use App\Models\Store;
use App\Models\TiktokConnection;
use App\Models\TiktokStoreBinding;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TikTokStoreBindingService
{
    public function bindingForStore(?Store $store): ?TiktokStoreBinding
    {
        if (! $store) {
            return null;
        }

        return TiktokStoreBinding::query()
            ->with('connection')
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->first();
    }

    public function connectionForStore(?Store $store): ?TiktokConnection
    {
        $binding = $this->bindingForStore($store);
        $connection = $binding?->connection;

        if (! $binding || ! $connection?->isActive()) {
            return null;
        }

        $connection->setAttribute('bound_advertiser_id', $binding->advertiser_id);
        $connection->setAttribute('bound_advertiser_name', $binding->advertiser_name);
        $connection->setAttribute('binding_version', $binding->binding_version);
        $connection->setAttribute('binding_id', $binding->id);
        $connection->syncOriginal();

        return $connection;
    }

    public function advertiserId(TiktokConnection $connection): string
    {
        return (string) ($connection->bound_advertiser_id ?: $connection->advertiser_id);
    }

    public function bind(Store $store, TiktokConnection $connection, string $advertiserId, ?string $advertiserName = null): TiktokStoreBinding
    {
        $existing = TiktokStoreBinding::query()->where('store_id', $store->id)->first();
        $version = $existing ? ((int) $existing->binding_version + 1) : 1;

        return TiktokStoreBinding::query()->updateOrCreate(
            ['store_id' => $store->id],
            [
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => $advertiserId,
                'advertiser_name' => $advertiserName,
                'status' => 'active',
                'binding_version' => $version,
            ]
        );
    }

    public function unbind(Store $store): void
    {
        TiktokStoreBinding::query()->where('store_id', $store->id)->delete();
    }

    public function maybeBindSingleStore(User $user, TiktokConnection $connection): void
    {
        if (! filled($connection->advertiser_id)) {
            return;
        }

        $stores = $user->stores()->where('status', 'active')->get();
        if ($stores->count() !== 1) {
            return;
        }

        $store = $stores->first();
        if (! $store || $this->bindingForStore($store)) {
            return;
        }

        $this->bind($store, $connection, (string) $connection->advertiser_id, $connection->advertiser_name);
    }

    public function advertiserSharedAcrossStores(string $advertiserId, int $exceptStoreId): bool
    {
        return TiktokStoreBinding::query()
            ->where('advertiser_id', $advertiserId)
            ->where('status', 'active')
            ->where('store_id', '!=', $exceptStoreId)
            ->exists();
    }

    public function connectionStillUsed(TiktokConnection $connection, ?int $exceptStoreId = null): bool
    {
        return TiktokStoreBinding::query()
            ->where('tiktok_connection_id', $connection->id)
            ->when($exceptStoreId, fn ($query) => $query->where('store_id', '!=', $exceptStoreId))
            ->exists();
    }

    public function userCanUseStore(User $user, Store $store): bool
    {
        if ($user->isAdmin()) {
            return $store->status === 'active';
        }

        return $user->stores()->where('stores.id', $store->id)->where('status', 'active')->exists();
    }

    public function authorizedAdvertiser(TiktokConnection $connection, string $advertiserId): ?array
    {
        $advertisers = collect($connection->advertisers ?? []);
        $selected = $advertisers->firstWhere('id', $advertiserId);
        if ($selected) {
            return $selected;
        }

        if ($advertisers->isEmpty() && (string) $connection->advertiser_id === $advertiserId) {
            return ['id' => $advertiserId, 'name' => $connection->advertiser_name];
        }

        return null;
    }

    /**
     * @return array{currency: ?string, timezone: ?string}
     */
    public function profileFor(TiktokConnection $connection, string $advertiserId): array
    {
        $profiles = $connection->advertiser_profiles ?? [];
        $profile = is_array($profiles[$advertiserId] ?? null) ? $profiles[$advertiserId] : [];

        return [
            'currency' => $profile['currency'] ?? $connection->currency,
            'timezone' => $profile['timezone'] ?? $connection->timezone,
        ];
    }

    public function storeCurrency(Store $store): ?string
    {
        $currencies = DB::table('products')
            ->where('store_id', $store->id)
            ->whereNotNull('currency')
            ->where('currency', '!=', '')
            ->distinct()
            ->pluck('currency')
            ->map(fn ($value) => strtoupper((string) $value))
            ->unique()
            ->values();

        return $currencies->count() === 1 ? $currencies->first() : null;
    }
}
