<?php

namespace App\Services\Zid;

use App\Models\Store;
use App\Services\Catalog\ProductCategorySync;
use Illuminate\Support\Facades\Log;

class ZidCatalogSync
{
    public function __construct(
        private readonly ZidClient $client,
        private readonly ZidProductMapper $products,
        private readonly ProductCategorySync $categories,
    ) {}

    public function sync(Store $store): int
    {
        $page = 1;
        $saved = 0;

        do {
            $body = $this->client->get($store, 'products/', [
                'page' => $page,
                'page_size' => 50,
                'extended' => 'true',
                'ordering' => 'created_at',
            ]);

            $results = $body['results'] ?? [];
            if (! is_array($results) || $results === []) {
                break;
            }

            foreach ($results as $row) {
                if (! is_array($row)) {
                    continue;
                }

                if ($this->products->upsert($store, $row)) {
                    $saved++;
                }
            }

            $next = $body['next'] ?? null;
            $page++;
        } while ($next && $page <= 100);

        $this->syncCategories($store);
        $store->forceFill([
            'catalog_synced_at' => now(),
            'catalog_sync_error' => null,
        ])->save();

        return $saved;
    }

    private function syncCategories(Store $store): void
    {
        foreach (['managers/store/categories', 'categories/'] as $path) {
            try {
                $body = $this->client->get($store, $path);
            } catch (ZidApiException) {
                continue;
            }

            $rows = $body['results'] ?? $body['categories'] ?? $body['data'] ?? [];
            if (is_array($rows) && $rows !== []) {
                $this->categories->syncStoreList($store, array_values($rows));

                return;
            }
        }
    }

    public function syncQuietly(Store $store): void
    {
        try {
            $this->sync($store);
        } catch (ZidApiException $e) {
            $store->forceFill(['catalog_sync_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            Log::warning('zid.catalog.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
