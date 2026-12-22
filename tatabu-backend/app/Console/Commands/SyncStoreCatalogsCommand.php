<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Services\Salla\SallaCatalogSync;
use App\Services\Zid\ZidCatalogSync;
use Illuminate\Console\Command;

class SyncStoreCatalogsCommand extends Command
{
    protected $signature = 'stores:sync-catalogs {--store= : Optional Tatabu store id}';

    protected $description = 'Refresh Salla and Zid product catalogs, inventory, and categories';

    public function handle(SallaCatalogSync $salla, ZidCatalogSync $zid): int
    {
        $query = Store::query()->where('status', 'active');
        if ($storeId = $this->option('store')) {
            $query->where('id', (int) $storeId);
        }

        foreach ($query->get() as $store) {
            if ($store->isZid()) {
                $zid->syncQuietly($store);
            } else {
                $salla->syncQuietly($store);
            }

            $store->refresh();
            $status = $store->catalog_sync_error ?: 'ok';
            $this->info("store {$store->id} ({$store->name}): {$status}");
        }

        return self::SUCCESS;
    }
}
