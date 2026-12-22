<?php

namespace App\Services\Tracking;

use App\Models\Order;
use App\Models\TrackingSession;
use Carbon\Carbon;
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

        return static::customerSessionsQuery($order, $visitorId)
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
     * All sessions for the customer's identity, including visits after purchase.
     *
     * @return Collection<int, TrackingSession>
     */
    public static function sessionsForCustomer(Order $order): Collection
    {
        $sessions = static::customerSessionsQuery($order)
            ->orderBy('started_at')
            ->get();

        if ($sessions->isNotEmpty()) {
            return $sessions;
        }

        return static::sessionsForOrder($order);
    }

    public static function customerKey(Order $order): string
    {
        $identityId = app(IdentityResolver::class)->orderIdentityId($order);
        if ($identityId) {
            return 'i:'.$identityId;
        }

        if ($order->visitor_id) {
            return 'v:'.$order->visitor_id;
        }

        return 'o:'.$order->id;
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
     *     first_tracking_link_name: ?string,
     *     last_tracking_link_name: ?string,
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
            'first_tracking_link_name' => static::trackingLinkName($first),
            'last_tracking_link_name' => static::trackingLinkName($last),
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

    public static function trackingLinkName(?TrackingSession $session): ?string
    {
        if (! $session) {
            return null;
        }

        $source = trim((string) $session->source_name);
        if ($source !== TrafficClassifier::TRACKING_LINK_SOURCE && $session->source_method !== TrafficClassifier::TRACKING_LINK_METHOD) {
            return null;
        }

        $name = trim((string) ($session->trackingLink?->name ?? ''));

        return $name !== '' ? $name : null;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<TrackingSession>
     */
    protected static function customerSessionsQuery(Order $order, ?int $visitorId = null)
    {
        $identityId = $visitorId === null
            ? app(IdentityResolver::class)->orderIdentityId($order)
            : null;
        $visitorId ??= $order->visitor_id;

        $query = TrackingSession::query()->where('store_id', $order->store_id);

        if (! $identityId && ! $visitorId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($inner) use ($identityId, $visitorId) {
            if ($identityId) {
                $inner->where('identity_id', $identityId)
                    ->orWhere(function ($fallback) use ($visitorId) {
                        $fallback->whereNull('identity_id');
                        if ($visitorId) {
                            $fallback->where('visitor_id', $visitorId);
                        } else {
                            $fallback->whereRaw('1 = 0');
                        }
                    });
            } elseif ($visitorId) {
                $inner->where('visitor_id', $visitorId);
            }
        });
    }
}
