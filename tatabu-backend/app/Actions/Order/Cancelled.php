<?php

namespace App\Actions\Order;

use App\Actions\BaseAction;
use App\Jobs\ProcessOrderWebhookJob;
use App\Models\Store;

class Cancelled extends BaseAction
{
    public function handle(): void
    {
        $this->sync();
    }

    protected function sync(): void
    {
        $store = Store::query()->where('salla_store_id', (int) $this->merchant)->first();

        if (! $store) {
            return;
        }

        ProcessOrderWebhookJob::dispatch($store->id, $this->data, $this->event);
    }
}
