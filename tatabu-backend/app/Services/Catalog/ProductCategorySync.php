<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;

class ProductCategorySync
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function syncProduct(Store $store, Product $product, array $payload): void
    {
        if (! $this->hasAuthoritativeMembership($payload)) {
            return;
        }

        $categories = $this->extract($payload);
        $ids = [];
        $firstName = null;

        foreach ($categories as $category) {
            $row = $this->upsert($store, $category['external_id'], $category['name']);
            if (! $row) {
                continue;
            }
            $ids[] = $row->id;
            $firstName ??= $row->name;
        }

        $product->categories()->sync($ids);
        if ($product->category_name !== $firstName) {
            $product->forceFill(['category_name' => $firstName])->save();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function syncStoreList(Store $store, array $rows): void
    {
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = $this->name($row['name'] ?? $row['title'] ?? null);
            if ($name === null) {
                continue;
            }
            $externalId = isset($row['id']) ? (string) $row['id'] : null;
            $this->upsert($store, $externalId, $name);
        }
    }

    /**
     * Remove categories that disappeared only after a complete trusted import.
     *
     * @param  list<string>  $seenExternalIds
     */
    public function pruneMissing(Store $store, array $seenExternalIds): void
    {
        $keep = array_fill_keys(array_map('strval', $seenExternalIds), true);
        $categories = StoreCategory::query()->where('store_id', $store->id)->get();

        foreach ($categories as $category) {
            $externalId = $category->external_id !== null ? (string) $category->external_id : '';
            if ($externalId === '' || isset($keep[$externalId])) {
                continue;
            }
            $category->products()->detach();
            $category->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function hasAuthoritativeMembership(array $payload): bool
    {
        if (array_key_exists('categories', $payload) && is_array($payload['categories'])) {
            return true;
        }

        return array_key_exists('category', $payload) && $payload['category'] !== null && $payload['category'] !== '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{external_id: ?string, name: string}>
     */
    public function extract(array $payload): array
    {
        $raw = $payload['categories'] ?? null;
        if (! is_array($raw)) {
            $raw = isset($payload['category']) ? [$payload['category']] : [];
        } elseif ($raw === [] && isset($payload['category'])) {
            $raw = [$payload['category']];
        }

        $categories = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $categories[] = ['external_id' => null, 'name' => trim($item)];
                continue;
            }
            if (! is_array($item)) {
                continue;
            }
            $name = $this->name($item['name'] ?? $item['title'] ?? null);
            if ($name === null) {
                continue;
            }
            $categories[] = [
                'external_id' => isset($item['id']) ? (string) $item['id'] : null,
                'name' => $name,
            ];
        }

        return $categories;
    }

    private function upsert(Store $store, ?string $externalId, string $name): ?StoreCategory
    {
        $query = StoreCategory::query()->where('store_id', $store->id);
        $existing = null;
        if ($externalId) {
            $existing = (clone $query)->where('external_id', $externalId)->first();
        } else {
            $existing = (clone $query)->whereNull('external_id')->where('name', $name)->first();
        }

        if ($existing) {
            $existing->fill([
                'name' => $name,
                'external_id' => $externalId ?: $existing->external_id,
            ])->save();

            return $existing;
        }

        return StoreCategory::query()->create([
            'store_id' => $store->id,
            'external_id' => $externalId,
            'name' => $name,
        ]);
    }

    private function name(mixed $value): ?string
    {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        if (is_array($value)) {
            $localized = $value['ar'] ?? $value['en'] ?? null;

            return is_string($localized) && trim($localized) !== '' ? trim($localized) : null;
        }

        return null;
    }
}
