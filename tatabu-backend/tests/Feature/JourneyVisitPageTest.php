<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PageView;
use App\Models\Product;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JourneyVisitPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_journey_visit_includes_page_name_and_product_image_when_present(): void
    {
        $store = $this->actingStore();
        $store->update(['name' => 'متجر التجربة']);

        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'car-1',
            'name' => 'اسم الكتالوج',
            'price' => 750,
            'image_url' => 'https://cdn.test/car.jpg',
            'url' => 'https://www.shop.test/products/car',
            'status' => 'published',
        ]);
        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => '184823',
            'name' => 'سيارة من المعرف',
            'price' => 100,
            'image_url' => 'https://cdn.test/salla.jpg',
            'url' => 'https://salla.sa/demo/car/p184823',
            'status' => 'published',
        ]);
        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'named',
            'name' => 'منتج بالاسم',
            'price' => 50,
            'image_url' => 'javascript:alert(1)',
            'url' => 'https://shop.test/products/named',
            'status' => 'published',
        ]);
        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'safe-name',
            'name' => 'منتج بالاسم',
            'price' => 50,
            'image_url' => 'https://cdn.test/named.jpg',
            'url' => 'https://other.test/not-the-entry',
            'status' => 'published',
        ]);

        $productVisit = $this->makeVisit($store, 'https://shop.test/products/car?utm_source=snapchat&ScCid=abc', [
            ['url' => 'https://shop.test/products/car?utm_source=snapchat&ScCid=abc', 'title' => 'سيارة أطفال | متجر التجربة'],
        ], null, 8, 'Snapchat', 'ad');
        $this->makeVisit($store, 'https://shop.test/car/p184823?utm_source=snapchat', [
            ['url' => 'https://shop.test/car/p184823?utm_source=snapchat', 'title' => null],
        ], $productVisit['visitor'], 6);
        $this->makeVisit($store, 'https://shop.test/landing/special', [
            ['url' => 'https://shop.test/landing/special', 'title' => 'منتج بالاسم - متجر التجربة'],
        ], $productVisit['visitor'], 4);
        $homeVisit = $this->makeVisit($store, 'https://shop.test/?utm_source=google', [
            ['url' => 'https://shop.test/?utm_source=google', 'title' => 'متجر التجربة'],
        ], $productVisit['visitor'], 1);

        $order = Order::query()->create([
            'store_id' => $store->id,
            'visitor_id' => $productVisit['visitor']->id,
            'tracking_session_id' => $homeVisit['session']->id,
            'salla_order_id' => 501071502,
            'customer_name' => 'ميم المالكي',
            'total' => 750,
            'ordered_at' => now(),
        ]);

        $sessions = $this->getJson('/api/orders/'.$order->id.'/journey')
            ->assertOk()
            ->json('sessions');

        $this->assertCount(4, $sessions);
        $this->assertSame('Snapchat', $sessions[0]['source_name']);
        $this->assertSame('ad', $sessions[0]['visit_type']);
        $this->assertSame('سيارة أطفال', $sessions[0]['page_title']);
        $this->assertSame('https://cdn.test/car.jpg', $sessions[0]['product_image_url']);
        $this->assertSame('سيارة من المعرف', $sessions[1]['page_title']);
        $this->assertSame('https://cdn.test/salla.jpg', $sessions[1]['product_image_url']);
        $this->assertSame('منتج بالاسم', $sessions[2]['page_title']);
        $this->assertSame('https://cdn.test/named.jpg', $sessions[2]['product_image_url']);
        $this->assertNull($sessions[3]['page_title']);
        $this->assertNull($sessions[3]['product_image_url']);
        $this->assertFalse($sessions[3]['is_product']);
    }

    public function test_homepage_uses_the_store_logo_and_a_product_without_an_image_stays_a_product(): void
    {
        $store = $this->actingStore();
        $store->update(['name' => 'متجر التجربة', 'logo_url' => 'https://cdn.test/logo.png']);

        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'plain',
            'name' => 'منتج بلا صورة',
            'price' => 10,
            'image_url' => null,
            'url' => 'https://shop.test/products/plain',
            'status' => 'published',
        ]);

        $productVisit = $this->makeVisit($store, 'https://shop.test/products/plain', [
            ['url' => 'https://shop.test/products/plain', 'title' => 'منتج بلا صورة'],
        ], null, 8, 'Google', 'organic');
        $this->makeVisit($store, 'https://shop.test/?utm_source=google', [
            ['url' => 'https://shop.test/?utm_source=google', 'title' => 'متجر التجربة'],
        ], $productVisit['visitor'], 1, 'Google', 'organic');

        $order = Order::query()->create([
            'store_id' => $store->id,
            'visitor_id' => $productVisit['visitor']->id,
            'tracking_session_id' => $productVisit['session']->id,
            'salla_order_id' => 501071503,
            'customer_name' => 'ميم المالكي',
            'total' => 10,
            'ordered_at' => now(),
        ]);

        $response = $this->getJson('/api/orders/'.$order->id.'/journey')->assertOk();
        $response->assertJsonPath('store_logo_url', 'https://cdn.test/logo.png');
        $response->assertJsonPath('order.first_source_name', 'Google');
        $response->assertJsonPath('order.last_source_name', 'Google');
        $sessions = $response->json('sessions');
        $this->assertTrue($sessions[0]['is_product']);
        $this->assertNull($sessions[0]['product_image_url']);
        $this->assertSame('منتج بلا صورة', $sessions[0]['page_title']);
        $this->assertFalse($sessions[1]['is_product']);
        $this->assertNull($sessions[1]['product_image_url']);
    }

    public function test_orders_are_grouped_by_identity_and_journey_keeps_visits_after_purchase(): void
    {
        $store = $this->actingStore();
        $first = $this->makeVisit($store, 'https://shop.test/products/car', [
            ['url' => 'https://shop.test/products/car', 'title' => 'سيارة'],
        ], null, 5, 'Google', 'organic');
        $first['visitor']->forceFill(['identity_id' => \App\Models\Identity::query()->create(['store_id' => $store->id])->id])->save();
        $first['session']->forceFill(['identity_id' => $first['visitor']->identity_id])->save();

        $second = $this->makeVisit($store, 'https://shop.test/', [
            ['url' => 'https://shop.test/', 'title' => 'الرئيسية'],
        ], $first['visitor'], 1, 'Snapchat', 'ad');
        $second['session']->forceFill(['identity_id' => $first['visitor']->identity_id])->save();

        $after = $this->makeVisit($store, 'https://shop.test/pages/contact', [
            ['url' => 'https://shop.test/pages/contact', 'title' => 'تواصل'],
        ], $first['visitor'], 0, 'Google', 'organic');
        $after['session']->forceFill([
            'identity_id' => $first['visitor']->identity_id,
            'started_at' => now()->addHour(),
            'last_activity_at' => now()->addHour()->addMinutes(2),
        ])->save();

        $orderA = Order::query()->create([
            'store_id' => $store->id,
            'visitor_id' => $first['visitor']->id,
            'identity_id' => $first['visitor']->identity_id,
            'tracking_session_id' => $first['session']->id,
            'salla_order_id' => 11,
            'customer_name' => 'يحي المالكي',
            'phone' => '966569920945',
            'total' => 750,
            'ordered_at' => now()->subDays(4),
        ]);
        Order::query()->create([
            'store_id' => $store->id,
            'visitor_id' => $first['visitor']->id,
            'identity_id' => $first['visitor']->identity_id,
            'tracking_session_id' => $second['session']->id,
            'salla_order_id' => 12,
            'customer_name' => 'يحي المالكي',
            'phone' => '966569920945',
            'total' => 750,
            'ordered_at' => now()->subDay(),
        ]);

        $list = $this->getJson('/api/orders')->assertOk();
        $list->assertJsonPath('total', 1);
        $list->assertJsonPath('data.0.customer_name', 'يحي المالكي');
        $list->assertJsonPath('data.0.orders_count', 2);
        $this->assertEquals(1500, (float) $list->json('data.0.total'));

        $journey = $this->getJson('/api/orders/'.$orderA->id.'/journey')->assertOk();
        $this->assertCount(3, $journey->json('sessions'));
        $this->assertCount(2, $journey->json('orders'));
        $this->assertSame('Snapchat', $journey->json('sessions.1.source_name'));
        $this->assertSame('ad', $journey->json('sessions.1.visit_type'));
    }

    public function test_tracking_link_name_is_returned_only_for_tracking_link_source(): void
    {
        $store = $this->actingStore();
        $link = \App\Models\TrackingLink::query()->create([
            'store_id' => $store->id,
            'code' => 'abc123',
            'name' => 'إعلان السيارات الكهربائية',
            'destination_url' => 'https://shop.test/products/car',
            'status' => 'active',
        ]);
        $visit = $this->makeVisit($store, 'https://shop.test/products/car?tt=abc123', [
            ['url' => 'https://shop.test/products/car?tt=abc123', 'title' => 'سيارة'],
        ], null, 2, 'رابط تتبع', 'ad');
        $visit['session']->forceFill([
            'tracking_link_id' => $link->id,
            'source_method' => 'tracking_link',
        ])->save();

        $order = Order::query()->create([
            'store_id' => $store->id,
            'visitor_id' => $visit['visitor']->id,
            'tracking_session_id' => $visit['session']->id,
            'salla_order_id' => 77,
            'customer_name' => 'عبدالله خالد',
            'total' => 166,
            'ordered_at' => now(),
        ]);

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.0.last_tracking_link_name', 'إعلان السيارات الكهربائية')
            ->assertJsonPath('data.0.last_source_name', 'رابط تتبع');

        $this->getJson('/api/orders/'.$order->id.'/journey')
            ->assertOk()
            ->assertJsonPath('sessions.0.tracking_link_name', 'إعلان السيارات الكهربائية');
    }

    protected function actingStore(): Store
    {
        $user = User::factory()->create();
        $store = Store::factory()->create(['status' => 'active']);
        $store->users()->attach($user);
        Sanctum::actingAs($user);
        $this->withHeader('X-Store-Id', (string) $store->id);

        return $store;
    }

    /**
     * @param  list<array{url: string, title: ?string}>  $pages
     * @return array{visitor: Visitor, session: TrackingSession}
     */
    protected function makeVisit(Store $store, string $entryUrl, array $pages, ?Visitor $visitor = null, int $daysAgo = 8, ?string $sourceName = null, ?string $visitType = null): array
    {
        $visitor ??= Visitor::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => (string) Str::uuid(),
        ]);

        $started = now()->subDays($daysAgo)->setTime(3, 7);
        $session = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => $entryUrl,
            'source_name' => $sourceName,
            'visit_type' => $visitType,
            'started_at' => $started,
            'last_activity_at' => $started->copy()->addMinutes(2),
        ]);

        foreach ($pages as $offset => $page) {
            PageView::query()->create([
                'tracking_session_id' => $session->id,
                'url' => $page['url'],
                'title' => $page['title'],
                'viewed_at' => $started->copy()->addSeconds($offset),
                'duration_seconds' => 47,
            ]);
        }

        return ['visitor' => $visitor, 'session' => $session];
    }
}
