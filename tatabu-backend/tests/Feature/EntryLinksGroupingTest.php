<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Product;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\TrafficSource;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EntryLinksGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_links_group_tracking_params_and_keep_sources_and_sales(): void
    {
        [$store] = $this->actingStore();
        TrafficSource::query()->where('name', 'Google')->update(['logo' => 'https://cdn.test/google.png']);

        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $tiktok = $this->makeSession($store, 'https://shop.test/products/car?utm_source=tiktok&ttclid=abc', 'TikTok', 'ad');
        $google = $this->makeSession($store, 'https://shop.test/products/car?gclid=xyz', 'Google', 'ad');
        $this->makeSession($store, 'https://shop.test/products/car?color=red&utm_medium=cpc', 'Google', 'ad');

        PageView::query()->create([
            'tracking_session_id' => $tiktok->id,
            'url' => $tiktok->entry_url,
            'title' => 'سيارة أطفال',
            'viewed_at' => $tiktok->started_at,
        ]);

        $this->order($store, $tiktok, 250);
        $this->order($store, $google, 100);

        $response = $this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=25")
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('per_page', 25)
            ->assertJsonPath('last_page', 1)
            ->assertJsonPath('summary.total_visits', 3)
            ->assertJsonPath('summary.total_orders', 2)
            ->assertJsonPath('summary.total_sales', 350)
            ->assertJsonPath('summary.total_unique_visitors', 3)
            ->assertJsonPath('summary.total_buyers', 2)
            ->assertJsonPath('summary.conversion_rate', 66.67);

        $rows = collect($response->json('data'))->keyBy('entry_url');
        $merged = $rows['https://shop.test/products/car'];
        $separate = $rows['https://shop.test/products/car?color=red'];

        $this->assertSame(2, $merged['visits']);
        $this->assertSame(2, $merged['unique_visitors']);
        $this->assertSame(2, $merged['buyers']);
        $this->assertSame(2, $merged['orders']);
        $this->assertSame(2, $merged['engaged_count']);
        $this->assertSame(0, $merged['bounce_count']);
        $this->assertEquals(100, $merged['conversion_rate']);
        $this->assertEquals(350, $merged['sales']);
        $this->assertSame('سيارة أطفال', $merged['page_title']);
        $this->assertNotNull($merged['last_purchase_at']);
        $this->assertSame(1, $separate['visits']);
        $this->assertSame(0, $separate['orders']);

        $sources = collect($merged['sources'])->keyBy('name');
        $this->assertSame(1, $sources['TikTok']['visits']);
        $this->assertSame(1, $sources['TikTok']['ad_visits']);
        $this->assertSame(0, $sources['TikTok']['organic_visits']);
        $this->assertSame(1, $sources['TikTok']['orders']);
        $this->assertSame(1, $sources['TikTok']['buyers']);
        $this->assertSame(1, $sources['TikTok']['unique_visitors']);
        $this->assertEquals(250, $sources['TikTok']['sales']);
        $this->assertSame('ad', $sources['TikTok']['types'][0]['visit_type']);
        $this->assertSame(1, $sources['TikTok']['types'][0]['buyers']);
        $this->assertSame(1, $sources['Google']['orders']);
        $this->assertEquals(100, $sources['Google']['sales']);
        $this->assertSame('https://cdn.test/google.png', $sources['Google']['logo']);

        $tiktokLinks = collect($sources['TikTok']['links']);
        $googleLinks = collect($sources['Google']['links']);
        $this->assertCount(1, $tiktokLinks);
        $this->assertSame('https://shop.test/products/car?utm_source=tiktok', $tiktokLinks[0]['entry_url']);
        $this->assertSame('ad', $tiktokLinks[0]['visit_type']);
        $this->assertSame(1, $tiktokLinks[0]['unique_visitors']);
        $this->assertSame(1, $tiktokLinks[0]['buyers']);
        $this->assertEquals(250, $tiktokLinks[0]['sales']);
        $this->assertCount(1, $googleLinks);
        $this->assertSame('https://shop.test/products/car', $googleLinks[0]['entry_url']);
        $this->assertSame(1, $googleLinks[0]['unique_visitors']);
        $this->assertEquals(100, $googleLinks[0]['sales']);
        $this->assertFalse($googleLinks->contains(fn (array $link) => str_contains($link['entry_url'], 'utm_source=tiktok')));
        $this->assertFalse($tiktokLinks->contains(fn (array $link) => $link['entry_url'] === 'https://shop.test/products/car'));

        $colorLinks = collect($separate['sources'])->keyBy('name')['Google']['links'];
        $this->assertSame('https://shop.test/products/car?color=red&utm_medium=cpc', $colorLinks[0]['entry_url']);
        $this->assertCount(1, $colorLinks);

        $this->getJson('/api/entry-links?from='.$from.'&to='.$to.'&q='.urlencode('color=red'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.entry_url', 'https://shop.test/products/car?color=red')
            ->assertJsonPath('suggestions.0.visits', 1);

        $this->getJson('/api/campaigns?exact=1&from='.$from.'&to='.$to.'&entry_url='.urlencode('https://shop.test/products/car?utm_source=tiktok&ttclid=abc'))
            ->assertOk()
            ->assertJsonPath('data.0.entry_url', 'https://shop.test/products/car')
            ->assertJsonPath('data.0.visits', 2)
            ->assertJsonPath('data.0.orders', 2)
            ->assertJsonPath('data.0.sales', 350);
    }

    public function test_visit_page_uses_unique_buyers_and_broader_engagement(): void
    {
        [$store] = $this->actingStore();
        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);

        $home = $this->sessionFor($store, $visitor, 'https://shop.test/pages/home', 'Google', 'organic', now()->subDays(2));
        $this->pageView($home, 1);
        $this->event($home, 'whatsapp_click');

        $quiet = $this->sessionFor($store, $visitor, 'https://shop.test/products/quiet', 'TikTok', 'ad', now()->subDay());
        $this->pageView($quiet, 20);

        $first = $this->makeSession($store, 'https://shop.test/products/car', 'Google', 'ad');
        $first->forceFill(['started_at' => now()->subDays(3), 'last_activity_at' => now()->subDays(3)])->save();
        $later = $this->sessionFor($store, Visitor::query()->findOrFail($first->visitor_id), 'https://shop.test/products/car', 'Google', 'organic', now()->subDay());
        $this->order($store, $later, 80);
        $this->order($store, $later, 20);

        $this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=10")
            ->assertOk()
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('summary.total_unique_visitors', 2)
            ->assertJsonPath('summary.total_buyers', 1)
            ->assertJsonPath('summary.total_orders', 2);

        $rows = collect($this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=10")->json('data'))->keyBy('entry_url');

        $this->assertSame(1, $rows['https://shop.test/pages/home']['visits']);
        $this->assertSame(1, $rows['https://shop.test/pages/home']['engaged_count']);
        $this->assertSame(0, $rows['https://shop.test/pages/home']['bounce_count']);
        $this->assertSame(1, $rows['https://shop.test/products/quiet']['bounce_count']);
        $this->assertSame(0, $rows['https://shop.test/products/quiet']['engaged_count']);

        $car = $rows['https://shop.test/products/car'];
        $this->assertSame(2, $car['visits']);
        $this->assertSame(1, $car['unique_visitors']);
        $this->assertSame(1, $car['buyers']);
        $this->assertSame(2, $car['orders']);
        $this->assertEquals(100, $car['sources'][0]['conversion_rate']);
        $this->assertSame('ad', $car['sources'][0]['types'][0]['visit_type']);
        $this->assertSame(1, $car['sources'][0]['types'][0]['unique_visitors']);
        $this->assertSame(1, $car['sources'][0]['types'][0]['buyers']);
        $this->assertCount(1, $car['sources'][0]['types']);

        $this->getJson('/api/campaigns?from='.$from.'&to='.$to.'&entry_url='.urlencode('https://shop.test/pages/home'))
            ->assertOk()
            ->assertJsonPath('data.0.engaged_count', 0)
            ->assertJsonPath('data.0.bounce_count', 1);
    }

    public function test_entry_links_match_product_photo_and_name_search(): void
    {
        [$store] = $this->actingStore();
        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $this->makeSession($store, 'https://shop.test/ar/products/car', 'Google', 'ad');
        $this->makeSession($store, 'https://shop.test/', 'Google', 'organic');

        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'car-1',
            'name' => 'سيارة أطفال كهربائية',
            'image_url' => 'https://cdn.test/car.webp',
            'url' => 'https://shop.test/products/car',
        ]);

        $rows = collect($this->getJson("/api/entry-links?from={$from}&to={$to}&sort_by=unique_visitors")
            ->assertOk()
            ->json('data'))->keyBy('entry_url');

        $this->assertSame('سيارة أطفال كهربائية', $rows['https://shop.test/ar/products/car']['product_name']);
        $this->assertSame('https://cdn.test/car.webp', $rows['https://shop.test/ar/products/car']['image_url']);
        $this->assertNull($rows['https://shop.test/']['image_url']);

        $store->forceFill(['logo_url' => 'https://cdn.test/logo.png'])->save();
        $withLogo = collect($this->getJson("/api/entry-links?from={$from}&to={$to}&sort_by=unique_visitors")
            ->assertOk()
            ->json('data'))->keyBy('entry_url');
        $this->assertSame('https://cdn.test/logo.png', $withLogo['https://shop.test/']['image_url']);

        $this->getJson('/api/entry-links?from='.$from.'&to='.$to.'&q='.urlencode('كهربائية'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.entry_url', 'https://shop.test/ar/products/car')
            ->assertJsonPath('suggestions.0.product_name', 'سيارة أطفال كهربائية');

        $this->getJson("/api/entry-links?from={$from}&to={$to}&sort_by=last_purchase_at")
            ->assertOk();
    }

    public function test_visit_cards_and_columns_follow_excel_unique_counts(): void
    {
        [$store] = $this->actingStore();
        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);

        $first = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', 'Google', 'ad', now()->subDays(3));
        $this->event($first, 'add_to_cart');
        $this->event($first, 'whatsapp_click');
        EventLog::query()->create([
            'tracking_session_id' => $first->id,
            'type' => 'checkout_reached',
            'meta' => ['url' => 'https://shop.test/cart'],
            'occurred_at' => $first->started_at,
        ]);

        $second = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', 'Google', 'organic', now()->subDays(2));
        $this->event($second, 'add_to_cart');
        $this->event($second, 'whatsapp_click');
        PageView::query()->create([
            'tracking_session_id' => $second->id,
            'url' => 'https://shop.test/checkout',
            'viewed_at' => $second->started_at,
            'duration_seconds' => 12,
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $second->id,
            'type' => 'checkout_reached',
            'meta' => ['url' => 'https://shop.test/checkout'],
            'occurred_at' => $second->started_at,
        ]);

        $later = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', 'Google', 'organic', now()->subDay());
        $this->order($store, $later, 80);
        $cancelled = $this->order($store, $later, 40);
        $cancelled->forceFill(['status' => 'cancelled'])->save();

        $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/cart', 'Google', 'organic', now()->subDay());
        $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), 'https://shop.test/categories/toys', 'Google', 'organic', now()->subDay());
        $store->forceFill(['logo_url' => 'https://cdn.test/logo.png'])->save();

        $response = $this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=25&sort_by=add_to_cart&sort_dir=desc")
            ->assertOk();

        $rows = collect($response->json('data'))->keyBy('entry_url');
        $this->assertFalse($rows->has('https://shop.test/cart'));
        $this->assertSame('https://cdn.test/logo.png', $rows['https://shop.test/categories/toys']['image_url']);

        $car = $rows['https://shop.test/products/car'];
        $this->assertSame(3, $car['visits']);
        $this->assertSame(1, $car['unique_visitors']);
        $this->assertSame(1, $car['add_to_cart']);
        $this->assertSame(1, $car['whatsapp_clicks']);
        $this->assertSame(1, $car['checkout_reached']);
        $this->assertSame(1, $car['buyers']);
        $this->assertSame(1, $car['orders']);
        $this->assertEquals(80, $car['sales']);
        $this->assertSame(0, $car['orders_same_session']);
        $this->assertSame(1, $car['orders_30_days']);

        $response->assertJsonPath('summary.total_add_to_cart', 1)
            ->assertJsonPath('summary.total_whatsapp', 1)
            ->assertJsonPath('summary.total_checkout', 1)
            ->assertJsonPath('summary.total_buyers', 1)
            ->assertJsonPath('summary.total_sales', 80)
            ->assertJsonPath('summary.total_orders_same_session', 0)
            ->assertJsonPath('summary.total_orders_30_days', 1);
    }

    public function test_returning_buyer_after_45_days_stays_on_the_first_known_visit(): void
    {
        [$store] = $this->actingStore();
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $this->sessionFor($store, $visitor, 'https://shop.test/products/car', 'Google', 'ad', now()->subDays(50));
        $recent = $this->sessionFor($store, $visitor, 'https://shop.test/products/car', 'Google', 'organic', now()->subDays(2));
        $this->order($store, $recent, 90);

        $recentFrom = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $recentCar = collect($this->getJson("/api/entry-links?from={$recentFrom}&to={$to}&per_page=10")->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/products/car');

        $this->assertSame(0, $recentCar['buyers'] ?? 0);
        $this->assertSame(0, $recentCar['orders'] ?? 0);

        $firstFrom = now('Asia/Riyadh')->subDays(50)->toDateString();
        $firstCar = collect($this->getJson("/api/entry-links?from={$firstFrom}&to={$to}&per_page=10")->json('data'))
            ->firstWhere('entry_url', 'https://shop.test/products/car');

        $this->assertSame(1, $firstCar['buyers']);
        $this->assertSame(1, $firstCar['orders']);
        $this->assertEquals(90, $firstCar['sales']);
    }

    public function test_entry_links_default_to_five_per_page(): void
    {
        $this->actingStore();
        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();

        $this->getJson("/api/entry-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('per_page', 5);

        $this->getJson("/api/entry-links?from={$from}&to={$to}&per_page=5")
            ->assertOk()
            ->assertJsonPath('per_page', 5);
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

    protected function makeSession(Store $store, string $url, string $source, string $type): TrackingSession
    {
        return $this->sessionFor($store, Visitor::factory()->create(['store_id' => $store->id]), $url, $source, $type, now()->subDay());
    }

    protected function sessionFor(Store $store, Visitor $visitor, string $url, string $source, string $type, \DateTimeInterface $startedAt): TrackingSession
    {
        return TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => $url,
            'source_name' => $source,
            'visit_type' => $type,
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

    protected function order(Store $store, TrackingSession $session, float $total): Order
    {
        return Order::query()->create([
            'store_id' => $store->id,
            'salla_order_id' => random_int(1000, 999999),
            'visitor_id' => $session->visitor_id,
            'identity_id' => $session->identity_id,
            'tracking_session_id' => $session->id,
            'first_entry_url' => $session->entry_url,
            'total' => $total,
            'ordered_at' => now()->subHours(12),
        ]);
    }
}
