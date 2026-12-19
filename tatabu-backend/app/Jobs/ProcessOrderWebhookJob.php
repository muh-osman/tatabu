<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Services\Salla\SallaOrderLines;
use App\Services\Salla\SallaProductMapper;
use App\Services\Tracking\OrderSessionLinker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessOrderWebhookJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $storeId,
        public array $data,
        public string $event
    ) {}

    public function handle(OrderSessionLinker $linker): void
    {
        $store = Store::query()->find($this->storeId);

        if (! $store) {
            return;
        }

        $orderId = $this->data['id'] ?? null;

        if ($orderId === null || $orderId === '') {
            return;
        }

        $customer = $this->data['customer'] ?? [];
        $amounts = $this->data['amounts'] ?? [];
        $platformCustomerId = $customer['id'] ?? $this->data['customer_id'] ?? null;
        $attributes = [
            'customer_name' => $customer['name'] ?? $customer['full_name'] ?? null,
            'phone' => $customer['mobile'] ?? $customer['phone'] ?? null,
            'platform_customer_id' => is_scalar($platformCustomerId) && (string) $platformCustomerId !== ''
                ? mb_substr((string) $platformCustomerId, 0, 80)
                : null,
            'total' => $amounts['total']['amount'] ?? $this->data['total']['amount'] ?? 0,
            'ordered_at' => $this->data['date']['date'] ?? $this->data['created_at'] ?? now(),
            'status' => $this->data['status']['slug'] ?? $this->data['status']['name'] ?? null,
        ];

        if ($store->isZid()) {
            $attributes['salla_order_id'] = null;
            $code = $this->data['code'] ?? null;
            if (is_string($code) && $code !== '') {
                $attributes['external_order_code'] = $code;
            }
            $order = Order::query()->updateOrCreate(
                [
                    'store_id' => $store->id,
                    'external_order_id' => (string) $orderId,
                ],
                $attributes
            );
            $this->syncLineItems($order, $store, $this->data['line_items'] ?? []);
        } else {
            $order = Order::query()->updateOrCreate(
                [
                    'salla_order_id' => $orderId,
                    'store_id' => $store->id,
                ],
                $attributes
            );
            $this->syncLineItems($order, $store, app(SallaOrderLines::class)->from($this->data));
        }

        $linker->link($order, $store, $this->data);
    }

    /**
     * @param  list<array<string, mixed>>  $lineItems
     */
    protected function syncLineItems(Order $order, Store $store, array $lineItems): void
    {
        $order->items()->delete();

        foreach ($lineItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $externalId = (string) ($item['external_product_id'] ?? '');
            if ($externalId === '') {
                continue;
            }

            $product = Product::query()
                ->where('store_id', $store->id)
                ->where('external_product_id', $externalId)
                ->first();

            if (! $product && ! $store->isZid()) {
                $product = app(SallaProductMapper::class)->fromOrderLine($store, $item);
            }

            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $product?->id,
                'external_product_id' => $externalId,
                'name' => $item['name'] ?? null,
                'sku' => $item['sku'] ?? null,
                'quantity' => max((int) ($item['quantity'] ?? 1), 1),
                'unit_price' => $item['unit_price'] ?? 0,
                'total' => $item['total'] ?? 0,
            ]);
        }
    }
}
