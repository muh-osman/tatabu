<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Services\Salla\SallaOrderSync;
use Illuminate\Console\Command;

class SyncSallaOrdersCommand extends Command
{
    protected $signature = 'salla:sync-orders {--store= : Optional Tatabu store id}';

    protected $description = 'Import Salla orders for the product comparison windows';

    public function handle(SallaOrderSync $sync): int
    {
        $query = Store::query()
            ->where(function ($inner) {
                $inner->whereNull('platform')->orWhere('platform', '!=', 'zid');
            })
            ->where('status', 'active');

        if ($storeId = $this->option('store')) {
            $query->where('id', (int) $storeId);
        }

        $total = 0;
        foreach ($query->get() as $store) {
            $sync->ensureCoverage($store);
            $store->refresh();
            $total++;
            $this->info("store {$store->id} ({$store->name}): ".($store->orders_sync_error ?: ($store->orders_sync_status ?: 'ok')));
        }

        $this->info("done, stores {$total}");

        return self::SUCCESS;
    }
}
