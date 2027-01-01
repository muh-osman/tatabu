<?php

namespace App\Services\Salla;

use App\Models\Store;
use App\Services\Catalog\ProductCategorySync;
use App\Services\StoreTokenService;
use Illuminate\Support\Facades\Cache;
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
        $lock = Cache::lock('catalog-sync:'.$store->id, 180);
        if (! $lock->get()) {
            return 0;
        }

        try {
            return $this->syncLocked($store, $pages);
        } finally {
            $lock->release();
        }
    }

    private function syncLocked(Store $store, int $pages): int
    {
        $store = $this->tokens->refreshIfNeeded($store);
        if (! filled($store->access_token) || $store->status !== 'active') {
            return 0;
        }

        $saved = 0;
        $page = 1;
        $productsComplete = false;
        $hitPageCap = false;

        do {
            $response = Http::withToken($store->access_token)
                ->acceptJson()
                ->timeout(8)
                ->get('https://api.salla.dev/admin/v2/products', [
                    'page' => $page,
                    'per_page' => 60,
                ]);

            if (! $response->successful()) {
                $this->markIncomplete($store, 'failed', 'HTTP '.$response->status());
                Log::warning('salla.catalog.sync_failed', [
                    'store_id' => $store->id,
                    'status' => $response->status(),
                ]);

                return $saved;
            }

            $payload = $response->json();
            if (! is_array($payload) || ! array_key_exists('data', $payload) || ! is_array($payload['data'])) {
                $this->markIncomplete($store, $saved > 0 ? 'partial' : 'failed', 'catalog response missing products');

                return $saved;
            }

            $rows = $payload['data'];
            if ($rows === []) {
                $productsComplete = true;
                break;
            }

            foreach ($rows as $row) {
                if (is_array($row) && $this->products->upsert($store, $row)) {
                    $saved++;
                }
            }

            if ($this->pageComplete($payload, $page, count($rows), 60)) {
                $productsComplete = true;
                break;
            }
            $page++;
            if ($page > $pages) {
                $hitPageCap = true;
                break;
            }
        } while (true);

        if (! $productsComplete) {
            $this->markIncomplete($store, $hitPageCap ? 'partial' : 'failed', $hitPageCap ? 'catalog page cap' : 'catalog incomplete');

            return $saved;
        }

        $categoryResult = $this->syncCategories($store);
        if (! $categoryResult['complete']) {
            $this->markIncomplete($store, 'partial', $categoryResult['error'] ?? 'categories incomplete');

            return $saved;
        }

        $this->categories->pruneMissing($store, $categoryResult['ids']);
        $store->forceFill([
            'catalog_synced_at' => now(),
            'catalog_sync_error' => null,
            'catalog_sync_status' => 'complete',
        ])->save();

        return $saved;
    }

    /**
     * @return array{complete: bool, ids: list<string>, error: ?string}
     */
    private function syncCategories(Store $store): array
    {
        $page = 1;
        $ids = [];

        do {
            $response = Http::withToken($store->access_token)
                ->acceptJson()
                ->timeout(8)
                ->get('https://api.salla.dev/admin/v2/categories', [
                    'page' => $page,
                    'per_page' => 60,
                ]);

            if (! $response->successful()) {
                return ['complete' => false, 'ids' => $ids, 'error' => 'categories HTTP '.$response->status()];
            }

            $payload = $response->json();
            if (! is_array($payload) || ! array_key_exists('data', $payload) || ! is_array($payload['data'])) {
                return ['complete' => false, 'ids' => $ids, 'error' => 'categories response missing list'];
            }

            $rows = $payload['data'];
            if ($rows === []) {
                return ['complete' => true, 'ids' => $ids, 'error' => null];
            }

            $this->categories->syncStoreList($store, array_values($rows));
            foreach ($rows as $row) {
                if (is_array($row) && isset($row['id'])) {
                    $ids[] = (string) $row['id'];
                }
            }

            if ($this->pageComplete($payload, $page, count($rows), 60)) {
                return ['complete' => true, 'ids' => $ids, 'error' => null];
            }
            $page++;
        } while ($page <= 1000);

        return ['complete' => false, 'ids' => $ids, 'error' => 'categories page cap'];
    }

    public function syncQuietly(Store $store, int $pages = 1000): void
    {
        try {
            $this->sync($store, $pages);
        } catch (\Throwable $e) {
            $this->markIncomplete($store, 'failed', mb_substr($e->getMessage(), 0, 500));
            Log::warning('salla.catalog.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function markIncomplete(Store $store, string $status, string $error): void
    {
        $store->forceFill([
            'catalog_sync_status' => $status,
            'catalog_sync_error' => mb_substr($error, 0, 500),
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function pageComplete(array $payload, int $page, int $rowCount, int $pageSize): bool
    {
        $pagination = is_array($payload['pagination'] ?? null) ? $payload['pagination'] : [];
        $totalPages = (int) ($pagination['totalPages'] ?? $pagination['total_pages'] ?? 0);
        if ($totalPages > 0) {
            return $page >= $totalPages;
        }

        $next = $pagination['next'] ?? $payload['next'] ?? null;
        if (is_string($next) && $next !== '') {
            return false;
        }

        return $rowCount < $pageSize;
    }
}
