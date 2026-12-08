<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Store;
use Illuminate\Http\Request;

trait ResolvesDashboardStore
{
    protected function resolveStore(Request $request): Store
    {
        $storeId = $request->integer('store_id') ?: $request->header('X-Store-Id');
        $user = $request->user();

        if ($user->isAdmin()) {
            $query = Store::query()
                ->where('status', 'active')
                ->where(function ($builder) {
                    $builder->where('salla_store_id', '>', 0)
                        ->orWhere('platform', 'zid');
                });

            $store = $storeId
                ? (clone $query)->where('id', $storeId)->first()
                : null;

            $store ??= $query->orderByDesc('id')->first();

            if (! $store) {
                abort(409, 'اربط متجرك أولاً من إعدادات التتبع.');
            }

            return $store;
        }

        $hasAnyStore = $user->stores()->where('status', 'active')->exists();
        if (! $hasAnyStore) {
            abort(409, 'اربط متجرك أولاً من إعدادات التتبع.');
        }

        $store = $user->stores()
            ->when($storeId, fn ($q) => $q->where('stores.id', $storeId))
            ->first();

        if (! $store) {
            abort(403, 'لا توجد صلاحية على هذا المتجر.');
        }

        return $store;
    }
}
