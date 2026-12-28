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

        return $store->tracking_started_at->copy()->startOfDay()->lte($from->copy()->startOfDay());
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
            && $store->orders_coverage_to->gte($neededTo->copy()->startOfDay());
    }

    public function catalogReady(Store $store): bool
    {
        if ($store->catalog_sync_status === 'complete' || $store->catalog_synced_at) {
            return true;
        }

        return $store->products()->exists();
    }

    /**
     * @param  array<string, int>  $rules
     * @return array<string, array{ready: bool, reason: ?string}>
     */
    public function cardAvailability(Store $store, array $rules): array
    {
        $catalog = $this->catalogReady($store);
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

        return [
            'count' => $this->state($catalog, 'catalog_pending'),
            'categories' => $this->state($catalog, 'catalog_pending'),
            'empty' => $this->state($catalog, 'catalog_pending'),
            'hidden' => $this->state($catalog, 'catalog_pending'),
            'out' => $this->state($catalog && $ordersInterest, $catalog ? 'orders_pending' : 'catalog_pending'),
            'noview' => $this->state($catalog && $trackingNoview, $catalog ? 'tracking_pending' : 'catalog_pending'),
            'lowconv' => $this->state($trackingBehavior && $ordersBehavior, $trackingBehavior ? 'orders_pending' : 'tracking_pending'),
            'cart' => $this->state($trackingBehavior && $ordersBehavior, $trackingBehavior ? 'orders_pending' : 'tracking_pending'),
            'up' => $this->state($ordersChange, 'orders_pending'),
            'down' => $this->state($ordersChange, 'orders_pending'),
            'visup' => $this->state($trackingChange, 'tracking_pending'),
            'high' => $this->state($catalog && $trackingBehavior && $ordersBehavior, ! $trackingBehavior ? 'tracking_pending' : ($ordersBehavior ? 'catalog_pending' : 'orders_pending')),
            'smallhigh' => $this->state($catalog && $trackingBehavior && $ordersBehavior, ! $trackingBehavior ? 'tracking_pending' : ($ordersBehavior ? 'catalog_pending' : 'orders_pending')),
            'weak' => $this->state($catalog && $trackingBehavior && $ordersBehavior, ! $trackingBehavior ? 'tracking_pending' : ($ordersBehavior ? 'catalog_pending' : 'orders_pending')),
            'bounce' => $this->state($trackingBehavior, 'tracking_pending'),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function completedWindow(int $days, int $shift = 0): array
    {
        $days = max(1, $days);
        $end = now()->subDay()->endOfDay()->subDays($shift);

        return [$end->copy()->startOfDay()->subDays($days - 1), $end];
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
}
