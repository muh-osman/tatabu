<?php

namespace App\Services\Tracking;

use App\Models\ExternalTouch;
use App\Models\Identity;
use App\Models\IdentityLink;
use App\Models\Order;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\Visitor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class IdentityResolver
{
    public function ensureVisitorIdentity(Store $store, Visitor $visitor, ?Carbon $now = null): Identity
    {
        $now ??= now();

        if ($visitor->identity_id) {
            $identity = Identity::query()->find($visitor->identity_id);
            if ($identity) {
                $this->ensureLink($store, $identity, IdentityLink::TYPE_VISITOR, (string) $visitor->visitor_id, $now);

                return $identity;
            }
        }

        return DB::transaction(function () use ($store, $visitor, $now) {
            $identity = Identity::query()->create(['store_id' => $store->id]);
            $visitor->forceFill(['identity_id' => $identity->id])->save();
            $this->ensureLink($store, $identity, IdentityLink::TYPE_VISITOR, (string) $visitor->visitor_id, $now);

            return $identity;
        });
    }

    /**
     * Resolve the counting identity for this browser hit.
     * A confirmed customer id binds the visitor. After logout the last confirmed
     * customer on this browser stays in effect until a different customer logs in.
     */
    public function resolve(Store $store, Visitor $visitor, ?string $customerId, ?Carbon $now = null): Identity
    {
        $now ??= now();
        $customerId = $this->normalizeCustomerId($customerId);
        $this->ensureVisitorIdentity($store, $visitor, $now);
        $visitor->refresh();

        if ($customerId !== null) {
            return $this->attachCustomer($store, $visitor, $customerId, $now);
        }

        if (filled($visitor->last_customer_id)) {
            return $this->identityForCustomer($store, (string) $visitor->last_customer_id, $now)
                ?? $this->ensureVisitorIdentity($store, $visitor, $now);
        }

        return $this->ensureVisitorIdentity($store, $visitor, $now);
    }

    public function attachCustomer(Store $store, Visitor $visitor, string $customerId, ?Carbon $now = null): Identity
    {
        $now ??= now();
        $customerId = $this->normalizeCustomerId($customerId);
        if ($customerId === null) {
            return $this->ensureVisitorIdentity($store, $visitor, $now);
        }

        return DB::transaction(function () use ($store, $visitor, $customerId, $now) {
            $visitor->refresh();
            $this->ensureVisitorIdentity($store, $visitor, $now);
            $visitor->refresh();

            $customerIdentity = $this->identityForCustomer($store, $customerId, $now, true);
            $previousCustomerId = filled($visitor->last_customer_id) ? (string) $visitor->last_customer_id : null;
            $switching = $previousCustomerId !== null && $previousCustomerId !== $customerId;

            if ($switching) {
                $this->switchVisitorToIdentity($store, $visitor, $customerIdentity, $now);
            } else {
                $this->mergeVisitorIntoCustomer($store, $visitor, $customerIdentity, $customerId, $now);
            }

            $visitor->forceFill([
                'identity_id' => $customerIdentity->id,
                'last_customer_id' => $customerId,
            ])->save();

            return $customerIdentity;
        });
    }

    public function identityForCustomer(Store $store, string $customerId, ?Carbon $now = null, bool $create = false): ?Identity
    {
        $now ??= now();
        $customerId = $this->normalizeCustomerId($customerId);
        if ($customerId === null) {
            return null;
        }

        $link = IdentityLink::query()
            ->active()
            ->where('store_id', $store->id)
            ->where('identifier_type', IdentityLink::TYPE_CUSTOMER)
            ->where('identifier_value', $customerId)
            ->first();

        if ($link) {
            return $link->identity;
        }

        if (! $create) {
            return null;
        }

        $identity = Identity::query()->create(['store_id' => $store->id]);
        $this->ensureLink($store, $identity, IdentityLink::TYPE_CUSTOMER, $customerId, $now);

        return $identity;
    }

    public function sessionIdentityId(TrackingSession $session): ?int
    {
        if ($session->identity_id) {
            return (int) $session->identity_id;
        }

        $visitor = $session->relationLoaded('visitor') ? $session->visitor : $session->visitor()->first();
        if ($visitor?->identity_id) {
            return (int) $visitor->identity_id;
        }

        return $session->visitor_id ? (int) $session->visitor_id : null;
    }

    public function orderIdentityId(Order $order): ?int
    {
        if ($order->identity_id) {
            return (int) $order->identity_id;
        }

        if (filled($order->platform_customer_id) && $order->store_id) {
            $store = $order->relationLoaded('store') ? $order->store : Store::query()->find($order->store_id);
            if ($store) {
                $identity = $this->identityForCustomer($store, (string) $order->platform_customer_id);
                if ($identity) {
                    return (int) $identity->id;
                }
            }
        }

        $visitor = $order->relationLoaded('visitor') ? $order->visitor : $order->visitor()->first();
        if ($visitor?->identity_id) {
            return (int) $visitor->identity_id;
        }

        return $order->visitor_id ? (int) $order->visitor_id : null;
    }

    public function normalizeCustomerId(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || $value === '0' || strcasecmp($value, 'null') === 0 || strcasecmp($value, 'undefined') === 0) {
            return null;
        }

        return mb_substr($value, 0, 80);
    }

    protected function mergeVisitorIntoCustomer(Store $store, Visitor $visitor, Identity $customerIdentity, string $customerId, Carbon $now): void
    {
        $fromIdentityId = (int) $visitor->identity_id;
        $toIdentityId = (int) $customerIdentity->id;

        $this->ensureLink($store, $customerIdentity, IdentityLink::TYPE_VISITOR, (string) $visitor->visitor_id, $now);
        $this->ensureLink($store, $customerIdentity, IdentityLink::TYPE_CUSTOMER, $customerId, $now);

        if ($fromIdentityId === $toIdentityId) {
            $this->retagVisitorSessions($visitor, $toIdentityId, $customerId, false);
            $this->retagSessionTouches($store, $visitor, $toIdentityId);

            return;
        }

        if ($this->identityHasForeignCustomer($fromIdentityId, $customerId)) {
            $this->switchVisitorToIdentity($store, $visitor, $customerIdentity, $now);

            return;
        }

        IdentityLink::query()
            ->active()
            ->where('identity_id', $fromIdentityId)
            ->update([
                'identity_id' => $toIdentityId,
                'updated_at' => $now,
            ]);

        Visitor::query()
            ->where('identity_id', $fromIdentityId)
            ->update(['identity_id' => $toIdentityId]);

        TrackingSession::query()
            ->where('identity_id', $fromIdentityId)
            ->where(function ($query) use ($customerId) {
                $query->whereNull('customer_id')
                    ->orWhere('customer_id', $customerId);
            })
            ->update(['identity_id' => $toIdentityId]);

        TrackingSession::query()
            ->where('visitor_id', $visitor->id)
            ->where(function ($query) {
                $query->whereNull('identity_id');
            })
            ->where(function ($query) use ($customerId) {
                $query->whereNull('customer_id')
                    ->orWhere('customer_id', $customerId);
            })
            ->update(['identity_id' => $toIdentityId]);

        Order::query()
            ->where('identity_id', $fromIdentityId)
            ->update(['identity_id' => $toIdentityId]);

        Order::query()
            ->where('visitor_id', $visitor->id)
            ->whereNull('identity_id')
            ->update(['identity_id' => $toIdentityId]);

        $this->retagSessionTouches($store, $visitor, $toIdentityId, $fromIdentityId);
        $this->refreshOrdersForIdentity($toIdentityId);
    }

    protected function refreshOrdersForIdentity(int $identityId): void
    {
        Order::query()
            ->where('identity_id', $identityId)
            ->each(function (Order $order) {
                $summary = JourneyAttribution::summary($order);
                $order->update([
                    'first_entry_url' => $summary['first_entry_url'],
                    'last_entry_url' => $summary['last_entry_url'],
                    'sessions_count' => $summary['sessions_count'],
                ]);
            });
    }

    protected function switchVisitorToIdentity(Store $store, Visitor $visitor, Identity $customerIdentity, Carbon $now): void
    {
        IdentityLink::query()
            ->active()
            ->where('store_id', $store->id)
            ->where('identifier_type', IdentityLink::TYPE_VISITOR)
            ->where('identifier_value', (string) $visitor->visitor_id)
            ->update([
                'unlinked_at' => $now,
                'updated_at' => $now,
            ]);

        $this->ensureLink($store, $customerIdentity, IdentityLink::TYPE_VISITOR, (string) $visitor->visitor_id, $now);
    }

    protected function retagVisitorSessions(Visitor $visitor, int $identityId, string $customerId, bool $overwriteCustomer): void
    {
        $query = TrackingSession::query()
            ->where('visitor_id', $visitor->id)
            ->where(function ($inner) use ($customerId) {
                $inner->whereNull('customer_id')
                    ->orWhere('customer_id', $customerId);
            });

        $payload = ['identity_id' => $identityId];
        if ($overwriteCustomer) {
            $payload['customer_id'] = $customerId;
        }

        $query->update($payload);
        $sessionIds = (clone $query)->pluck('id');
        if ($sessionIds->isNotEmpty()) {
            ExternalTouch::query()
                ->where('store_id', $visitor->store_id)
                ->whereIn('tracking_session_id', $sessionIds)
                ->update(['identity_id' => $identityId]);
        }
    }

    protected function retagSessionTouches(Store $store, Visitor $visitor, int $identityId, ?int $fromIdentityId = null): void
    {
        $sessionIds = TrackingSession::query()
            ->where('store_id', $store->id)
            ->where('visitor_id', $visitor->id)
            ->where('identity_id', $identityId)
            ->pluck('id');

        if ($sessionIds->isEmpty()) {
            return;
        }

        ExternalTouch::query()
            ->where('store_id', $store->id)
            ->whereIn('tracking_session_id', $sessionIds)
            ->when($fromIdentityId, function ($query) use ($fromIdentityId, $identityId) {
                $query->where(function ($inner) use ($fromIdentityId, $identityId) {
                    $inner->where('identity_id', $fromIdentityId)
                        ->orWhereNull('identity_id')
                        ->orWhere('identity_id', $identityId);
                });
            })
            ->update(['identity_id' => $identityId]);
    }

    protected function identityHasForeignCustomer(int $identityId, string $customerId): bool
    {
        return IdentityLink::query()
            ->active()
            ->where('identity_id', $identityId)
            ->where('identifier_type', IdentityLink::TYPE_CUSTOMER)
            ->where('identifier_value', '!=', $customerId)
            ->exists();
    }

    protected function ensureLink(Store $store, Identity $identity, string $type, string $value, Carbon $now): void
    {
        $existing = IdentityLink::query()
            ->active()
            ->where('store_id', $store->id)
            ->where('identifier_type', $type)
            ->where('identifier_value', $value)
            ->first();

        if ($existing) {
            if ((int) $existing->identity_id !== (int) $identity->id) {
                $existing->update(['identity_id' => $identity->id]);
            }

            return;
        }

        IdentityLink::query()->create([
            'store_id' => $store->id,
            'identity_id' => $identity->id,
            'identifier_type' => $type,
            'identifier_value' => $value,
            'linked_at' => $now,
        ]);
    }
}
