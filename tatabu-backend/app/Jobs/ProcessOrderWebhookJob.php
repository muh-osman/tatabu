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

        $customer = is_array($this->data['customer'] ?? null) ? $this->data['customer'] : [];
        $amounts = is_array($this->data['amounts'] ?? null) ? $this->data['amounts'] : [];
        $platformCustomerId = $customer['id'] ?? $this->data['customer_id'] ?? null;
        $status = $this->statusFromPayload() ?? $this->statusFromEvent();
        $attributes = [];

        if ($customer !== [] || array_key_exists('customer_id', $this->data)) {
            $attributes['customer_name'] = $customer['name'] ?? $customer['full_name'] ?? null;
            $attributes['phone'] = $customer['mobile'] ?? $customer['phone'] ?? null;
            $attributes['platform_customer_id'] = is_scalar($platformCustomerId) && (string) $platformCustomerId !== ''
                ? mb_substr((string) $platformCustomerId, 0, 80)
                : null;
        }

        if (isset($amounts['total']['amount']) || isset($this->data['total']['amount']) || isset($this->data['total'])) {
            $attributes['total'] = $amounts['total']['amount'] ?? $this->data['total']['amount'] ?? $this->data['total'] ?? 0;
        }

        if (isset($this->data['date']['date']) || isset($this->data['created_at'])) {
            $attributes['ordered_at'] = $this->data['date']['date'] ?? $this->data['created_at'];
        }

        if ($status !== null) {
            $attributes['status'] = $status;
        }

        if ($store->isZid()) {
            $attributes['salla_order_id'] = null;
            $code = $this->data['code'] ?? null;
            if (is_string($code) && $code !== '') {
                $attributes['external_order_code'] = $code;
            }
            $order = $this->upsertOrder(
                [
                    'store_id' => $store->id,
                    'external_order_id' => (string) $orderId,
                ],
                $attributes
            );
            $this->syncLineItems($order, $store, $this->lineItemsFromPayload($store));
        } else {
            $order = $this->upsertOrder(
                [
                    'salla_order_id' => $orderId,
                    'store_id' => $store->id,
                ],
                $attributes
            );
            $this->syncLineItems($order, $store, $this->lineItemsFromPayload($store));
        }

        $linker->link($order, $store, $this->data);
    }

    /**
     * @param  array<string, mixed>  $keys
     * @param  array<string, mixed>  $attributes
     */
    protected function upsertOrder(array $keys, array $attributes): Order
    {
        $order = Order::query()->firstOrNew($keys);
        if (! $order->exists) {
            $attributes['total'] ??= 0;
            $attributes['ordered_at'] ??= now();
        }
        $order->fill($attributes)->save();

        return $order;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    protected function lineItemsFromPayload(Store $store): ?array
    {
        if ($store->isZid()) {
            if (($this->data['has_line_items'] ?? null) === false) {
                return null;
            }
            if (! array_key_exists('line_items', $this->data) && ! array_key_exists('products', $this->data)) {
                return null;
            }
            $items = $this->data['line_items'] ?? [];

            return is_array($items) && $items !== [] ? $items : null;
        }

        $hasItems = array_key_exists('items', $this->data) || array_key_exists('products', $this->data);
        if (! $hasItems) {
            return null;
        }

        $items = app(SallaOrderLines::class)->from($this->data);

        return $items !== [] ? $items : null;
    }

    protected function statusFromPayload(): ?string
    {
        $status = $this->data['status']['slug'] ?? $this->data['status']['name'] ?? $this->data['status'] ?? null;
        if (is_array($status)) {
            $status = $status['slug'] ?? $status['name'] ?? $status['code'] ?? null;
        }

        return is_string($status) && $status !== '' ? $status : null;
    }

    protected function statusFromEvent(): ?string
    {
        $event = strtolower($this->event);
        if (str_contains($event, 'cancel')) {
            return 'cancelled';
        }
        if (str_contains($event, 'refund')) {
            return 'refunded';
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>|null  $lineItems
     */
    protected function syncLineItems(Order $order, Store $store, ?array $lineItems): void
    {
        if ($lineItems === null) {
            return;
        }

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
                'returned_quantity' => max(0, (int) ($item['returned_quantity'] ?? 0)),
                'unit_price' => $item['unit_price'] ?? 0,
                'total' => array_key_exists('total', $item) ? $item['total'] : 0,
                'returned_total' => $item['returned_total'] ?? 0,
            ]);
        }
    }
}
