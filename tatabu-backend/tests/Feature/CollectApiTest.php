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
}
