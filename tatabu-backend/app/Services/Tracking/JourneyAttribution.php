<?php

namespace App\Services\Tracking;

use App\Models\Order;
use App\Models\TrackingSession;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class JourneyAttribution
{
    /**
     * Sessions that belong to the purchase journey: started before the order,
     * plus the linked purchase session if it is slightly after ordered_at.
     *
     * @return Collection<int, TrackingSession>
     */
    public static function sessionsForOrder(Order $order, ?int $visitorId = null): Collection
    {
        $visitorId ??= $order->visitor_id;

        if (! $visitorId) {
            return new EloquentCollection();
        }

        $orderedAt = $order->ordered_at ?? now();
        $purchaseSessionId = $order->tracking_session_id;

        return TrackingSession::query()
            ->where('store_id', $order->store_id)
            ->where('visitor_id', $visitorId)
            ->where(function ($query) use ($orderedAt, $purchaseSessionId) {
                $query->where('started_at', '<=', $orderedAt);

                if ($purchaseSessionId) {
                    $query->orWhere('id', $purchaseSessionId);
                }
            })
            ->orderBy('started_at')
            ->get();
    }

    /**
     * @param  Collection<int, TrackingSession>|null  $sessions
     * @return array{
     *     first_entry_url: ?string,
     *     last_entry_url: ?string,
     *     sessions_count: int,
     *     first_visit_at: ?string,
     *     last_visit_at: ?string,
     *     journey_duration_seconds: ?int
     * }
     */
    public static function summary(Order $order, ?Collection $sessions = null): array
    {
        $sessions ??= static::sessionsForOrder($order);
        $first = $sessions->first();
        $last = $sessions->last();
        $firstAt = $first?->started_at;
        $orderedAt = $order->ordered_at;

        return [
            'first_entry_url' => $first?->entry_url ?? $order->first_entry_url,
            'last_entry_url' => $last?->entry_url ?? $order->last_entry_url,
            'sessions_count' => $sessions->isNotEmpty() ? $sessions->count() : (int) $order->sessions_count,
            'first_visit_at' => $firstAt?->toIso8601String(),
            'last_visit_at' => $last?->started_at?->toIso8601String(),
            'journey_duration_seconds' => static::durationSeconds($firstAt, $orderedAt),
        ];
    }

    public static function durationSeconds(?Carbon $firstVisitAt, ?Carbon $orderedAt): ?int
    {
        if (! $firstVisitAt || ! $orderedAt) {
            return null;
        }

        return max(0, (int) $firstVisitAt->diffInSeconds($orderedAt));
    }
}
