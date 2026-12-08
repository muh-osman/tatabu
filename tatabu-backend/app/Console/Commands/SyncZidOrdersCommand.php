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
            $result = $sync->syncStore($store);
            $total += $result['imported'];
            $this->info(
                "store {$store->id} ({$store->name}): seen {$result['seen']}, imported {$result['imported']}, updated {$result['updated']}"
            );
        }

        $this->info("done, imported {$total}");

        return self::SUCCESS;
    }
}
