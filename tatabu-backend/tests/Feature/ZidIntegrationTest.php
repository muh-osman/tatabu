<?php

namespace Tests\Feature;

use App\Mail\StoreClaimMail;
use App\Models\EventLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use App\Services\StoreClaimService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ZidIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const STORE_UUID = 'd297fb8b-c322-412e-a2f4-ffa96dc57022';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zid.client_id' => 'zid-client',
            'services.zid.client_secret' => 'zid-secret',
            'services.zid.redirect' => 'http://localhost/oauth/zid/callback',
            'services.zid.webhook_user' => 'zid-user',
            'services.zid.webhook_password' => 'zid-pass',
            'tatabu.frontend_url' => 'http://localhost:5173',
        ]);
    }

    public function test_market_install_creates_store_and_sends_claim_code(): void
    {
        Mail::fake();
        $this->fakeZid();

        $this->get('/oauth/zid/callback?code=install-code')
            ->assertRedirect('http://localhost:5173/settings/zid?connected=1');

        $store = Store::query()->where('external_store_id', self::STORE_UUID)->first();
        $this->assertNotNull($store);
        $this->assertSame('zid', $store->platform);
        $this->assertSame('متجر التجربة', $store->name);
        $this->assertSame('merchant@example.com', $store->merchant_email);
        $this->assertNotNull($store->claim_code_hash);
        $this->assertSame(0, $store->users()->count());
        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'external_product_id' => 'prod-1',
            'name' => 'سماعة',
        ]);

        Mail::assertSent(StoreClaimMail::class, fn (StoreClaimMail $mail) => $mail->hasTo('merchant@example.com'));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/v1/products')
                && $request->hasHeader('Store-Id', '10');
        });
    }

    public function test_dashboard_oauth_attaches_the_current_user(): void
    {
        Mail::fake();
        $this->fakeZid();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $url = $this->getJson('/api/integrations/zid/connect')->assertOk()->json('url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->get('/oauth/zid/callback?code=dash-code&state='.$query['state'])
            ->assertRedirect('http://localhost:5173/settings/zid?connected=1');

        $store = Store::query()->where('external_store_id', self::STORE_UUID)->firstOrFail();
        $this->assertTrue($store->users()->where('users.id', $user->id)->exists());
        $this->assertNull($store->claim_code_hash);
        Mail::assertNothingSent();
    }

    public function test_dashboard_oauth_does_not_transfer_a_store_owned_by_someone_else(): void
    {
        Mail::fake();
        $this->fakeZid();

        $owner = User::factory()->create();
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
        ]);
        $store->users()->attach($owner);

        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $url = $this->getJson('/api/integrations/zid/connect')->assertOk()->json('url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->get('/oauth/zid/callback?code=dash-code&state='.$query['state'])
            ->assertRedirect('http://localhost:5173/settings/zid?'.http_build_query([
                'error' => 'هذا المتجر مربوط بحساب آخر.',
            ]));

        $this->assertFalse($store->users()->where('users.id', $other->id)->exists());
        $this->assertTrue($store->users()->where('users.id', $owner->id)->exists());
    }

    public function test_claim_code_links_a_zid_store(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->zid()->create();
        $code = app(StoreClaimService::class)->issueCode($store);

        Sanctum::actingAs($user);
        $this->postJson('/api/integrations/zid/claim', ['code' => $code])->assertOk();

        $this->assertTrue($store->users()->where('users.id', $user->id)->exists());
    }

    public function test_order_webhook_stores_items_and_links_the_purchase_session(): void
    {
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
        ]);
        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => '003140e2-9d8e-462d-b823-373407746871',
            'name' => 'طقم سفر',
            'sku' => 'Z.217795.169603646831188',
            'price' => 199.56,
            'status' => 'published',
        ]);

        $visitor = Visitor::query()->create([
            'visitor_id' => (string) Str::uuid(),
            'store_id' => $store->id,
            'first_seen_at' => now()->subHour(),
        ]);
        $session = TrackingSession::query()->create([
            'session_id' => (string) Str::uuid(),
            'visitor_id' => $visitor->id,
            'store_id' => $store->id,
            'entry_url' => 'https://demo.zid.store/?utm_source=ad',
            'started_at' => now()->subMinutes(20),
            'last_activity_at' => now()->subMinutes(5),
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'purchase',
            'meta' => ['order_id' => '432480'],
            'occurred_at' => now()->subMinutes(5),
        ]);

        $this->withBasicAuth('zid-user', 'zid-pass')
            ->postJson('/api/webhooks/zid', $this->orderPayload())
            ->assertOk();

        $order = Order::query()->where('store_id', $store->id)->first();
        $this->assertNotNull($order);
        $this->assertSame('432480', $order->external_order_id);
        $this->assertSame('John Doe', $order->customer_name);
        $this->assertSame('966123456789', $order->phone);
        $this->assertEquals(201.86, (float) $order->total);
        $this->assertSame('new', $order->status);
        $this->assertSame($session->id, $order->tracking_session_id);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'external_product_id' => '003140e2-9d8e-462d-b823-373407746871',
            'sku' => 'Z.217795.169603646831188',
            'quantity' => 1,
        ]);
    }

    public function test_order_webhook_rejects_missing_basic_auth(): void
    {
        Store::factory()->zid()->create(['external_store_id' => self::STORE_UUID]);

        $this->postJson('/api/webhooks/zid', $this->orderPayload())->assertForbidden();
    }

    public function test_order_webhook_matches_numeric_zid_store_id(): void
    {
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
            'zid_store_id' => 3219000,
        ]);

        $payload = $this->orderPayload();
        $payload['store_id'] = 3219000;

        $this->withBasicAuth('zid-user', 'zid-pass')
            ->postJson('/api/webhooks/zid', $payload)
            ->assertOk()
            ->assertSee('OK');

        $this->assertDatabaseHas('orders', [
            'store_id' => $store->id,
            'external_order_id' => '432480',
            'customer_name' => 'John Doe',
        ]);
    }

    public function test_order_webhook_accepts_order_fields_at_root(): void
    {
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
            'zid_store_id' => 3219000,
        ]);

        $payload = $this->orderPayload()['data'];
        $payload['event'] = 'order.create';
        $payload['store_id'] = 3219000;

        $this->withBasicAuth('zid-user', 'zid-pass')
            ->postJson('/api/webhooks/zid', $payload)
            ->assertOk()
            ->assertSee('OK');

        $this->assertDatabaseHas('orders', [
            'store_id' => $store->id,
            'external_order_id' => '432480',
        ]);
    }

    public function test_product_webhook_upserts_and_delete_keeps_the_row(): void
    {
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
        ]);

        $this->withBasicAuth('zid-user', 'zid-pass')->postJson('/api/webhooks/zid', [
            'event' => 'product.update',
            'store_id' => self::STORE_UUID,
            'data' => [
                'id' => 'prod-9',
                'name' => ['ar' => 'سماعة', 'en' => 'Headphones'],
                'sku' => 'SKU-9',
                'price' => 100,
                'currency' => 'SAR',
                'html_url' => 'https://demo.zid.store/products/headphones',
                'is_published' => true,
                'images' => [],
                'quantity' => 4,
                'cost' => 12.5,
                'categories' => [['name' => ['ar' => 'سماعات']]],
                'short_description' => ['ar' => '<p>وصف السماعة</p>'],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'external_product_id' => 'prod-9',
            'name' => 'سماعة',
            'status' => 'published',
            'inventory_quantity' => 4,
            'category_name' => 'سماعات',
            'has_description' => true,
        ]);
        $this->assertEquals(12.5, (float) Product::query()->where('external_product_id', 'prod-9')->value('cost'));

        $this->withBasicAuth('zid-user', 'zid-pass')->postJson('/api/webhooks/zid', [
            'event' => 'product.delete',
            'store_id' => self::STORE_UUID,
            'data' => ['id' => 'prod-9'],
        ])->assertOk();

        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'external_product_id' => 'prod-9',
            'status' => 'deleted',
        ]);
    }

    public function test_uninstall_marks_the_store_inactive(): void
    {
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
            'status' => 'active',
        ]);

        $this->postJson('/api/webhooks/zid', [
            'event_name' => 'app.market.application.uninstall',
            'store_uuid' => self::STORE_UUID,
            'status' => 'uninstall',
        ])->assertOk();

        $this->assertSame('inactive', $store->fresh()->status);
    }

    public function test_collect_accepts_zid_store_and_matches_domain_without_an_id(): void
    {
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
            'domain' => 'https://demo.zid.store',
            'status' => 'active',
        ]);
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'platform' => 'zid',
            'external_store_id' => self::STORE_UUID,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.zid.store/?utm_source=test',
            'type' => 'page_view',
        ])->assertOk();

        $this->assertDatabaseHas('tracking_sessions', [
            'store_id' => $store->id,
            'entry_url' => 'https://demo.zid.store/?utm_source=test',
        ]);

        $this->postJson('/api/collect', [
            'platform' => 'zid',
            'visitor_id' => (string) Str::uuid(),
            'url' => 'https://demo.zid.store/products/headphones',
            'type' => 'page_view',
        ])->assertOk();
    }

    public function test_collect_rejects_a_foreign_zid_origin_outside_testing_rules(): void
    {
        $store = Store::factory()->zid()->create([
            'external_store_id' => self::STORE_UUID,
            'domain' => 'https://demo.zid.store',
            'status' => 'active',
        ]);

        $this->app['env'] = 'production';

        $this->postJson('/api/collect', [
            'platform' => 'zid',
            'external_store_id' => self::STORE_UUID,
            'visitor_id' => (string) Str::uuid(),
            'url' => 'https://demo.zid.store/',
            'type' => 'page_view',
        ], ['Origin' => 'https://evil.example'])->assertForbidden();

        $this->assertSame(0, $store->trackingSessions()->count());
    }

    public function test_collect_cors_allows_zid_storefront_and_saved_domain(): void
    {
        Store::factory()->zid()->create([
            'domain' => 'https://shop.example.com',
            'status' => 'active',
        ]);

        $zid = $this->call('OPTIONS', '/api/collect', [], [], [], [
            'HTTP_ORIGIN' => 'https://demo.zid.store',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ]);
        $zid->assertNoContent();
        $zid->assertHeader('Access-Control-Allow-Origin', 'https://demo.zid.store');

        $custom = $this->call('OPTIONS', '/api/collect', [], [], [], [
            'HTTP_ORIGIN' => 'https://shop.example.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ]);
        $custom->assertNoContent();
        $custom->assertHeader('Access-Control-Allow-Origin', 'https://shop.example.com');
    }

    public function test_products_endpoint_returns_view_cart_and_purchase_counts(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->zid()->create();
        $store->users()->attach($user);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'prod-1',
            'name' => 'سماعة',
            'sku' => 'SKU-1',
            'price' => 100,
            'status' => 'published',
        ]);

        $visitor = Visitor::query()->create([
            'visitor_id' => (string) Str::uuid(),
            'store_id' => $store->id,
            'first_seen_at' => now()->subDay(),
        ]);
        $session = TrackingSession::query()->create([
            'session_id' => (string) Str::uuid(),
            'visitor_id' => $visitor->id,
            'store_id' => $store->id,
            'entry_url' => 'https://demo.zid.store/?utm_source=tiktok',
            'started_at' => now()->subHour(),
            'last_activity_at' => now()->subMinutes(10),
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'product_view',
            'meta' => ['product_id' => 'prod-1'],
            'occurred_at' => now()->subMinutes(30),
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'scroll_50',
            'meta' => null,
            'occurred_at' => now()->subMinutes(29),
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'add_to_cart',
            'meta' => ['product_id' => 'prod-1'],
            'occurred_at' => now()->subMinutes(20),
        ]);

        $order = Order::query()->create([
            'store_id' => $store->id,
            'external_order_id' => '900',
            'tracking_session_id' => $session->id,
            'visitor_id' => $visitor->id,
            'total' => 100,
            'ordered_at' => now()->subMinutes(10),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'external_product_id' => 'prod-1',
            'name' => 'سماعة',
            'quantity' => 2,
            'unit_price' => 50,
            'total' => 100,
        ]);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products', ['X-Store-Id' => $store->id]);

        $response->assertOk();
        $row = $response->json('data.0');
        $this->assertSame('سماعة', $row['name']);
        $this->assertSame(1, $row['visits']);
        $this->assertSame(1, $row['unique_visitors']);
        $this->assertSame(1, $row['add_to_cart']);
        $this->assertSame(2, $row['quantity_sold']);
        $this->assertEquals(100, $row['sales']);
        $this->assertSame(1, $row['buyers']);
    }

    private function fakeZid(): void
    {
        Http::fake([
            'https://oauth.zid.sa/*' => Http::response([
                'access_token' => 'manager-token',
                'Authorization' => 'auth-token',
                'refresh_token' => 'refresh-token',
                'expires_in' => 31536000,
            ]),
            'https://api.zid.sa/v1/managers/account/profile' => Http::response([
                'user' => [
                    'email' => 'merchant@example.com',
                    'store' => [
                        'id' => 10,
                        'uuid' => self::STORE_UUID,
                        'title' => 'متجر التجربة',
                        'url' => 'https://demo.zid.store',
                    ],
                ],
            ]),
            'https://api.zid.sa/v1/products*' => Http::response([
                'results' => [[
                    'id' => 'prod-1',
                    'name' => ['ar' => 'سماعة', 'en' => 'Headphones'],
                    'sku' => 'SKU-1',
                    'price' => 100,
                    'currency' => 'SAR',
                    'html_url' => 'https://demo.zid.store/products/headphones',
                    'is_published' => true,
                    'images' => [],
                ]],
                'next' => null,
                'count' => 1,
            ]),
            'https://api.zid.sa/*' => Http::response(['status' => 'ok'], 201),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(): array
    {
        return [
            'event' => 'order.create',
            'store_id' => self::STORE_UUID,
            'data' => [
                'id' => 432480,
                'code' => 'AbCdEfGhIj',
                'order_status' => ['name' => 'جديد', 'code' => 'new'],
                'customer' => [
                    'id' => 1441,
                    'name' => 'John Doe',
                    'email' => 'test@mail.com',
                    'mobile' => '966123456789',
                ],
                'order_total' => '201.86',
                'created_at' => '2026-01-26 10:21:08',
                'products' => [[
                    'id' => '003140e2-9d8e-462d-b823-373407746871',
                    'name' => 'طقم سفر للحواجب سوبرستار من بنفت',
                    'sku' => 'Z.217795.169603646831188',
                    'quantity' => 1,
                    'price' => 199.56,
                    'total' => 199.56,
                ]],
            ],
        ];
    }
}
