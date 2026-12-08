<?php

namespace Database\Seeders;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\Visitor;
use App\Services\Tracking\OrderSessionLinker;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CustomerJourneyDemoSeeder extends Seeder
{
    public const STORE_SALLA_ID = 568023182;

    /** @var list<int> */
    public const ORDER_IDS = [
        990000001,
        990000002,
        990000003,
        990000004,
        990000005,
        990000006,
        990000007,
        990000008,
    ];

    public function run(): void
    {
        $store = Store::query()
            ->where('salla_store_id', self::STORE_SALLA_ID)
            ->orWhere('id', 4)
            ->first();

        if (! $store) {
            $this->command?->error('لم يتم العثور على متجر سلة (salla_store_id=568023182).');

            return;
        }

        $this->wipePrevious($store);

        $base = $this->storeBase($store);
        $now = now();

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000001,
            'customer_name' => 'سارة العتيبي',
            'phone' => '0501234567',
            'total' => 389.00,
            'status' => 'completed',
            'ordered_at' => $now->copy()->subHours(6),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subDays(5)->setTime(21, 12),
                    'entry' => $base.'/?utm_source=instagram&utm_medium=paid&utm_campaign=eid',
                    'pages' => [
                        ['path' => '/?utm_source=instagram&utm_medium=paid&utm_campaign=eid', 'minutes' => 0, 'seconds' => 42],
                        ['path' => '/products/abaya-black', 'minutes' => 1, 'seconds' => 88],
                    ],
                    'events' => ['scroll_50'],
                ],
                [
                    'started_at' => $now->copy()->subDays(2)->setTime(16, 40),
                    'entry' => $base.'/?utm_source=instagram&utm_medium=paid&utm_campaign=eid',
                    'pages' => [
                        ['path' => '/?utm_source=instagram&utm_medium=paid&utm_campaign=eid', 'minutes' => 0, 'seconds' => 25],
                        ['path' => '/products/abaya-black', 'minutes' => 1, 'seconds' => 70],
                        ['path' => '/cart', 'minutes' => 3, 'seconds' => 40],
                    ],
                    'events' => ['scroll_50', 'add_to_cart'],
                ],
                [
                    'started_at' => $now->copy()->subHours(7),
                    'entry' => $base.'/?utm_source=google&utm_medium=cpc&utm_campaign=brand',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/?utm_source=google&utm_medium=cpc&utm_campaign=brand', 'minutes' => 0, 'seconds' => 18],
                        ['path' => '/products/abaya-black', 'minutes' => 1, 'seconds' => 55],
                        ['path' => '/cart', 'minutes' => 3, 'seconds' => 32],
                        ['path' => '/checkout', 'minutes' => 4, 'seconds' => 95],
                        ['path' => '/thank-you?order=990000001', 'minutes' => 7, 'seconds' => 20],
                    ],
                    'events' => ['scroll_50', 'add_to_cart', 'checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000002,
            'customer_name' => 'خالد المطيري',
            'phone' => '0559876543',
            'total' => 245.50,
            'status' => 'completed',
            'ordered_at' => $now->copy()->subDay()->setTime(14, 22),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subDays(4)->setTime(11, 5),
                    'entry' => $base.'/?utm_source=tiktok&utm_medium=paid&utm_campaign=summer',
                    'pages' => [
                        ['path' => '/?utm_source=tiktok&utm_medium=paid&utm_campaign=summer', 'minutes' => 0, 'seconds' => 12],
                        ['path' => '/products/oud-perfume', 'minutes' => 1, 'seconds' => 64],
                    ],
                    'events' => ['scroll_50', 'whatsapp_click'],
                ],
                [
                    'started_at' => $now->copy()->subDay()->setTime(13, 50),
                    'entry' => $base.'/?utm_source=whatsapp',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/?utm_source=whatsapp', 'minutes' => 0, 'seconds' => 20],
                        ['path' => '/products/oud-perfume', 'minutes' => 1, 'seconds' => 48],
                        ['path' => '/cart', 'minutes' => 2, 'seconds' => 28],
                        ['path' => '/checkout', 'minutes' => 3, 'seconds' => 80],
                        ['path' => '/thank-you?order=990000002', 'minutes' => 6, 'seconds' => 18],
                    ],
                    'events' => ['scroll_50', 'whatsapp_click', 'add_to_cart', 'checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000003,
            'customer_name' => 'نورة الشهري',
            'phone' => '0531122334',
            'total' => 129.00,
            'status' => 'completed',
            'ordered_at' => $now->copy()->subHours(2),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subHours(2)->subMinutes(18),
                    'entry' => $base.'/?utm_source=snapchat&utm_medium=story&utm_campaign=flash',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/?utm_source=snapchat&utm_medium=story&utm_campaign=flash', 'minutes' => 0, 'seconds' => 22],
                        ['path' => '/products/silk-scarf', 'minutes' => 1, 'seconds' => 50],
                        ['path' => '/cart', 'minutes' => 2, 'seconds' => 18],
                        ['path' => '/checkout', 'minutes' => 3, 'seconds' => 70],
                        ['path' => '/thank-you?order=990000003', 'minutes' => 5, 'seconds' => 15],
                    ],
                    'events' => ['scroll_50', 'add_to_cart', 'checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000004,
            'customer_name' => 'فهد القحطاني',
            'phone' => '0547766554',
            'total' => 760.00,
            'status' => 'completed',
            'ordered_at' => $now->copy()->subDays(1)->setTime(20, 8),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subDays(12)->setTime(9, 30),
                    'entry' => $base.'/',
                    'pages' => [
                        ['path' => '/', 'minutes' => 0, 'seconds' => 8],
                    ],
                    'events' => [],
                ],
                [
                    'started_at' => $now->copy()->subDays(8)->setTime(19, 15),
                    'entry' => $base.'/?utm_source=google&utm_medium=organic',
                    'pages' => [
                        ['path' => '/?utm_source=google&utm_medium=organic', 'minutes' => 0, 'seconds' => 30],
                        ['path' => '/products/leather-bag', 'minutes' => 1, 'seconds' => 95],
                        ['path' => '/products/watch-classic', 'minutes' => 4, 'seconds' => 60],
                    ],
                    'events' => ['scroll_50'],
                ],
                [
                    'started_at' => $now->copy()->subDays(3)->setTime(22, 4),
                    'entry' => $base.'/?utm_source=instagram&utm_medium=story',
                    'pages' => [
                        ['path' => '/?utm_source=instagram&utm_medium=story', 'minutes' => 0, 'seconds' => 16],
                        ['path' => '/products/leather-bag', 'minutes' => 1, 'seconds' => 55],
                        ['path' => '/cart', 'minutes' => 3, 'seconds' => 35],
                    ],
                    'events' => ['scroll_50', 'add_to_cart'],
                ],
                [
                    'started_at' => $now->copy()->subDays(1)->setTime(19, 35),
                    'entry' => $base.'/?utm_source=google&utm_medium=cpc&utm_campaign=retargeting',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/?utm_source=google&utm_medium=cpc&utm_campaign=retargeting', 'minutes' => 0, 'seconds' => 14],
                        ['path' => '/cart', 'minutes' => 1, 'seconds' => 40],
                        ['path' => '/checkout', 'minutes' => 2, 'seconds' => 110],
                        ['path' => '/thank-you?order=990000004', 'minutes' => 6, 'seconds' => 22],
                    ],
                    'events' => ['checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000005,
            'customer_name' => 'ريم الحربي',
            'phone' => '0563344556',
            'total' => 198.75,
            'status' => 'in_progress',
            'ordered_at' => $now->copy()->subDays(3)->setTime(18, 45),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subDays(6)->setTime(13, 20),
                    'entry' => $base.'/?utm_source=snapchat&utm_campaign=women',
                    'pages' => [
                        ['path' => '/?utm_source=snapchat&utm_campaign=women', 'minutes' => 0, 'seconds' => 35],
                        ['path' => '/products/gold-earrings', 'minutes' => 1, 'seconds' => 72],
                    ],
                    'events' => ['scroll_50'],
                ],
                [
                    'started_at' => $now->copy()->subDays(3)->setTime(18, 20),
                    'entry' => $base.'/?utm_source=sms&utm_campaign=abandoned-cart',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/?utm_source=sms&utm_campaign=abandoned-cart', 'minutes' => 0, 'seconds' => 12],
                        ['path' => '/products/gold-earrings', 'minutes' => 1, 'seconds' => 28],
                        ['path' => '/cart', 'minutes' => 2, 'seconds' => 20],
                        ['path' => '/checkout', 'minutes' => 3, 'seconds' => 65],
                        ['path' => '/thank-you?order=990000005', 'minutes' => 5, 'seconds' => 16],
                    ],
                    'events' => ['add_to_cart', 'checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000006,
            'customer_name' => 'عبدالله الدوسري',
            'phone' => null,
            'total' => 89.00,
            'status' => 'completed',
            'ordered_at' => $now->copy()->subDays(8)->setTime(10, 12),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subDays(8)->setTime(9, 55),
                    'entry' => $base.'/?utm_source=facebook&utm_medium=paid&utm_campaign=traffic',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/?utm_source=facebook&utm_medium=paid&utm_campaign=traffic', 'minutes' => 0, 'seconds' => 40],
                        ['path' => '/products/phone-case', 'minutes' => 1, 'seconds' => 33],
                        ['path' => '/cart', 'minutes' => 2, 'seconds' => 15],
                        ['path' => '/checkout', 'minutes' => 3, 'seconds' => 50],
                        ['path' => '/thank-you?order=990000006', 'minutes' => 4, 'seconds' => 12],
                    ],
                    'events' => ['scroll_50', 'add_to_cart', 'checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000007,
            'customer_name' => 'لينا الغامدي',
            'phone' => '0582211009',
            'total' => 512.25,
            'status' => 'completed',
            'ordered_at' => $now->copy()->subHours(20),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subDays(9)->setTime(15, 8),
                    'entry' => $base.'/?utm_source=tiktok&utm_campaign=ugc',
                    'pages' => [
                        ['path' => '/?utm_source=tiktok&utm_campaign=ugc', 'minutes' => 0, 'seconds' => 55],
                        ['path' => '/products/summer-dress', 'minutes' => 2, 'seconds' => 80],
                    ],
                    'events' => ['scroll_50'],
                ],
                [
                    'started_at' => $now->copy()->subDays(5)->setTime(12, 44),
                    'entry' => $base.'/?utm_source=google&utm_medium=cpc&utm_campaign=dresses',
                    'pages' => [
                        ['path' => '/?utm_source=google&utm_medium=cpc&utm_campaign=dresses', 'minutes' => 0, 'seconds' => 20],
                        ['path' => '/products/summer-dress', 'minutes' => 1, 'seconds' => 60],
                        ['path' => '/products/sandals', 'minutes' => 3, 'seconds' => 45],
                        ['path' => '/cart', 'minutes' => 5, 'seconds' => 30],
                    ],
                    'events' => ['scroll_50', 'add_to_cart', 'whatsapp_click'],
                ],
                [
                    'started_at' => $now->copy()->subHours(21),
                    'entry' => $base.'/?utm_source=whatsapp',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/cart', 'minutes' => 0, 'seconds' => 25],
                        ['path' => '/checkout', 'minutes' => 1, 'seconds' => 90],
                        ['path' => '/thank-you?order=990000007', 'minutes' => 4, 'seconds' => 18],
                    ],
                    'events' => ['checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->seedJourney($store, $base, [
            'salla_order_id' => 990000008,
            'customer_name' => 'ماجد العنزي',
            'phone' => '0576677889',
            'total' => 1340.00,
            'status' => 'completed',
            'ordered_at' => $now->copy()->subMinutes(40),
            'sessions' => [
                [
                    'started_at' => $now->copy()->subDays(2)->setTime(8, 10),
                    'entry' => $base.'/?utm_source=google&utm_medium=cpc&utm_campaign=luxury',
                    'pages' => [
                        ['path' => '/?utm_source=google&utm_medium=cpc&utm_campaign=luxury', 'minutes' => 0, 'seconds' => 28],
                        ['path' => '/products/watch-classic', 'minutes' => 1, 'seconds' => 120],
                    ],
                    'events' => ['scroll_50'],
                ],
                [
                    'started_at' => $now->copy()->subHour(),
                    'entry' => $base.'/?utm_source=google&utm_medium=cpc&utm_campaign=luxury',
                    'is_purchase' => true,
                    'pages' => [
                        ['path' => '/?utm_source=google&utm_medium=cpc&utm_campaign=luxury', 'minutes' => 0, 'seconds' => 15],
                        ['path' => '/products/watch-classic', 'minutes' => 1, 'seconds' => 40],
                        ['path' => '/cart', 'minutes' => 2, 'seconds' => 22],
                        ['path' => '/checkout', 'minutes' => 3, 'seconds' => 130],
                        ['path' => '/thank-you?order=990000008', 'minutes' => 7, 'seconds' => 25],
                    ],
                    'events' => ['scroll_50', 'add_to_cart', 'checkout_reached', 'purchase'],
                ],
            ],
        ]);

        $this->command?->info('أُضيفت '.count(self::ORDER_IDS).' طلبات تجريبية لمتجر «'.$store->name.'».');
    }

    protected function wipePrevious(Store $store): void
    {
        $orders = Order::query()
            ->where('store_id', $store->id)
            ->whereIn('salla_order_id', self::ORDER_IDS)
            ->get();

        $visitorIds = $orders->pluck('visitor_id')->filter()->unique()->all();

        Order::query()
            ->where('store_id', $store->id)
            ->whereIn('salla_order_id', self::ORDER_IDS)
            ->delete();

        if ($visitorIds !== []) {
            Visitor::query()
                ->where('store_id', $store->id)
                ->whereIn('id', $visitorIds)
                ->delete();
        }
    }

    /**
     * @param  array{
     *     salla_order_id: int,
     *     customer_name: string,
     *     phone: ?string,
     *     total: float,
     *     status: string,
     *     ordered_at: Carbon,
     *     sessions: list<array{
     *         started_at: Carbon,
     *         entry: string,
     *         is_purchase?: bool,
     *         pages: list<array{path: string, minutes: int, seconds: int}>,
     *         events: list<string>
     *     }>
     * }  $spec
     */
    protected function seedJourney(Store $store, string $base, array $spec): void
    {
        $firstAt = $spec['sessions'][0]['started_at'];

        $visitor = Visitor::query()->create([
            'visitor_id' => (string) Str::uuid(),
            'store_id' => $store->id,
            'first_seen_at' => $firstAt,
        ]);

        $purchaseSession = null;

        foreach ($spec['sessions'] as $sessionSpec) {
            $started = $sessionSpec['started_at'];
            $pages = $sessionSpec['pages'];
            $lastPage = $pages[array_key_last($pages)];
            $ended = $started->copy()->addMinutes($lastPage['minutes'])->addSeconds($lastPage['seconds'] + 8);

            $session = TrackingSession::query()->create([
                'session_id' => (string) Str::uuid(),
                'visitor_id' => $visitor->id,
                'store_id' => $store->id,
                'entry_url' => $sessionSpec['entry'],
                'started_at' => $started,
                'last_activity_at' => $ended,
                'ended_at' => $ended,
            ]);

            foreach ($pages as $page) {
                PageView::query()->create([
                    'tracking_session_id' => $session->id,
                    'url' => $base.$page['path'],
                    'viewed_at' => $started->copy()->addMinutes($page['minutes']),
                    'duration_seconds' => $page['seconds'],
                    'lcp_ms' => random_int(900, 2800),
                ]);
            }

            $eventAt = $started->copy()->addSeconds(20);
            foreach ($sessionSpec['events'] as $type) {
                $meta = $type === 'purchase'
                    ? ['salla_order_id' => (string) $spec['salla_order_id']]
                    : null;

                EventLog::query()->create([
                    'tracking_session_id' => $session->id,
                    'type' => $type,
                    'meta' => $meta,
                    'occurred_at' => $eventAt,
                ]);
                $eventAt = $eventAt->copy()->addSeconds(25);
            }

            if ($sessionSpec['is_purchase'] ?? false) {
                $purchaseSession = $session;
            }
        }

        $order = Order::query()->create([
            'salla_order_id' => $spec['salla_order_id'],
            'store_id' => $store->id,
            'tracking_session_id' => $purchaseSession?->id,
            'visitor_id' => $visitor->id,
            'customer_name' => $spec['customer_name'],
            'phone' => $spec['phone'],
            'total' => $spec['total'],
            'ordered_at' => $spec['ordered_at'],
            'status' => $spec['status'],
        ]);

        app(OrderSessionLinker::class)->link($order, $store, [
            'id' => $spec['salla_order_id'],
            'visitor_id' => $visitor->visitor_id,
        ]);
    }

    protected function storeBase(Store $store): string
    {
        $domain = trim((string) $store->domain);

        if ($domain === '') {
            return 'https://salla.sa';
        }

        if (! str_starts_with($domain, 'http://') && ! str_starts_with($domain, 'https://')) {
            return 'https://'.$domain;
        }

        return rtrim($domain, '/');
    }
}
