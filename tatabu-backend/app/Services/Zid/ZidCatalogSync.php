<?php

namespace App\Services\Zid;

use App\Models\Store;
use App\Services\Catalog\ProductCategorySync;
use Illuminate\Support\Facades\Cache;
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
        $lock = Cache::lock('catalog-sync:'.$store->id, 180);
        if (! $lock->get()) {
            return 0;
        }

        try {
            return $this->syncLocked($store);
        } finally {
            $lock->release();
        }
    }

    private function syncLocked(Store $store): int
    {
        $page = 1;
        $saved = 0;
        $productsComplete = false;
        $pageSize = 50;

        do {
            $body = $this->client->get($store, 'products/', [
                'page' => $page,
                'page_size' => $pageSize,
                'extended' => 'true',
                'ordering' => 'created_at',
            ]);

            if (! array_key_exists('results', $body) || ! is_array($body['results'])) {
                $this->markIncomplete($store, $saved > 0 ? 'partial' : 'failed', 'catalog response missing products');

                return $saved;
            }

            $results = $body['results'];
            if ($results === []) {
                $productsComplete = true;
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

            if ($this->pageComplete($body, $page, count($results), $pageSize)) {
                $productsComplete = true;
                break;
            }
            $page++;
        } while ($page <= 100);

        if (! $productsComplete) {
            $this->markIncomplete($store, 'partial', 'catalog page cap');

            return $saved;
        }

        $categoryResult = $this->syncCategories($store);
        if (! $categoryResult['complete']) {
            $store->forceFill([
                'catalog_sync_status' => 'partial',
                'catalog_sync_error' => mb_substr($categoryResult['error'] ?? 'categories incomplete', 0, 500),
                'catalog_synced_at' => now(),
            ])->save();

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
        $lastError = 'categories unavailable';

        foreach (['managers/store/categories', 'categories/'] as $path) {
            try {
                return $this->syncCategoryPath($store, $path);
            } catch (ZidApiException $e) {
                $lastError = $e->getMessage();
            }
        }

        return ['complete' => false, 'ids' => [], 'error' => $lastError];
    }

    /**
     * @return array{complete: bool, ids: list<string>, error: ?string}
     */
    private function syncCategoryPath(Store $store, string $path): array
    {
        $page = 1;
        $ids = [];
        $sawRows = false;
        $pageSize = 50;

        do {
            $body = $this->client->get($store, $path, [
                'page' => $page,
                'page_size' => $pageSize,
            ]);
            $rows = $this->categoryRows($body);
            if ($rows === null) {
                throw new ZidApiException('استجابة التصنيفات بلا قائمة.');
            }
            if ($rows === []) {
                return ['complete' => true, 'ids' => $ids, 'error' => null];
            }

            $sawRows = true;
            $this->categories->syncStoreList($store, array_values($rows));
            foreach ($rows as $row) {
                if (is_array($row) && isset($row['id'])) {
                    $ids[] = (string) $row['id'];
                }
            }

            if ($this->pageComplete($body, $page, count($rows), $pageSize)) {
                return ['complete' => true, 'ids' => $ids, 'error' => null];
            }
            $page++;
        } while ($page <= 100);

        return ['complete' => false, 'ids' => $ids, 'error' => $sawRows ? 'categories page cap' : 'categories incomplete'];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<mixed>|null
     */
    private function categoryRows(array $body): ?array
    {
        foreach (['results', 'categories', 'data'] as $key) {
            if (array_key_exists($key, $body) && is_array($body[$key])) {
                return array_values($body[$key]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function pageComplete(array $body, int $page, int $rowCount, int $pageSize): bool
    {
        $next = $body['next'] ?? null;
        if (is_string($next) && $next !== '') {
            return false;
        }

        $lastPage = (int) ($body['pagination']['last_page'] ?? $body['last_page'] ?? $body['pagination']['totalPages'] ?? $body['pagination']['total_pages'] ?? 0);
        if ($lastPage > 0) {
            return $page >= $lastPage;
        }

        if (array_key_exists('next', $body) && ($next === null || $next === false || $next === '')) {
            return true;
        }

        return $rowCount < $pageSize;
    }

    public function syncQuietly(Store $store): void
    {
        try {
            $this->sync($store);
        } catch (ZidApiException $e) {
            $this->markIncomplete($store, 'failed', mb_substr($e->getMessage(), 0, 500));
            Log::warning('zid.catalog.sync_failed', [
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
}
