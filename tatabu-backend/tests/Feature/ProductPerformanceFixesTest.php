<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Salla\SallaCatalogSync;
use App\Services\Salla\SallaProductMapper;
use App\Services\Zid\ZidCatalogSync;
use App\Services\Zid\ZidProductMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductPerformanceFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_null_inventory_does_not_wipe_confirmed_quantity_and_zero_is_kept(): void
    {
        $store = Store::factory()->zid()->create();
        $mapper = app(ZidProductMapper::class);
        $mapper->upsert($store, [
            'id' => 'inv-1',
            'name' => 'منتج',
            'quantity' => 7,
            'is_published' => true,
        ]);
        $mapper->upsert($store, [
            'id' => 'inv-1',
            'name' => 'منتج',
            'quantity' => null,
        ]);
        $this->assertSame(7, Product::query()->where('external_product_id', 'inv-1')->value('inventory_quantity'));

        $mapper->upsert($store, [
            'id' => 'inv-1',
            'quantity' => 0,
            'is_published' => true,
        ]);
        $this->assertSame(0, Product::query()->where('external_product_id', 'inv-1')->value('inventory_quantity'));

        $mapper->upsert($store, [
            'id' => 'inv-1',
            'quantity' => 12,
        ]);
        $this->assertSame(12, Product::query()->where('external_product_id', 'inv-1')->value('inventory_quantity'));
    }

    public function test_partial_update_keeps_categories_and_explicit_empty_list_clears_them(): void
    {
        $store = Store::factory()->zid()->create();
        $mapper = app(ZidProductMapper::class);
        $mapper->upsert($store, [
            'id' => 'cat-1',
            'name' => 'منتج',
            'categories' => [
                ['id' => 1, 'name' => 'أ'],
                ['id' => 2, 'name' => 'ب'],
            ],
        ]);
        $mapper->upsert($store, [
            'id' => 'cat-1',
            'name' => 'اسم جديد',
        ]);
        $product = Product::query()->where('external_product_id', 'cat-1')->first();
        $this->assertSame(2, $product->categories()->count());

        $mapper->upsert($store, [
            'id' => 'cat-1',
            'categories' => [],
        ]);
        $this->assertSame(0, $product->fresh()->categories()->count());
    }

    public function test_salla_partial_null_quantity_keeps_stock_and_status(): void
    {
        $store = Store::factory()->create();
        $mapper = app(SallaProductMapper::class);
        $mapper->upsert($store, [
            'id' => 9,
            'name' => 'سكوتر',
            'status' => 'sale',
            'quantity' => 7,
        ]);
        $mapper->upsert($store, [
            'id' => 9,
            'name' => 'سكوتر محدّث',
            'quantity' => null,
            'is_available' => true,
        ]);
        $product = Product::query()->where('external_product_id', '9')->first();
        $this->assertSame(7, $product->inventory_quantity);
        $this->assertSame('published', $product->status);
    }

    public function test_salla_failed_product_page_does_not_mark_catalog_success(): void
    {
        $store = Store::factory()->create([
            'access_token' => 'token',
            'refresh_token' => 'refresh',
            'token_expires_at' => now()->addDays(10),
            'catalog_synced_at' => now()->subDay(),
            'catalog_sync_status' => 'complete',
        ]);

        Http::fake([
            'api.salla.dev/admin/v2/products*' => Http::response(['error' => 'no'], 500),
        ]);

        app(SallaCatalogSync::class)->sync($store->fresh());
        $store->refresh();
        $this->assertSame('failed', $store->catalog_sync_status);
        $this->assertNotNull($store->catalog_sync_error);
        $this->assertTrue($store->catalog_synced_at->lt(now()->subHours(12)));
    }

    public function test_salla_category_pages_are_all_imported_and_failed_page_keeps_old_rows(): void
    {
        $store = Store::factory()->create([
            'access_token' => 'token',
            'refresh_token' => 'refresh',
            'token_expires_at' => now()->addDays(10),
        ]);
        StoreCategory::query()->create(['store_id' => $store->id, 'external_id' => '99', 'name' => 'قديم']);

        Http::fake([
            'api.salla.dev/admin/v2/products*' => Http::response([
                'data' => [],
                'pagination' => ['currentPage' => 1, 'totalPages' => 1],
            ]),
            'api.salla.dev/admin/v2/categories*' => Http::sequence()
                ->push([
                    'data' => [['id' => 1, 'name' => 'أ']],
                    'pagination' => ['currentPage' => 1, 'totalPages' => 2],
                ])
                ->push(['error' => 'no'], 500),
        ]);

        app(SallaCatalogSync::class)->sync($store->fresh());
        $this->assertSame(1, StoreCategory::query()->where('external_id', '1')->count());
        $this->assertSame(1, StoreCategory::query()->where('external_id', '99')->count());
        $this->assertNotSame('complete', $store->fresh()->catalog_sync_status);
    }

    public function test_noview_card_waits_until_tracking_covers_thirty_completed_days(): void
    {
        [$store, $user] = $this->actingStore([
            'tracking_started_at' => now()->subDays(12),
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'quiet',
            'name' => 'هادئ',
            'price' => 20,
            'status' => 'published',
            'inventory_quantity' => 4,
        ]);
        $product->forceFill(['created_at' => now()->subDays(40)])->save();

        Sanctum::actingAs($user);
        $pending = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $pending->assertJsonPath('card_availability.noview.ready', false);
        $pending->assertJsonPath('card_availability.noview.reason', 'tracking_pending');
        $this->assertNotContains('noview', $pending->json('data.0.matches'));

        $store->forceFill(['tracking_started_at' => now()->subDays(40)])->save();
        $ready = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $ready->assertJsonPath('card_availability.noview.ready', true);
        $this->assertContains('noview', $ready->json('data.0.matches'));
    }

    public function test_sales_change_cards_use_orders_without_old_tracking(): void
    {
        [$store, $user] = $this->actingStore([
            'tracking_started_at' => now()->subDay(),
        ]);
        $product = $this->product($store, 'grow');
        $this->sale($store, $product, 10, 100, now()->subDays(40));
        $this->sale($store, $product, 15, 150, now()->subDays(5));

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $response->assertJsonPath('card_availability.up.ready', true);
        $response->assertJsonPath('card_availability.visup.ready', false);
        $this->assertContains('up', $response->json('data.0.matches'));
    }

    public function test_incomplete_orders_keep_sales_cards_unready(): void
    {
        [$store, $user] = $this->actingStore([
            'orders_sync_status' => 'failed',
            'orders_coverage_from' => null,
            'orders_coverage_to' => null,
        ]);
        $this->product($store, 'wait-orders');

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $response->assertJsonPath('card_availability.up.ready', false);
        $response->assertJsonPath('card_availability.up.reason', 'orders_pending');
        $response->assertJsonPath('card_availability.down.ready', false);
    }

    public function test_cart_card_counts_adds_from_any_session(): void
    {
        [$store, $user] = $this->actingStore();
        $product = $this->product($store, 'cart-any');
        for ($i = 0; $i < 5; $i++) {
            $visitor = Visitor::factory()->create(['store_id' => $store->id]);
            $session = $this->visit($store, $visitor, now()->subDays(2));
            $this->event($session, 'add_to_cart', ['product_id' => 'cart-any']);
        }

        Sanctum::actingAs($user);
        $row = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk()->json('data.0');
        $this->assertContains('cart', $row['matches']);
        $this->assertSame($product->id, $row['id']);
    }

    public function test_category_open_uses_id_and_conversion_does_not_exceed_viewed_buyers(): void
    {
        [$store, $user] = $this->actingStore();
        $mapper = app(ZidProductMapper::class);
        $mapper->upsert($store, [
            'id' => 'p-a',
            'name' => 'عروض خاصة',
            'price' => 200,
            'is_published' => true,
            'quantity' => 3,
            'categories' => [['id' => 101, 'name' => 'عروض']],
        ]);
        $mapper->upsert($store, [
            'id' => 'p-b',
            'name' => 'آخر',
            'price' => 200,
            'is_published' => true,
            'quantity' => 3,
            'categories' => [['id' => 205, 'name' => 'عروض']],
        ]);
        $product = Product::query()->where('external_product_id', 'p-a')->first();
        $viewer = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->visit($store, $viewer, now()->subDay());
        $this->event($session, 'product_view', ['product_id' => 'p-a']);
        $this->sale($store, $product, 1, 200, now()->subHours(2), $viewer);
        $buyerOnly = Visitor::factory()->create(['store_id' => $store->id]);
        $this->sale($store, $product, 1, 200, now()->subHour(), $buyerOnly);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $categories = collect($response->json('categories'));
        $row = collect($response->json('data'))->firstWhere('external_product_id', 'p-a');
        $this->assertNotEmpty($row['category_ids']);
        $category = $categories->firstWhere('id', $row['category_ids'][0]);
        $this->assertNotNull($category);
        $this->assertSame('عروض', $category['name']);
        $this->assertSame(2, $row['buyers']);
        $this->assertEquals(400, $row['sales']);
        $this->assertLessThanOrEqual(100, $category['conversion_rate']);
        $this->assertEquals(100, $category['conversion_rate']);
        $this->assertArrayNotHasKey('visitor_ids', $row);
        $this->assertArrayNotHasKey('converted_visitor_ids', $row);
    }

    public function test_product_sources_split_utm_links_and_attribute_first_product_view(): void
    {
        [$store, $user] = $this->actingStore();
        $product = $this->product($store, 'car');
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $tiktok = $this->visit($store, $visitor, now()->subDays(3), 'https://demo.zid.store/car?utm_campaign=A&ttclid=1', 'TikTok');
        $this->event($tiktok, 'product_view', ['product_id' => 'car']);
        $again = $this->visit($store, $visitor, now()->subDays(2), 'https://demo.zid.store/car?utm_campaign=A&ttclid=2', 'TikTok');
        $this->event($again, 'product_view', ['product_id' => 'car']);
        $other = Visitor::factory()->create(['store_id' => $store->id]);
        $campaignB = $this->visit($store, $other, now()->subDay(), 'https://demo.zid.store/car?utm_campaign=B', 'TikTok');
        $this->event($campaignB, 'product_view', ['product_id' => 'car']);
        $snap = $this->visit($store, $visitor, now()->subHours(3), 'https://demo.zid.store/car', 'Snapchat');
        $this->sale($store, $product, 1, 750, now()->subHour(), $visitor, $snap->id);

        Sanctum::actingAs($user);
        $report = $this->getJson('/api/products/'.$product->id, ['X-Store-Id' => $store->id])->assertOk()->json('data');
        $tiktokSource = collect($report['sources'])->firstWhere('source', 'TikTok');
        $this->assertNotNull($tiktokSource);
        $this->assertEquals(750, $tiktokSource['sales']);
        $urls = collect($tiktokSource['links'])->pluck('entry_url')->all();
        $this->assertTrue(collect($urls)->contains(fn ($url) => str_contains((string) $url, 'utm_campaign=A')));
        $this->assertTrue(collect($urls)->contains(fn ($url) => str_contains((string) $url, 'utm_campaign=B')));
        $this->assertCount(2, $urls);
        $snapSource = collect($report['sources'])->firstWhere('source', 'Snapchat');
        $this->assertTrue($snapSource === null || (float) $snapSource['sales'] === 0.0);
        $this->assertEquals(50, $tiktokSource['conversion_rate']);
        $this->assertArrayNotHasKey('visitor_ids', $report['product']);
    }

    public function test_funnel_counts_unique_visitors_and_later_purchase_without_overlap(): void
    {
        [$store, $user] = $this->actingStore();
        $product = Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'funnel',
            'name' => 'قمع',
            'price' => 50,
            'status' => 'published',
            'inventory_quantity' => 4,
            'url' => 'https://demo.zid.store/products/funnel',
        ]);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        for ($i = 0; $i < 5; $i++) {
            $session = $this->visit($store, $visitor, now()->subHours(10 - $i), 'https://demo.zid.store/products/funnel');
            $this->event($session, 'product_view', ['product_id' => 'funnel']);
            $this->event($session, 'whatsapp_click', ['url' => 'https://demo.zid.store/products/funnel']);
        }
        $this->sale($store, $product, 1, 50, now()->subHours(2), $visitor);

        Sanctum::actingAs($user);
        $behavior = $this->getJson('/api/products/'.$product->id, ['X-Store-Id' => $store->id])->assertOk()->json('data.behavior');
        $this->assertSame(5, $behavior['visits']);
        $steps = collect($behavior['steps'])->keyBy('key');
        $this->assertSame(1, $steps['unique_visitors']['count']);
        $this->assertSame(1, $steps['whatsapp']['count']);
        $this->assertSame(0, $steps['purchased_same_session']['count']);
        $this->assertSame(1, $steps['purchased_later']['count']);
        $this->assertArrayNotHasKey('purchased_30_days', $steps);
    }

    public function test_checkout_counts_only_when_cart_contains_the_product(): void
    {
        [$store, $user] = $this->actingStore();
        $car = $this->product($store, 'car');
        $scooter = $this->product($store, 'scooter');
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->visit($store, $visitor, now()->subHour());
        $this->event($session, 'product_view', ['product_id' => 'car']);
        $this->event($session, 'product_view', ['product_id' => 'scooter']);
        $this->event($session, 'checkout_reached', ['product_ids' => ['scooter']]);

        Sanctum::actingAs($user);
        $carSteps = collect($this->getJson('/api/products/'.$car->id, ['X-Store-Id' => $store->id])->json('data.behavior.steps'))->keyBy('key');
        $scooterSteps = collect($this->getJson('/api/products/'.$scooter->id, ['X-Store-Id' => $store->id])->json('data.behavior.steps'))->keyBy('key');
        $this->assertSame(0, $carSteps['checkout']['count']);
        $this->assertSame(1, $scooterSteps['checkout']['count']);
    }

    public function test_later_rich_checkout_event_keeps_product_ids_without_duplicating_checkout(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 55111, 'status' => 'active']);
        $visitorId = (string) \Illuminate\Support\Str::uuid();
        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/checkout',
            'type' => 'event',
            'event_type' => 'checkout_reached',
        ])->assertOk();
        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://demo.salla.sa/checkout',
            'type' => 'event',
            'event_type' => 'checkout_reached',
            'meta' => ['product_ids' => ['77']],
        ])->assertOk();

        $this->assertSame(1, EventLog::query()->where('type', 'checkout_reached')->count());
        $meta = EventLog::query()->where('type', 'checkout_reached')->first()->meta;
        $this->assertSame(['77'], $meta['product_ids']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: Store, 1: User}
     */
    private function actingStore(array $overrides = []): array
    {
        $user = User::factory()->create();
        $store = Store::factory()->zid()->create($overrides);
        $store->users()->attach($user);

        return [$store, $user];
    }

    private function product(Store $store, string $externalId): Product
    {
        return Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => $externalId,
            'name' => $externalId,
            'price' => 50,
            'status' => 'published',
            'inventory_quantity' => 8,
            'url' => 'https://demo.zid.store/'.$externalId,
        ]);
    }

    private function sale(
        Store $store,
        Product $product,
        int $quantity,
        float $total,
        mixed $orderedAt,
        ?Visitor $visitor = null,
        ?int $sessionId = null,
    ): void {
        $order = Order::query()->create([
            'store_id' => $store->id,
            'external_order_id' => (string) fake()->unique()->numerify('fix-#####'),
            'total' => $total,
            'ordered_at' => $orderedAt,
            'status' => 'new',
            'visitor_id' => $visitor?->id,
            'tracking_session_id' => $sessionId,
            'platform_customer_id' => null,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'external_product_id' => $product->external_product_id,
            'name' => $product->name,
            'quantity' => $quantity,
            'unit_price' => $quantity > 0 ? $total / $quantity : 0,
            'total' => $total,
        ]);
    }

    private function visit(Store $store, Visitor $visitor, \DateTimeInterface $at, string $url = 'https://demo.zid.store/products/item', string $source = 'TikTok'): TrackingSession
    {
        return TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'identity_id' => $visitor->identity_id,
            'entry_url' => $url,
            'source_name' => $source,
            'visit_type' => 'ad',
            'started_at' => $at,
            'last_activity_at' => $at,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function event(TrackingSession $session, string $type, ?array $meta = null): void
    {
        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => $type,
            'meta' => $meta,
            'occurred_at' => $session->started_at,
        ]);
    }
}
