<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\Product;
use App\Models\Store;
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
        ]);

        $unknown = Product::query()->where('external_product_id', 'unknown-stock')->first();
        $unlimited = Product::query()->where('external_product_id', 'unlimited')->first();

        $this->assertNull($unknown->inventory_quantity);
        $this->assertFalse($unknown->inventory_infinite);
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

    public function test_lowering_the_visitor_threshold_changes_matching_products(): void
    {
        [$store, $user] = $this->actingStore();
        $product = Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'prod-2',
            'name' => 'ساعة',
            'price' => 50,
            'status' => 'published',
            'inventory_quantity' => 8,
        ]);
        $visitor = Visitor::factory()->create(['store_id' => $store->id]);
        $session = $this->visit($store, $visitor, now()->subHour());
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
