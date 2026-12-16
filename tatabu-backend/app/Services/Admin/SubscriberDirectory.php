<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\Payment;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SubscriberDirectory
{
    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $tracking = $this->trackingMap();

        return $this->baseQuery()
            ->get()
            ->map(fn (User $user) => $this->summary($user, $tracking[$user->id] ?? null))
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array{q?: string, status?: string, platform?: string, account?: string, sort?: string}  $filters
     * @return list<array<string, mixed>>
     */
    public function filter(array $rows, array $filters): array
    {
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $status = (string) ($filters['status'] ?? 'all');
        $platform = (string) ($filters['platform'] ?? 'all');
        $account = (string) ($filters['account'] ?? 'all');
        $sort = (string) ($filters['sort'] ?? 'new');

        $rows = array_values(array_filter($rows, function (array $row) use ($q, $status, $platform, $account) {
            if ($q !== '') {
                $hay = mb_strtolower(implode(' ', [
                    (string) $row['name'],
                    (string) $row['email'],
                    (string) ($row['phone'] ?? ''),
                    (string) ($row['store_name'] ?? ''),
                ]));
                if (! str_contains($hay, $q)) {
                    return false;
                }
            }

            if ($status !== 'all' && $row['subscription_status'] !== $status) {
                return false;
            }

            if ($account !== 'all' && $row['account_status'] !== $account) {
                return false;
            }

            if ($platform === 'unspecified') {
                return $row['platforms'] === [];
            }

            if ($platform !== 'all' && ! in_array($platform, $row['platforms'], true)) {
                return false;
            }

            return true;
        }));

        usort($rows, function (array $a, array $b) use ($sort) {
            if ($sort === 'expiry') {
                return ($a['ends_on'] ?? '9999-99-99') <=> ($b['ends_on'] ?? '9999-99-99');
            }

            if ($sort === 'name') {
                return strcmp((string) $a['name'], (string) $b['name']);
            }

            return [$b['created_at'] ?? '', $b['id']] <=> [$a['created_at'] ?? '', $a['id']];
        });

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{total: int, active: int, trial: int, expired: int, ending_soon: int, estimated_monthly: float}
     */
    public function stats(array $rows): array
    {
        $active = array_filter(
            $rows,
            fn (array $row) => $row['subscription_status'] === 'active' && $row['account_status'] === 'active',
        );

        $revenue = 0.0;
        foreach ($active as $row) {
            $period = 30;
            if ($row['starts_on'] && $row['ends_on']) {
                $period = max(1, (int) round((strtotime((string) $row['ends_on']) - strtotime((string) $row['starts_on'])) / 86400));
            } elseif (! empty($row['plan_duration_days'])) {
                $period = max(1, (int) $row['plan_duration_days']);
            }
            $revenue += ((float) $row['price']) * 30 / $period;
        }

        $ending = 0;
        foreach ($rows as $row) {
            if (
                $row['ends_on']
                && $row['subscription_status'] !== 'expired'
                && $row['days_remaining'] !== null
                && $row['days_remaining'] <= 7
            ) {
                $ending++;
            }
        }

        return [
            'total' => count($rows),
            'active' => count($active),
            'trial' => count(array_filter($rows, fn (array $row) => $row['subscription_status'] === 'trial')),
            'expired' => count(array_filter($rows, fn (array $row) => $row['subscription_status'] === 'expired')),
            'ending_soon' => $ending,
            'estimated_monthly' => round($revenue, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user): array
    {
        $user->load(['subscription.plan', 'stores', 'tiktokConnection']);
        $summary = $this->summary($user, $this->trackingMap()[$user->id] ?? null);
        $tiktok = $user->tiktokConnection;

        $summary['stores'] = $user->stores
            ->sortBy('id')
            ->map(fn ($store) => [
                'id' => $store->id,
                'name' => $store->name,
                'platform' => $store->platform === 'zid' ? 'zid' : 'salla',
                'status' => $store->status === 'active' ? 'connected' : 'disconnected',
            ])
            ->values()
            ->all();

        $summary['ad_accounts'] = $tiktok ? [[
            'name' => $tiktok->advertiser_name ?: 'TikTok Ads',
            'status' => $tiktok->status === 'active' ? 'connected' : 'disconnected',
        ]] : [];

        $summary['payments'] = $user->payments()
            ->with('user')
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Payment $payment) => $this->paymentPayload($payment))
            ->values()
            ->all();

        $summary['audit'] = $this->audit($user->id, 100);

        return $summary;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function payments(): array
    {
        return Payment::query()
            ->with('user')
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Payment $payment) => $this->paymentPayload($payment))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function audit(?int $userId = null, int $limit = 500): array
    {
        $query = AdminAuditLog::query()->with(['actor', 'subject'])->orderByDesc('id');
        if ($userId) {
            $query->where('subject_user_id', $userId);
        }

        return $query
            ->limit($limit)
            ->get()
            ->map(fn (AdminAuditLog $log) => $this->auditPayload($log))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user, mixed $lastTracking): array
    {
        $subscription = $user->subscription;
        $plan = $subscription?->plan;
        $stores = $user->stores->sortBy('id')->values();
        $platforms = $stores
            ->map(fn ($store) => $store->platform === 'zid' ? 'zid' : 'salla')
            ->unique()
            ->values()
            ->all();
        $signedDays = $this->signedDays($subscription);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'store_name' => $stores->first()?->name,
            'platforms' => $platforms,
            'plan_id' => $plan?->id,
            'plan_name' => $plan?->name,
            'plan_slug' => $plan?->slug,
            'plan_duration_days' => $plan?->duration_days,
            'price' => (float) ($subscription->price ?? 0),
            'account_status' => $this->accountStatus($user),
            'subscription_status' => $this->subscriptionStatus($subscription),
            'created_at' => $user->created_at?->toIso8601String(),
            'starts_on' => $subscription?->starts_on?->toDateString(),
            'ends_on' => $subscription?->ends_on?->toDateString(),
            'days_remaining' => $signedDays === null ? null : max(0, $signedDays),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'last_tracking_at' => $lastTracking ? Carbon::parse($lastTracking)->toIso8601String() : null,
            'stores_count' => $stores->count(),
            'store_limit' => $subscription?->store_limit,
            'has_subscription' => $subscription !== null,
            'ads' => $user->tiktokConnection ? ['TikTok Ads'] : [],
            'connection' => $this->connection($stores),
            'pending_trial' => (bool) $subscription?->pending_trial,
            'admin_note' => (string) ($subscription->admin_note ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentPayload(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'user_id' => $payment->user_id,
            'user_name' => $payment->user?->name ?? '—',
            'amount' => (float) $payment->amount,
            'paid_on' => $payment->paid_on?->toDateString(),
            'method' => $payment->method,
            'reference' => $payment->reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function auditPayload(AdminAuditLog $log): array
    {
        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'actor_name' => $log->actor?->name ?? '—',
            'subject_id' => $log->subject_user_id,
            'subject_name' => $log->subject?->name,
            'action' => $log->action,
        ];
    }

    /**
     * @return Builder<User>
     */
    private function baseQuery(): Builder
    {
        $query = User::query()->with(['subscription.plan', 'stores', 'tiktokConnection'])->orderByDesc('id');
        $admins = array_values(array_filter(config('tatabu.admin_emails', [])));
        if ($admins !== []) {
            $query->whereNotIn('email', $admins);
        }

        return $query;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function trackingMap(): array
    {
        return DB::table('tracking_sessions')
            ->join('store_user', 'store_user.store_id', '=', 'tracking_sessions.store_id')
            ->groupBy('store_user.user_id')
            ->selectRaw('store_user.user_id as user_id, max(tracking_sessions.last_activity_at) as last_at')
            ->pluck('last_at', 'user_id')
            ->all();
    }

    private function accountStatus(User $user): string
    {
        if ($user->suspended_at) {
            return 'suspended';
        }

        if ($user->must_set_password) {
            return 'pending';
        }

        return 'active';
    }

    private function subscriptionStatus(?Subscription $subscription): string
    {
        if (! $subscription) {
            return 'none';
        }

        if ($subscription->pending_trial) {
            return 'pending_link';
        }

        if (! $subscription->plan_id) {
            return 'none';
        }

        if ($subscription->ends_on && $subscription->ends_on->toDateString() < today()->toDateString()) {
            return 'expired';
        }

        if ($subscription->plan?->slug === 'trial') {
            return 'trial';
        }

        return 'active';
    }

    private function signedDays(?Subscription $subscription): ?int
    {
        if (! $subscription?->ends_on) {
            return null;
        }

        return (int) round((strtotime($subscription->ends_on->toDateString()) - strtotime(today()->toDateString())) / 86400);
    }

    /**
     * @param  Collection<int, Store>  $stores
     */
    private function connection($stores): string
    {
        if ($stores->isEmpty()) {
            return 'disconnected';
        }

        return $stores->every(fn ($store) => $store->status === 'active') ? 'connected' : 'review';
    }
}
