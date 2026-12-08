<?php

namespace Tests\Feature;

use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebhookApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.salla.webhook_secret' => 'test-webhook-secret']);
    }

    public function test_webhook_rejects_missing_signature(): void
    {
        $response = $this->postJson('/api/webhooks/salla', [
            'event' => 'app.installed',
            'merchant' => 12345,
            'data' => ['id' => 12345],
        ]);

        $response->assertForbidden();
    }

    public function test_webhook_accepts_x_salla_signature(): void
    {
        Store::factory()->create([
            'salla_store_id' => 12345,
            'status' => 'inactive',
        ]);

        $payload = [
            'event' => 'app.installed',
            'merchant' => 12345,
            'data' => ['id' => 12345],
        ];

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $signature = hash_hmac('sha256', $body, 'test-webhook-secret');

        $response = $this->call(
            'POST',
            '/api/webhooks/salla',
            [],
            [],
            [],
            [
                'HTTP_X-Salla-Signature' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            $body
        );

        $response->assertOk();
        $this->assertDatabaseHas('stores', [
            'salla_store_id' => 12345,
            'status' => 'active',
        ]);
    }

    public function test_webhook_accepts_authorization_token(): void
    {
        Store::factory()->create([
            'salla_store_id' => 99999,
            'status' => 'inactive',
        ]);

        $response = $this->postJson('/api/webhooks/salla', [
            'event' => 'app.installed',
            'merchant' => 99999,
            'data' => ['id' => 99999],
        ], [
            'Authorization' => 'test-webhook-secret',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('stores', [
            'salla_store_id' => 99999,
            'status' => 'active',
        ]);
    }
}
