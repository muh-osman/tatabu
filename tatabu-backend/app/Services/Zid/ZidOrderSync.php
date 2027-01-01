<?php

namespace App\Services\Zid;

use App\Jobs\ProcessOrderWebhookJob;
use App\Models\Store;
use App\Services\Zid\ProductInsightRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ZidOrderSync
{
    public function __construct(
        private readonly ZidClient $client,
        private readonly ZidOrderNormalizer $orders,
        private readonly ProductInsightRules $insights,
    ) {}

    /**
     * Pull recent orders from Zid and upsert any missing ones.
     *
     * @return array{imported: int, seen: int, updated: int}
     */
    public function syncStore(Store $store, int $pageSize = 50): array
    {
        if (! $store->isZid()) {
            return ['imported' => 0, 'seen' => 0, 'updated' => 0];
        }

        $days = $this->neededDays($store);
        $from = now()->subDays($days)->startOfDay();
        $to = now()->endOfDay();

        return $this->syncRange($store, $from, $to, $pageSize, true);
    }

    /**
     * @return array{imported: int, seen: int, updated: int}
     */
    public function syncRange(Store $store, Carbon $from, Carbon $to, int $pageSize = 50, bool $incremental = false): array
    {
        $empty = ['imported' => 0, 'seen' => 0, 'updated' => 0];
        if (! $store->isZid()) {
            return $empty;
        }

        $lock = Cache::lock('orders-sync:'.$store->id, 180);
        if (! $lock->get()) {
            return $empty;
        }

        try {
            return $this->syncRangeLocked($store, $from, $to, $pageSize, $incremental);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{imported: int, seen: int, updated: int}
     */
    private function syncRangeLocked(Store $store, Carbon $from, Carbon $to, int $pageSize, bool $incremental): array
    {
        $imported = 0;
        $updated = 0;
        $seen = 0;
        $page = 1;
        $cursor = null;
        $complete = false;

        try {
            do {
                $query = [
                    'page_size' => $pageSize,
                    'per_page' => $pageSize,
                    'payload_type' => 'default',
                    'date_from' => $from->toDateString(),
                    'date_to' => $to->toDateString(),
                    'date_attribute' => 'created_at',
                ];
                if ($cursor !== null) {
                    $query['cursor'] = $cursor;
                } else {
                    $query['page'] = $page;
                }

                $response = $this->client->get($store, 'managers/store/orders', $query);
                if (! array_key_exists('orders', $response) && ! array_key_exists('results', $response)) {
                    $this->markFailed($store, 'orders response missing list');

                    return ['imported' => $imported, 'seen' => $seen, 'updated' => $updated];
                }
                $orders = is_array($response['orders'] ?? null)
                    ? $response['orders']
                    : (is_array($response['results'] ?? null) ? $response['results'] : null);
                if ($orders === null) {
                    $this->markFailed($store, 'orders response missing list');

                    return ['imported' => $imported, 'seen' => $seen, 'updated' => $updated];
                }
                if ($orders === []) {
                    $complete = true;
                    break;
                }

                foreach ($orders as $order) {
                    if (! is_array($order) || ! isset($order['id'])) {
                        continue;
                    }
                    $seen++;
                    $payload = $order;
                    if (! array_key_exists('products', $payload) || ! is_array($payload['products'])) {
                        $payload = $this->orderDetails($store, (string) $order['id']) ?? $payload;
                    }
                    $externalId = (string) $order['id'];
                    $exists = $store->orders()->where('external_order_id', $externalId)->exists();
                    ProcessOrderWebhookJob::dispatchSync(
                        $store->id,
                        $this->orders->normalize($payload),
                        $exists ? 'order.status.update' : 'order.create'
                    );
                    if ($exists) {
                        $updated++;
                    } else {
                        $imported++;
                    }
                }

                $nextCursor = $response['next_cursor'] ?? null;
                if (is_string($nextCursor) && $nextCursor !== '') {
                    $cursor = $nextCursor;
                    continue;
                }

                $nextPage = $response['pagination']['next_page'] ?? null;
                $lastPage = (int) ($response['pagination']['last_page'] ?? 0);
                if ($nextPage || ($lastPage > 0 && $page < $lastPage) || count($orders) >= $pageSize) {
                    $page++;
                    $cursor = null;
                    if ($page > 400) {
                        break;
                    }
                    continue;
                }

                $complete = true;
                break;
            } while (true);
        } catch (ZidApiException $e) {
            $this->markFailed($store, $e->getMessage());
            Log::warning('zid.orders.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);

            return ['imported' => $imported, 'seen' => $seen, 'updated' => $updated];
        }

        if ($complete) {
            $this->markComplete($store, $from, $to, $incremental);
        } else {
            $this->markFailed($store, 'orders incomplete');
        }

        return ['imported' => $imported, 'seen' => $seen, 'updated' => $updated];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function orderDetails(Store $store, string $orderId): ?array
    {
        try {
            $body = $this->client->get($store, 'managers/store/orders/'.$orderId, [
                'payload_type' => 'default',
            ]);
        } catch (ZidApiException) {
            return null;
        }

        $order = $body['order'] ?? $body;

        return is_array($order) ? $order : null;
    }

    public function neededDays(Store $store): int
    {
        $rules = $this->insights->normalize($store->product_insight_rules);

        return max(60, ((int) $rules['changeDays']) * 2, (int) $rules['behaviorDays'], (int) $rules['interestDays']);
    }

    public function ensureCoverage(Store $store): void
    {
        $days = $this->neededDays($store);
        $tz = (string) config('tatabu.analytics_timezone', 'Asia/Riyadh');
        $from = now($tz)->subDays($days)->startOfDay()->utc();
        $to = now($tz)->endOfDay()->utc();
        if ($store->orders_sync_status === 'complete'
            && $store->orders_coverage_from
            && $store->orders_coverage_to
            && $store->orders_coverage_from->lte($from)
            && $store->orders_coverage_to->gte(now($tz)->subDay()->startOfDay()->utc())
        ) {
            $this->syncRange($store, now($tz)->subDays(2)->startOfDay()->utc(), $to, 50, true);

            return;
        }

        $this->syncRange($store, $from, $to);
    }

    public function syncQuietly(Store $store): void
    {
        try {
            $this->ensureCoverage($store);
        } catch (\Throwable $e) {
            $this->markFailed($store, $e->getMessage());
            Log::warning('zid.orders.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function markComplete(Store $store, Carbon $from, Carbon $to, bool $incremental): void
    {
        $coverageFrom = $store->orders_coverage_from && $incremental
            ? $store->orders_coverage_from->min($from)
            : $from;
        $coverageTo = $store->orders_coverage_to && $incremental
            ? $store->orders_coverage_to->max($to)
            : $to;

        $store->forceFill([
            'orders_coverage_from' => $coverageFrom,
            'orders_coverage_to' => $coverageTo,
            'orders_sync_status' => 'complete',
            'orders_sync_error' => null,
        ])->save();
    }

    private function markFailed(Store $store, string $error): void
    {
        $store->forceFill([
            'orders_sync_status' => $store->orders_sync_status === 'complete' ? 'complete' : 'failed',
            'orders_sync_error' => mb_substr($error, 0, 500),
        ])->save();
    }
}
