<?php

namespace App\Services\Zid;

use App\Jobs\ProcessOrderWebhookJob;
use App\Models\Store;
use Illuminate\Support\Facades\Log;

class ZidOrderSync
{
    public function __construct(
        private readonly ZidClient $client,
        private readonly ZidOrderNormalizer $orders,
    ) {}

    /**
     * Pull recent orders from Zid and upsert any missing ones.
     *
     * @return array{imported: int, seen: int}
     */
    public function syncStore(Store $store, int $pageSize = 20): array
    {
        if (! $store->isZid()) {
            return ['imported' => 0, 'seen' => 0];
        }

        try {
            $response = $this->client->get($store, 'managers/store/orders', [
                'page' => 1,
                'page_size' => $pageSize,
            ]);
        } catch (ZidApiException $e) {
            Log::warning('zid.orders.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);

            return ['imported' => 0, 'seen' => 0];
        }

        $imported = 0;
        $updated = 0;
        $orders = is_array($response['orders'] ?? null) ? $response['orders'] : [];

        foreach ($orders as $order) {
            if (! is_array($order) || ! isset($order['id'])) {
                continue;
            }

            $externalId = (string) $order['id'];
            $exists = $store->orders()
                ->where('external_order_id', $externalId)
                ->exists();

            ProcessOrderWebhookJob::dispatchSync(
                $store->id,
                $this->orders->normalize($order),
                $exists ? 'order.status.update' : 'order.create'
            );

            if ($exists) {
                $updated++;
            } else {
                $imported++;
            }
        }

        return ['imported' => $imported, 'updated' => $updated, 'seen' => count($orders)];
    }
}
