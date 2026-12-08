<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\Zid\ZidCatalogSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncZidCatalogJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $storeId) {}

    public function handle(ZidCatalogSync $catalog): void
    {
        $store = Store::query()->find($this->storeId);

        if (! $store || ! $store->isZid() || $store->status !== 'active') {
            return;
        }

        $catalog->syncQuietly($store);
    }
}
