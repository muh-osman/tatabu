<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Tracking\SessionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CollectApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_collect_records_page_view_and_session(): void
    {
        $store = Store::factory()->create([
            'salla_store_id' => 12345,
            'status' => 'active',
        ]);

        $visitorId = (string) Str::uuid();

        $response = $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/?utm_source=test',
            'title' => 'صفحة التجربة',
            'type' => 'page_view',
        ]);

        $response->assertOk()->assertJsonStructure(['ok', 'session_id', 'visitor_id']);

        $this->assertDatabaseHas('visitors', [
            'visitor_id' => $visitorId,
            'store_id' => $store->id,
        ]);

        $this->assertDatabaseHas('tracking_sessions', [
            'store_id' => $store->id,
            'entry_url' => 'https://demo.salla.sa/?utm_source=test',
        ]);

        $this->assertDatabaseHas('page_views', [
            'url' => 'https://demo.salla.sa/?utm_source=test',
            'title' => 'صفحة التجربة',
        ]);
    }

    public function test_collect_cors_allows_salla_storefront_with_credentials(): void
    {
        $response = $this->call(
            'OPTIONS',
            '/api/collect',
            [],
            [],
            [],
            [
                'HTTP_ORIGIN' => 'https://demostore.salla.sa',
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
                'HTTP_ACCESS_CONTROL_REQUEST_CREDENTIALS' => 'true',
            ]
        );

        $response->assertNoContent();
        $response->assertHeader('Access-Control-Allow-Origin', 'https://demostore.salla.sa');
        $response->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_new_session_after_30_minutes_inactivity(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 999, 'status' => 'active']);
        $visitorId = (string) Str::uuid();
        $resolver = app(SessionResolver::class);

        $first = $resolver->resolve($store, $visitorId, 'https://demo.salla.sa/a', now()->subMinutes(35));
        $resolver->recordPageView($first['session'], 'https://demo.salla.sa/a', now()->subMinutes(35));

        $second = $resolver->resolve($store, $visitorId, 'https://demo.salla.sa/b', now());

        $this->assertNotEquals($first['session']->id, $second['session']->id);
        $this->assertEquals('https://demo.salla.sa/b', $second['session']->entry_url);
    }

    public function test_identity_and_session_end_do_not_open_sessions(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 321, 'status' => 'active']);
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'customer_id' => '501',
            'url' => 'https://demo.salla.sa/cart',
            'type' => 'identity',
        ])->assertOk()->assertJsonPath('session_id', null);

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/checkout',
            'type' => 'session_end',
        ])->assertOk()->assertJsonPath('session_id', null);

        $this->assertDatabaseCount('tracking_sessions', 0);
        $this->assertDatabaseHas('visitors', [
            'visitor_id' => $visitorId,
            'last_customer_id' => '501',
        ]);

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/products/car',
            'type' => 'page_view',
        ])->assertOk();

        $this->assertDatabaseCount('tracking_sessions', 1);
        $this->assertDatabaseHas('tracking_sessions', [
            'entry_url' => 'https://demo.salla.sa/products/car',
            'customer_id' => '501',
        ]);
    }

    public function test_identity_and_session_end_reuse_the_open_session(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 322, 'status' => 'active']);
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/products/car?utm_source=tiktok',
            'type' => 'page_view',
        ])->assertOk();

        $sessionId = Visitor::query()->where('visitor_id', $visitorId)->firstOrFail()
            ->trackingSessions()->value('session_id');

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'customer_id' => '777',
            'url' => 'https://demo.salla.sa/cart',
            'type' => 'identity',
        ])->assertOk()->assertJsonPath('session_id', $sessionId);

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/checkout',
            'type' => 'session_end',
        ])->assertOk()->assertJsonPath('session_id', $sessionId);

        $this->assertDatabaseCount('tracking_sessions', 1);
        $this->assertDatabaseHas('tracking_sessions', [
            'session_id' => $sessionId,
            'entry_url' => 'https://demo.salla.sa/products/car?utm_source=tiktok',
            'customer_id' => '777',
        ]);
    }

    public function test_session_end_after_timeout_does_not_open_a_cart_session(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 323, 'status' => 'active']);
        $visitorId = (string) Str::uuid();
        $resolver = app(SessionResolver::class);

        $first = $resolver->resolve($store, $visitorId, 'https://demo.salla.sa/products/car', now()->subMinutes(40));
        $resolver->recordPageView($first['session'], 'https://demo.salla.sa/products/car', now()->subMinutes(40));

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/cart',
            'type' => 'session_end',
            'timestamp' => now()->toIso8601String(),
        ])->assertOk()->assertJsonPath('session_id', null);

        $this->assertDatabaseCount('tracking_sessions', 1);
        $this->assertNotNull($first['session']->fresh()->ended_at);
        $this->assertSame('https://demo.salla.sa/products/car', $first['session']->fresh()->entry_url);
    }

    public function test_cart_events_stay_on_the_landing_session(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 324, 'status' => 'active']);
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/products/car',
            'type' => 'page_view',
        ])->assertOk();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/cart',
            'type' => 'event',
            'event_type' => 'checkout_reached',
        ])->assertOk();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/cart',
            'type' => 'page_view',
        ])->assertOk();

        $this->assertDatabaseCount('tracking_sessions', 1);
        $this->assertDatabaseHas('tracking_sessions', [
            'entry_url' => 'https://demo.salla.sa/products/car',
        ]);
        $this->assertDatabaseHas('event_logs', [
            'type' => 'checkout_reached',
        ]);
        $this->assertDatabaseHas('page_views', [
            'url' => 'https://demo.salla.sa/cart',
        ]);
    }

    public function test_first_page_view_replaces_an_internal_event_entry_url(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 327, 'status' => 'active']);
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/cart',
            'type' => 'event',
            'event_type' => 'checkout_reached',
        ])->assertOk();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/products/car?utm_source=google',
            'type' => 'page_view',
            'referrer' => 'https://www.google.com/',
        ])->assertOk();

        $this->assertDatabaseCount('tracking_sessions', 1);
        $this->assertDatabaseHas('tracking_sessions', [
            'entry_url' => 'https://demo.salla.sa/products/car?utm_source=google',
        ]);
        $this->assertDatabaseHas('event_logs', [
            'type' => 'checkout_reached',
        ]);
        $this->assertDatabaseHas('page_views', [
            'url' => 'https://demo.salla.sa/products/car?utm_source=google',
        ]);
    }

    public function test_repeated_page_views_reuse_one_open_session(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 325, 'status' => 'active']);
        $visitorId = (string) Str::uuid();
        $resolver = app(SessionResolver::class);

        $first = $resolver->resolve($store, $visitorId, 'https://demo.salla.sa/a');
        $second = $resolver->resolve($store, $visitorId, 'https://demo.salla.sa/a');

        $this->assertSame($first['session']->id, $second['session']->id);
        $this->assertDatabaseCount('tracking_sessions', 1);
    }

    public function test_late_lcp_updates_the_open_page_view(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 326, 'status' => 'active']);
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/products/car',
            'title' => 'سيارة',
            'type' => 'page_view',
        ])->assertOk();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/products/car',
            'title' => 'سيارة',
            'type' => 'page_view',
            'lcp_ms' => 1800,
        ])->assertOk();

        $this->assertDatabaseCount('page_views', 1);
        $this->assertDatabaseHas('page_views', [
            'url' => 'https://demo.salla.sa/products/car',
            'lcp_ms' => 1800,
        ]);
    }
}
