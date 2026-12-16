<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Admin\SubscriberDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminBillingController extends Controller
{
    public function __construct(
        private SubscriberDirectory $directory,
        private AdminAuditLogger $audit,
    ) {}

    public function subscribers(Request $request): JsonResponse
    {
        $all = $this->directory->all();
        $filtered = $this->directory->filter($all, [
            'q' => (string) $request->input('q', ''),
            'status' => (string) $request->input('status', 'all'),
            'platform' => (string) $request->input('platform', 'all'),
            'account' => (string) $request->input('account', 'all'),
            'sort' => (string) $request->input('sort', 'new'),
        ]);

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $total = count($filtered);
        $last = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $last);

        return response()->json([
            'stats' => $this->directory->stats($all),
            'data' => array_values(array_slice($filtered, ($page - 1) * $perPage, $perPage)),
            'current_page' => $page,
            'last_page' => $last,
            'total' => $total,
            'per_page' => $perPage,
        ]);
    }

    public function storeSubscriber(Request $request): JsonResponse
    {
        $data = $this->validateSubscriber($request);
        $this->rejectAdminEmail($data['email']);

        $user = DB::transaction(function () use ($request, $data) {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => Str::random(40),
                'must_set_password' => false,
            ]);
            $this->syncAccount($user, $data['account_status']);
            $this->syncSubscription($user, $data);
            $this->audit->log(
                $request->user(),
                $user,
                $data['invite'] ? 'create_account_invite' : 'create_account',
            );

            return $user;
        });

        return response()->json(['data' => $this->directory->detail($user)], 201);
    }

    public function showSubscriber(User $user): JsonResponse
    {
        return response()->json(['data' => $this->directory->detail($this->subscriber($user))]);
    }

    public function updateSubscriber(Request $request, User $user): JsonResponse
    {
        $user = $this->subscriber($user);
        $data = $this->validateSubscriber($request, $user);
        $this->rejectAdminEmail($data['email']);

        DB::transaction(function () use ($request, $user, $data) {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
            ])->save();
            $this->syncAccount($user, $data['account_status']);
            $this->syncSubscription($user, $data);
            $this->audit->log($request->user(), $user, 'update_account');
        });

        return response()->json(['data' => $this->directory->detail($user->fresh())]);
    }

    public function suspend(Request $request, User $user): JsonResponse
    {
        $user = $this->subscriber($user);

        if ($user->suspended_at) {
            $user->forceFill(['suspended_at' => null])->save();
            $action = 'reactivate';
        } else {
            $user->forceFill(['suspended_at' => now()])->save();
            $user->tokens()->delete();
            $action = 'suspend';
        }

        $this->audit->log($request->user(), $user, $action);

        return response()->json(['data' => $this->directory->detail($user)]);
    }

    public function extend(Request $request, User $user): JsonResponse
    {
        $user = $this->subscriber($user);
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        $subscription = $user->subscription;
        if (! $subscription || ! $subscription->plan_id || $subscription->pending_trial) {
            return response()->json(['message' => 'حدد اشتراكًا فعالًا أو ابدأ التجربة بالربط أولًا'], 422);
        }

        $base = $subscription->ends_on && $subscription->ends_on->toDateString() >= today()->toDateString()
            ? $subscription->ends_on->copy()
            : today();
        $subscription->ends_on = $base->addDays((int) $data['days']);
        $subscription->save();
        $this->audit->log($request->user(), $user, 'extend:'.$data['days']);

        return response()->json(['data' => $this->directory->detail($user)]);
    }

    public function price(Request $request, User $user): JsonResponse
    {
        $user = $this->subscriber($user);
        $data = $request->validate([
            'price' => ['required', 'numeric', 'min:0'],
        ]);

        $subscription = $user->subscription()->firstOrCreate(
            ['user_id' => $user->id],
            ['price' => 0, 'pending_trial' => false],
        );
        $subscription->price = round((float) $data['price'], 2);
        $subscription->save();
        $this->audit->log($request->user(), $user, 'set_price:'.$subscription->price);

        return response()->json(['data' => $this->directory->detail($user)]);
    }

    public function note(Request $request, User $user): JsonResponse
    {
        $user = $this->subscriber($user);
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:5000'],
        ]);

        $subscription = $user->subscription()->firstOrCreate(
            ['user_id' => $user->id],
            ['price' => 0, 'pending_trial' => false],
        );
        $subscription->admin_note = $data['note'] ?? '';
        $subscription->save();
        $this->audit->log($request->user(), $user, 'update_note');

        return response()->json(['data' => $this->directory->detail($user)]);
    }

    public function invite(Request $request, User $user): JsonResponse
    {
        $user = $this->subscriber($user);
        $this->audit->log($request->user(), $user, 'invite');

        return response()->json(['ok' => true]);
    }

    public function linkNote(Request $request, User $user): JsonResponse
    {
        $user = $this->subscriber($user);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['store', 'ad'])],
            'name' => ['required', 'string', 'max:120'],
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'أدخل الاسم']);
        }

        $action = $data['kind'] === 'store' ? 'note_store_link:'.$name : 'note_ad_link:'.$name;
        $this->audit->log($request->user(), $user, $action);

        return response()->json(['ok' => true]);
    }

    public function plans(): JsonResponse
    {
        $plans = Plan::query()
            ->withCount('subscriptions as subscribers_count')
            ->orderBy('id')
            ->get()
            ->map(fn (Plan $plan) => $this->planPayload($plan));

        return response()->json(['data' => $plans]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $data = $this->validatePlan($request);
        $plan = Plan::query()->create([
            ...$data,
            'slug' => $this->uniqueSlug(),
        ]);
        $this->audit->log($request->user(), null, 'save_plan:'.$plan->name);

        return response()->json(['data' => $this->planPayload($plan)], 201);
    }

    public function updatePlan(Request $request, Plan $plan): JsonResponse
    {
        $plan->fill($this->validatePlan($request))->save();
        $this->audit->log($request->user(), null, 'save_plan:'.$plan->name);

        return response()->json(['data' => $this->planPayload($plan->fresh())]);
    }

    public function payments(): JsonResponse
    {
        $subscribers = $this->directory->all();
        $payments = $this->directory->payments();

        return response()->json([
            'stats' => [
                'total_amount' => round(array_sum(array_column($payments, 'amount')), 2),
                'count' => count($payments),
                'ending_soon' => $this->directory->stats($subscribers)['ending_soon'],
            ],
            'subscriptions' => $subscribers,
            'payments' => $payments,
        ]);
    }

    public function storePayment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_on' => ['required', 'date'],
            'method' => ['required', Rule::in(['bank', 'card', 'other'])],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $this->subscriber(User::query()->findOrFail($data['user_id']));

        $payment = Payment::query()->create([
            'user_id' => $user->id,
            'amount' => round((float) $data['amount'], 2),
            'paid_on' => $data['paid_on'],
            'method' => $data['method'],
            'reference' => isset($data['reference']) && trim($data['reference']) !== '' ? trim($data['reference']) : null,
            'recorded_by' => $request->user()->id,
        ]);

        $this->audit->log($request->user(), $user, 'record_payment:'.$payment->amount);

        return response()->json(['data' => $this->directory->paymentPayload($payment->load('user'))], 201);
    }

    public function audit(Request $request): JsonResponse
    {
        $userId = $request->filled('user_id') ? $request->integer('user_id') : null;

        return response()->json(['data' => $this->directory->audit($userId)]);
    }

    private function subscriber(User $user): User
    {
        if ($user->isAdmin()) {
            abort(404);
        }

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSubscriber(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'price' => ['required', 'numeric', 'min:0'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date'],
            'store_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'pending_trial' => ['sometimes', 'boolean'],
            'account_status' => ['required', Rule::in(['active', 'pending', 'suspended'])],
            'note' => ['nullable', 'string', 'max:5000'],
            'invite' => ['sometimes', 'boolean'],
        ], [
            'email.unique' => 'البريد الإلكتروني مستخدم بالفعل',
            'name.required' => 'أدخل اسم المشترك',
        ]);

        $data['name'] = trim($data['name']);
        $data['email'] = trim($data['email']);
        $data['phone'] = isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null;
        $data['note'] = $data['note'] ?? '';
        $data['pending_trial'] = $request->boolean('pending_trial');
        $data['invite'] = $request->boolean('invite');
        $data['plan_id'] = $data['plan_id'] ?? null;
        $data['store_limit'] = $data['store_limit'] ?? null;
        $data['price'] = round((float) $data['price'], 2);
        $data['starts_on'] = empty($data['starts_on']) ? null : Carbon::parse($data['starts_on'])->toDateString();
        $data['ends_on'] = empty($data['ends_on']) ? null : Carbon::parse($data['ends_on'])->toDateString();

        if ($data['name'] === '') {
            throw ValidationException::withMessages(['name' => 'أدخل اسم المشترك']);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncSubscription(User $user, array $data): void
    {
        $user->loadCount('stores');
        $plan = $data['plan_id'] ? Plan::query()->find($data['plan_id']) : null;
        $pending = $plan
            && $plan->slug === 'trial'
            && $data['pending_trial']
            && $user->stores_count === 0;

        if ($plan && ! $pending && (! $data['starts_on'] || ! $data['ends_on'] || $data['ends_on'] <= $data['starts_on'])) {
            throw ValidationException::withMessages(['ends_on' => 'تحقق من تواريخ الاشتراك']);
        }

        if ($data['store_limit'] !== null && $data['store_limit'] < $user->stores_count) {
            throw ValidationException::withMessages(['store_limit' => 'الحد أقل من المتاجر المرتبطة']);
        }

        $user->subscription()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'plan_id' => $plan?->id,
                'price' => $data['price'],
                'starts_on' => ($pending || ! $plan) ? null : $data['starts_on'],
                'ends_on' => ($pending || ! $plan) ? null : $data['ends_on'],
                'store_limit' => $data['store_limit'],
                'pending_trial' => $pending,
                'admin_note' => $data['note'],
            ],
        );
    }

    private function syncAccount(User $user, string $status): void
    {
        if ($status === 'suspended') {
            if (! $user->suspended_at) {
                $user->forceFill(['suspended_at' => now()])->save();
                $user->tokens()->delete();
            }

            return;
        }

        $user->forceFill([
            'suspended_at' => null,
            'must_set_password' => $status === 'pending',
        ])->save();
    }

    private function rejectAdminEmail(string $email): void
    {
        $admins = array_map(fn ($item) => strtolower((string) $item), config('tatabu.admin_emails', []));
        if (in_array(strtolower($email), $admins, true)) {
            throw ValidationException::withMessages([
                'email' => 'لا يمكن استخدام بريد مدير النظام',
            ]);
        }
    }

    /**
     * @return array{name: string, price: float, duration_days: int, store_limit: int|null, features: string, enabled: bool}
     */
    private function validatePlan(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'store_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'features' => ['nullable', 'string', 'max:2000'],
            'enabled' => ['sometimes', 'boolean'],
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'أدخل اسم الباقة']);
        }

        return [
            'name' => $name,
            'price' => round((float) $data['price'], 2),
            'duration_days' => (int) $data['duration_days'],
            'store_limit' => $data['store_limit'] ?? null,
            'features' => $data['features'] ?? '',
            'enabled' => $request->boolean('enabled'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function planPayload(Plan $plan): array
    {
        $count = $plan->subscribers_count ?? $plan->subscriptions()->count();

        return [
            'id' => $plan->id,
            'slug' => $plan->slug,
            'name' => $plan->name,
            'price' => (float) $plan->price,
            'duration_days' => (int) $plan->duration_days,
            'store_limit' => $plan->store_limit,
            'features' => (string) ($plan->features ?? ''),
            'enabled' => (bool) $plan->enabled,
            'subscribers_count' => (int) $count,
        ];
    }

    private function uniqueSlug(): string
    {
        do {
            $slug = 'plan-'.Str::lower(Str::random(8));
        } while (Plan::query()->where('slug', $slug)->exists());

        return $slug;
    }
}
