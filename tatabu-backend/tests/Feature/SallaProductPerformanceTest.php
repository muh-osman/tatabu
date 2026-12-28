<?php

namespace Tests\Feature;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Salla\SallaProductMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SallaProductPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.salla.webhook_secret' => 'test-webhook-secret']);
    }

    public function test_product_webhook_saves_inventory_cost_category_and_description(): void
    {
        $store = Store::factory()->create(['salla_store_id' => 44001]);

        $this->webhook('product.created', 44001, [
            'id' => 77,
            'name' => 'سكوتر',
            'sku' => 'SC-1',
            'status' => 'sale',
            'price' => ['amount' => 120, 'currency' => 'SAR'],
            'quantity' => 4,
            'cost_price' => 40,
            'categories' => [['name' => 'ألعاب']],
            'description' => '<p>وصف السكوتر</p>',
            'url' => 'https://salla.sa/demo/scooter/p77',
            'main_image' => 'https://cdn.test/scooter.jpg',
        ]);

        $product = Product::query()->where('external_product_id', '77')->first();
        $this->assertNotNull($product);
        $this->assertSame($store->id, $product->store_id);
        $this->assertSame('سكوتر', $product->name);
        $this->assertSame(4, $product->inventory_quantity);
        $this->assertFalse($product->inventory_infinite);
        $this->assertEquals(40, (float) $product->cost);
        $this->assertSame('ألعاب', $product->category_name);
        $this->assertTrue($product->has_description);
        $this->assertSame('published', $product->status);

        $this->webhook('product.deleted', 44001, ['id' => 77]);
        $this->assertSame('deleted', $product->fresh()->status);
    }

    public function test_unlimited_stock_is_not_stored_as_zero(): void
    {
        $store = Store::factory()->create();
        $product = app(SallaProductMapper::class)->upsert($store, [
            'id' => 8,
            'name' => 'مخزون مفتوح',
            'price' => ['amount' => 10, 'currency' => 'SAR'],
            'unlimited_quantity' => true,
            'quantity' => 0,
        ]);

        $this->assertNotNull($product);
        $this->assertNull($product->inventory_quantity);
        $this->assertTrue($product->inventory_infinite);
    }

    public function test_order_webhook_saves_line_items_and_the_products_page_counts_them(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create(['salla_store_id' => 44002]);
        $store->users()->attach($user);

        $this->webhook('order.created', 44002, [
            'id' => 900,
            'customer' => ['name' => 'عميل', 'mobile' => '0550000000'],
            'amounts' => ['total' => ['amount' => 120]],
            'date' => ['date' => now()->toDateTimeString()],
            'status' => ['slug' => 'under_review'],
            'items' => [[
                'name' => 'سكوتر',
                'sku' => 'SC-1',
                'quantity' => 2,
                'product' => [
                    'id' => 77,
                    'url' => 'https://salla.sa/demo/scooter/p77',
                    'thumbnail' => 'https://cdn.test/scooter.jpg',
                ],
                'amounts' => [
                    'price_without_tax' => ['amount' => 60],
                    'total' => ['amount' => 120],
                ],
            ]],
        ]);

        $this->assertSame(1, OrderItem::query()->count());
        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'external_product_id' => '77',
            'name' => 'سكوتر',
        ]);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products', ['X-Store-Id' => $store->id]);

        $response->assertOk();
        $response->assertJsonPath('data.0.quantity_sold', 2);
        $response->assertJsonPath('data.0.sales', 120);

        $this->webhook('order.cancelled', 44002, [
            'id' => 900,
            'status' => ['slug' => 'canceled'],
        ]);

        $cancelled = $this->getJson('/api/products', ['X-Store-Id' => $store->id])->assertOk();
        $cancelled->assertJsonPath('data.0.quantity_sold', 0);
        $this->assertSame(1, OrderItem::query()->count());
    }

    public function test_products_page_pulls_the_catalog_when_the_store_has_none(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create([
            'salla_store_id' => 44003,
            'access_token' => 'salla-token',
            'refresh_token' => 'salla-refresh',
            'token_expires_at' => now()->addDays(10),
            'catalog_synced_at' => null,
            'catalog_sync_status' => null,
        ]);
        $store->users()->attach($user);

        Http::fake([
            'api.salla.dev/admin/v2/products*' => Http::response([
                'data' => [[
                    'id' => 55,
                    'name' => 'سيارة',
                    'status' => 'hidden',
                    'price' => ['amount' => 20, 'currency' => 'SAR'],
                    'quantity' => 3,
                    'cost_price' => 5,
                    'categories' => [['name' => 'ألعاب']],
                    'description' => '<p>وصف</p>',
                    'url' => 'https://salla.sa/demo/car/p55',
                ]],
                'pagination' => ['currentPage' => 1, 'totalPages' => 1],
            ]),
            'api.salla.dev/admin/v2/categories*' => Http::response([
                'data' => [['id' => 1, 'name' => 'ألعاب']],
                'pagination' => ['currentPage' => 1, 'totalPages' => 1],
            ]),
        ]);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/products', ['X-Store-Id' => $store->id]);

        $response->assertOk();
        $response->assertJsonPath('data.0.name', 'سيارة');
        $response->assertJsonPath('data.0.inventory_quantity', 3);
        $this->assertSame('unpublished', Product::query()->where('external_product_id', '55')->value('status'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function webhook(string $event, int $merchant, array $data): void
    {
        $this->postJson('/api/webhooks/salla', [
            'event' => $event,
            'merchant' => $merchant,
            'data' => $data,
        ], [
            'Authorization' => 'test-webhook-secret',
        ])->assertOk();
    }
}
