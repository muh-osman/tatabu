<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\Zid\ZidCatalogSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncZidCatalogJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $storeId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(ZidCatalogSync $catalog): void
    {
        $store = Store::query()->find($this->storeId);

        if (! $store || ! $store->isZid() || $store->status !== 'active') {
            return;
        }

        $catalog->syncQuietly($store);
    }
}
