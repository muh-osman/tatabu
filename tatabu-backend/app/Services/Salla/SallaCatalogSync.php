<?php

namespace App\Services\Salla;

use App\Models\Store;
use App\Services\Catalog\ProductCategorySync;
use App\Services\StoreTokenService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SallaCatalogSync
{
    public function __construct(
        private readonly StoreTokenService $tokens,
        private readonly SallaProductMapper $products,
        private readonly ProductCategorySync $categories,
    ) {}

    public function sync(Store $store, int $pages = 1000): int
    {
        $store = $this->tokens->refreshIfNeeded($store);
        if (! filled($store->access_token) || $store->status !== 'active') {
            return 0;
        }

        $saved = 0;
        $page = 1;

        do {
            $response = Http::withToken($store->access_token)
                ->acceptJson()
                ->timeout(8)
                ->get('https://api.salla.dev/admin/v2/products', [
                    'page' => $page,
                    'per_page' => 60,
                ]);

            if (! $response->successful()) {
                $store->forceFill([
                    'catalog_sync_error' => 'HTTP '.$response->status(),
                ])->save();
                Log::warning('salla.catalog.sync_failed', [
                    'store_id' => $store->id,
                    'status' => $response->status(),
                ]);
                break;
            }

            $rows = $response->json('data');
            if (! is_array($rows) || $rows === []) {
                break;
            }

            foreach ($rows as $row) {
                if (is_array($row) && $this->products->upsert($store, $row)) {
                    $saved++;
                }
            }

            $totalPages = (int) ($response->json('pagination.totalPages') ?? $response->json('pagination.total_pages') ?? 1);
            $page++;
        } while ($page <= $totalPages && $page <= $pages);

        $this->syncCategories($store);
        $store->forceFill([
            'catalog_synced_at' => now(),
            'catalog_sync_error' => null,
        ])->save();

        return $saved;
    }

    private function syncCategories(Store $store): void
    {
        $response = Http::withToken($store->access_token)
            ->acceptJson()
            ->timeout(8)
            ->get('https://api.salla.dev/admin/v2/categories', [
                'page' => 1,
                'per_page' => 60,
            ]);

        if (! $response->successful()) {
            return;
        }

        $rows = $response->json('data');
        if (is_array($rows) && $rows !== []) {
            $this->categories->syncStoreList($store, array_values($rows));
        }
    }

    public function syncQuietly(Store $store, int $pages = 1000): void
    {
        try {
            $this->sync($store, $pages);
        } catch (\Throwable $e) {
            $store->forceFill(['catalog_sync_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            Log::warning('salla.catalog.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
