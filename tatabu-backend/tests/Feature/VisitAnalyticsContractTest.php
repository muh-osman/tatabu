<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Store;
use App\Models\TrackingLink;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VisitAnalyticsContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_v01_stayed_ten_seconds_counts_unique_visitors_and_keeps_session_totals(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        for ($i = 0; $i < 5; $i++) {
            $session = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHours($i + 1));
            $this->pageView($session, 12);
        }

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(5, $row['stayed_10s']);
        $this->assertSame(1, $row['stayed_10s_unique_visitors']);
        $this->getJson($this->entryLinksUrl())->assertJsonPath('summary.total_stayed_10s', 5)
            ->assertJsonPath('summary.total_stayed_10s_unique_visitors', 1);
    }

    public function test_v02_scroll_counts_unique_visitors_and_keeps_session_totals(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        for ($i = 0; $i < 4; $i++) {
            $session = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHours($i + 1));
            $this->event($session, 'scroll_50');
        }

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(4, $row['scroll_50']);
        $this->assertSame(1, $row['scroll_50_unique_visitors']);
        $this->getJson($this->entryLinksUrl())->assertJsonPath('summary.total_scroll_50', 4)
            ->assertJsonPath('summary.total_scroll_50_unique_visitors', 1);
    }

    public function test_v03_summary_unions_identities_across_pages_and_pagination(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $car = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHours(2));
        $this->pageView($car, 12);
        $this->event($car, 'scroll_50');
        $hat = $this->sessionFor($store, $visitor, 'https://shop.test/products/hat', now()->subHour());
        $this->pageView($hat, 15);
        $this->event($hat, 'scroll_50');
        $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/bag', now()->subMinutes(30));

        $page = $this->getJson($this->entryLinksUrl(['per_page' => 5, 'page' => 1]))->assertOk();
        $this->assertSame(1, $page->json('summary.total_stayed_10s_unique_visitors'));
        $this->assertSame(1, $page->json('summary.total_scroll_50_unique_visitors'));

        $rows = collect($this->getJson($this->entryLinksUrl(['per_page' => 25]))->json('data'))->keyBy('entry_url');
        $this->assertSame(1, $rows['https://shop.test/products/car']['stayed_10s_unique_visitors']);
        $this->assertSame(1, $rows['https://shop.test/products/hat']['scroll_50_unique_visitors']);

        $this->getJson($this->entryLinksUrl(['q' => 'car']))
            ->assertJsonPath('summary.total_stayed_10s_unique_visitors', 1)
            ->assertJsonPath('summary.link_count', 1);
    }

    public function test_v04_duration_threshold_does_not_sum_sessions(): void
    {
        [$store] = $this->actingStore();
        $nine = Visitor::factory()->create(['store_id' => $store->id]);
        $ten = Visitor::factory()->create(['store_id' => $store->id]);
        $eleven = Visitor::factory()->create(['store_id' => $store->id]);
        $split = Visitor::factory()->create(['store_id' => $store->id]);

        $this->pageView($this->sessionFor($store, $nine, 'https://shop.test/products/car', now()->subHours(4)), 9);
        $this->pageView($this->sessionFor($store, $ten, 'https://shop.test/products/car', now()->subHours(3)), 10);
        $this->pageView($this->sessionFor($store, $eleven, 'https://shop.test/products/car', now()->subHours(2)), 11);
        $this->pageView($this->sessionFor($store, $split, 'https://shop.test/products/car', now()->subHours(2)), 6);
        $this->pageView($this->sessionFor($store, $split, 'https://shop.test/products/car', now()->subHour()), 6);

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(2, $row['stayed_10s']);
        $this->assertSame(2, $row['stayed_10s_unique_visitors']);
    }

    public function test_v05_stay_and_scroll_are_independent_and_engagement_stays_session_based(): void
    {
        [$store] = $this->actingStore();
        $stayOnly = Visitor::factory()->create(['store_id' => $store->id]);
        $scrollOnly = Visitor::factory()->create(['store_id' => $store->id]);
        $both = Visitor::factory()->create(['store_id' => $store->id]);

        $this->pageView($this->sessionFor($store, $stayOnly, 'https://shop.test/products/car', now()->subHours(3)), 12);
        $scrollSession = $this->sessionFor($store, $scrollOnly, 'https://shop.test/products/car', now()->subHours(2));
        $this->pageView($scrollSession, 4);
        $this->event($scrollSession, 'scroll_50');
        $bothSession = $this->sessionFor($store, $both, 'https://shop.test/products/car', now()->subHour());
        $this->pageView($bothSession, 12);
        $this->event($bothSession, 'scroll_50');

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(2, $row['stayed_10s_unique_visitors']);
        $this->assertSame(2, $row['scroll_50_unique_visitors']);
        $this->assertSame(1, $row['engaged_count']);
        $this->assertSame(2, $row['bounce_count']);
        $this->assertEquals(33.33, $row['engaged_rate']);
        $this->assertEquals(66.67, $row['bounce_rate']);
    }

    public function test_v06_funnel_counts_unique_visitors_on_page_source_variant_and_tracking_link(): void
    {
        [$store] = $this->actingStore();
        $link = TrackingLink::query()->create([
            'store_id' => $store->id,
            'name' => 'رابط',
            'code' => 'trk01',
            'destination_url' => 'https://shop.test/products/car',
            'status' => 'active',
        ]);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        for ($i = 0; $i < 3; $i++) {
            $session = $this->sessionFor($store, $visitor, 'https://shop.test/products/car?utm_source=tiktok&tt=trk01', now()->subHours($i + 1), 'رابط تتبع', 'ad', $link->id);
            $this->event($session, 'whatsapp_click');
            $this->event($session, 'add_to_cart');
            PageView::query()->create([
                'tracking_session_id' => $session->id,
                'url' => 'https://shop.test/checkout',
                'viewed_at' => $session->started_at,
                'duration_seconds' => 8,
            ]);
        }

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(3, $row['visits']);
        $this->assertFunnel($row['funnel'], 1, 1, 1, 1, 0, 0);
        $source = collect($row['sources'])->firstWhere('name', 'رابط تتبع');
        $this->assertFunnel($source['funnel'], 1, 1, 1, 1, 0, 0);
        $variant = collect($source['links'])->first();
        $this->assertFunnel($variant['funnel'], 1, 1, 1, 1, 0, 0);

        $behavior = $this->getJson('/api/tracking-links/'.$link->id.'/behavior?'.$this->periodQuery())->assertOk()->json('data');
        $this->assertSame(3, $behavior['visits']);
        $this->assertFunnel($behavior['funnel'], 1, 1, 1, 1, 0, 0);
        $this->assertArrayNotHasKey('_visitor_ids', $row);
        $this->assertArrayNotHasKey('_stayed_10s_ids', $row);
    }

    public function test_v07_same_visitor_on_two_sources_is_counted_once_in_the_page_funnel(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $this->sessionFor($store, $visitor, 'https://shop.test/products/car?utm_source=tiktok', now()->subHours(2), 'TikTok', 'ad');
        $this->sessionFor($store, $visitor, 'https://shop.test/products/car?gclid=xyz', now()->subHour(), 'Google', 'ad');

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(1, $row['funnel']['unique_visitors']);
        $sources = collect($row['sources'])->keyBy('name');
        $this->assertSame(1, $sources['TikTok']['funnel']['unique_visitors']);
        $this->assertSame(1, $sources['Google']['funnel']['unique_visitors']);
        $tiktokLink = collect($sources['TikTok']['links'])->first();
        $this->assertSame('https://shop.test/products/car?utm_source=tiktok', $tiktokLink['entry_url']);
        $this->assertSame(1, $tiktokLink['funnel']['unique_visitors']);
        $this->assertFalse(collect($sources['Google']['links'])->contains(fn (array $link) => str_contains($link['entry_url'], 'utm_source=tiktok')));
    }

    public function test_v08_whatsapp_and_cart_in_different_sessions_still_count_once(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $this->event($this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHours(2)), 'whatsapp_click');
        $this->event($this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHour()), 'add_to_cart');

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(1, $row['funnel']['whatsapp_clicks']);
        $this->assertSame(1, $row['funnel']['add_to_cart']);
    }

    public function test_v09_cart_page_is_not_checkout_and_qualified_checkout_is(): void
    {
        [$store] = $this->actingStore();
        $cartVisitor = Visitor::factory()->create(['store_id' => $store->id]);
        $checkoutVisitor = Visitor::factory()->create(['store_id' => $store->id]);
        $cart = $this->sessionFor($store, $cartVisitor, 'https://shop.test/products/car', now()->subHours(2));
        EventLog::query()->create([
            'tracking_session_id' => $cart->id,
            'type' => 'checkout_reached',
            'meta' => ['url' => 'https://shop.test/cart'],
            'occurred_at' => $cart->started_at,
        ]);
        $checkout = $this->sessionFor($store, $checkoutVisitor, 'https://shop.test/products/car', now()->subHour());
        PageView::query()->create([
            'tracking_session_id' => $checkout->id,
            'url' => 'https://shop.test/checkout',
            'viewed_at' => $checkout->started_at,
            'duration_seconds' => 5,
        ]);

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(1, $row['funnel']['checkout_reached']);
        $this->assertSame(1, $row['checkout_reached']);
    }

    public function test_v10_two_same_session_orders_count_one_buyer(): void
    {
        [$store] = $this->actingStore();
        $session = $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/car', now()->subHours(3));
        $this->order($store, $session, 40, $session->started_at->copy()->addMinutes(5));
        $this->order($store, $session, 60, $session->started_at->copy()->addMinutes(8));

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(1, $row['funnel']['buyers_same_session']);
        $this->assertSame(0, $row['funnel']['buyers_later']);
        $this->assertSame(2, $row['orders']);
        $this->assertEquals(100, $row['sales']);
    }

    public function test_v11_later_purchase_has_no_attribution_window(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $first = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subDays(80), 'Google', 'ad');
        $later = $this->sessionFor($store, $visitor, 'https://shop.test/products/other', now()->subDay(), 'Google', 'organic');
        $this->order($store, $later, 75, now()->subHours(2));

        $from = now('Asia/Riyadh')->subDays(90)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $row = collect($this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=25")->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/products/car');
        $this->assertSame(1, $row['funnel']['buyers_later']);
        $this->assertSame(0, $row['funnel']['buyers_same_session']);
        $this->assertNotNull($first);
    }

    public function test_v12_same_session_and_later_orders_do_not_duplicate_the_buyer(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $first = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subDays(2));
        $this->order($store, $first, 50, $first->started_at->copy()->addMinutes(4));
        $later = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHour());
        $this->order($store, $later, 70, now()->subMinutes(10));

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(1, $row['funnel']['buyers_same_session']);
        $this->assertSame(0, $row['funnel']['buyers_later']);
        $this->assertSame(2, $row['orders']);
        $this->assertEquals(120, $row['sales']);
    }

    public function test_v13_ineligible_orders_stay_out_of_purchase_stages(): void
    {
        [$store] = $this->actingStore();
        $session = $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/car', now()->subHours(2));
        $kept = $this->order($store, $session, 90, now()->subHour());
        $cancelled = $this->order($store, $session, 40, now()->subMinutes(20));
        $cancelled->forceFill(['status' => 'cancelled'])->save();

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(1, $row['orders']);
        $this->assertEquals(90, $row['sales']);
        $this->assertSame(1, $row['funnel']['buyers_same_session']);
        $this->assertNotNull($kept);
    }

    public function test_v14_summary_prefers_same_session_over_later_across_rows(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $unknown = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subDays(2), '', 'unspecified');
        $this->order($store, $unknown, 100, $unknown->started_at->copy()->addMinutes(3));
        $known = $this->sessionFor($store, $visitor, 'https://shop.test/products/hat', now()->subDay(), 'Google', 'ad');
        $this->order($store, $known, 150, now()->subHours(2));

        $summary = $this->getJson($this->entryLinksUrl(['per_page' => 25]))->assertOk()->json('summary');
        $this->assertSame(1, $summary['total_buyers']);
        $this->assertSame(1, $summary['total_orders_same_session']);
        $this->assertSame(0, $summary['total_orders_30_days']);
        $this->assertSame(2, $summary['total_orders']);
        $this->assertEquals(250, $summary['total_sales']);
    }

    public function test_v15_engagement_stays_on_sessions_while_funnel_uses_unique_visitors(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $engagedA = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHours(3));
        $this->event($engagedA, 'whatsapp_click');
        $engagedB = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHours(2));
        $this->event($engagedB, 'add_to_cart');
        $this->pageView($this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subHour()), 3);

        $row = $this->entryRow($store, 'https://shop.test/products/car');
        $this->assertSame(3, $row['visits']);
        $this->assertSame(2, $row['engaged_count']);
        $this->assertEquals(66.67, $row['engaged_rate']);
        $this->assertEquals(33.33, $row['bounce_rate']);
        $this->assertSame(1, $row['funnel']['unique_visitors']);
        $this->assertSame(1, $row['funnel']['whatsapp_clicks']);
    }

    public function test_v16_empty_period_returns_zero_funnel_and_summary(): void
    {
        $this->actingStore();
        $from = now('Asia/Riyadh')->subDays(2)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $this->getJson("/api/entry-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('summary.total_stayed_10s_unique_visitors', 0)
            ->assertJsonPath('summary.total_scroll_50_unique_visitors', 0)
            ->assertJsonPath('data', []);

        $empty = $this->getJson('/api/campaigns?exact=1&from='.$from.'&to='.$to.'&entry_url='.urlencode('https://shop.test/missing'))
            ->assertOk()
            ->json('data.0');
        $this->assertFunnel($empty['funnel'], 0, 0, 0, 0, 0, 0);
    }

    public function test_v17_sorts_by_unique_stay_and_scroll_counts(): void
    {
        [$store] = $this->actingStore();
        $one = Visitor::factory()->create(['store_id' => $store->id]);
        $twoA = Visitor::factory()->create(['store_id' => $store->id]);
        $twoB = Visitor::factory()->create(['store_id' => $store->id]);
        $this->pageView($this->sessionFor($store, $one, 'https://shop.test/products/one', now()->subHours(3)), 12);
        $this->pageView($this->sessionFor($store, $one, 'https://shop.test/products/one', now()->subHours(2)), 12);
        $this->pageView($this->sessionFor($store, $twoA, 'https://shop.test/products/two', now()->subHours(2)), 12);
        $this->pageView($this->sessionFor($store, $twoB, 'https://shop.test/products/two', now()->subHour()), 12);

        $desc = collect($this->getJson($this->entryLinksUrl(['sort_by' => 'stayed_10s_unique_visitors', 'sort_dir' => 'desc', 'per_page' => 25]))->json('data'));
        $this->assertSame('https://shop.test/products/two', $desc[0]['entry_url']);
        $asc = collect($this->getJson($this->entryLinksUrl(['sort_by' => 'stayed_10s_unique_visitors', 'sort_dir' => 'asc', 'per_page' => 25]))->json('data'));
        $this->assertSame('https://shop.test/products/one', $asc[0]['entry_url']);
    }

    public function test_v18_full_url_search_matches_canonical_entry_page(): void
    {
        [$store] = $this->actingStore();
        $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/car?utm_source=tiktok&ttclid=abc', now()->subHour(), 'TikTok', 'ad');
        $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/hat', now()->subHour());

        $this->getJson($this->entryLinksUrl(['q' => 'https://shop.test/products/car?utm_source=tiktok&ttclid=abc']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.entry_url', 'https://shop.test/products/car');

        $this->getJson($this->entryLinksUrl(['q' => 'hat']))
            ->assertJsonPath('data.0.entry_url', 'https://shop.test/products/hat');
    }

    public function test_v19_riyadh_midnight_and_thirty_day_window(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 12:00:00', 'Asia/Riyadh'));
        [$store] = $this->actingStore();
        $inDay = Visitor::factory()->create(['store_id' => $store->id]);
        $nextDay = Visitor::factory()->create(['store_id' => $store->id]);
        $this->sessionFor($store, $inDay, 'https://shop.test/products/car', Carbon::parse('2026-12-26 21:30:00', 'UTC'));
        $this->sessionFor($store, $nextDay, 'https://shop.test/products/car', Carbon::parse('2026-12-27 21:30:00', 'UTC'));

        $row = collect($this->getJson('/api/entry-links?from=2026-12-27&to=2026-12-27&per_page=10')->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/products/car');
        $this->assertSame(1, $row['visits']);
        $this->assertSame(1, $row['unique_visitors']);

        $from = Carbon::parse('2026-12-27', 'Asia/Riyadh')->subDays(29)->toDateString();
        $this->assertSame('2026-11-28', $from);
        Carbon::setTestNow();
    }

    public function test_v20_missing_variant_does_not_fall_back_to_page_totals(): void
    {
        [$store] = $this->actingStore();
        $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/car?utm_source=tiktok', now()->subDays(20), 'TikTok', 'ad');
        for ($i = 0; $i < 7; $i++) {
            $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/car?gclid=g'.$i, now()->subDays(2), 'Google', 'ad');
        }

        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $row = $this->getJson('/api/campaigns?exact=1&from='.$from.'&to='.$to.'&entry_url='.urlencode('https://shop.test/products/car'))
            ->assertOk()
            ->json('data.0');
        $this->assertSame(7, $row['visits']);
        $tiktok = collect($row['sources'])->firstWhere('name', 'TikTok');
        $this->assertNull($tiktok);
        $this->assertSame(7, $row['funnel']['unique_visitors']);
    }

    public function test_v21_weighted_engagement_summary_stays_session_based(): void
    {
        [$store] = $this->actingStore();
        $a = $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/car', now()->subHours(3));
        $this->event($a, 'whatsapp_click');
        $this->pageView($this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/hat', now()->subHours(2)), 2);

        $summary = $this->getJson($this->entryLinksUrl(['per_page' => 25]))->json('summary');
        $this->assertSame(2, $summary['total_visits']);
        $this->assertSame(1, $summary['total_engaged']);
        $this->assertEquals(50, $summary['engaged_rate']);
        $this->assertEquals(50, $summary['bounce_rate']);
    }

    public function test_v22_behavior_payloads_include_funnel_without_identity_lists(): void
    {
        [$store] = $this->actingStore();
        $session = $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/products/car?utm_source=google', now()->subHour(), 'Google', 'ad');
        $this->event($session, 'whatsapp_click');

        $page = $this->getJson('/api/campaigns?exact=1&'.$this->periodQuery().'&entry_url='.urlencode('https://shop.test/products/car'))
            ->assertOk()
            ->json('data.0');
        $this->assertFunnel($page['funnel'], 1, 1, 0, 0, 0, 0);
        $this->assertArrayNotHasKey('_visitor_ids', $page);
        $this->assertArrayNotHasKey('_ids', $page['funnel']);

        $source = collect($page['sources'])->firstWhere('name', 'Google');
        $this->assertArrayHasKey('funnel', $source);
        $this->assertArrayHasKey('funnel', $source['links'][0]);
    }

    public function test_v24_later_purchase_follows_attribution_session_not_repeat_visits(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $first = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subDays(10), 'Google', 'ad');
        $this->sessionFor($store, $visitor, 'https://shop.test/products/car', now()->subDay(), 'TikTok', 'ad');
        $this->order($store, $first, 110, now()->subHours(3));

        $from = now('Asia/Riyadh')->subDays(12)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $row = collect($this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=10")->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/products/car');
        $this->assertSame(1, $row['orders']);
        $this->assertEquals(110, $row['sales']);
        $this->assertSame(1, $row['buyers']);
    }

    /**
     * @param  array<string, mixed>  $funnel
     */
    protected function assertFunnel(array $funnel, int $visitors, int $whatsapp, int $cart, int $checkout, int $same, int $later): void
    {
        $this->assertSame($visitors, $funnel['unique_visitors']);
        $this->assertSame($whatsapp, $funnel['whatsapp_clicks']);
        $this->assertSame($cart, $funnel['add_to_cart']);
        $this->assertSame($checkout, $funnel['checkout_reached']);
        $this->assertSame($same, $funnel['buyers_same_session']);
        $this->assertSame($later, $funnel['buyers_later']);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    protected function actingStore(): array
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $store->users()->attach($user);
        Sanctum::actingAs($user);
        $this->withHeader('X-Store-Id', (string) $store->id);

        return [$store, $user];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function entryLinksUrl(array $overrides = []): string
    {
        return '/api/entry-links?'.http_build_query(array_merge([
            'from' => now('Asia/Riyadh')->subDays(7)->toDateString(),
            'to' => now('Asia/Riyadh')->toDateString(),
            'per_page' => 25,
        ], $overrides));
    }

    protected function periodQuery(): string
    {
        return http_build_query([
            'from' => now('Asia/Riyadh')->subDays(7)->toDateString(),
            'to' => now('Asia/Riyadh')->toDateString(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function entryRow(Store $store, string $url): array
    {
        return collect($this->getJson($this->entryLinksUrl())->assertOk()->json('data'))
            ->firstWhere('entry_url', $url);
    }

    protected function sessionFor(
        Store $store,
        Visitor $visitor,
        string $url,
        \DateTimeInterface $startedAt,
        string $source = 'Google',
        string $type = 'organic',
        ?int $trackingLinkId = null
    ): TrackingSession {
        return TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => $url,
            'source_name' => $source,
            'visit_type' => $type,
            'tracking_link_id' => $trackingLinkId,
            'started_at' => $startedAt,
            'last_activity_at' => $startedAt,
        ]);
    }

    protected function pageView(TrackingSession $session, int $duration): void
    {
        PageView::query()->create([
            'tracking_session_id' => $session->id,
            'url' => $session->entry_url,
            'viewed_at' => $session->started_at,
            'duration_seconds' => $duration,
        ]);
    }

    protected function event(TrackingSession $session, string $type): void
    {
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => $type,
            'occurred_at' => $session->started_at,
        ]);
    }

    protected function order(Store $store, TrackingSession $session, float $total, \DateTimeInterface $orderedAt): Order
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
        ]);
    }
}
