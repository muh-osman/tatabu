<?php

namespace App\Services\Salla;

use App\Models\Store;

class SallaProductRecorder
{
    public function __construct(private readonly SallaProductMapper $products) {}

    public function upsert(mixed $merchant, mixed $data): void
    {
        $store = $this->store($merchant);
        if (! $store || ! is_array($data)) {
            return;
        }

        $this->products->upsert($store, $data);
    }

    public function delete(mixed $merchant, mixed $data): void
    {
        $store = $this->store($merchant);
        if (! $store || ! is_array($data)) {
            return;
        }

        $this->products->markDeleted($store, $data);
    }

    private function store(mixed $merchant): ?Store
    {
        $id = (int) $merchant;
        if ($id <= 0) {
            return null;
        }

        return Store::query()->where('salla_store_id', $id)->first();
    }
}
