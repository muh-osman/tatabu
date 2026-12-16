<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_cannot_open_billing(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/admin/subscribers')->assertForbidden();
        $this->getJson('/api/admin/plans')->assertForbidden();
        $this->getJson('/api/admin/payments')->assertForbidden();
        $this->getJson('/api/admin/audit')->assertForbidden();
    }

    public function test_admin_manages_subscribers_plans_and_payments(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/admin/plans')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'trial'])
            ->assertJsonFragment(['slug' => 'basic'])
            ->assertJsonFragment(['slug' => 'pro']);

        $plan = Plan::query()->where('slug', 'basic')->firstOrFail();
        $start = now()->toDateString();
        $end = now()->addDays(20)->toDateString();

        $created = $this->postJson('/api/admin/subscribers', [
            'name' => 'مشترك التجربة',
            'email' => 'subscriber@example.com',
            'phone' => '0500000000',
            'plan_id' => $plan->id,
            'price' => 150,
            'starts_on' => $start,
            'ends_on' => $end,
            'store_limit' => 1,
            'pending_trial' => false,
            'account_status' => 'active',
            'note' => 'ملاحظة',
            'invite' => false,
        ])->assertCreated()
            ->assertJsonPath('data.email', 'subscriber@example.com')
            ->assertJsonPath('data.subscription_status', 'active')
            ->assertJsonPath('data.account_status', 'active');

        $userId = $created->json('data.id');

        $this->getJson('/api/admin/subscribers')
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.active', 1)
            ->assertJsonFragment(['email' => 'subscriber@example.com']);

        $emails = collect($this->getJson('/api/admin/subscribers')->json('data'))->pluck('email');
        $this->assertFalse($emails->contains('admin@tatabu.io'));

        $this->patchJson('/api/admin/plans/'.$plan->id, [
            'name' => 'الأساسية',
            'price' => 299,
            'duration_days' => 30,
            'store_limit' => 1,
            'features' => 'رحلة العميل، الزيارات، أداء المنتجات',
            'enabled' => true,
        ])->assertOk();

        $user = User::query()->findOrFail($userId);
        $this->assertEquals(150.0, (float) $user->subscription->price);
        $this->assertEquals(299.0, (float) $plan->fresh()->price);

        $this->postJson('/api/admin/payments', [
            'user_id' => $userId,
            'amount' => 150,
            'paid_on' => $start,
            'method' => 'bank',
            'reference' => 'REF-1',
        ])->assertCreated()
            ->assertJsonPath('data.amount', 150);

        $this->assertSame($end, $user->subscription()->first()->ends_on->toDateString());

        $this->getJson('/api/admin/audit')
            ->assertOk()
            ->assertJsonFragment(['action' => 'create_account'])
            ->assertJsonFragment(['action' => 'save_plan:الأساسية'])
            ->assertJsonFragment(['action' => 'record_payment:150.00']);
    }

    public function test_suspend_blocks_login_and_revokes_tokens(): void
    {
        $merchant = User::factory()->create([
            'email' => 'merchant@example.com',
            'password' => bcrypt('secret123'),
        ]);
        $merchant->createToken('dashboard');

        Sanctum::actingAs($this->admin());
        $this->postJson('/api/admin/subscribers/'.$merchant->id.'/suspend')
            ->assertOk()
            ->assertJsonPath('data.account_status', 'suspended');

        $this->assertNotNull($merchant->fresh()->suspended_at);
        $this->assertSame(0, $merchant->tokens()->count());

        $this->postJson('/api/login', [
            'email' => 'merchant@example.com',
            'password' => 'secret123',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'هذا الحساب موقوف.');
    }

    public function test_duplicate_email_and_store_limit_are_rejected(): void
    {
        Sanctum::actingAs($this->admin());

        User::factory()->create(['email' => 'taken@example.com']);
        $plan = Plan::query()->where('slug', 'basic')->firstOrFail();

        $this->postJson('/api/admin/subscribers', $this->subscriberPayload($plan, [
            'email' => 'taken@example.com',
        ]))->assertUnprocessable();

        $user = User::factory()->create(['email' => 'limited@example.com']);
        $user->stores()->attach([
            Store::factory()->create()->id,
            Store::factory()->create()->id,
        ]);

        $this->patchJson('/api/admin/subscribers/'.$user->id, $this->subscriberPayload($plan, [
            'name' => $user->name,
            'email' => $user->email,
            'store_limit' => 1,
        ]))->assertUnprocessable()
            ->assertJsonPath('errors.store_limit.0', 'الحد أقل من المتاجر المرتبطة');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function subscriberPayload(Plan $plan, array $overrides = []): array
    {
        return array_merge([
            'name' => 'مشترك',
            'email' => 'new-subscriber@example.com',
            'phone' => null,
            'plan_id' => $plan->id,
            'price' => 199,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(30)->toDateString(),
            'store_limit' => 2,
            'pending_trial' => false,
            'account_status' => 'active',
            'note' => '',
            'invite' => false,
        ], $overrides);
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@tatabu.io')->firstOrFail();
    }
}
