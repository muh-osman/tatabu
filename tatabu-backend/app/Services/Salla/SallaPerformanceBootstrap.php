<?php

namespace App\Services\Salla;

use App\Jobs\SyncSallaCatalogJob;
use App\Jobs\SyncStoreOrdersJob;
use App\Models\Store;

class SallaPerformanceBootstrap
{
    public function ensure(Store $store): void
    {
        if ($store->isZid() || $store->status !== 'active' || ! filled($store->access_token)) {
            return;
        }

        if (! $store->products()->exists() && $store->catalog_sync_status !== 'complete') {
            SyncSallaCatalogJob::dispatch($store->id);
        }

        if ($store->orders_sync_status !== 'complete') {
            SyncStoreOrdersJob::dispatch($store->id);
        }
    }
}
