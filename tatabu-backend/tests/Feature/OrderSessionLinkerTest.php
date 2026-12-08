<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\Visitor;
use App\Services\Tracking\OrderSessionLinker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderSessionLinkerTest extends TestCase
{
    use RefreshDatabase;

    public function test_links_order_via_purchase_event(): void
    {
        $store = Store::factory()->create();
        $visitor = Visitor::factory()->create(['store_id' => $store->id, 'visitor_id' => (string) Str::uuid()]);
        $session = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => 'https://demo.salla.sa/?utm=test',
        ]);

        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'purchase',
            'meta' => ['salla_order_id' => '555'],
            'occurred_at' => now(),
        ]);

        $order = Order::query()->create([
            'salla_order_id' => 555,
            'store_id' => $store->id,
            'total' => 100,
            'ordered_at' => now(),
        ]);

        app(OrderSessionLinker::class)->link($order, $store, ['id' => 555]);

        $order->refresh();
        $this->assertEquals($session->id, $order->tracking_session_id);
        $this->assertEquals('https://demo.salla.sa/?utm=test', $order->first_entry_url);
        $this->assertEquals('https://demo.salla.sa/?utm=test', $order->last_entry_url);
        $this->assertEquals(1, $order->sessions_count);
    }

    public function test_links_zid_order_via_thank_you_url_code(): void
    {
        $store = Store::factory()->zid()->create();
        $visitor = Visitor::factory()->create(['store_id' => $store->id, 'visitor_id' => (string) Str::uuid()]);
        $session = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => 'https://fashafish.com/?utm_source=ad',
        ]);

        EventLog::query()->create([
            'tracking_session_id' => $session->id,
            'type' => 'purchase',
            'meta' => [
                'order_id' => null,
                'url' => 'https://fashafish.com/order-completed/aPP2yzEWQM/invoice',
            ],
            'occurred_at' => now(),
        ]);

        $order = Order::query()->create([
            'store_id' => $store->id,
            'external_order_id' => '76478632',
            'external_order_code' => 'aPP2yzEWQM',
            'total' => 750,
            'ordered_at' => now(),
        ]);

        app(OrderSessionLinker::class)->link($order, $store, [
            'id' => 76478632,
            'code' => 'aPP2yzEWQM',
        ]);

        $order->refresh();
        $this->assertEquals($session->id, $order->tracking_session_id);
        $this->assertEquals($visitor->id, $order->visitor_id);
        $this->assertEquals('https://fashafish.com/?utm_source=ad', $order->first_entry_url);
    }

    public function test_last_entry_is_session_started_before_purchase(): void
    {
        $store = Store::factory()->create();
        $visitor = Visitor::factory()->create(['store_id' => $store->id, 'visitor_id' => (string) Str::uuid()]);
        $orderedAt = now();

        TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => 'https://demo.salla.sa/?utm=first',
            'started_at' => $orderedAt->copy()->subDays(6),
            'last_activity_at' => $orderedAt->copy()->subDays(6)->addMinutes(10),
        ]);

        $purchaseSession = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => 'https://demo.salla.sa/?utm=last',
            'started_at' => $orderedAt->copy()->subHour(),
            'last_activity_at' => $orderedAt,
        ]);

        TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => 'https://demo.salla.sa/?utm=after',
            'started_at' => $orderedAt->copy()->addDay(),
            'last_activity_at' => $orderedAt->copy()->addDay()->addMinutes(5),
        ]);

        EventLog::query()->create([
            'tracking_session_id' => $purchaseSession->id,
            'type' => 'purchase',
            'meta' => ['salla_order_id' => '777'],
            'occurred_at' => $orderedAt,
        ]);

        $order = Order::query()->create([
            'salla_order_id' => 777,
            'store_id' => $store->id,
            'total' => 245,
            'ordered_at' => $orderedAt,
        ]);

        app(OrderSessionLinker::class)->link($order, $store, ['id' => 777]);

        $order->refresh();
        $this->assertEquals($purchaseSession->id, $order->tracking_session_id);
        $this->assertEquals('https://demo.salla.sa/?utm=first', $order->first_entry_url);
        $this->assertEquals('https://demo.salla.sa/?utm=last', $order->last_entry_url);
        $this->assertEquals(2, $order->sessions_count);
    }

    public function test_prefers_browsing_session_over_thank_you_only_session(): void
    {
        $store = Store::factory()->zid()->create();
        $orderedAt = now();

        $browser = Visitor::factory()->create(['store_id' => $store->id, 'visitor_id' => (string) Str::uuid()]);
        $browserSession = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $browser->id,
            'entry_url' => 'https://fashafish.com/',
            'started_at' => $orderedAt->copy()->subMinutes(2),
            'last_activity_at' => $orderedAt,
        ]);
        PageView::query()->create([
            'tracking_session_id' => $browserSession->id,
            'url' => 'https://fashafish.com/',
            'viewed_at' => $orderedAt->copy()->subMinutes(2),
        ]);
        PageView::query()->create([
            'tracking_session_id' => $browserSession->id,
            'url' => 'https://fashafish.com/products/car',
            'viewed_at' => $orderedAt->copy()->subMinute(),
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $browserSession->id,
            'type' => 'purchase',
            'meta' => ['url' => 'https://fashafish.com/order-completed/cAuslqM8XV/invoice'],
            'occurred_at' => $orderedAt,
        ]);

        $invoice = Visitor::factory()->create(['store_id' => $store->id, 'visitor_id' => (string) Str::uuid()]);
        $invoiceSession = TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $invoice->id,
            'entry_url' => 'https://fashafish.com/order-completed/cAuslqM8XV/invoice',
            'started_at' => $orderedAt->copy()->addSeconds(3),
            'last_activity_at' => $orderedAt->copy()->addSeconds(3),
        ]);
        EventLog::query()->create([
            'tracking_session_id' => $invoiceSession->id,
            'type' => 'purchase',
            'meta' => [
                'order_id' => 'cAuslqM8XV',
                'order_code' => 'cAuslqM8XV',
                'url' => 'https://fashafish.com/order-completed/cAuslqM8XV/invoice',
            ],
            'occurred_at' => $orderedAt->copy()->addSeconds(3),
        ]);

        $order = Order::query()->create([
            'store_id' => $store->id,
            'external_order_id' => '76512979',
            'external_order_code' => 'cAuslqM8XV',
            'total' => 750,
            'ordered_at' => $orderedAt,
        ]);

        app(OrderSessionLinker::class)->link($order, $store, [
            'id' => 76512979,
            'code' => 'cAuslqM8XV',
        ]);

        $order->refresh();
        $this->assertEquals($browserSession->id, $order->tracking_session_id);
        $this->assertEquals($browser->id, $order->visitor_id);
        $this->assertEquals('https://fashafish.com/', $order->first_entry_url);
    }
}
