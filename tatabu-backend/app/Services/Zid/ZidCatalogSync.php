<?php

namespace App\Services\Zid;

use App\Models\Store;
use Illuminate\Support\Facades\Log;

class ZidCatalogSync
{
    public function __construct(
        private readonly ZidClient $client,
        private readonly ZidProductMapper $products,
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

        return $saved;
    }

    public function syncQuietly(Store $store): void
    {
        try {
            $this->sync($store);
        } catch (ZidApiException $e) {
            Log::warning('zid.catalog.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
