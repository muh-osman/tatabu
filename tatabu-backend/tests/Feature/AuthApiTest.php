<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_access_dashboard(): void
    {
        $user = User::factory()->create([
            'email' => 'test@tatabu.io',
            'password' => bcrypt('secret123'),
        ]);

        $store = Store::factory()->create();
        $store->users()->attach($user);

        $login = $this->postJson('/api/login', [
            'email' => 'test@tatabu.io',
            'password' => 'secret123',
        ]);

        $login->assertOk()->assertJsonStructure(['token', 'user']);

        $token = $login->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Store-Id', (string) $store->id)
            ->getJson('/api/orders')
            ->assertOk();
    }

    public function test_user_can_register_and_gets_empty_stores(): void
    {
        $response = $this->postJson('/api/register', [
            'email' => 'new@tatabu.io',
            'password' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'new@tatabu.io')
            ->assertJsonPath('user.stores', [])
            ->assertJsonStructure(['token', 'user']);

        $this->assertDatabaseHas('users', [
            'email' => 'new@tatabu.io',
            'name' => 'new',
            'must_set_password' => false,
        ]);
    }

    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@tatabu.io']);

        $this->postJson('/api/register', [
            'email' => 'taken@tatabu.io',
            'password' => 'secret123',
        ])->assertUnprocessable();
    }

    public function test_register_requires_minimum_password_length(): void
    {
        $this->postJson('/api/register', [
            'email' => 'short@tatabu.io',
            'password' => 'secret',
        ])->assertUnprocessable();
    }

    public function test_orders_return_conflict_when_user_has_no_store(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('dashboard')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/orders')
            ->assertStatus(409);
    }

    public function test_admin_login_returns_all_stores_and_can_read_any_store(): void
    {
        $merchant = User::factory()->create();
        $storeA = Store::factory()->create(['name' => 'متجر أ']);
        $storeB = Store::factory()->create(['name' => 'متجر ب']);
        $storeA->users()->attach($merchant);

        $login = $this->postJson('/api/login', [
            'email' => 'admin@tatabu.io',
            'password' => 'password',
        ]);

        $login->assertOk()
            ->assertJsonPath('user.email', 'admin@tatabu.io')
            ->assertJsonPath('user.is_admin', true);

        $storeIds = collect($login->json('user.stores'))->pluck('id');
        $this->assertTrue($storeIds->contains($storeA->id));
        $this->assertTrue($storeIds->contains($storeB->id));

        $token = $login->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Store-Id', (string) $storeB->id)
            ->getJson('/api/orders')
            ->assertOk();
    }

    public function test_merchant_cannot_access_another_store(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $store = Store::factory()->create();
        $otherStore = Store::factory()->create();
        $store->users()->attach($owner);
        $otherStore->users()->attach($other);

        $token = $other->createToken('dashboard')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Store-Id', (string) $store->id)
            ->getJson('/api/orders')
            ->assertForbidden();
    }
}
