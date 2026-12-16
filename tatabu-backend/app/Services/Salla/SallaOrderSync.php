<?php

namespace App\Services\Salla;

use App\Jobs\ProcessOrderWebhookJob;
use App\Models\Store;
use App\Services\StoreTokenService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SallaOrderSync
{
    public function __construct(private readonly StoreTokenService $tokens) {}

    public function sync(Store $store, int $pages = 3): int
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
                ->get('https://api.salla.dev/admin/v2/orders', [
                    'page' => $page,
                    'per_page' => 30,
                ]);

            if (! $response->successful()) {
                Log::warning('salla.orders.sync_failed', [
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
                if (! is_array($row) || ($row['id'] ?? null) === null) {
                    continue;
                }

                ProcessOrderWebhookJob::dispatchSync($store->id, $row, 'order.updated');
                $saved++;
            }

            $totalPages = (int) ($response->json('pagination.totalPages') ?? $response->json('pagination.total_pages') ?? 1);
            $page++;
        } while ($page <= $totalPages && $page <= $pages);

        return $saved;
    }

    public function syncQuietly(Store $store, int $pages = 3): void
    {
        try {
            $this->sync($store, $pages);
        } catch (\Throwable $e) {
            Log::warning('salla.orders.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
