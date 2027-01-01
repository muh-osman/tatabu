<?php

namespace App\Services\Salla;

use App\Models\Product;
use App\Models\Store;
use App\Services\Catalog\ProductCategorySync;

class SallaProductMapper
{
    public function __construct(
        private readonly ProductCategorySync $categories,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function upsert(Store $store, array $payload, ?string $status = null): ?Product
    {
        $externalId = (string) ($payload['id'] ?? '');
        if ($externalId === '') {
            return null;
        }

        $inventory = $this->inventory($payload);
        $existing = Product::query()
            ->where('store_id', $store->id)
            ->where('external_product_id', $externalId)
            ->first();

        $attributes = [
            'name' => $this->name($payload['name'] ?? null),
            'sku' => isset($payload['sku']) ? (string) $payload['sku'] : null,
            'price' => $this->price($payload),
            'currency' => $this->currency($payload),
            'image_url' => $this->image($payload),
            'url' => $this->url($payload),
            'status' => $status ?? $this->status($payload),
            'inventory_quantity' => $inventory['quantity'],
            'inventory_infinite' => $inventory['infinite'],
            'cost' => $this->cost($payload),
            'category_name' => $this->category($payload),
            'has_description' => $this->hasDescription($payload),
        ];

        if ($existing) {
            foreach (['name', 'sku', 'currency', 'image_url', 'url', 'cost', 'category_name'] as $key) {
                if ($attributes[$key] === null || $attributes[$key] === '') {
                    unset($attributes[$key]);
                }
            }
            if (! $this->shouldUpdatePrice($payload, $existing)) {
                unset($attributes['price']);
            }
            if (! $this->hasConfirmedInventory($payload)) {
                unset($attributes['inventory_quantity'], $attributes['inventory_infinite']);
            }
            if ($status === null && (! $this->hasConfirmedStatus($payload) || ($attributes['status'] ?? '') === 'unknown')) {
                unset($attributes['status']);
            }
            if (! array_key_exists('description', $payload)) {
                unset($attributes['has_description']);
            }
        }

        $product = Product::query()->updateOrCreate(
            [
                'store_id' => $store->id,
                'external_product_id' => $externalId,
            ],
            $attributes
        );

        $this->categories->syncProduct($store, $product, $payload);

        return $product->fresh();
    }

    public function markDeleted(Store $store, array $payload): void
    {
        $externalId = (string) ($payload['id'] ?? '');
        if ($externalId === '') {
            return;
        }

        $product = Product::query()
            ->where('store_id', $store->id)
            ->where('external_product_id', $externalId)
            ->first();

        if ($product) {
            $product->update(['status' => 'deleted']);

            return;
        }

        $this->upsert($store, $payload, 'deleted');
    }

    /**
     * Keep a product row for a sold item when the catalog webhook has not arrived yet.
     *
     * @param  array<string, mixed>  $item
     */
    public function fromOrderLine(Store $store, array $item): ?Product
    {
        $externalId = (string) ($item['external_product_id'] ?? '');
        if ($externalId === '') {
            return null;
        }

        $existing = Product::query()
            ->where('store_id', $store->id)
            ->where('external_product_id', $externalId)
            ->first();

        if ($existing) {
            return $existing;
        }

        return Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => $externalId,
            'name' => $this->name($item['name'] ?? null),
            'sku' => isset($item['sku']) ? (string) $item['sku'] : null,
            'price' => $this->money($item['unit_price'] ?? 0),
            'image_url' => isset($item['image_url']) ? (string) $item['image_url'] : null,
            'url' => isset($item['url']) ? (string) $item['url'] : null,
            'status' => 'unknown',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function status(array $payload): string
    {
        if (! array_key_exists('status', $payload) || $payload['status'] === null || $payload['status'] === '') {
            return 'unknown';
        }

        $status = strtolower((string) $payload['status']);

        return match ($status) {
            'hidden', 'unpublished', 'draft' => 'unpublished',
            'deleted' => 'deleted',
            default => 'published',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{quantity: ?int, infinite: bool}
     */
    protected function inventory(array $payload): array
    {
        if ($this->flag($payload['unlimited_quantity'] ?? null) === true) {
            return ['quantity' => null, 'infinite' => true];
        }

        if (array_key_exists('quantity', $payload) && is_numeric($payload['quantity'])) {
            return ['quantity' => max(0, (int) $payload['quantity']), 'infinite' => false];
        }

        return ['quantity' => null, 'infinite' => false];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasConfirmedInventory(array $payload): bool
    {
        if ($this->flag($payload['unlimited_quantity'] ?? null) === true) {
            return true;
        }

        return array_key_exists('quantity', $payload) && is_numeric($payload['quantity']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasConfirmedStatus(array $payload): bool
    {
        return array_key_exists('status', $payload)
            && $payload['status'] !== null
            && $payload['status'] !== '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function price(array $payload): ?float
    {
        if (! $this->hasPrice($payload)) {
            return null;
        }

        $sale = $this->money($payload['sale_price'] ?? null);
        if ($sale > 0 && $this->saleIsActive($payload)) {
            return $sale;
        }

        return $this->money($payload['price'] ?? $payload['regular_price'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function shouldUpdatePrice(array $payload, Product $existing): bool
    {
        if (array_key_exists('sale_price', $payload)) {
            return $this->hasPrice($payload);
        }

        if (! $this->hasRegularPrice($payload)) {
            return false;
        }

        if ($existing->price === null) {
            return true;
        }

        $regular = $this->money($payload['price'] ?? $payload['regular_price'] ?? 0);

        return abs((float) $existing->price - $regular) < 0.001 || (float) $existing->price >= $regular;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasRegularPrice(array $payload): bool
    {
        foreach (['price', 'regular_price'] as $key) {
            if (! array_key_exists($key, $payload) || $payload[$key] === null || $payload[$key] === '') {
                continue;
            }
            if (is_numeric($payload[$key]) || (is_array($payload[$key]) && is_numeric($payload[$key]['amount'] ?? $payload[$key]['value'] ?? null))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function saleIsActive(array $payload): bool
    {
        $end = $payload['sale_end'] ?? $payload['discount_ends_at'] ?? null;
        if (! is_string($end) || trim($end) === '') {
            return true;
        }

        try {
            return \Carbon\Carbon::parse($end)->endOfDay()->gte(now());
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasPrice(array $payload): bool
    {
        foreach (['sale_price', 'price', 'regular_price'] as $key) {
            if (! array_key_exists($key, $payload) || $payload[$key] === null || $payload[$key] === '') {
                continue;
            }
            if (is_numeric($payload[$key]) || (is_array($payload[$key]) && is_numeric($payload[$key]['amount'] ?? $payload[$key]['value'] ?? null))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function currency(array $payload): ?string
    {
        foreach (['price', 'sale_price', 'regular_price'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_array($value) && is_string($value['currency'] ?? null) && $value['currency'] !== '') {
                return $value['currency'];
            }
        }

        return is_string($payload['currency'] ?? null) && $payload['currency'] !== ''
            ? $payload['currency']
            : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function cost(array $payload): ?float
    {
        if (! array_key_exists('cost_price', $payload) || $payload['cost_price'] === null || $payload['cost_price'] === '') {
            return null;
        }

        return $this->money($payload['cost_price']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function image(array $payload): ?string
    {
        $main = $payload['main_image'] ?? $payload['thumbnail'] ?? null;
        if (is_string($main) && $main !== '') {
            return $main;
        }
        if (is_array($main)) {
            foreach (['url', 'original', 'full_size'] as $key) {
                if (is_string($main[$key] ?? null) && $main[$key] !== '') {
                    return $main[$key];
                }
            }
        }

        $images = $payload['images'] ?? null;
        if (is_array($images) && isset($images[0]) && is_array($images[0])) {
            $url = $images[0]['url'] ?? null;

            return is_string($url) && $url !== '' ? $url : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function url(array $payload): ?string
    {
        foreach (['url', 'html_url'] as $key) {
            if (is_string($payload[$key] ?? null) && $payload[$key] !== '') {
                return $payload[$key];
            }
        }

        $urls = $payload['urls'] ?? null;
        if (is_array($urls) && is_string($urls['customer'] ?? null) && $urls['customer'] !== '') {
            return $urls['customer'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function category(array $payload): ?string
    {
        $categories = $payload['categories'] ?? null;
        if (! is_array($categories) || $categories === []) {
            return null;
        }

        $first = $categories[0] ?? null;
        if (is_string($first) && $first !== '') {
            return $first;
        }
        if (! is_array($first)) {
            return null;
        }

        return $this->name($first['name'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasDescription(array $payload): bool
    {
        $text = trim(strip_tags((string) ($this->name($payload['description'] ?? null) ?? '')));

        return $text !== '';
    }

    protected function name(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (! is_array($value)) {
            return null;
        }

        $localized = $value['ar'] ?? $value['en'] ?? null;

        return is_string($localized) && $localized !== '' ? $localized : null;
    }

    protected function money(mixed $value): float
    {
        if (is_array($value)) {
            return $this->money($value['amount'] ?? $value['value'] ?? 0);
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return round((float) $value, 2);
        }

        return 0.0;
    }

    protected function flag(mixed $value): ?bool
    {
        if ($value === true || $value === 1 || $value === '1' || $value === 'true') {
            return true;
        }

        if ($value === false || $value === 0 || $value === '0' || $value === 'false') {
            return false;
        }

        return null;
    }
}
