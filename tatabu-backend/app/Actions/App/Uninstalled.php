<?php

namespace App\Actions\App;

use App\Actions\BaseAction;
use App\Models\Store;

class Uninstalled extends BaseAction
{
    public function handle(): void
    {
        Store::query()
            ->where('salla_store_id', (int) $this->merchant)
            ->update(['status' => 'uninstalled']);
    }
}
