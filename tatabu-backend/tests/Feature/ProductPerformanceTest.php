<?php

namespace Tests\Feature;

use App\Jobs\ProcessOrderWebhookJob;
use App\Models\EventLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Zid\ZidProductMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_inventory_stays_unknown_and_unlimited_stock_is_not_zero(): void
    {
        $store = Store::factory()->zid()->create();
        $mapper = app(ZidProductMapper::class);

        $mapper->upsert($store, [
            'id' => 'unknown-stock',
            'name' => 'بدون كمية',
            'price' => 10,
        ]);
        $mapper->upsert($store, [
            'id' => 'unlimited',
            'name' => 'مخزون مفتوح',
            'price' => 10,
            'is_infinite' => true,
            'quantity' => 0,
            'is_published' => true,
        ]);

        $unknown = Product::query()->where('external_product_id', 'unknown-stock')->first();
        $unlimited = Product::query()->where('external_product_id', 'unlimited')->first();

        $this->assertNull($unknown->inventory_quantity);
        $this->assertFalse($unknown->inventory_infinite);
        $this->assertSame('unknown', $unknown->status);
        $this->assertNull($unlimited->inventory_quantity);
        $this->assertTrue($unlimited->inventory_infinite);
    }

    public function test_same_visitor_counts_once_and_bounce_follows_engagement(): void
    {
        [$store, $user] = $this->actingStore();
        $product = Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'prod-1',
            'name' => 'سماعة',
            'price' => 80,
            'status' => 'published',
            'inventory_quantity' => 5,
        ]);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $bounced = $this->visit($store, $visitor, now()->subHours(3));
        $engaged = $this->visit($store, $visitor, now()->subHours(2));
        $this->event($bounced, 'product_view', ['product_id' => 'prod-1']);
        $this->event($engaged, 'product_view', ['product_id' => 'prod-1']);
        $this->event($engaged, 'add_to_cart', ['product_id' => 'prod-1']);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products/'.$product->id, ['X-Store-Id' => $store->id]);

        $response->assertOk();
        $row = $response->json('data.product');
        $this->assertSame(2, $row['visits']);
        $this->assertSame(1, $row['unique_visitors']);
        $this->assertSame(1, $row['add_to_cart']);
        $this->assertEquals(50, $row['bounce_rate']);
        $this->assertEquals(50, $row['engaged_rate']);
        $this->assertSame(1, $response->json('data.behavior.steps.4.count'));
        $this->assertSame('add_to_cart', $response->json('data.behavior.steps.4.key'));
    }

    public function test_add_to_cart_alone_does_not_count_as_a_product_visit(): void
    {
        [$store, $user] = $this->actingStore();
        $product = $this->product($store, 'prod-cart');
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->visit($store, $visitor, now()->subHour());
        $this->event($session, 'add_to_cart', ['product_id' => 'prod-cart']);

        Sanctum::actingAs($user);
        $row = $this->getJson('/api/products/'.$product->id, ['X-Store-Id' => $store->id])->assertOk()->json('data.product');

        $this->assertSame(0, $row['visits']);
        $this->assertSame(0, $row['unique_visitors']);
        $this->assertSame(1, $row['add_to_cart']);
    }

    public function test_lowering_the_visitor_threshold_changes_matching_products(): void
    {
        [$store, $user] = $this->actingStore();
        $product = $this->product($store, 'prod-2');
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->visit($store, $visitor, now()->subDay());
        $this->event($session, 'product_view', ['product_id' => 'prod-2']);

        Sanctum::actingAs($user);
        $before = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $this->assertNotContains('lowconv', $before->json('data.0.matches'));

        $rules = $before->json('rules');
        $rules['noSales'] = 1;
        $this->putJson('/api/product-insight-rules', $rules, ['X-Store-Id' => $store->id])->assertOk();

        $after = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $this->assertContains('lowconv', $after->json('data.0.matches'));
        $this->assertSame($product->id, $after->json('data.0.id'));
        $this->assertNotContains('qty', $after->json('data.0.matches'));
    }

    public function test_cancelled_orders_are_excluded_and_partial_returns_reduce_net_sales(): void
    {
        [$store, $user] = $this->actingStore();
        $product = $this->product($store, 'prod-sale');
        $this->sale($store, $product, 3, 90, 'new');
        $this->sale($store, $product, 2, 60, 'cancelled');
        $this->sale($store, $product, 4, 120, 'new', 1, 30);

        Sanctum::actingAs($user);
        $row = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk()->json('data.0');

        $this->assertSame(6, $row['quantity_sold']);
        $this->assertEquals(180, $row['sales']);
    }

    public function test_out_of_stock_with_demand_uses_sold_quantity(): void
    {
        [$store, $user] = $this->actingStore();
        $product = $this->product($store, 'prod-out', 0);
        $this->sale($store, $product, 3, 90, 'new', 0, 0, now()->subDay());

        Sanctum::actingAs($user);
        $row = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk()->json('data.0');

        $this->assertContains('empty', $row['matches']);
        $this->assertContains('out', $row['matches']);
    }

    public function test_status_update_without_products_keeps_existing_line_items(): void
    {
        $store = Store::factory()->zid()->create();
        $product = $this->product($store, 'prod-keep');

        ProcessOrderWebhookJob::dispatchSync($store->id, [
            'id' => '9001',
            'created_at' => now()->toDateTimeString(),
            'status' => ['slug' => 'new'],
            'has_line_items' => true,
            'line_items' => [[
                'external_product_id' => 'prod-keep',
                'name' => 'سماعة',
                'quantity' => 2,
                'unit_price' => 40,
                'total' => 80,
            ]],
        ], 'order.create');

        ProcessOrderWebhookJob::dispatchSync($store->id, [
            'id' => '9001',
            'status' => ['slug' => 'cancelled'],
            'has_line_items' => false,
            'line_items' => [],
        ], 'order.status.update');

        $this->assertSame(1, OrderItem::query()->count());
        $this->assertSame('cancelled', Order::query()->where('external_order_id', '9001')->value('status'));
        $this->assertSame($product->id, OrderItem::query()->value('product_id'));
    }

    public function test_partial_zid_update_keeps_confirmed_inventory_and_sale_price(): void
    {
        $store = Store::factory()->zid()->create();
        $mapper = app(ZidProductMapper::class);
        $mapper->upsert($store, [
            'id' => 'sale-1',
            'name' => 'منتج',
            'price' => 200,
            'sale_price' => 150,
            'quantity' => 7,
            'is_published' => true,
        ]);
        $mapper->upsert($store, [
            'id' => 'sale-1',
            'name' => 'منتج محدّث',
        ]);

        $product = Product::query()->where('external_product_id', 'sale-1')->first();
        $this->assertSame(7, $product->inventory_quantity);
        $this->assertEquals(150, $product->price);
        $this->assertSame('منتج محدّث', $product->name);
    }

    public function test_categories_with_the_same_name_stay_separate_by_id(): void
    {
        $store = Store::factory()->zid()->create();
        $mapper = app(ZidProductMapper::class);
        $mapper->upsert($store, [
            'id' => 'p1',
            'name' => 'أ',
            'price' => 10,
            'categories' => [['id' => 11, 'name' => 'عروض']],
        ]);
        $mapper->upsert($store, [
            'id' => 'p2',
            'name' => 'ب',
            'price' => 10,
            'categories' => [['id' => 22, 'name' => 'عروض']],
        ]);

        $this->assertSame(2, StoreCategory::query()->where('store_id', $store->id)->where('name', 'عروض')->count());
    }

    public function test_sold_window_uses_recent_orders_when_the_main_period_is_old(): void
    {
        [$store, $user] = $this->actingStore();
        $product = $this->product($store, 'prod-sold');
        $this->sale($store, $product, 7, 70, 'new', 0, 0, now()->subDays(2));

        Sanctum::actingAs($user);
        $from = now()->subDays(90)->toDateString();
        $to = now()->subDays(60)->toDateString();
        $row = $this->getJson("/api/products?from={$from}&to={$to}&sold_days=30", ['X-Store-Id' => $store->id])
            ->assertOk()
            ->json('data.0');

        $this->assertSame(0, $row['quantity_sold']);
        $this->assertSame(7, $row['sold_window']);
    }

    public function test_product_can_belong_to_more_than_one_category(): void
    {
        [$store, $user] = $this->actingStore();
        app(ZidProductMapper::class)->upsert($store, [
            'id' => 'prod-cat',
            'name' => 'سماعة',
            'price' => 80,
            'is_published' => true,
            'quantity' => 4,
            'categories' => [
                ['id' => 1, 'name' => 'صوتيات'],
                ['id' => 2, 'name' => 'عروض'],
            ],
        ]);

        $this->assertSame(2, StoreCategory::query()->where('store_id', $store->id)->count());
        $this->assertSame(2, Product::query()->where('external_product_id', 'prod-cat')->first()->categories()->count());

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $this->assertCount(2, $response->json('categories'));
        $this->assertEqualsCanonicalizing(['صوتيات', 'عروض'], $response->json('data.0.category_names'));
    }

    public function test_engagement_on_another_product_page_does_not_count(): void
    {
        [$store, $user] = $this->actingStore();
        $product = Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'prod-a',
            'name' => 'أ',
            'price' => 10,
            'status' => 'published',
            'inventory_quantity' => 3,
            'url' => 'https://demo.zid.store/products/a',
        ]);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->visit($store, $visitor, now()->subHour());
        $this->event($session, 'product_view', ['product_id' => 'prod-a']);
        $this->event($session, 'scroll_50', ['url' => 'https://demo.zid.store/products/b']);
        $session->pageViews()->create([
            'url' => 'https://demo.zid.store/products/a',
            'viewed_at' => $session->started_at,
            'duration_seconds' => 20,
        ]);

        Sanctum::actingAs($user);
        $row = $this->getJson('/api/products/'.$product->id, ['X-Store-Id' => $store->id])->assertOk()->json('data.product');

        $this->assertSame(1, $row['visits']);
        $this->assertEquals(100, $row['bounce_rate']);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function actingStore(): array
    {
        $user = User::factory()->create();
        $store = Store::factory()->zid()->create();
        $store->users()->attach($user);

        return [$store, $user];
    }

    private function product(Store $store, string $externalId, int $stock = 8): Product
    {
        return Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => $externalId,
            'name' => 'ساعة',
            'price' => 50,
            'status' => 'published',
            'inventory_quantity' => $stock,
        ]);
    }

    private function sale(
        Store $store,
        Product $product,
        int $quantity,
        float $total,
        string $status,
        int $returnedQty = 0,
        float $returnedTotal = 0,
        mixed $orderedAt = null,
    ): void {
        $order = Order::query()->create([
            'store_id' => $store->id,
            'external_order_id' => (string) fake()->unique()->numerify('ord-#####'),
            'total' => $total,
            'ordered_at' => $orderedAt ?? now()->subDay(),
            'status' => $status,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'external_product_id' => $product->external_product_id,
            'name' => $product->name,
            'quantity' => $quantity,
            'returned_quantity' => $returnedQty,
            'unit_price' => $quantity > 0 ? $total / $quantity : 0,
            'total' => $total,
            'returned_total' => $returnedTotal,
        ]);
    }

    private function visit(Store $store, Visitor $visitor, \DateTimeInterface $at): TrackingSession
    {
        return TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => 'https://demo.zid.store/products/item',
            'source_name' => 'TikTok',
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
