<?php

namespace App\Services\Tracking;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\Visitor;
use Carbon\Carbon;

class OrderSessionLinker
{
    public function link(Order $order, Store $store, array $webhookData): Order
    {
        $session = $this->findSession($order, $store, $webhookData);

        if (! $session) {
            $identities = app(IdentityResolver::class);
            $platformCustomerId = $identities->normalizeCustomerId(
                $webhookData['customer']['id'] ?? $order->platform_customer_id ?? null
            );
            if ($platformCustomerId) {
                $identity = $identities->identityForCustomer($store, $platformCustomerId, $order->ordered_at ?? now(), true);
                $order->update([
                    'platform_customer_id' => $platformCustomerId,
                    'identity_id' => $identity?->id,
                ]);
            }

            return $order->fresh() ?? $order;
        }

        $visitor = $session->visitor;
        $identities = app(IdentityResolver::class);
        $platformCustomerId = $identities->normalizeCustomerId(
            $webhookData['customer']['id'] ?? $order->platform_customer_id ?? null
        );

        if ($platformCustomerId && $visitor) {
            $identities->attachCustomer($store, $visitor, $platformCustomerId, $order->ordered_at ?? now());
            $visitor->refresh();
            $session->refresh();
        }

        $identityId = $session->identity_id
            ?: $visitor?->identity_id
            ?: ($platformCustomerId ? $identities->identityForCustomer($store, $platformCustomerId, null, true)?->id : null);

        $order->forceFill([
            'tracking_session_id' => $session->id,
            'visitor_id' => $visitor->id,
            'identity_id' => $identityId,
            'platform_customer_id' => $platformCustomerId ?: $order->platform_customer_id,
        ]);

        $summary = JourneyAttribution::summary($order);

        $order->update([
            'tracking_session_id' => $session->id,
            'visitor_id' => $visitor->id,
            'identity_id' => $identityId,
            'platform_customer_id' => $platformCustomerId ?: $order->platform_customer_id,
            'first_entry_url' => $summary['first_entry_url'],
            'last_entry_url' => $summary['last_entry_url'],
            'sessions_count' => $summary['sessions_count'],
        ]);

        return $order->fresh();
    }

    protected function findSession(Order $order, Store $store, array $webhookData): ?TrackingSession
    {
        $orderedAt = $order->ordered_at ?? now();
        $orderIds = array_values(array_unique(array_filter([
            isset($webhookData['id']) ? (string) $webhookData['id'] : null,
            filled($order->external_order_id) ? (string) $order->external_order_id : null,
            filled($order->salla_order_id) ? (string) $order->salla_order_id : null,
        ])));

        $orderCodes = array_values(array_unique(array_filter([
            isset($webhookData['code']) && is_string($webhookData['code']) ? $webhookData['code'] : null,
            filled($order->external_order_code) ? (string) $order->external_order_code : null,
        ])));

        $purchaseEvent = $this->findPurchaseEvent($store, $orderIds, $orderCodes);

        if ($purchaseEvent) {
            return $purchaseEvent->trackingSession;
        }

        $visitorUuid = $webhookData['visitor_id'] ?? $webhookData['metadata']['visitor_id'] ?? null;

        if ($visitorUuid) {
            $visitor = Visitor::query()
                ->where('store_id', $store->id)
                ->where('visitor_id', $visitorUuid)
                ->first();

            if ($visitor) {
                return $this->latestSessionBefore($store, $visitor, $orderedAt);
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $orderIds
     * @param  list<string>  $orderCodes
     */
    protected function findPurchaseEvent(Store $store, array $orderIds, array $orderCodes): ?EventLog
    {
        if ($orderIds === [] && $orderCodes === []) {
            return null;
        }

        $matches = EventLog::query()
            ->with(['trackingSession.pageViews'])
            ->whereHas('trackingSession', fn ($q) => $q->where('store_id', $store->id))
            ->where('type', 'purchase')
            ->where(function ($query) use ($orderIds, $orderCodes) {
                foreach ($orderIds as $orderId) {
                    $query->orWhere('meta->salla_order_id', $orderId)
                        ->orWhere('meta->order_id', $orderId);
                }

                foreach ($orderCodes as $code) {
                    $query->orWhere('meta->order_id', $code)
                        ->orWhere('meta->order_code', $code)
                        ->orWhere('meta->url', 'like', '%/order-completed/'.$code.'/%')
                        ->orWhere('meta->url', 'like', '%/order-completed/'.$code)
                        ->orWhere('meta->url', 'like', '%/'.$code.'/invoice%');
                }
            })
            ->orderBy('occurred_at')
            ->get();

        if ($matches->isEmpty()) {
            return null;
        }

        // Prefer the browsing session (homepage → product → thank-you) over a
        // thank-you-only session created when the invoice page reloaded.
        return $matches
            ->sortByDesc(function (EventLog $event) {
                $session = $event->trackingSession;
                $pages = $session?->pageViews?->count() ?? 0;
                $hasStorefrontEntry = $session && ! preg_match('/order-completed|thank|success|invoice/i', (string) $session->entry_url);

                return ($hasStorefrontEntry ? 1000 : 0) + $pages;
            })
            ->first();
    }

    protected function latestSessionBefore(Store $store, Visitor $visitor, Carbon $orderedAt): ?TrackingSession
    {
        return TrackingSession::query()
            ->where('store_id', $store->id)
            ->where('visitor_id', $visitor->id)
            ->where('started_at', '<=', $orderedAt)
            ->orderByDesc('started_at')
            ->first();
    }
}
