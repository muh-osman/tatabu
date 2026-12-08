<?php

namespace Tests\Feature;

use App\Mail\StoreClaimMail;
use App\Models\Store;
use App\Models\User;
use App\Services\SallaClaimService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SallaClaimTest extends TestCase
{
    use RefreshDatabase;

    public function test_claim_requires_code(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();

        Sanctum::actingAs($user);
        $this->postJson('/api/integrations/salla/claim', [
            'store_id' => $store->id,
        ])->assertUnprocessable();

        $this->assertSame(0, $store->users()->count());
    }

    public function test_user_can_claim_store_with_code(): void
    {
        $user = User::factory()->create(['email' => 'dashboard@example.com']);
        $store = Store::factory()->create([
            'merchant_email' => 'salla-merchant@example.com',
        ]);
        $code = app(SallaClaimService::class)->issueCode($store);

        Sanctum::actingAs($user);
        $this->postJson('/api/integrations/salla/claim', [
            'code' => $code,
        ])
            ->assertOk();

        $this->assertTrue($store->users()->where('users.id', $user->id)->exists());
    }

    public function test_user_can_claim_a_second_store(): void
    {
        $user = User::factory()->create();
        $first = Store::factory()->create();
        $first->users()->attach($user);

        $second = Store::factory()->create();
        $code = app(SallaClaimService::class)->issueCode($second);

        Sanctum::actingAs($user);
        $this->postJson('/api/integrations/salla/claim', [
            'code' => $code,
        ])->assertOk();

        $this->assertTrue($first->users()->where('users.id', $user->id)->exists());
        $this->assertTrue($second->users()->where('users.id', $user->id)->exists());
        $this->assertSame(2, $user->stores()->count());
    }

    public function test_expired_claim_code_is_rejected(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $code = app(SallaClaimService::class)->issueCode($store);
        $store->forceFill(['claim_code_expires_at' => now()->subMinute()])->save();

        Sanctum::actingAs($user);
        $this->postJson('/api/integrations/salla/claim', [
            'code' => $code,
        ])
            ->assertUnprocessable();

        $this->assertSame(0, $store->users()->count());
    }

    public function test_status_does_not_list_unclaimed_stores(): void
    {
        $user = User::factory()->create(['email' => 'match@example.com']);
        Store::factory()->create(['merchant_email' => 'match@example.com']);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/integrations/salla');

        $response->assertOk();
        $this->assertArrayNotHasKey('claimable', $response->json());
    }

    public function test_send_claim_code_emails_salla_merchant_only(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email' => 'dashboard@example.com']);
        $store = Store::factory()->create([
            'salla_store_id' => 4242,
            'merchant_email' => 'salla-merchant@example.com',
        ]);

        Sanctum::actingAs($user);
        $this->postJson('/api/integrations/salla/send-claim-code', [
            'salla_store_id' => 4242,
        ])
            ->assertOk();

        Mail::assertSent(StoreClaimMail::class, fn (StoreClaimMail $mail) => $mail->hasTo('salla-merchant@example.com'));
        $store->refresh();
        $this->assertNotNull($store->claim_code_hash);
    }
}
