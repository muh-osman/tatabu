<?php

namespace App\Services\Zid;

use App\Models\Store;
use App\Models\TrackingSession;
use Carbon\Carbon;

class ProductDataCoverage
{
    public function ensureTrackingStarted(Store $store): void
    {
        if ($store->tracking_started_at) {
            return;
        }

        $first = TrackingSession::query()
            ->where('store_id', $store->id)
            ->whereNotNull('started_at')
            ->min('started_at');

        if (! $first) {
            return;
        }

        $store->forceFill(['tracking_started_at' => $first])->save();
    }

    public function markTrackingStarted(Store $store, Carbon $at): void
    {
        if ($store->tracking_started_at && $store->tracking_started_at->lte($at)) {
            return;
        }

        $store->forceFill(['tracking_started_at' => $at])->save();
    }

    public function trackingCovers(Store $store, Carbon $from, Carbon $to): bool
    {
        $this->ensureTrackingStarted($store);
        $store->refresh();

        if (! $store->tracking_started_at) {
            return false;
        }

        $tz = $this->timezone();

        return $store->tracking_started_at->copy()->timezone($tz)->startOfDay()
            ->lte($from->copy()->timezone($tz)->startOfDay());
    }

    public function ordersCover(Store $store, Carbon $from, Carbon $to): bool
    {
        if ($store->orders_sync_status !== 'complete') {
            return false;
        }
        if (! $store->orders_coverage_from || ! $store->orders_coverage_to) {
            return false;
        }

        $neededTo = $to->gt(now()) ? now() : $to;

        return $store->orders_coverage_from->lte($from)
            && $store->orders_coverage_to->gte($neededTo);
    }

    public function catalogReady(Store $store): bool
    {
        if ($store->catalog_sync_status === 'complete') {
            return true;
        }

        return $store->catalog_synced_at !== null;
    }

    public function categoriesReady(Store $store, ?bool $catalog = null): bool
    {
        if ($store->catalog_sync_status === 'complete') {
            return true;
        }

        $catalog ??= $this->catalogReady($store);

        return $catalog && $store->categories()->exists();
    }

    public function inventoryReady(Store $store): bool
    {
        if (! $this->catalogReady($store)) {
            return false;
        }

        $published = $store->products()->where('status', 'published');
        if (! $published->exists()) {
            return true;
        }

        return $published->where(function ($query) {
            $query->whereNotNull('inventory_quantity')->orWhere('inventory_infinite', true);
        })->exists();
    }

    /**
     * @param  array<string, int>  $rules
     * @return array<string, array{ready: bool, reason: ?string}>
     */
    public function cardAvailability(Store $store, array $rules): array
    {
        $catalog = $this->catalogReady($store);
        $inventory = $this->inventoryReady($store);
        $noview = $this->completedWindow((int) $rules['noview']);
        $behavior = $this->completedWindow((int) $rules['behaviorDays']);
        $interest = $this->completedWindow((int) $rules['interestDays']);
        $change = $this->completedWindow((int) $rules['changeDays']);
        $prior = $this->completedWindow((int) $rules['changeDays'], (int) $rules['changeDays']);

        $trackingNoview = $this->trackingCovers($store, $noview[0], $noview[1]);
        $trackingBehavior = $this->trackingCovers($store, $behavior[0], $behavior[1]);
        $trackingChange = $this->trackingCovers($store, $prior[0], $prior[1])
            && $this->trackingCovers($store, $change[0], $change[1]);
        $ordersBehavior = $this->ordersCover($store, $behavior[0], $behavior[1]);
        $ordersInterest = $this->ordersCover($store, $interest[0], $interest[1]);
        $ordersChange = $this->ordersCover($store, $prior[0], $change[1]);
        $catalogReason = $this->catalogReason($store, $catalog);
        $ordersReason = $store->orders_sync_status === 'failed' ? 'orders_failed' : 'orders_pending';

        return [
            'count' => $this->state($catalog, $catalogReason),
            'categories' => $this->state($this->categoriesReady($store, $catalog), $catalog ? 'catalog_failed' : $catalogReason),
            'empty' => $this->state($inventory, $catalog ? 'catalog_pending' : $catalogReason),
            'hidden' => $this->state($catalog, $catalogReason),
            'out' => $this->state($inventory && $ordersInterest, $inventory ? $ordersReason : ($catalog ? 'catalog_pending' : $catalogReason)),
            'noview' => $this->state($catalog && $trackingNoview, $catalog ? 'tracking_pending' : $catalogReason),
            'lowconv' => $this->state($trackingBehavior && $ordersBehavior, $trackingBehavior ? $ordersReason : 'tracking_pending'),
            'cart' => $this->state($trackingBehavior && $ordersBehavior, $trackingBehavior ? $ordersReason : 'tracking_pending'),
            'up' => $this->state($ordersChange, $ordersReason),
            'down' => $this->state($ordersChange, $ordersReason),
            'visup' => $this->state($trackingChange, 'tracking_pending'),
            'high' => $this->state($catalog && $trackingBehavior && $ordersBehavior, ! $trackingBehavior ? 'tracking_pending' : ($ordersBehavior ? $catalogReason : $ordersReason)),
            'smallhigh' => $this->state($catalog && $trackingBehavior && $ordersBehavior, ! $trackingBehavior ? 'tracking_pending' : ($ordersBehavior ? $catalogReason : $ordersReason)),
            'weak' => $this->state($catalog && $trackingBehavior && $ordersBehavior, ! $trackingBehavior ? 'tracking_pending' : ($ordersBehavior ? $catalogReason : $ordersReason)),
            'bounce' => $this->state($trackingBehavior, 'tracking_pending'),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function completedWindow(int $days, int $shift = 0): array
    {
        $days = max(1, $days);
        $tz = $this->timezone();
        $end = now($tz)->subDay()->endOfDay()->subDays($shift);
        $start = $end->copy()->startOfDay()->subDays($days - 1);

        return [$start->copy()->utc(), $end->copy()->utc()];
    }

    public function timezone(): string
    {
        return (string) config('tatabu.analytics_timezone', 'Asia/Riyadh');
    }

    /**
     * @return array{ready: bool, reason: ?string}
     */
    private function state(bool $ready, string $reason): array
    {
        return [
            'ready' => $ready,
            'reason' => $ready ? null : $reason,
        ];
    }

    private function catalogReason(Store $store, bool $ready): string
    {
        if ($ready) {
            return 'catalog_pending';
        }

        return in_array($store->catalog_sync_status, ['failed', 'partial'], true)
            ? 'catalog_failed'
            : 'catalog_pending';
    }
}
