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
        $orderedAt = $order->ordered_at ?? now();
        $purchaseSessionId = $order->tracking_session_id;
        $identityId = $visitorId === null
            ? app(IdentityResolver::class)->orderIdentityId($order)
            : null;
        $visitorId ??= $order->visitor_id;

        if (! $identityId && ! $visitorId) {
            return new EloquentCollection();
        }

        return TrackingSession::query()
            ->where('store_id', $order->store_id)
            ->where(function ($query) use ($identityId, $visitorId) {
                if ($identityId) {
                    $query->where('identity_id', $identityId)
                        ->orWhere(function ($inner) use ($identityId, $visitorId) {
                            $inner->whereNull('identity_id');
                            if ($visitorId) {
                                $inner->where('visitor_id', $visitorId);
                            } else {
                                $inner->whereRaw('1 = 0');
                            }
                        });
                } elseif ($visitorId) {
                    $query->where('visitor_id', $visitorId);
                }
            })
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
     *     first_source_name: ?string,
     *     last_source_name: ?string,
     *     first_visit_type: ?string,
     *     last_visit_type: ?string,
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
            'first_source_name' => $first?->source_name,
            'last_source_name' => $last?->source_name,
            'first_visit_type' => $first?->visit_type,
            'last_visit_type' => $last?->visit_type,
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
