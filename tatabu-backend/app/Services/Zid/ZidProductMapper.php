<?php

namespace App\Services\Zid;

use App\Models\Product;
use App\Models\Store;
use App\Services\Catalog\ProductCategorySync;

class ZidProductMapper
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

        $resolvedStatus = $status ?? $this->status($payload);
        $inventory = $this->inventory($payload);
        $existing = Product::query()
            ->where('store_id', $store->id)
            ->where('external_product_id', $externalId)
            ->first();

        $attributes = [
            'name' => $this->name($payload['name'] ?? null),
            'sku' => isset($payload['sku']) ? (string) $payload['sku'] : null,
            'price' => $this->salePrice($payload),
            'currency' => $this->currency($payload['currency'] ?? null),
            'image_url' => $this->image($payload['images'] ?? null),
            'url' => isset($payload['html_url']) ? (string) $payload['html_url'] : (isset($payload['url']) ? (string) $payload['url'] : null),
            'status' => $resolvedStatus,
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
            if ($status === null && (! $this->hasStatus($payload) || $resolvedStatus === 'unknown')) {
                unset($attributes['status']);
            }
            if (! array_key_exists('short_description', $payload) && ! array_key_exists('description', $payload)) {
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
     * @param  array<string, mixed>  $payload
     */
    protected function status(array $payload): string
    {
        $draft = array_key_exists('is_draft', $payload) ? $this->flag($payload['is_draft']) : null;
        $published = array_key_exists('is_published', $payload) ? $this->flag($payload['is_published']) : null;

        if ($draft === true) {
            return 'unpublished';
        }

        if ($published === false) {
            return 'unpublished';
        }

        if ($published === true) {
            return 'published';
        }

        return 'unknown';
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

    protected function currency(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_array($value) && is_string($value['code'] ?? null)) {
            return $value['code'];
        }

        return null;
    }

    protected function image(mixed $images): ?string
    {
        if (! is_array($images) || $images === []) {
            return null;
        }

        $first = $images[0] ?? null;
        if (is_string($first) && $first !== '') {
            return $first;
        }

        if (! is_array($first)) {
            return null;
        }

        $image = is_array($first['image'] ?? null) ? $first['image'] : $first;

        foreach (['full_size', 'medium', 'thumbnail', 'small', 'origin', 'url'] as $key) {
            if (is_string($image[$key] ?? null) && $image[$key] !== '') {
                return $image[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{quantity: ?int, infinite: bool}
     */
    protected function inventory(array $payload): array
    {
        if ($this->flag($payload['is_infinite'] ?? null) === true) {
            return ['quantity' => null, 'infinite' => true];
        }

        if (array_key_exists('quantity', $payload) && is_numeric($payload['quantity'])) {
            return ['quantity' => max(0, (int) $payload['quantity']), 'infinite' => false];
        }

        if (is_array($payload['stocks'] ?? null)) {
            $sum = 0;
            $found = false;
            foreach ($payload['stocks'] as $stock) {
                if (! is_array($stock)) {
                    continue;
                }
                $available = $stock['available_quantity'] ?? $stock['quantity'] ?? $stock['available'] ?? null;
                if (is_numeric($available)) {
                    $sum += (int) $available;
                    $found = true;
                }
            }
            if ($found) {
                return ['quantity' => max(0, $sum), 'infinite' => false];
            }
        }

        return ['quantity' => null, 'infinite' => false];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function cost(array $payload): ?float
    {
        foreach (['cost', 'cost_price', 'purchase_price'] as $key) {
            if (isset($payload[$key]) && is_numeric($payload[$key])) {
                return round((float) $payload[$key], 2);
            }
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
            $categories = isset($payload['category']) ? [$payload['category']] : [];
        }

        $first = $categories[0] ?? null;
        if (is_string($first) && $first !== '') {
            return $first;
        }
        if (! is_array($first)) {
            return null;
        }

        return $this->name($first['name'] ?? $first['title'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasDescription(array $payload): bool
    {
        foreach (['short_description', 'description'] as $key) {
            $text = trim(strip_tags((string) ($this->name($payload[$key] ?? null) ?? '')));
            if ($text !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function salePrice(array $payload): ?float
    {
        if (! $this->hasPrice($payload)) {
            return null;
        }

        $sale = $payload['sale_price'] ?? $payload['discounted_price'] ?? $payload['formatted_sale_price'] ?? null;
        $amount = $this->money($sale);
        if ($amount > 0 && $this->saleIsActive($payload)) {
            return $amount;
        }

        return $this->money($payload['price'] ?? $payload['regular_price'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function shouldUpdatePrice(array $payload, Product $existing): bool
    {
        if ($this->hasSaleField($payload)) {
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
    protected function hasSaleField(array $payload): bool
    {
        return array_key_exists('sale_price', $payload)
            || array_key_exists('discounted_price', $payload)
            || array_key_exists('formatted_sale_price', $payload);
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
        foreach (['sale_price_end', 'sale_end', 'discount_ends_at', 'discount_end'] as $key) {
            $end = $payload[$key] ?? null;
            if (! is_string($end) || trim($end) === '') {
                continue;
            }
            try {
                return \Carbon\Carbon::parse($end)->endOfDay()->gte(now());
            } catch (\Throwable) {
                return true;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasPrice(array $payload): bool
    {
        foreach (['sale_price', 'discounted_price', 'formatted_sale_price', 'price', 'regular_price'] as $key) {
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
    protected function hasInventory(array $payload): bool
    {
        return array_key_exists('quantity', $payload)
            || array_key_exists('is_infinite', $payload)
            || is_array($payload['stocks'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasConfirmedInventory(array $payload): bool
    {
        if ($this->flag($payload['is_infinite'] ?? null) === true) {
            return true;
        }

        if (array_key_exists('quantity', $payload) && is_numeric($payload['quantity'])) {
            return true;
        }

        if (! is_array($payload['stocks'] ?? null)) {
            return false;
        }

        foreach ($payload['stocks'] as $stock) {
            if (! is_array($stock)) {
                continue;
            }
            $available = $stock['available_quantity'] ?? $stock['quantity'] ?? $stock['available'] ?? null;
            if (is_numeric($available)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function hasStatus(array $payload): bool
    {
        if (array_key_exists('is_published', $payload) && $this->flag($payload['is_published']) !== null) {
            return true;
        }

        return array_key_exists('is_draft', $payload) && $this->flag($payload['is_draft']) === true;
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

    protected function money(mixed $value): float
    {
        if (is_array($value)) {
            return $this->money($value['amount'] ?? $value['value'] ?? 0);
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return round((float) $value, 2);
        }

        return 0;
    }
}
