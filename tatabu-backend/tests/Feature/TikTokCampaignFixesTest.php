<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\ExternalTouch;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Store;
use App\Models\TiktokAdInsight;
use App\Models\TiktokCatalogItem;
use App\Models\TiktokConnection;
use App\Models\TiktokStoreBinding;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use App\Services\TikTok\TikTokTouchReprocessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TikTokCampaignFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_session_second_ad_does_not_take_the_first_sale(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDays(2));
        $this->touch($store, $session, 'c1', 'g1', 'a1', $session->started_at);
        $this->touch($store, $session, 'c2', 'g2', 'a2', $session->started_at->copy()->addMinutes(2), 'touch-b');
        $this->order($store, $session, 600, now()->subDay());
        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 100, 300, $from, $to);
        $this->insight($user, 'a2', 'c2', 'g2', 50, 200, $from, $to);

        $payload = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk()->json();
        $rows = collect($payload['data'])->keyBy('id');
        $this->assertEquals(600, $rows['c1']['sales']);
        $this->assertEquals(0, $rows['c2']['sales']);
        $this->assertEquals(600, $payload['summary']['sales']);
        $this->assertSame(1, $payload['summary']['orders']);
    }

    public function test_events_follow_the_active_touch_not_the_filtered_campaign(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subHours(3));
        $this->touch($store, $session, 'c1', 'g1', 'a1', $session->started_at);
        $this->touch($store, $session, 'c2', 'g2', 'a2', $session->started_at->copy()->addMinutes(2), 'touch-b');
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'add_to_cart',
            'occurred_at' => $session->started_at->copy()->addMinutes(3),
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'whatsapp_click',
            'occurred_at' => $session->started_at->copy()->addMinutes(4),
        ]);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 10, 100, $from, $to);
        $this->insight($user, 'a2', 'c2', 'g2', 10, 100, $from, $to);
        $rows = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->json('data'))->keyBy('id');
        $this->assertSame(0, $rows['c1']['add_to_cart']);
        $this->assertSame(1, $rows['c2']['add_to_cart']);
        $this->assertSame(0, $rows['c1']['whatsapp_clicks']);
        $this->assertSame(1, $rows['c2']['whatsapp_clicks']);
    }

    public function test_login_updates_touch_identity_and_keeps_the_sale(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $visitorId = (string) Str::uuid();
        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1',
            'type' => 'page_view',
        ])->assertOk();
        $touch = ExternalTouch::query()->firstOrFail();
        $oldIdentity = $touch->identity_id;
        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1',
            'type' => 'page_view',
            'customer_id' => '501',
        ])->assertOk();
        $touch->refresh();
        $this->assertNotSame($oldIdentity, $touch->identity_id);
        $session = TrackingSession::query()->firstOrFail();
        $this->assertSame($session->identity_id, $touch->identity_id);
        $this->order($store, $session, 350, now());
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 20, 50, $from, $to);
        $row = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->json('data'))->firstWhere('id', 'c1');
        $this->assertEquals(350, $row['sales']);
        $this->assertSame(1, $row['buyers']);
        $this->assertSame(1, $row['unique_visitors']);
    }

    public function test_stayed_and_scroll_count_unique_visitors(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        foreach ([3, 2, 1] as $days) {
            $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDays($days));
            $this->touch($store, $session, 'c1', 'g1', 'a1', $session->started_at, 'touch-'.$session->id);
            PageView::query()->create([
                'tracking_session_id' => $session->id,
                'url' => $session->entry_url,
                'viewed_at' => $session->started_at,
                'duration_seconds' => 12,
            ]);
            EventLog::query()->create([
                'tracking_session_id' => $session->id,
                'type' => 'scroll_50',
                'occurred_at' => $session->started_at->copy()->addSeconds(11),
            ]);
        }
        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 10, 40, $from, $to);
        $row = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->json('data'))->firstWhere('id', 'c1');
        $this->assertSame(1, $row['stayed_10s_unique_visitors']);
        $this->assertSame(1, $row['scroll_50_unique_visitors']);
        $this->assertSame(3, $row['visits']);
    }

    public function test_search_matches_any_child_landing_url(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 10, 40, $from, $to, 'https://shop.test/first');
        $this->insight($user, 'a2', 'c1', 'g1', 10, 20, $from, $to, 'https://shop.test/second');
        $rows = $this->getJson('/api/tiktok/campaigns?from='.$from.'&to='.$to.'&status=all&q='.urlencode('https://shop.test/second'))->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('c1', $rows[0]['id']);
    }

    public function test_summary_separates_tiktok_and_tracking_conversion_and_uses_lpv(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 300, 300, $from, $to, null, 10000, 15, 500);
        $this->insight($user, 'a2', 'c2', 'g2', 0, 0, $from, $to, null, 0, 0, 0);
        $summary = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->json('summary');
        $this->assertSame(300, $summary['landing_page_views']);
        $this->assertEquals(3, $summary['landing_page_view_rate']);
        $this->assertEquals(1, $summary['cost_per_landing_page_view']);
        $this->assertEquals(5, $summary['tiktok_conversion_rate']);
        $this->assertNotEquals($summary['tiktok_conversion_rate'], $summary['conversion_rate']);
    }

    public function test_export_uses_selected_frontend_columns(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 30, 80, $from, $to);
        $response = $this->get("/api/tiktok/campaigns/export?from={$from}&to={$to}&status=all&columns=tiktokSales,stayed10,landingPageViews");
        $response->assertOk();
        $this->assertNotSame('', $response->streamedContent());
    }

    public function test_store_binding_isolates_two_advertisers(): void
    {
        $user = User::factory()->create();
        $storeA = Store::factory()->create(['domain' => 'https://a.test']);
        $storeB = Store::factory()->create(['domain' => 'https://b.test']);
        $storeA->users()->attach($user);
        $storeB->users()->attach($user);
        Sanctum::actingAs($user);
        $connection = TiktokConnection::query()->create([
            'user_id' => $user->id,
            'advertiser_id' => 'advA',
            'advertiser_name' => 'A',
            'advertisers' => [['id' => 'advA', 'name' => 'A'], ['id' => 'advB', 'name' => 'B']],
            'access_token' => 'token',
            'status' => 'active',
        ]);
        TiktokStoreBinding::query()->create([
            'store_id' => $storeA->id,
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'advA',
            'status' => 'active',
        ]);
        TiktokStoreBinding::query()->create([
            'store_id' => $storeB->id,
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'advB',
            'status' => 'active',
        ]);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        TiktokAdInsight::query()->create([
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'advA',
            'report_from' => $from,
            'report_to' => $to,
            'ad_id' => 'a1',
            'campaign_id' => 'cA',
            'campaign_name' => 'حملة أ',
            'campaign_status' => 'ENABLE',
            'spend' => 10,
            'impressions' => 100,
            'landing_page_views' => 20,
            'fetched_at' => now(),
        ]);
        TiktokAdInsight::query()->create([
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'advB',
            'report_from' => $from,
            'report_to' => $to,
            'ad_id' => 'b1',
            'campaign_id' => 'cB',
            'campaign_name' => 'حملة ب',
            'campaign_status' => 'ENABLE',
            'spend' => 90,
            'impressions' => 100,
            'landing_page_views' => 20,
            'fetched_at' => now(),
        ]);

        $this->withHeader('X-Store-Id', (string) $storeA->id);
        $rowsA = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk()->json('data');
        $this->assertSame('cA', $rowsA[0]['id']);
        $this->withHeader('X-Store-Id', (string) $storeB->id);
        $rowsB = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk()->json('data');
        $this->assertSame('cB', $rowsB[0]['id']);
    }

    public function test_catalog_rows_appear_without_period_insights_and_keep_tracking(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDay());
        $this->touch($store, $session, 'c1', 'g1', 'a1', $session->started_at);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();

        Http::fake([
            'https://business-api.tiktok.com/*' => Http::response(['code' => 0, 'data' => ['list' => [], 'page_info' => ['total_page' => 1]]], 200),
        ]);

        $payload = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk()->json();
        $rows = collect($payload['data'])->keyBy('id');
        $this->assertTrue($rows->has('c1'));
        $this->assertSame('حملة أ', $rows['c1']['name']);
        $this->assertSame(1, $rows['c1']['unique_visitors']);
        $this->assertNull($rows['c1']['spend']);
    }

    public function test_failed_sync_ends_pending_and_does_not_redispatch_on_refresh(): void
    {
        [$store, $user] = $this->actingStore();
        $connection = $this->seedCatalog($user, $store);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();

        Http::fake([
            'https://business-api.tiktok.com/*' => Http::response(['code' => 40001, 'message' => 'permission denied'], 200),
        ]);

        $first = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk()->json();
        $this->assertContains($connection->fresh()->sync_status, ['partial', 'failed']);
        $this->assertNotSame('pending', $first['sync']['status'] ?? null);
        $this->assertTrue(collect($first['data'])->contains(fn (array $row) => $row['id'] === 'c1'));

        $second = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk()->json();
        $this->assertContains($connection->fresh()->sync_status, ['partial', 'failed']);
        $this->assertNotSame('pending', $second['sync']['status'] ?? null);
        $this->assertTrue(collect($second['data'])->contains(fn (array $row) => $row['id'] === 'c1'));
    }

    public function test_partial_catalog_keeps_new_ad_pending_then_remaps_once(): void
    {
        [$store, $user] = $this->actingStore();
        $connection = TiktokConnection::query()->create([
            'user_id' => $user->id,
            'advertiser_id' => 'adv1',
            'access_token' => 'token',
            'status' => 'active',
            'catalog_sync_status' => 'partial',
        ]);
        TiktokStoreBinding::query()->create([
            'store_id' => $store->id,
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'adv1',
            'status' => 'active',
        ]);
        foreach ([
            ['campaign', 'c1', null, 'c1', 'حملة أ'],
            ['adgroup', 'g1', 'c1', 'c1', 'مجموعة أ'],
        ] as [$level, $id, $parent, $campaign, $name]) {
            TiktokCatalogItem::query()->create([
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => 'adv1',
                'level' => $level,
                'external_id' => $id,
                'parent_id' => $parent,
                'campaign_id' => $campaign,
                'name' => $name,
                'operation_status' => 'ENABLE',
            ]);
        }
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a9', now()->subDay());
        ExternalTouch::query()->create([
            'store_id' => $store->id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'occurred_at' => $session->started_at,
            'original_entry_url' => $session->entry_url,
            'mapping_status' => 'pending',
            'source_event_id' => 'partial-1',
        ]);

        $resolved = app(\App\Services\TikTok\TikTokAdIdResolver::class)->resolve($store, $session->entry_url);
        $this->assertSame('partial', $resolved['mapping_status']);
        $this->assertSame('c1', $resolved['campaign_id']);
        $this->assertNull($resolved['ad_id']);

        TiktokCatalogItem::query()->create([
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'adv1',
            'level' => 'ad',
            'external_id' => 'a9',
            'parent_id' => 'g1',
            'campaign_id' => 'c1',
            'name' => 'إعلان جديد',
            'operation_status' => 'ENABLE',
        ]);
        $connection->update(['catalog_sync_status' => 'complete']);
        app(TikTokTouchReprocessor::class)->reprocessPending($store);
        $this->assertDatabaseCount('external_touches', 1);
        $this->assertSame('complete', ExternalTouch::query()->value('mapping_status'));
        $this->assertSame('a9', ExternalTouch::query()->value('ad_id'));
    }

    public function test_same_campaign_second_ad_keeps_campaign_engagement(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        TiktokCatalogItem::query()->create([
            'tiktok_connection_id' => TiktokConnection::query()->value('id'),
            'advertiser_id' => 'adv1',
            'level' => 'ad',
            'external_id' => 'a1b',
            'parent_id' => 'g1',
            'campaign_id' => 'c1',
            'name' => 'إعلان أ2',
            'operation_status' => 'ENABLE',
        ]);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subHours(2));
        $this->touch($store, $session, 'c1', 'g1', 'a1', $session->started_at);
        $this->touch($store, $session, 'c1', 'g1', 'a1b', $session->started_at->copy()->addMinutes(2), 'touch-b');
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'add_to_cart',
            'occurred_at' => $session->started_at->copy()->addMinutes(3),
        ]);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 10, 100, $from, $to);
        $this->insight($user, 'a1b', 'c1', 'g1', 10, 100, $from, $to);

        $campaign = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->json('data'))->firstWhere('id', 'c1');
        $this->assertSame(1, $campaign['unique_visitors']);
        $this->assertSame(1, $campaign['add_to_cart']);
        $this->assertEquals(100, $campaign['engaged_rate']);
        $this->assertEquals(0, $campaign['bounce_rate']);

        $ads = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all&level=ad")->json('data'))->keyBy('id');
        $this->assertEquals(0, $ads['a1']['engaged_rate']);
        $this->assertEquals(100, $ads['a1b']['engaged_rate']);
        $this->assertSame(0, $ads['a1']['add_to_cart']);
        $this->assertSame(1, $ads['a1b']['add_to_cart']);
    }

    public function test_pending_touch_is_remapped_after_catalog_without_duplication(): void
    {
        [$store, $user] = $this->actingStore();
        $connection = TiktokConnection::query()->create([
            'user_id' => $user->id,
            'advertiser_id' => 'adv1',
            'access_token' => 'token',
            'status' => 'active',
        ]);
        TiktokStoreBinding::query()->create([
            'store_id' => $store->id,
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'adv1',
            'status' => 'active',
        ]);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDay());
        ExternalTouch::query()->create([
            'store_id' => $store->id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'occurred_at' => $session->started_at,
            'original_entry_url' => $session->entry_url,
            'mapping_status' => 'pending',
            'campaign_id' => 'c1',
            'adgroup_id' => 'g1',
            'ad_id' => 'a1',
            'source_event_id' => 'pending-1',
        ]);
        $this->seedCatalog($user, $store, $connection);
        app(TikTokTouchReprocessor::class)->reprocessPending($store);
        app(TikTokTouchReprocessor::class)->reprocessPending($store);
        $this->assertDatabaseCount('external_touches', 1);
        $this->assertSame('complete', ExternalTouch::query()->value('mapping_status'));
    }

    public function test_smart_plus_ads_import_with_their_own_fields(): void
    {
        [$store, $user] = $this->actingStore();
        $connection = $this->seedCatalog($user, $store);
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, 'campaign/get')) {
                return Http::response(['code' => 0, 'data' => ['list' => [
                    ['campaign_id' => 'c1', 'campaign_name' => 'حملة أ', 'objective_type' => 'TRAFFIC', 'operation_status' => 'ENABLE'],
                ], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'adgroup/get')) {
                return Http::response(['code' => 0, 'data' => ['list' => [
                    ['adgroup_id' => 'g1', 'adgroup_name' => 'مجموعة أ', 'campaign_id' => 'c1', 'operation_status' => 'ENABLE'],
                ], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'smart_plus/ad/get')) {
                $fields = json_decode((string) ($request['fields'] ?? '[]'), true);
                if (in_array('ad_id', $fields ?? [], true) || in_array('ad_id_v2', $fields ?? [], true)) {
                    return Http::response(['code' => 40002, 'message' => 'Invalid Param'], 200);
                }

                return Http::response(['code' => 0, 'data' => ['list' => [
                    ['smart_plus_ad_id' => 'sp1', 'ad_name' => 'سمارت', 'campaign_id' => 'c1', 'adgroup_id' => 'g1', 'landing_page_url_list' => [['landing_page_url' => 'https://shop.test/smart']], 'operation_status' => 'ENABLE'],
                ], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'ad/get')) {
                return Http::response(['code' => 0, 'data' => ['list' => [], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'report/integrated/get')) {
                return Http::response(['code' => 0, 'data' => ['list' => [], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'advertiser/info')) {
                return Http::response(['code' => 0, 'data' => ['list' => [['advertiser_id' => 'adv1', 'currency' => 'SAR', 'timezone' => 'Asia/Riyadh']]]], 200);
            }

            return Http::response(['code' => 0, 'data' => ['list' => [], 'page_info' => ['total_page' => 1]]], 200);
        });

        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        app(\App\Services\TikTok\TikTokInsightsService::class)->syncNow($connection, 'adv1', $from, $to);
        $this->assertTrue(TiktokCatalogItem::query()->where('level', 'ad')->where('external_id', 'sp1')->exists());
        $this->assertSame('g1', TiktokCatalogItem::query()->where('level', 'ad')->where('external_id', 'sp1')->value('parent_id'));
        $this->assertSame('complete', $connection->fresh()->catalog_sync_status);
    }

    public function test_failed_adgroup_fetch_keeps_confirmed_groups(): void
    {
        [$store, $user] = $this->actingStore();
        $connection = $this->seedCatalog($user, $store);
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, 'adgroup/get')) {
                return Http::response(['code' => 40001, 'message' => 'permission denied'], 200);
            }
            if (str_contains($url, 'campaign/get')) {
                return Http::response(['code' => 0, 'data' => ['list' => [
                    ['campaign_id' => 'c1', 'campaign_name' => 'حملة أ', 'objective_type' => 'TRAFFIC', 'operation_status' => 'ENABLE'],
                ], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'ad/get') || str_contains($url, 'smart_plus/ad/get')) {
                return Http::response(['code' => 0, 'data' => ['list' => [
                    ['ad_id' => 'a1', 'ad_name' => 'إعلان أ', 'campaign_id' => 'c1', 'adgroup_id' => 'g1', 'landing_page_url' => 'https://shop.test/p', 'operation_status' => 'ENABLE'],
                ], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'report/integrated/get')) {
                return Http::response(['code' => 0, 'data' => ['list' => [], 'page_info' => ['total_page' => 1]]], 200);
            }
            if (str_contains($url, 'advertiser/info')) {
                return Http::response(['code' => 0, 'data' => ['list' => [['advertiser_id' => 'adv1', 'currency' => 'SAR', 'timezone' => 'Asia/Riyadh']]]], 200);
            }

            return Http::response(['code' => 0, 'data' => ['list' => [], 'page_info' => ['total_page' => 1]]], 200);
        });

        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 10, 10, $from, $to);
        TiktokAdInsight::query()->update(['fetched_at' => now()->subHour()]);
        $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all&level=adgroup")->assertOk();
        $this->assertSame(2, TiktokCatalogItem::query()->where('level', 'adgroup')->count());
        $this->assertSame('partial', $connection->fresh()->catalog_sync_status);
    }

    public function test_pagination_reads_beyond_twenty_pages(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user, $store);
        Http::fake(function ($request) {
            $url = $request->url();
            $page = (int) ($request['page'] ?? 1);
            if (str_contains($url, 'campaign/get')) {
                $list = $page <= 21 ? [['campaign_id' => 'p'.$page, 'campaign_name' => 'حملة '.$page, 'objective_type' => 'TRAFFIC', 'operation_status' => 'ENABLE']] : [];

                return Http::response(['code' => 0, 'data' => ['list' => $list, 'page_info' => ['total_page' => 21]]], 200);
            }
            if (str_contains($url, 'advertiser/info')) {
                return Http::response(['code' => 0, 'data' => ['list' => [['advertiser_id' => 'adv1', 'currency' => 'SAR']]]], 200);
            }

            return Http::response(['code' => 0, 'data' => ['list' => [], 'page_info' => ['total_page' => 1]]], 200);
        });
        $from = now()->subDay()->toDateString();
        $to = now()->toDateString();
        TiktokAdInsight::query()->where('tiktok_connection_id', TiktokConnection::query()->value('id'))->delete();
        $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk();
        $this->assertTrue(TiktokCatalogItem::query()->where('external_id', 'p21')->exists());
    }

    /**
     * @return array{0: Store, 1: User}
     */
    protected function actingStore(): array
    {
        $user = User::factory()->create();
        $store = Store::factory()->create(['domain' => 'https://shop.test']);
        $store->users()->attach($user);
        Sanctum::actingAs($user);
        $this->withHeader('X-Store-Id', (string) $store->id);

        return [$store, $user];
    }

    protected function seedCatalog(User $user, Store $store, ?TiktokConnection $connection = null): TiktokConnection
    {
        $connection ??= TiktokConnection::query()->create([
            'user_id' => $user->id,
            'advertiser_id' => 'adv1',
            'advertiser_name' => 'حساب',
            'currency' => 'SAR',
            'timezone' => 'Asia/Riyadh',
            'access_token' => 'token',
            'status' => 'active',
        ]);
        foreach ([
            ['campaign', 'c1', null, 'c1', 'حملة أ'],
            ['campaign', 'c2', null, 'c2', 'حملة ب'],
            ['adgroup', 'g1', 'c1', 'c1', 'مجموعة أ'],
            ['adgroup', 'g2', 'c2', 'c2', 'مجموعة ب'],
            ['ad', 'a1', 'g1', 'c1', 'إعلان أ'],
            ['ad', 'a2', 'g2', 'c2', 'إعلان ب'],
        ] as [$level, $id, $parent, $campaign, $name]) {
            TiktokCatalogItem::query()->updateOrCreate(
                [
                    'tiktok_connection_id' => $connection->id,
                    'advertiser_id' => 'adv1',
                    'level' => $level,
                    'external_id' => $id,
                ],
                [
                    'parent_id' => $parent,
                    'campaign_id' => $campaign,
                    'name' => $name,
                    'operation_status' => 'ENABLE',
                ]
            );
        }
        TiktokStoreBinding::query()->updateOrCreate(
            ['store_id' => $store->id],
            [
                'tiktok_connection_id' => $connection->id,
                'advertiser_id' => 'adv1',
                'advertiser_name' => 'حساب',
                'status' => 'active',
                'binding_version' => 1,
            ]
        );

        return $connection;
    }

    protected function insight(User $user, string $adId, string $campaignId, string $adgroupId, float $spend, float $lpv, string $from, string $to, ?string $url = null, int $impressions = 1000, int $purchases = 1, ?float $clicks = null): void
    {
        $connection = TiktokConnection::query()->where('user_id', $user->id)->firstOrFail();
        TiktokAdInsight::query()->create([
            'tiktok_connection_id' => $connection->id,
            'advertiser_id' => 'adv1',
            'report_from' => $from,
            'report_to' => $to,
            'ad_id' => $adId,
            'ad_name' => $adId,
            'campaign_id' => $campaignId,
            'campaign_name' => $campaignId,
            'adgroup_id' => $adgroupId,
            'adgroup_name' => $adgroupId,
            'campaign_status' => 'ENABLE',
            'adgroup_status' => 'ENABLE',
            'ad_status' => 'ENABLE',
            'landing_page_url' => $url,
            'spend' => $spend,
            'impressions' => $impressions,
            'clicks' => $clicks ?? $lpv,
            'landing_page_views' => $lpv,
            'purchase_value' => $spend * 2,
            'complete_payment' => $purchases,
            'fetched_at' => now(),
        ]);
    }

    protected function sessionFor(Store $store, Visitor $visitor, string $url, $startedAt): TrackingSession
    {
        return TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'identity_id' => $visitor->identity_id,
            'entry_url' => $url,
            'source_name' => 'TikTok',
            'visit_type' => 'ad',
            'started_at' => $startedAt,
            'last_activity_at' => $startedAt,
        ]);
    }

    protected function touch(Store $store, TrackingSession $session, string $campaign, string $adgroup, string $ad, $at, string $eventId = ''): void
    {
        ExternalTouch::query()->create([
            'store_id' => $store->id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'occurred_at' => $at,
            'original_entry_url' => $session->entry_url,
            'source_name' => 'TikTok',
            'is_paid' => true,
            'advertiser_id' => 'adv1',
            'campaign_id' => $campaign,
            'adgroup_id' => $adgroup,
            'ad_id' => $ad,
            'mapping_status' => 'complete',
            'source_event_id' => $eventId !== '' ? $eventId : 'touch-'.$session->id,
        ]);
    }

    protected function order(Store $store, TrackingSession $session, float $total, $orderedAt): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'salla_order_id' => random_int(1000, 999999),
            'visitor_id' => $session->visitor_id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'first_entry_url' => $session->entry_url,
            'total' => $total,
            'ordered_at' => $orderedAt,
            'customer_name' => 'عميل',
        ]);
    }
}
