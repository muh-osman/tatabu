<?php

namespace App\Services\Tracking;

use App\Models\Order;
use App\Models\TrackingSession;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class VisitFunnelMetrics
{
    public function __construct(
        private VisitAccounting $accounting,
    ) {}

    /**
     * @return array{
     *     unique_visitors: int,
     *     whatsapp_clicks: int,
     *     add_to_cart: int,
     *     checkout_reached: int,
     *     buyers_same_session: int,
     *     buyers_later: int
     * }
     */
    public function empty(): array
    {
        return [
            'unique_visitors' => 0,
            'whatsapp_clicks' => 0,
            'add_to_cart' => 0,
            'checkout_reached' => 0,
            'buyers_same_session' => 0,
            'buyers_later' => 0,
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  list<int>|array<int, true>  $sameSessionBuyerIds
     * @param  list<int>|array<int, true>  $laterBuyerIds
     * @return array{
     *     unique_visitors: int,
     *     whatsapp_clicks: int,
     *     add_to_cart: int,
     *     checkout_reached: int,
     *     buyers_same_session: int,
     *     buyers_later: int
     * }
     */
    public function build(Collection $sessions, array $sameSessionBuyerIds, array $laterBuyerIds): array
    {
        $same = $this->idList($sameSessionBuyerIds);
        $later = array_values(array_diff($this->idList($laterBuyerIds), $same));

        return [
            'unique_visitors' => count($this->countingIds($sessions)),
            'whatsapp_clicks' => count($this->uniqueEventIdentities($sessions, 'whatsapp_click')),
            'add_to_cart' => count($this->uniqueEventIdentities($sessions, 'add_to_cart')),
            'checkout_reached' => count($this->uniqueCheckoutIdentities($sessions)),
            'buyers_same_session' => count($same),
            'buyers_later' => count($later),
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return list<int>
     */
    public function countingIds(Collection $sessions): array
    {
        $ids = [];
        foreach ($sessions as $session) {
            $identity = $this->accounting->identity($session);
            if ($identity) {
                $ids[$identity] = true;
            }
        }

        return array_map('intval', array_keys($ids));
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return list<int>
     */
    public function uniqueEventIdentities(Collection $sessions, string $type): array
    {
        $ids = [];
        foreach ($sessions as $session) {
            if (! $session->eventLogs->contains('type', $type)) {
                continue;
            }
            $identity = $this->accounting->identity($session);
            if ($identity) {
                $ids[$identity] = true;
            }
        }

        return array_map('intval', array_keys($ids));
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return list<int>
     */
    public function uniqueCheckoutIdentities(Collection $sessions): array
    {
        $ids = [];
        foreach ($sessions as $session) {
            if (! $this->sessionReachedCheckout($session)) {
                continue;
            }
            $identity = $this->accounting->identity($session);
            if ($identity) {
                $ids[$identity] = true;
            }
        }

        return array_map('intval', array_keys($ids));
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return list<int>
     */
    public function stayedTenSecondIdentities(Collection $sessions): array
    {
        $ids = [];
        foreach ($sessions as $session) {
            if ($this->accounting->visibleDurationSeconds($session) < 10) {
                continue;
            }
            $identity = $this->accounting->identity($session);
            if ($identity) {
                $ids[$identity] = true;
            }
        }

        return array_map('intval', array_keys($ids));
    }

    public function sessionReachedCheckout(TrackingSession $session): bool
    {
        foreach ($session->pageViews as $pageView) {
            if ($this->isCheckoutUrl($pageView->url)) {
                return true;
            }
        }

        foreach ($session->eventLogs as $event) {
            if ($event->type !== 'checkout_reached') {
                continue;
            }
            $url = is_array($event->meta) ? (string) ($event->meta['url'] ?? '') : '';
            if ($url !== '' && $this->isCheckoutUrl($url)) {
                return true;
            }
        }

        return false;
    }

    public function purchasedInSession(Order $order, TrackingSession $session): bool
    {
        if ((int) $order->tracking_session_id === (int) $session->id) {
            return true;
        }

        if (! $order->ordered_at || ! $session->started_at) {
            return false;
        }

        $start = Carbon::parse($session->started_at);
        $end = $session->ended_at
            ? Carbon::parse($session->ended_at)
            : ($session->last_activity_at ? Carbon::parse($session->last_activity_at) : $start->copy()->addMinutes(30));

        return $order->ordered_at->betweenIncluded($start, $end);
    }

    /**
     * @param  list<int>|array<int, mixed>  $ids
     * @return list<int>
     */
    public function idList(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $unique = [];
        $firstKey = array_key_first($ids);
        $firstValue = $ids[$firstKey];
        if ($firstValue === true || $firstValue === false) {
            foreach ($ids as $id => $_) {
                $id = (int) $id;
                if ($id > 0) {
                    $unique[$id] = true;
                }
            }
        } else {
            foreach ($ids as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $unique[$id] = true;
                }
            }
        }

        return array_map('intval', array_keys($unique));
    }

    protected function isCheckoutUrl(?string $url): bool
    {
        return (bool) preg_match('#(^|/)(checkout|payment)(/|$)#i', $this->urlPath((string) $url));
    }

    protected function urlPath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return trim(rawurldecode(is_string($path) ? $path : ''), '/');
    }
}
