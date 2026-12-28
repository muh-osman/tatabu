<?php

namespace Tests\Feature;

use App\Models\ExternalTouch;
use App\Models\Order;
use App\Models\Store;
use App\Models\TiktokAdInsight;
use App\Models\TiktokCatalogItem;
use App\Models\TiktokConnection;
use App\Models\TiktokStoreBinding;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Tracking\ExternalTouchRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CampaignAttributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_after_72_days_stays_on_the_first_campaign_and_does_not_double_count(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $first = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDays(80));
        $second = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c2&tatabu_group=g2&tatabu_creative=a2', now()->subDays(79));
        $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDays(78));
        $this->touch($store, $first, 'c1', 'g1', 'a1');
        $this->touch($store, $second, 'c2', 'g2', 'a2');
        $this->order($store, $first, 600, now()->subDays(8));
        $from = now()->subDays(90)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 100, 200, null, $from, $to);
        $this->insight($user, 'a2', 'c2', 'g2', 50, 80, null, $from, $to);
        $rows = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all&limit=10")->json('data'))->keyBy('id');

        $this->assertEquals(600, $rows['c1']['sales']);
        $this->assertEquals(0, $rows['c2']['sales']);
        $this->assertSame(1, $rows['c1']['orders']);
        $this->assertSame(0, $rows['c2']['orders']);

        $analysisB = $this->getJson("/api/tiktok/campaigns/report?from={$from}&to={$to}&level=campaign&id=c2")->assertOk();
        $this->assertNotEmpty($analysisB->json('customers'));
    }

    public function test_google_first_source_keeps_the_sale_off_later_tiktok_campaigns(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $google = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_source=google', now()->subDays(5), 'Google');
        $ad = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDays(4));
        $this->touch($store, $ad, 'c1', 'g1', 'a1');
        $this->order($store, $ad, 200, now()->subDay());
        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 40, 10, null, $from, $to);
        $row = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->json('data'))->firstWhere('id', 'c1');
        $this->assertEquals(0, $row['sales']);

        $visitFrom = now('Asia/Riyadh')->subDays(7)->toDateString();
        $visitTo = now('Asia/Riyadh')->toDateString();
        $car = collect($this->getJson("/api/entry-links?from={$visitFrom}&to={$visitTo}&per_page=10")->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/p');
        $this->assertEquals(200, $car['sales']);
        $this->assertNotNull($google);
    }

    public function test_unknown_visit_then_ad_attributes_to_the_ad(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $this->sessionFor($store, $visitor, 'https://shop.test/p', now()->subDays(3), '');
        $ad = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_source=tiktok', now()->subDays(2), 'TikTok');
        $this->order($store, $ad, 150, now()->subDay());

        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $row = collect($this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=10")->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/p');
        $this->assertEquals(150, $row['sales']);
    }

    public function test_path_alone_does_not_create_a_campaign_touch(): void
    {
        [$store] = $this->actingStore();
        $visitorId = (string) Str::uuid();
        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://shop.test/products/car?ttclid=abc',
            'type' => 'page_view',
        ])->assertOk();

        $this->assertDatabaseCount('external_touches', 0);
        $this->assertDatabaseCount('tracking_sessions', 1);
    }

    public function test_second_ad_url_in_the_same_session_records_a_touch_without_a_new_visit(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://shop.test/products/car?utm_id=c1&tatabu_group=g1&tatabu_creative=a1',
            'type' => 'page_view',
        ])->assertOk();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://shop.test/products/car?utm_id=c2&tatabu_group=g2&tatabu_creative=a2',
            'type' => 'page_view',
        ])->assertOk();

        $this->assertDatabaseCount('tracking_sessions', 1);
        $this->assertDatabaseCount('external_touches', 2);
        $this->assertSame(
            'https://shop.test/products/car?utm_id=c1&tatabu_group=g1&tatabu_creative=a1',
            TrackingSession::query()->value('entry_url')
        );
    }

    public function test_unreplaced_macro_and_conflicting_ids_are_not_guessed(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $session = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'entry_url' => 'https://shop.test/p?utm_id=__CAMPAIGN_ID__',
        ]);
        $this->assertNull(app(ExternalTouchRecorder::class)->record($store, $session, $session->entry_url, now()));

        $conflict = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'entry_url' => 'https://shop.test/p?utm_id=c1&tatabu_group=g2&tatabu_creative=a2',
        ]);
        $touch = app(ExternalTouchRecorder::class)->record($store, $conflict, $conflict->entry_url, now());
        $this->assertSame('conflict', $touch?->mapping_status);
        $this->assertNull($touch?->campaign_id);
    }

    public function test_campaign_id_only_counts_on_the_campaign_not_on_ads(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1', now()->subDay());
        ExternalTouch::query()->create([
            'store_id' => $store->id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'occurred_at' => $session->started_at,
            'original_entry_url' => $session->entry_url,
            'mapping_status' => 'partial',
            'campaign_id' => 'c1',
            'source_event_id' => 'partial-1',
        ]);
        $this->order($store, $session, 90, now());
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 20, 10, null, $from, $to);
        $campaign = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all&level=campaign")->json('data'))->firstWhere('id', 'c1');
        $ad = collect($this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all&level=ad")->json('data'))->firstWhere('id', 'a1');

        $this->assertEquals(90, $campaign['sales']);
        $this->assertEquals(0, $ad['sales'] ?? 0);
    }

    public function test_total_roas_uses_sums_not_the_average_of_ratios(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 100, 200, 200, $from, $to);
        $this->insight($user, 'a2', 'c2', 'g2', 900, 100, 2700, $from, $to);
        $summary = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->json('summary');
        $this->assertEquals(2.9, $summary['tiktok_roas']);
    }

    public function test_november_visit_keeps_the_december_sale_in_the_november_cohort(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $november = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->setDate(2026, 11, 10)->startOfDay());
        $december = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->setDate(2026, 12, 5)->startOfDay());
        $this->touch($store, $november, 'c1', 'g1', 'a1');
        $this->touch($store, $december, 'c1', 'g1', 'a1');
        $this->order($store, $december, 180, now()->setDate(2026, 12, 8)->startOfDay());

        $novFrom = '2026-11-01';
        $novTo = '2026-11-30';
        $this->insight($user, 'a1', 'c1', 'g1', 30, 12, null, $novFrom, $novTo);
        $novemberRow = collect($this->getJson("/api/tiktok/campaigns?from={$novFrom}&to={$novTo}&status=all")->json('data'))->firstWhere('id', 'c1');
        $this->assertEquals(180, $novemberRow['sales']);

        $decFrom = '2026-12-01';
        $decTo = '2026-12-31';
        $this->insight($user, 'a1', 'c1', 'g1', 20, 8, null, $decFrom, $decTo);
        $decemberRow = collect($this->getJson("/api/tiktok/campaigns?from={$decFrom}&to={$decTo}&status=all")->json('data'))->firstWhere('id', 'c1');
        $this->assertEquals(0, $decemberRow['sales']);
        $analysis = $this->getJson("/api/tiktok/campaigns/report?from={$decFrom}&to={$decTo}&level=campaign&id=c1")->assertOk();
        $this->assertNotEmpty($analysis->json('customers'));
    }

    public function test_unique_visitors_total_counts_the_same_identity_once(): void
    {
        [$store, $user] = $this->actingStore();
        $this->seedCatalog($user);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $first = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c1&tatabu_group=g1&tatabu_creative=a1', now()->subDays(3));
        $second = $this->sessionFor($store, $visitor, 'https://shop.test/p?utm_id=c2&tatabu_group=g2&tatabu_creative=a2', now()->subDays(2));
        $this->touch($store, $first, 'c1', 'g1', 'a1');
        $this->touch($store, $second, 'c2', 'g2', 'a2');
        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();
        $this->insight($user, 'a1', 'c1', 'g1', 10, 5, null, $from, $to);
        $this->insight($user, 'a2', 'c2', 'g2', 10, 5, null, $from, $to);
        $payload = $this->getJson("/api/tiktok/campaigns?from={$from}&to={$to}&status=all")->assertOk()->json();
        $rows = collect($payload['data'])->keyBy('id');
        $this->assertSame(1, $rows['c1']['unique_visitors']);
        $this->assertSame(1, $rows['c2']['unique_visitors']);
        $this->assertSame(1, $payload['summary']['unique_visitors']);
    }

    public function test_cancelled_and_refunded_orders_are_excluded_from_visit_sales(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subDay(), 'Google');
        $kept = $this->order($store, $session, 200, now());
        $kept->items()->create(['name' => 'عطر', 'quantity' => 2, 'returned_quantity' => 1, 'unit_price' => 100, 'total' => 200, 'returned_total' => 50]);
        $cancelled = $this->order($store, $session, 400, now());
        $cancelled->forceFill(['status' => 'cancelled'])->save();
        $refunded = $this->order($store, $session, 300, now());
        $refunded->forceFill(['status' => 'refunded'])->save();

        $from = now('Asia/Riyadh')->subDays(2)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $row = collect($this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=10")->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/products/car');

        $this->assertSame(1, $row['orders']);
        $this->assertEquals(150, $row['sales']);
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

    protected function seedCatalog(User $user): TiktokConnection
    {
        $connection = TiktokConnection::query()->create([
            'user_id' => $user->id,
            'advertiser_id' => 'adv1',
            'advertiser_name' => 'حساب',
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

        $store = $user->stores()->first();
        if ($store) {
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
        }

        return $connection;
    }

    protected function insight(User $user, string $adId, string $campaignId, string $adgroupId, float $spend, float $clicks, ?float $purchaseValue, string $from, string $to): void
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
            'spend' => $spend,
            'impressions' => 1000,
            'clicks' => $clicks,
            'landing_page_views' => $clicks,
            'purchase_value' => $purchaseValue ?? $spend * 2,
            'complete_payment' => 1,
            'fetched_at' => now(),
        ]);
    }

    protected function sessionFor(Store $store, Visitor $visitor, string $url, $startedAt, string $source = 'TikTok'): TrackingSession
    {
        return TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'identity_id' => $visitor->identity_id,
            'entry_url' => $url,
            'source_name' => $source,
            'visit_type' => $source === 'TikTok' ? 'ad' : 'organic',
            'started_at' => $startedAt,
            'last_activity_at' => $startedAt,
        ]);
    }

    protected function touch(Store $store, TrackingSession $session, string $campaign, string $adgroup, string $ad): void
    {
        ExternalTouch::query()->create([
            'store_id' => $store->id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'occurred_at' => $session->started_at,
            'original_entry_url' => $session->entry_url,
            'source_name' => $session->source_name,
            'is_paid' => true,
            'campaign_id' => $campaign,
            'adgroup_id' => $adgroup,
            'ad_id' => $ad,
            'mapping_status' => 'complete',
            'source_event_id' => 'touch-'.$session->id,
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
