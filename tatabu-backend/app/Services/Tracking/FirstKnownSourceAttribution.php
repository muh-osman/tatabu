<?php

namespace App\Services\Tracking;

use App\Models\Order;
use App\Models\TrackingSession;
use Carbon\Carbon;

class FirstKnownSourceAttribution
{
    public function hasKnownSource(TrackingSession $session): bool
    {
        return trim((string) $session->source_name) !== '';
    }

    /**
     * Earliest known-source visit before the order, otherwise the earliest visit.
     *
     * @param  list<TrackingSession>  $sessions
     */
    public function firstTouch(Order $order, array $sessions): ?TrackingSession
    {
        if (! $order->ordered_at) {
            return null;
        }

        $candidates = [];
        foreach ($sessions as $session) {
            if (! $session->started_at) {
                continue;
            }
            if (Carbon::parse($session->started_at)->gt($order->ordered_at)) {
                continue;
            }
            $candidates[] = $session;
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, function (TrackingSession $left, TrackingSession $right) {
            $byTime = Carbon::parse($left->started_at)->timestamp <=> Carbon::parse($right->started_at)->timestamp;

            return $byTime !== 0 ? $byTime : ((int) $left->id <=> (int) $right->id);
        });

        $known = array_values(array_filter(
            $candidates,
            fn (TrackingSession $session) => $this->hasKnownSource($session)
        ));

        return $known[0] ?? $candidates[0];
    }

    public function inPeriod(?TrackingSession $session, Carbon $fromAt, Carbon $toAt): bool
    {
        if (! $session?->started_at) {
            return false;
        }

        $started = Carbon::parse($session->started_at);

        return $started->gte($fromAt) && $started->lte($toAt);
    }
}
