<?php

namespace App\Services\Salla;

use App\Models\OrderItem;
use App\Models\Store;

class SallaPerformanceBootstrap
{
    public function __construct(
        private readonly SallaCatalogSync $catalog,
        private readonly SallaOrderSync $orders,
    ) {}

    public function ensure(Store $store): void
    {
        if ($store->isZid() || $store->status !== 'active' || ! filled($store->access_token)) {
            return;
        }

        if (! $store->products()->exists()) {
            $this->catalog->syncQuietly($store);
        }

        $hasItems = OrderItem::query()
            ->whereIn('order_id', $store->orders()->select('orders.id'))
            ->exists();

        if ($store->orders()->exists() && ! $hasItems) {
            $this->orders->syncQuietly($store);
        }
    }
}
