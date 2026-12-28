<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\Salla\SallaOrderSync;
use App\Services\Zid\ZidOrderSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncStoreOrdersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $storeId) {}

    public function handle(SallaOrderSync $salla, ZidOrderSync $zid): void
    {
        $store = Store::query()->find($this->storeId);

        if (! $store || $store->status !== 'active') {
            return;
        }

        if ($store->isZid()) {
            $zid->syncQuietly($store);

            return;
        }

        $salla->syncQuietly($store);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }
}
