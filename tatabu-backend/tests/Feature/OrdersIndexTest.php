<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrdersIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_search_matches_name_order_number_and_phone(): void
    {
        [$store] = $this->actingStore();

        $this->makeOrder($store, [
            'salla_order_id' => 501071502,
            'customer_name' => 'ميم المالكي',
            'phone' => '966597984478',
            'ordered_at' => now()->subDays(2),
        ]);
        $this->makeOrder($store, [
            'salla_order_id' => null,
            'external_order_id' => '76497363',
            'external_order_code' => 'aPP2yzEWQM',
            'customer_name' => 'عمر المالكي',
            'phone' => '966593506450',
            'ordered_at' => now()->subDay(),
        ]);

        $this->getJson('/api/orders?q='.urlencode('ميم'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_name', 'ميم المالكي');

        $this->getJson('/api/orders?q=76497363')
            ->assertOk()
            ->assertJsonPath('data.0.customer_name', 'عمر المالكي');

        $this->getJson('/api/orders?q=aPP2yzEWQM')
            ->assertOk()
            ->assertJsonPath('data.0.customer_name', 'عمر المالكي');

        $this->getJson('/api/orders?q=984478')
            ->assertOk()
            ->assertJsonPath('data.0.phone', '966597984478');

        $this->getJson('/api/orders?q='.urlencode('966 597 984478'))
            ->assertOk()
            ->assertJsonPath('data.0.phone', '966597984478');
    }

    public function test_orders_are_limited_to_the_period_and_sorted_newest_first(): void
    {
        [$store] = $this->actingStore();

        $this->makeOrder($store, [
            'salla_order_id' => 1,
            'customer_name' => 'الأقدم',
            'ordered_at' => now()->subDays(3),
        ]);
        $this->makeOrder($store, [
            'salla_order_id' => 2,
            'customer_name' => 'الأحدث',
            'ordered_at' => now()->subHour(),
        ]);
        $this->makeOrder($store, [
            'salla_order_id' => 3,
            'customer_name' => 'خارج الفترة',
            'ordered_at' => now()->subDays(40),
        ]);

        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();

        $response = $this->getJson("/api/orders?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.customer_name', 'الأحدث')
            ->assertJsonPath('data.1.customer_name', 'الأقدم');

        $this->assertSame(2, $response->json('total'));
    }

    public function test_orders_default_to_ten_per_page(): void
    {
        [$store] = $this->actingStore();

        for ($i = 0; $i < 11; $i++) {
            $this->makeOrder($store, [
                'salla_order_id' => 3000 + $i,
                'customer_name' => 'طلب '.$i,
                'ordered_at' => now()->subMinutes($i),
            ]);
        }

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 11)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.customer_name', 'طلب 0');

        $this->getJson('/api/orders?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_name', 'طلب 10');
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

    protected function makeOrder(Store $store, array $overrides): Order
    {
        return Order::query()->create(array_merge([
            'store_id' => $store->id,
            'salla_order_id' => 100,
            'total' => 100,
            'ordered_at' => now(),
        ], $overrides));
    }
}
