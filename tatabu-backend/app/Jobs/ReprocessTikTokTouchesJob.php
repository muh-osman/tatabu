<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\TikTok\TikTokTouchReprocessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReprocessTikTokTouchesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $storeId,
        public bool $includeHistorical = false,
    ) {}

    public function handle(TikTokTouchReprocessor $reprocessor): void
    {
        $store = Store::query()->find($this->storeId);
        if (! $store || $store->status !== 'active') {
            return;
        }

        $reprocessor->reprocessPending($store);
        if ($this->includeHistorical) {
            $reprocessor->reprocessHistorical($store);
        }
        $reprocessor->repairTouchIdentities($store);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }
}
