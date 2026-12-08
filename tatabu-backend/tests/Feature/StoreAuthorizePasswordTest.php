<?php

namespace Tests\Feature;

use App\Actions\App\StoreAuthorize;
use App\Http\Requests\WebhookRequest;
use App\Mail\PasswordSetupMail;
use App\Mail\StoreClaimMail;
use App\Models\Store;
use App\Models\User;
use App\Services\SallaAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Salla\OAuth2\Client\Provider\SallaUser;
use Tests\TestCase;

class StoreAuthorizePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_store_authorize_saves_store_without_creating_a_user(): void
    {
        Mail::fake();
        config(['services.salla.authorization_mode' => 'easy']);

        $this->runAuthorize(777, 'merchant-new@example.com', 'متجر الاختبار');

        $this->assertDatabaseMissing('users', [
            'email' => 'merchant-new@example.com',
        ]);
        $this->assertDatabaseHas('stores', [
            'salla_store_id' => 777,
            'name' => 'متجر الاختبار',
            'merchant_email' => 'merchant-new@example.com',
        ]);

        $store = Store::query()->where('salla_store_id', 777)->firstOrFail();
        $this->assertSame(0, $store->users()->count());
        $this->assertNotNull($store->claim_code_hash);
        $this->assertNotNull($store->claim_code_expires_at);

        Mail::assertSent(StoreClaimMail::class, fn (StoreClaimMail $mail) => $mail->hasTo('merchant-new@example.com'));
        Mail::assertNotSent(PasswordSetupMail::class);
    }

    public function test_store_authorize_does_not_reassign_a_claimed_store(): void
    {
        Mail::fake();
        config(['services.salla.authorization_mode' => 'easy']);

        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $store = Store::factory()->create([
            'salla_store_id' => 888,
            'merchant_email' => 'owner@example.com',
        ]);
        $store->users()->attach($owner);

        $this->runAuthorize(888, 'other@example.com', 'متجر موجود');

        $store->refresh();
        $this->assertTrue($store->users()->where('users.id', $owner->id)->exists());
        $this->assertSame(1, $store->users()->count());
        $this->assertNull($store->claim_code_hash);
        Mail::assertNothingSent();
    }

    private function runAuthorize(int $merchantId, string $email, string $storeName): void
    {
        $storeDetails = new SallaUser([
            'data' => [
                'id' => 555,
                'name' => 'Merchant Name',
                'email' => $email,
                'mobile' => '0500000000',
                'role' => 'user',
                'merchant' => [
                    'id' => $merchantId,
                    'name' => $storeName,
                    'domain' => 'https://shop.example.com',
                ],
            ],
        ]);

        $service = Mockery::mock(SallaAuthService::class);
        $service->shouldReceive('isEasyMode')->andReturn(true);
        $service->shouldReceive('getResourceOwner')->andReturn($storeDetails);
        $this->app->instance('salla.auth', $service);

        $request = WebhookRequest::create('/api/webhooks/salla', 'POST', [
            'event' => 'app.store.authorize',
            'merchant' => $merchantId,
            'data' => [
                'access_token' => 'access-token',
                'refresh_token' => 'refresh-token',
                'expires' => now()->addDay()->timestamp,
            ],
        ]);

        StoreAuthorize::make()->setRequest($request)->handle();
    }
}
