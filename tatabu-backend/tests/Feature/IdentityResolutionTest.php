<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\TrackingLink;
use App\Models\TrackingSession;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IdentityResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_collect_counts_by_visitor_identity(): void
    {
        [$store] = $this->actingStore();
        $visitorId = (string) Str::uuid();

        $this->collect($store, $visitorId, 'https://shop.test/products/car')->assertOk();

        $visitor = Visitor::query()->where('visitor_id', $visitorId)->firstOrFail();
        $session = TrackingSession::query()->where('visitor_id', $visitor->id)->firstOrFail();

        $this->assertNotNull($visitor->identity_id);
        $this->assertSame($visitor->identity_id, $session->identity_id);
        $this->assertNull($session->customer_id);
        $this->assertNull($visitor->last_customer_id);

        $from = now('Asia/Riyadh')->subDay()->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $this->getJson("/api/entry-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('summary.total_unique_visitors', 1);
    }

    public function test_login_links_customer_and_stitches_previous_visits_on_the_same_browser(): void
    {
        [$store] = $this->actingStore();
        $visitorId = (string) Str::uuid();

        $this->collect($store, $visitorId, 'https://shop.test/products/car?utm_source=google', now()->subHours(2))->assertOk();
        $this->collect($store, $visitorId, 'https://shop.test/products/car', now()->subHour(), '501')->assertOk();

        $visitor = Visitor::query()->where('visitor_id', $visitorId)->firstOrFail();
        $sessions = TrackingSession::query()->where('visitor_id', $visitor->id)->orderBy('started_at')->get();

        $this->assertSame('501', $visitor->last_customer_id);
        $this->assertCount(2, $sessions);
        $this->assertTrue($sessions->every(fn (TrackingSession $session) => (int) $session->identity_id === (int) $visitor->identity_id));
        $this->assertSame('https://shop.test/products/car?utm_source=google', $sessions->first()->entry_url);

        $from = now('Asia/Riyadh')->subDay()->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $this->getJson("/api/entry-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('summary.total_unique_visitors', 1)
            ->assertJsonPath('summary.total_visits', 2);
    }

    public function test_two_browsers_of_the_same_customer_count_as_one_visitor_across_reports_and_journey(): void
    {
        [$store] = $this->actingStore();
        $phone = (string) Str::uuid();
        $laptop = (string) Str::uuid();

        $this->collect($store, $phone, 'https://shop.test/products/car', now()->subDays(2))->assertOk();
        $this->collect($store, $laptop, 'https://shop.test/products/car', now()->subDay())->assertOk();
        $this->collect($store, $phone, 'https://shop.test/products/car', now()->subHours(3), '777')->assertOk();
        $this->collect($store, $laptop, 'https://shop.test/checkout', now()->subHours(2), '777')->assertOk();

        $phoneVisitor = Visitor::query()->where('visitor_id', $phone)->firstOrFail();
        $laptopVisitor = Visitor::query()->where('visitor_id', $laptop)->firstOrFail();
        $this->assertSame($phoneVisitor->identity_id, $laptopVisitor->identity_id);

        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $this->getJson("/api/entry-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('summary.total_unique_visitors', 1);

        $link = TrackingLink::query()->create([
            'store_id' => $store->id,
            'name' => 'رابط الهوية',
            'code' => 'id777',
            'destination_url' => 'https://shop.test/products/car',
            'status' => 'active',
        ]);
        TrackingSession::query()->update(['tracking_link_id' => $link->id]);

        $this->getJson("/api/tracking-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('summary.unique_visitors', 1);

        Product::query()->create([
            'store_id' => $store->id,
            'external_product_id' => 'car-1',
            'name' => 'سيارة',
            'price' => 100,
            'url' => 'https://shop.test/products/car',
            'status' => 'published',
        ]);
        foreach (TrackingSession::query()->get() as $session) {
            EventLog::query()->create([
                'tracking_session_id' => $session->id,
                'type' => 'product_view',
                'meta' => ['product_id' => 'car-1'],
                'occurred_at' => $session->started_at,
            ]);
        }

        $productId = Product::query()->value('id');
        $this->getJson('/api/products/'.$productId)
            ->assertOk()
            ->assertJsonPath('data.product.unique_visitors', 1);

        $purchaseSession = TrackingSession::query()->where('visitor_id', $laptopVisitor->id)->latest('started_at')->firstOrFail();
        $order = Order::query()->create([
            'store_id' => $store->id,
            'salla_order_id' => 9001,
            'visitor_id' => $laptopVisitor->id,
            'identity_id' => $laptopVisitor->identity_id,
            'tracking_session_id' => $purchaseSession->id,
            'platform_customer_id' => '777',
            'first_entry_url' => 'https://shop.test/products/car',
            'total' => 100,
            'ordered_at' => now()->subHour(),
            'customer_name' => 'عميل الهوية',
        ]);

        $journey = $this->getJson('/api/orders/'.$order->id.'/journey')->assertOk();
        $this->assertGreaterThanOrEqual(3, count($journey->json('sessions')));
        $this->assertSame(2, Visitor::query()->where('identity_id', $phoneVisitor->identity_id)->count());
    }

    public function test_logout_keeps_later_visits_on_the_last_confirmed_customer(): void
    {
        [$store] = $this->actingStore();
        $visitorId = (string) Str::uuid();

        $this->collect($store, $visitorId, 'https://shop.test/a', now()->subHours(3), '88')->assertOk();
        $this->collect($store, $visitorId, 'https://shop.test/b', now()->subMinutes(40))->assertOk();

        $visitor = Visitor::query()->where('visitor_id', $visitorId)->firstOrFail();
        $later = TrackingSession::query()->where('visitor_id', $visitor->id)->latest('started_at')->firstOrFail();

        $this->assertSame('88', $visitor->last_customer_id);
        $this->assertSame((int) $visitor->identity_id, (int) $later->identity_id);
        $this->assertSame('88', $later->customer_id);
    }

    public function test_switching_accounts_does_not_merge_two_customers(): void
    {
        [$store] = $this->actingStore();
        $visitorId = (string) Str::uuid();

        $this->collect($store, $visitorId, 'https://shop.test/a', now()->subHours(4), '11')->assertOk();
        $firstIdentity = Visitor::query()->where('visitor_id', $visitorId)->value('identity_id');

        $this->collect($store, $visitorId, 'https://shop.test/b', now()->subMinutes(20), '22')->assertOk();

        $visitor = Visitor::query()->where('visitor_id', $visitorId)->firstOrFail();
        $sessions = TrackingSession::query()->where('visitor_id', $visitor->id)->orderBy('started_at')->get();

        $this->assertSame('22', $visitor->last_customer_id);
        $this->assertNotSame((int) $firstIdentity, (int) $visitor->identity_id);
        $this->assertSame((int) $firstIdentity, (int) $sessions->first()->identity_id);
        $this->assertSame((int) $visitor->identity_id, (int) $sessions->last()->identity_id);
        $this->assertSame('11', $sessions->first()->customer_id);
        $this->assertSame('22', $sessions->last()->customer_id);

        $from = now('Asia/Riyadh')->subDay()->toDateString();
        $to = now('Asia/Riyadh')->toDateString();
        $this->getJson("/api/entry-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('summary.total_unique_visitors', 2);
    }

    public function test_linking_keeps_sessions_events_and_sources(): void
    {
        [$store] = $this->actingStore();
        $visitorId = (string) Str::uuid();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://shop.test/products/car?utm_source=tiktok',
            'type' => 'page_view',
            'timestamp' => now()->subHour()->toIso8601String(),
        ])->assertOk();

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => 'https://shop.test/products/car?utm_source=tiktok',
            'type' => 'event',
            'event_type' => 'add_to_cart',
            'timestamp' => now()->subMinutes(50)->toIso8601String(),
        ])->assertOk();

        $session = TrackingSession::query()->firstOrFail();
        $source = $session->source_name;
        $entry = $session->entry_url;

        $this->postJson('/api/collect', [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'customer_id' => '333',
            'url' => 'https://shop.test/products/car?utm_source=tiktok',
            'type' => 'identity',
            'timestamp' => now()->subMinutes(49)->toIso8601String(),
        ])->assertOk();

        $session->refresh();
        $this->assertSame($entry, $session->entry_url);
        $this->assertSame($source, $session->source_name);
        $this->assertSame(1, TrackingSession::query()->count());
        $this->assertSame(1, EventLog::query()->where('type', 'add_to_cart')->count());
        $this->assertSame('333', $session->customer_id);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    protected function actingStore(): array
    {
        $user = User::factory()->create();
        $store = Store::factory()->create([
            'salla_store_id' => 55501,
            'status' => 'active',
            'domain' => 'https://shop.test',
        ]);
        $store->users()->attach($user);
        Sanctum::actingAs($user);
        $this->withHeader('X-Store-Id', (string) $store->id);

        return [$store, $user];
    }

    protected function collect(Store $store, string $visitorId, string $url, $timestamp = null, ?string $customerId = null)
    {
        $payload = [
            'store_id' => $store->salla_store_id,
            'visitor_id' => $visitorId,
            'url' => $url,
            'type' => 'page_view',
            'timestamp' => ($timestamp ?? now())->toIso8601String(),
        ];
        if ($customerId !== null) {
            $payload['customer_id'] = $customerId;
        }

        return $this->postJson('/api/collect', $payload);
    }
}
