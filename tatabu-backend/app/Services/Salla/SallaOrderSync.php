<?php

namespace App\Services\Salla;

use App\Jobs\ProcessOrderWebhookJob;
use App\Models\Store;
use App\Services\StoreTokenService;
use App\Services\Zid\ProductInsightRules;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SallaOrderSync
{
    public function __construct(
        private readonly StoreTokenService $tokens,
        private readonly ProductInsightRules $insights,
        private readonly SallaOrderLines $lines,
    ) {}

    public function sync(Store $store, ?int $pages = null): int
    {
        $days = $this->neededDays($store);
        $from = now()->subDays($days)->startOfDay();
        $to = now()->endOfDay();

        return $this->syncRange($store, $from, $to, $pages);
    }

    public function syncRange(Store $store, Carbon $from, Carbon $to, ?int $pageCap = null, bool $incremental = false): int
    {
        try {
            $store = $this->tokens->refreshIfNeeded($store);
        } catch (\Throwable $e) {
            $this->markFailed($store, $e->getMessage());

            return 0;
        }
        if (! filled($store->access_token) || $store->status !== 'active') {
            return 0;
        }

        $lock = Cache::lock('orders-sync:'.$store->id, 180);
        if (! $lock->get()) {
            return 0;
        }

        try {
            return $this->syncRangeLocked($store, $from, $to, $pageCap, $incremental);
        } catch (\Throwable $e) {
            $this->markFailed($store, $e->getMessage());
            Log::warning('salla.orders.sync_failed', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);

            return 0;
        } finally {
            $lock->release();
        }
    }

    private function syncRangeLocked(Store $store, Carbon $from, Carbon $to, ?int $pageCap, bool $incremental): int
    {
        $saved = 0;
        $page = 1;
        $complete = false;
        $cap = $pageCap ?? 1000;

        do {
            $response = Http::withToken($store->access_token)
                ->acceptJson()
                ->timeout(12)
                ->get('https://api.salla.dev/admin/v2/orders', [
                    'page' => $page,
                    'per_page' => 30,
                    'from_date' => $from->toDateString(),
                    'to_date' => $to->toDateString(),
                ]);

            if (! $response->successful()) {
                $this->markFailed($store, 'HTTP '.$response->status());
                Log::warning('salla.orders.sync_failed', [
                    'store_id' => $store->id,
                    'status' => $response->status(),
                ]);

                return $saved;
            }

            $payload = $response->json();
            if (! is_array($payload) || ! array_key_exists('data', $payload) || ! is_array($payload['data'])) {
                $this->markFailed($store, 'orders response missing list');

                return $saved;
            }

            $rows = $payload['data'];
            if ($rows === []) {
                $complete = true;
                break;
            }

            foreach ($rows as $row) {
                if (! is_array($row) || ($row['id'] ?? null) === null) {
                    continue;
                }
                $payload = $this->withLineItems($store, $row);
                ProcessOrderWebhookJob::dispatchSync($store->id, $payload, 'order.updated');
                $saved++;
            }

            $totalPages = (int) ($response->json('pagination.totalPages') ?? $response->json('pagination.total_pages') ?? 1);
            if ($page >= $totalPages) {
                $complete = true;
                break;
            }
            $page++;
        } while ($page <= $cap);

        if ($complete) {
            $this->markComplete($store, $from, $to, $incremental);
        } else {
            $this->markFailed($store, 'orders incomplete');
        }

        return $saved;
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private function withLineItems(Store $store, array $order): array
    {
        if ($this->lines->from($order) !== []) {
            return $order;
        }

        $orderId = $order['id'];
        $detail = Http::withToken($store->access_token)
            ->acceptJson()
            ->timeout(12)
            ->get('https://api.salla.dev/admin/v2/orders/'.$orderId);

        if ($detail->successful() && is_array($detail->json('data'))) {
            $order = array_merge($order, $detail->json('data'));
            if ($this->lines->from($order) !== []) {
                return $order;
            }
        }

        $items = Http::withToken($store->access_token)
            ->acceptJson()
            ->timeout(12)
            ->get('https://api.salla.dev/admin/v2/orders/items', [
                'order_id' => $orderId,
            ]);

        if ($items->successful() && is_array($items->json('data'))) {
            $order['items'] = $items->json('data');
        }

        return $order;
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
            $this->syncRange($store, now($tz)->subDays(2)->startOfDay()->utc(), $to, null, true);

            return;
        }

        $this->syncRange($store, $from, $to);
    }

    public function syncQuietly(Store $store, ?int $pages = null): void
    {
        try {
            if ($pages === null) {
                $this->ensureCoverage($store);
            } else {
                $this->sync($store, $pages);
            }
        } catch (\Throwable $e) {
            $this->markFailed($store, $e->getMessage());
            Log::warning('salla.orders.sync_failed', [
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
