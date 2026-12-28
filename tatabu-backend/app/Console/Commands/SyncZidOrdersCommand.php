<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Services\Zid\ZidOrderSync;
use Illuminate\Console\Command;

class SyncZidOrdersCommand extends Command
{
    protected $signature = 'zid:sync-orders {--store= : Optional Tatabu store id}';

    protected $description = 'Import recent Zid orders that webhooks may have missed';

    public function handle(ZidOrderSync $sync): int
    {
        $query = Store::query()
            ->where('platform', 'zid')
            ->where('status', 'active');

        if ($storeId = $this->option('store')) {
            $query->where('id', (int) $storeId);
        }

        $total = 0;

        foreach ($query->get() as $store) {
            $sync->ensureCoverage($store);
            $store->refresh();
            $result = ['imported' => 0, 'seen' => 0, 'updated' => 0];
            $this->info(
                "store {$store->id} ({$store->name}): ".($store->orders_sync_error ?: ($store->orders_sync_status ?: 'ok'))
            );
        }

        $this->info("done, imported {$total}");

        return self::SUCCESS;
    }
}
