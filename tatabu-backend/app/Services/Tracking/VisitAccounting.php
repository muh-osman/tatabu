<?php

namespace App\Services\Tracking;

use App\Models\TrackingSession;
use Illuminate\Support\Collection;

/**
 * Temporary definitions for visits, unique visitors, bounce, engagement, and visitor identity.
 * Product performance and campaign engagement both call this class so a later change stays in one place.
 *
 * Counting identity is the unified identity_id on the session. The pixel UUID and
 * platform customer id stay as original identifiers and are not used as the count key.
 * A visit is engaged when the same session purchased, clicked WhatsApp, added to cart,
 * or stayed at least 10 visible seconds and scrolled halfway.
 * Bounce is a visit that is not engaged.
 */
class VisitAccounting
{
    public function __construct(
        private IdentityResolver $identities,
    ) {}

    public function identity(TrackingSession $session): ?int
    {
        return $this->identities->sessionIdentityId($session);
    }

    public function orderIdentity(\App\Models\Order $sessionOrder): ?int
    {
        return $this->identities->orderIdentityId($sessionOrder);
    }

    public function visibleDurationSeconds(TrackingSession $session): int
    {
        $fromPageViews = $session->pageViews
            ->sum(fn ($pageView) => (int) ($pageView->duration_seconds ?? 0));

        if ($fromPageViews > 0) {
            return $fromPageViews;
        }

        return $session->durationSeconds();
    }

    public function isEngaged(TrackingSession $session, bool $purchasedSameSession): bool
    {
        if ($purchasedSameSession) {
            return true;
        }

        if ($session->eventLogs->contains('type', 'whatsapp_click') || $session->eventLogs->contains('type', 'add_to_cart')) {
            return true;
        }

        return $this->visibleDurationSeconds($session) >= 10
            && $session->eventLogs->contains('type', 'scroll_50');
    }

    public function rate(int $part, int $total): ?float
    {
        if ($total <= 0) {
            return null;
        }

        return round(($part / $total) * 100, 2);
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  array<int, bool>  $purchasedBySessionId
     * @return array{
     *     visits: int,
     *     unique_visitors: int,
     *     engaged: int,
     *     bounce: int,
     *     bounce_rate: ?float,
     *     engaged_rate: ?float,
     *     stayed_10s: int,
     *     scroll_50: int,
     *     whatsapp: int,
     *     checkout: int,
     *     purchased_same_session: int,
     *     identities: array<int, true>
     * }
     */
    public function summarize(Collection $sessions, array $purchasedBySessionId = []): array
    {
        $identities = [];
        $engaged = 0;
        $stayed = 0;
        $scroll = 0;
        $whatsapp = 0;
        $checkout = 0;
        $purchased = 0;

        foreach ($sessions as $session) {
            $identity = $this->identity($session);
            if ($identity !== null) {
                $identities[$identity] = true;
            }

            $bought = ($purchasedBySessionId[(int) $session->id] ?? false) === true;
            if ($bought) {
                $purchased++;
            }
            if ($this->isEngaged($session, $bought)) {
                $engaged++;
            }
            if ($this->visibleDurationSeconds($session) >= 10) {
                $stayed++;
            }
            if ($session->eventLogs->contains('type', 'scroll_50')) {
                $scroll++;
            }
            if ($session->eventLogs->contains('type', 'whatsapp_click')) {
                $whatsapp++;
            }
            if ($session->eventLogs->contains('type', 'checkout_reached')) {
                $checkout++;
            }
        }

        $visits = $sessions->count();
        $bounce = max(0, $visits - $engaged);

        return [
            'visits' => $visits,
            'unique_visitors' => count($identities),
            'engaged' => $engaged,
            'bounce' => $bounce,
            'bounce_rate' => $this->rate($bounce, $visits),
            'engaged_rate' => $this->rate($engaged, $visits),
            'stayed_10s' => $stayed,
            'scroll_50' => $scroll,
            'whatsapp' => $whatsapp,
            'checkout' => $checkout,
            'purchased_same_session' => $purchased,
            'identities' => $identities,
        ];
    }
}
