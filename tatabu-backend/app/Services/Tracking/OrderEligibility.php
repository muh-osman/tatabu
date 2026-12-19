<?php

namespace App\Services\Tracking;

use App\Models\Order;
use App\Models\OrderItem;

class OrderEligibility
{
    public const ELIGIBLE = 'eligible';

    public const CANCELLED = 'cancelled';

    public const REFUNDED = 'refunded';

    public function classify(?string $status): string
    {
        $slug = strtolower(trim((string) $status));
        if ($slug === '') {
            return self::ELIGIBLE;
        }

        if ($this->matches($slug, ['canceled', 'cancelled', 'cancel', 'deleted', 'voided', 'void'])
            || str_contains($slug, 'cancel')) {
            return self::CANCELLED;
        }

        if ($this->matches($slug, ['refunded', 'reversed', 'returned', 'restored', 'refund', 'partially_refunded', 'partial_refund'])
            || str_contains($slug, 'refund')
            || str_contains($slug, 'return')
            || str_contains($slug, 'revers')) {
            return self::REFUNDED;
        }

        return self::ELIGIBLE;
    }

    public function isCancelled(?string $status): bool
    {
        return $this->classify($status) === self::CANCELLED;
    }

    public function isRefunded(?string $status): bool
    {
        return $this->classify($status) === self::REFUNDED;
    }

    public function countsTowardSales(?Order $order): bool
    {
        if (! $order) {
            return false;
        }

        return ! $this->isCancelled($order->status);
    }

    public function netQuantity(OrderItem $line): int
    {
        $order = $line->order;
        if (! $this->countsTowardSales($order)) {
            return 0;
        }

        $quantity = max(0, (int) $line->quantity);
        $returned = max(0, (int) ($line->returned_quantity ?? 0));
        if ($returned === 0 && $this->isRefunded($order?->status)) {
            $returned = $quantity;
        }

        return max(0, $quantity - $returned);
    }

    public function netSales(OrderItem $line): float
    {
        $order = $line->order;
        if (! $this->countsTowardSales($order)) {
            return 0.0;
        }

        $quantity = max(0, (int) $line->quantity);
        $returnedQty = max(0, (int) ($line->returned_quantity ?? 0));
        $total = (float) $line->total;
        $returnedTotal = (float) ($line->returned_total ?? 0);

        if ($returnedQty === 0 && $returnedTotal <= 0 && $this->isRefunded($order?->status)) {
            return 0.0;
        }

        if ($returnedTotal > 0) {
            return round(max(0, $total - $returnedTotal), 2);
        }

        if ($returnedQty > 0 && $quantity > 0) {
            $kept = max(0, $quantity - $returnedQty);

            return round($total * ($kept / $quantity), 2);
        }

        return round($total, 2);
    }

    /**
     * @param  list<string>  $needles
     */
    private function matches(string $slug, array $needles): bool
    {
        return in_array($slug, $needles, true);
    }
}
