<?php

namespace App\Services\Tracking;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\TrackingLink;
use App\Models\TrackingSession;
use App\Models\TrafficSource;
use App\Services\Stores\StoreLogo;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MetricsCalculator
{
    public function __construct(
        protected EntryUrlNormalizer $urls,
        protected VisitAccounting $accounting,
        protected OrderEligibility $eligibility,
        protected StoreLogo $storeLogo,
        protected FirstKnownSourceAttribution $attribution,
        protected VisitFunnelMetrics $funnel,
    ) {}

    public function campaignMetrics(
        int $storeId,
        ?string $entryUrl,
        string $from,
        string $to,
        int $limit = 10,
        int $offset = 0,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        bool $exact = false
    ): array {
        $sorted = $this->campaignRows($storeId, $entryUrl, $from, $to, $sortBy, $sortDir, $exact);

        return [
            'data' => $sorted->slice($offset, $limit)->values()->all(),
            'total' => $sorted->count(),
            'has_more' => $sorted->count() > ($offset + $limit),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function allCampaignRows(
        int $storeId,
        ?string $entryUrl,
        string $from,
        string $to,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        bool $exact = false
    ): Collection {
        return $this->campaignRows($storeId, $entryUrl, $from, $to, $sortBy, $sortDir, $exact);
    }

    /**
     * @return array<string, mixed>
     */
    public function emptyMetricsRow(string $entryUrl): array
    {
        return [
            'entry_url' => $entryUrl,
            'visits' => 0,
            'lcp_p75' => null,
            'lcp_rating' => null,
            'bounce_count' => 0,
            'bounce_rate' => 0,
            'stayed_10s' => 0,
            'stayed_10s_rate' => 0,
            'scroll_50' => 0,
            'scroll_50_rate' => 0,
            'engaged_count' => 0,
            'engaged_rate' => 0,
            'whatsapp_clicks' => 0,
            'whatsapp_rate' => 0,
            'add_to_cart' => 0,
            'add_to_cart_rate' => 0,
            'checkout_reached' => 0,
            'checkout_rate' => 0,
            'orders_same_session' => 0,
            'orders_same_session_rate' => 0,
            'orders_30_days' => 0,
            'orders_30_days_rate' => 0,
            'orders' => 0,
            'conversion_rate' => 0,
            'last_visit_at' => null,
            'badge' => null,
        ];
    }

    public function entryLinks(
        int $storeId,
        string $from,
        string $to,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        int $page = 1,
        int $perPage = 5,
        int $minVisits = 0,
        ?string $query = null
    ): array {
        $rows = $this->baseRows($storeId, $from, $to, $sortBy, $sortDir);

        if ($minVisits > 0) {
            $rows = $rows->filter(fn (array $row) => ($row['visits'] ?? 0) > $minVisits)->values();
        }

        if (filled($query)) {
            $rows = $this->filterByQuery($rows, (string) $query);
        }

        $summary = $this->weightedSummary($rows);
        $total = $rows->count();
        $perPage = in_array($perPage, [5, 10, 25, 50, 100], true) ? $perPage : 5;
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $suggestions = $rows->take(8)->map(fn (array $row) => [
            'entry_url' => $row['entry_url'],
            'visits' => $row['visits'],
            'page_title' => $row['page_title'] ?? null,
            'product_name' => $row['product_name'] ?? null,
        ])->values()->all();

        return [
            'summary' => $summary,
            'data' => $rows->slice(($page - 1) * $perPage, $perPage)->map(fn (array $row) => $this->presentBaseRow($row))->values()->all(),
            'total' => $total,
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'suggestions' => $suggestions,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function findBaseLink(int $storeId, string $entryUrl, string $from, string $to): array
    {
        $base = $this->urls->canonical($entryUrl);
        if ($base === '') {
            return $this->emptyBaseRow($entryUrl);
        }

        $match = $this->baseRows($storeId, $from, $to, 'visits', 'desc')
            ->first(fn (array $row) => $row['entry_url'] === $base);

        return $match ? $this->presentBaseRow($match) : $this->emptyBaseRow($base);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function campaignRows(
        int $storeId,
        ?string $entryUrl,
        string $from,
        string $to,
        string $sortBy = 'visits',
        string $sortDir = 'desc',
        bool $exact = false
    ): Collection {
        $sessions = $this->baseSessionsQuery($storeId, $entryUrl, $from, $to, $exact)->get();
        $grouped = $sessions->groupBy('entry_url');

        $rows = $grouped->map(function (Collection $group, string $url) use ($storeId) {
            return $this->buildMetricsRow($storeId, $url, $group);
        })->values();

        $sorted = $this->sortRows($rows, $sortBy, $sortDir);
        $this->assignBadges($sorted);

        return $sorted;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function baseRows(int $storeId, string $from, string $to, string $sortBy, string $sortDir): Collection
    {
        $sessions = $this->baseSessionsQuery($storeId, null, $from, $to, false, true)->get()
            ->filter(fn (TrackingSession $session) => $this->isEntryPageUrl($session->entry_url))
            ->values();
        $logos = TrafficSource::query()->get()->keyBy(fn (TrafficSource $source) => mb_strtolower($source->name));
        $catalog = $this->productCatalog($storeId);
        $linkNames = TrackingLink::query()->where('store_id', $storeId)->pluck('name', 'id');
        $storeLogo = $this->savedStoreLogo($storeId);
        $attribution = $this->storeVisitAttribution($storeId, $from, $to, $sessions);
        $grouped = $sessions->groupBy(fn (TrackingSession $session) => $this->urls->canonical($session->entry_url));

        $rows = $grouped->map(function (Collection $group, string $url) use ($storeId, $logos, $catalog, $linkNames, $storeLogo, $attribution) {
            return $this->buildBaseMetricsRow($storeId, $url, $group, $logos, $catalog, $linkNames, $storeLogo, $attribution);
        })->values();

        $sorted = $this->sortRows($rows, $sortBy, $sortDir);
        $this->assignBadges($sorted);

        return $sorted;
    }

    /**
     * @param  Collection<string, TrafficSource>  $logos
     * @param  array<string, array{name: ?string, image_url: ?string}>  $catalog
     * @param  Collection<int, string>  $linkNames
     * @return array<string, mixed>
     */
    protected function buildBaseMetricsRow(
        int $storeId,
        string $baseUrl,
        Collection $sessions,
        Collection $logos,
        array $catalog,
        Collection $linkNames,
        ?string $storeLogo,
        array $storeAttribution
    ): array {
        $row = $this->buildMetricsRow($storeId, $baseUrl, $sessions);
        $firstByVisitor = $this->firstSessionsOnBase($storeId, $baseUrl, $sessions);
        $attribution = $this->attributeBaseOrders($baseUrl, $storeAttribution, $linkNames);
        $ordersBySession = $this->sameSessionOrderCounts($storeId, $sessions);
        $orders = $attribution['count'];
        $visits = (int) $row['visits'];
        $engaged = $sessions->filter(function (TrackingSession $session) use ($ordersBySession) {
            return $this->isVisitPageEngaged($session, ($ordersBySession[(int) $session->id] ?? 0) > 0);
        })->count();
        $bounced = max(0, $visits - $engaged);
        $visitorIds = $this->countingIds($sessions);
        $buyers = count($attribution['buyer_ids']);
        $cartIds = $this->uniqueEventIdentities($sessions, 'add_to_cart');
        $whatsappIds = $this->uniqueEventIdentities($sessions, 'whatsapp_click');
        $checkoutIds = $this->uniqueCheckoutIdentities($sessions);
        $sameSessionBuyers = $attribution['same_session_buyer_ids'];
        $laterBuyers = $attribution['later_buyer_ids'];
        $stayedIds = $this->funnel->stayedTenSecondIdentities($sessions);
        $scrollIds = $this->funnel->uniqueEventIdentities($sessions, 'scroll_50');

        $row['engaged_count'] = $engaged;
        $row['engaged_rate'] = $this->rate($engaged, $visits);
        $row['bounce_count'] = $bounced;
        $row['bounce_rate'] = $this->rate($bounced, $visits);
        $row['add_to_cart'] = count($cartIds);
        $row['add_to_cart_rate'] = $this->rate(count($cartIds), $visitorIds->count());
        $row['whatsapp_clicks'] = count($whatsappIds);
        $row['whatsapp_rate'] = $this->rate(count($whatsappIds), $visitorIds->count());
        $row['checkout_reached'] = count($checkoutIds);
        $row['checkout_rate'] = $this->rate(count($checkoutIds), $visitorIds->count());
        $row['orders_same_session'] = count($sameSessionBuyers);
        $row['orders_same_session_rate'] = $this->rate(count($sameSessionBuyers), $visitorIds->count());
        $row['orders_30_days'] = count($laterBuyers);
        $row['orders'] = $orders;
        $row['orders_30_days_rate'] = $this->rate(count($laterBuyers), $visitorIds->count());
        $row['unique_visitors'] = $visitorIds->count();
        $row['buyers'] = $buyers;
        $row['conversion_rate'] = $this->rate($buyers, $visitorIds->count());
        $row['stayed_10s_unique_visitors'] = count($stayedIds);
        $row['scroll_50_unique_visitors'] = count($scrollIds);
        $row['funnel'] = $this->funnel->build($sessions, $sameSessionBuyers, $laterBuyers);
        $product = $catalog[$this->productPathKey($baseUrl)] ?? null;
        $row['sales'] = $attribution['sales'];
        $row['page_title'] = $this->dominantPageTitle($sessions);
        $row['product_name'] = $product['name'] ?? null;
        $row['image_url'] = $this->entryImageUrl($baseUrl, $product['image_url'] ?? null, $storeLogo);
        $row['last_purchase_at'] = $attribution['last_purchase_at'];
        $row['sources'] = $this->sourceBreakdown($sessions, $attribution['by_source'], $logos, $firstByVisitor, $ordersBySession, $linkNames);
        $row['_visitor_ids'] = $visitorIds->all();
        $row['_buyer_ids'] = $attribution['buyer_ids'];
        $row['_cart_ids'] = $cartIds;
        $row['_whatsapp_ids'] = $whatsappIds;
        $row['_checkout_ids'] = $checkoutIds;
        $row['_same_session_ids'] = $sameSessionBuyers;
        $row['_later_ids'] = $laterBuyers;
        $row['_stayed_10s_ids'] = $stayedIds;
        $row['_scroll_50_ids'] = $scrollIds;

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyBaseRow(string $entryUrl): array
    {
        return array_merge($this->emptyMetricsRow($entryUrl), [
            'sales' => 0,
            'page_title' => null,
            'product_name' => null,
            'image_url' => null,
            'last_purchase_at' => null,
            'unique_visitors' => 0,
            'buyers' => 0,
            'stayed_10s_unique_visitors' => 0,
            'scroll_50_unique_visitors' => 0,
            'funnel' => $this->funnel->empty(),
            'sources' => [],
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    protected function filterByQuery(Collection $rows, string $query): Collection
    {
        $trimmed = trim($query);
        $needle = mb_strtolower($trimmed);
        if ($needle === '') {
            return $rows;
        }

        if (preg_match('#^https?://#i', $trimmed)) {
            $canonical = mb_strtolower($this->urls->canonical($trimmed));
            $canonicalMatch = $rows->filter(function (array $row) use ($canonical) {
                return mb_strtolower((string) $row['entry_url']) === $canonical;
            })->values();
            if ($canonicalMatch->isNotEmpty()) {
                return $canonicalMatch;
            }
        }

        $decodedNeedle = mb_strtolower(rawurldecode($needle));
        $exact = $rows->filter(function (array $row) use ($needle, $decodedNeedle) {
            $url = mb_strtolower((string) $row['entry_url']);
            $decoded = mb_strtolower(rawurldecode($url));

            return $url === $needle || $decoded === $needle || $decoded === $decodedNeedle;
        })->values();
        if ($exact->isNotEmpty()) {
            return $exact;
        }

        return $rows->filter(function (array $row) use ($needle, $decodedNeedle) {
            $url = mb_strtolower((string) $row['entry_url']);
            $decoded = mb_strtolower(rawurldecode($url));
            $withoutScheme = (string) preg_replace('#^https?://#', '', $decoded);
            $title = mb_strtolower((string) ($row['page_title'] ?? ''));
            $product = mb_strtolower((string) ($row['product_name'] ?? ''));

            return str_contains($url, $needle)
                || str_contains($decoded, $decodedNeedle)
                || str_contains($withoutScheme, $decodedNeedle)
                || ($title !== '' && str_contains($title, $decodedNeedle))
                || ($product !== '' && str_contains($product, $decodedNeedle));
        })->values();
    }

    /**
     * @return array<int, TrackingSession>
     */
    protected function firstSessionsOnBase(int $storeId, string $baseUrl, Collection $periodSessions): array
    {
        $visitorIds = $this->countingIds($periodSessions);
        if ($visitorIds->isEmpty()) {
            return [];
        }

        $firstByVisitor = [];
        $history = $this->sessionsForCounting($storeId, $periodSessions)
            ->orderBy('started_at')
            ->orderBy('id')
            ->get(['id', 'visitor_id', 'identity_id', 'entry_url', 'started_at', 'source_name', 'visit_type', 'tracking_link_id']);

        foreach ($history as $session) {
            if ($this->urls->canonical($session->entry_url) !== $baseUrl) {
                continue;
            }
            $visitorId = $this->countingId($session);
            if ($visitorId && ! isset($firstByVisitor[$visitorId])) {
                $firstByVisitor[$visitorId] = $session;
            }
        }

        return $firstByVisitor;
    }

    /**
     * @param  array{by_url: array<string, list<array{order: Order, session: TrackingSession, same_session: bool}>>}  $storeAttribution
     * @param  Collection<int, string>  $linkNames
     * @return array{count: int, sales: float, buyer_ids: list<int>, same_session_buyer_ids: list<int>, later_buyer_ids: list<int>, by_source: array<string, array<string, mixed>>, last_purchase_at: ?string}
     */
    protected function attributeBaseOrders(string $baseUrl, array $storeAttribution, Collection $linkNames): array
    {
        $empty = [
            'count' => 0,
            'sales' => 0.0,
            'buyer_ids' => [],
            'same_session_buyer_ids' => [],
            'later_buyer_ids' => [],
            'by_source' => [],
            'last_purchase_at' => null,
        ];
        $matched = $storeAttribution['by_url'][$baseUrl] ?? [];
        if ($matched === []) {
            return $empty;
        }

        $bySource = [];
        $buyerIds = [];
        $sameSessionBuyers = [];
        $laterBuyers = [];
        $sales = 0.0;
        $latest = null;
        foreach ($matched as $item) {
            $order = $item['order'];
            $first = $item['session'];
            $visitorId = $this->orderCountingId($order);
            $orderSales = $this->eligibility->netOrderSales($order);
            $key = (string) ($first->source_name ?? '');
            $type = $this->visitTypeKey($first->visit_type);
            $variant = $this->urls->variant($first->entry_url);
            $bySource[$key] ??= $this->emptySourceOrders();
            $bySource[$key]['orders']++;
            $bySource[$key]['sales'] += $orderSales;
            $bySource[$key]['buyer_ids'][$visitorId] = true;
            $bySource[$key]['types'][$type]['orders']++;
            $bySource[$key]['types'][$type]['sales'] += $orderSales;
            $bySource[$key]['types'][$type]['buyer_ids'][$visitorId] = true;
            $bySource[$key]['same_session_buyer_ids'] ??= [];
            $bySource[$key]['later_buyer_ids'] ??= [];
            $bySource[$key]['links'][$variant][$type] ??= [
                'orders' => 0,
                'sales' => 0.0,
                'buyer_ids' => [],
                'same_session_buyer_ids' => [],
                'later_buyer_ids' => [],
                'name' => null,
            ];
            $bySource[$key]['links'][$variant][$type]['orders']++;
            $bySource[$key]['links'][$variant][$type]['sales'] += $orderSales;
            $bySource[$key]['links'][$variant][$type]['buyer_ids'][$visitorId] = true;
            if ($item['same_session']) {
                $bySource[$key]['same_session_buyer_ids'][$visitorId] = true;
                $bySource[$key]['links'][$variant][$type]['same_session_buyer_ids'][$visitorId] = true;
            } else {
                $bySource[$key]['later_buyer_ids'][$visitorId] = true;
                $bySource[$key]['links'][$variant][$type]['later_buyer_ids'][$visitorId] = true;
            }
            $linkId = (int) ($first->tracking_link_id ?? 0);
            if ($linkId && $linkNames->has($linkId)) {
                $bySource[$key]['links'][$variant][$type]['name'] = $linkNames->get($linkId);
            }
            $buyerIds[$visitorId] = true;
            if ($item['same_session']) {
                $sameSessionBuyers[$visitorId] = true;
            } else {
                $laterBuyers[$visitorId] = true;
            }
            $sales += $orderSales;
            if ($latest === null || $order->ordered_at?->gt($latest->ordered_at)) {
                $latest = $order;
            }
        }

        foreach (array_keys($sameSessionBuyers) as $visitorId) {
            unset($laterBuyers[$visitorId]);
        }

        foreach ($bySource as $key => $bucket) {
            $bySource[$key]['sales'] = round($bucket['sales'], 2);
            $bySource[$key]['buyer_ids'] = array_map('intval', array_keys($bucket['buyer_ids']));
            $sourceSame = $bucket['same_session_buyer_ids'] ?? [];
            $sourceLater = $bucket['later_buyer_ids'] ?? [];
            foreach (array_keys($sourceSame) as $visitorId) {
                unset($sourceLater[$visitorId]);
            }
            $bySource[$key]['same_session_buyer_ids'] = array_map('intval', array_keys($sourceSame));
            $bySource[$key]['later_buyer_ids'] = array_map('intval', array_keys($sourceLater));
            foreach ($bucket['types'] as $type => $typeBucket) {
                $bySource[$key]['types'][$type]['sales'] = round($typeBucket['sales'], 2);
                $bySource[$key]['types'][$type]['buyer_ids'] = array_map('intval', array_keys($typeBucket['buyer_ids']));
            }
            foreach ($bucket['links'] as $variant => $typeBuckets) {
                foreach ($typeBuckets as $type => $linkBucket) {
                    $bySource[$key]['links'][$variant][$type]['sales'] = round($linkBucket['sales'], 2);
                    $bySource[$key]['links'][$variant][$type]['buyer_ids'] = array_map('intval', array_keys($linkBucket['buyer_ids']));
                    $linkSame = $linkBucket['same_session_buyer_ids'] ?? [];
                    $linkLater = $linkBucket['later_buyer_ids'] ?? [];
                    foreach (array_keys($linkSame) as $visitorId) {
                        unset($linkLater[$visitorId]);
                    }
                    $bySource[$key]['links'][$variant][$type]['same_session_buyer_ids'] = array_map('intval', array_keys($linkSame));
                    $bySource[$key]['links'][$variant][$type]['later_buyer_ids'] = array_map('intval', array_keys($linkLater));
                }
            }
        }

        return [
            'count' => count($matched),
            'sales' => round($sales, 2),
            'buyer_ids' => array_map('intval', array_keys($buyerIds)),
            'same_session_buyer_ids' => array_map('intval', array_keys($sameSessionBuyers)),
            'later_buyer_ids' => array_map('intval', array_keys($laterBuyers)),
            'by_source' => $bySource,
            'last_purchase_at' => $latest?->ordered_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $periodSessions
     * @return array{by_url: array<string, list<array{order: Order, session: TrackingSession, same_session: bool}>>}
     */
    protected function storeVisitAttribution(int $storeId, string $from, string $to, Collection $periodSessions): array
    {
        $empty = ['by_url' => []];
        if ($periodSessions->isEmpty()) {
            return $empty;
        }

        [$fromAt, $toAt] = VisitReportPeriod::bounds($from, $to);
        $orders = $this->ordersForCounting($storeId, $periodSessions)
            ->with('items')
            ->whereNotNull('ordered_at')
            ->get();

        $history = $this->sessionsForCounting($storeId, $periodSessions)
            ->orderBy('started_at')
            ->orderBy('id')
            ->get(['id', 'visitor_id', 'identity_id', 'entry_url', 'started_at', 'last_activity_at', 'ended_at', 'source_name', 'visit_type', 'tracking_link_id']);

        $sessionsByIdentity = [];
        foreach ($history as $session) {
            $identity = $this->countingId($session);
            if ($identity) {
                $sessionsByIdentity[$identity][] = $session;
            }
        }

        $byUrl = [];
        foreach ($orders as $order) {
            if (! $this->eligibility->isEligiblePurchase($order) || ! $order->ordered_at) {
                continue;
            }

            $identity = $this->orderCountingId($order);
            $attributed = $this->attribution->firstTouch($order, $sessionsByIdentity[$identity] ?? []);
            if (! $attributed || ! $this->attribution->inPeriod($attributed, $fromAt, $toAt)) {
                continue;
            }

            $url = $this->urls->canonical($attributed->entry_url);
            if ($url === '' || ! $this->isEntryPageUrl($url)) {
                continue;
            }

            $byUrl[$url][] = [
                'order' => $order,
                'session' => $attributed,
                'same_session' => $this->purchasedInSession($order, $attributed),
            ];
        }

        return ['by_url' => $byUrl];
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptySourceOrders(): array
    {
        $type = static fn () => ['orders' => 0, 'sales' => 0.0, 'buyer_ids' => []];

        return [
            'orders' => 0,
            'sales' => 0.0,
            'buyer_ids' => [],
            'same_session_buyer_ids' => [],
            'later_buyer_ids' => [],
            'types' => [
                'ad' => $type(),
                'organic' => $type(),
                'unspecified' => $type(),
            ],
            'links' => [],
        ];
    }

    /**
     * @return array<int, int>
     */
    protected function sameSessionOrderCounts(int $storeId, Collection $sessions): array
    {
        $sessionIds = $sessions->pluck('id')->filter()->values();
        if ($sessionIds->isEmpty()) {
            return [];
        }

        $counts = [];
        Order::query()
            ->where('store_id', $storeId)
            ->whereIn('tracking_session_id', $sessionIds)
            ->get(['tracking_session_id'])
            ->each(function (Order $order) use (&$counts) {
                $id = (int) $order->tracking_session_id;
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            });

        return $counts;
    }

    /**
     * @param  array<string, array<string, mixed>>  $ordersBySource
     * @param  Collection<string, TrafficSource>  $logos
     * @param  array<int, TrackingSession>  $firstByVisitor
     * @param  array<int, int>  $ordersBySession
     * @param  Collection<int, string>  $linkNames
     * @return list<array<string, mixed>>
     */
    protected function sourceBreakdown(
        Collection $sessions,
        array $ordersBySource,
        Collection $logos,
        array $firstByVisitor,
        array $ordersBySession,
        Collection $linkNames
    ): array {
        $groups = $sessions->groupBy(fn (TrackingSession $session) => (string) ($session->source_name ?? ''));
        $keys = $groups->keys()->merge(array_keys($ordersBySource))->unique()->values();

        return $keys->map(function (string $key) use ($groups, $ordersBySource, $logos, $firstByVisitor, $ordersBySession, $linkNames) {
            /** @var Collection<int, TrackingSession> $list */
            $list = $groups->get($key, collect());
            $visits = $list->count();
            $ad = $list->where('visit_type', 'ad')->count();
            $organic = $list->where('visit_type', 'organic')->count();
            $visitorTypes = [];
            $stayed = 0;
            $scroll = 0;
            $whatsapp = 0;
            $cart = 0;
            $checkout = 0;
            $engaged = 0;
            $sameSession = 0;

            foreach ($list as $session) {
                $visitorId = $this->countingId($session);
                if ($visitorId && ! isset($visitorTypes[$visitorId])) {
                    $first = $firstByVisitor[$visitorId] ?? null;
                    $visitorTypes[$visitorId] = $this->visitTypeKey($first?->visit_type ?? $session->visit_type);
                }
                if ($this->visibleDurationSeconds($session) >= 10) {
                    $stayed++;
                }
                if ($session->eventLogs->contains('type', 'scroll_50')) {
                    $scroll++;
                }
                if ($session->eventLogs->contains('type', 'whatsapp_click')) {
                    $whatsapp++;
                }
                if ($session->eventLogs->contains('type', 'add_to_cart')) {
                    $cart++;
                }
                if ($session->eventLogs->contains('type', 'checkout_reached')) {
                    $checkout++;
                }
                $sessionOrders = (int) ($ordersBySession[(int) $session->id] ?? 0);
                $sameSession += $sessionOrders;
                if ($this->isVisitPageEngaged($session, $sessionOrders > 0)) {
                    $engaged++;
                }
            }

            $orders = $ordersBySource[$key] ?? $this->emptySourceOrders();
            $buyers = count($orders['buyer_ids'] ?? []);
            $unique = count($visitorTypes);
            $source = $key === '' ? null : $logos->get(mb_strtolower($key));
            $types = [];
            foreach (['ad', 'organic', 'unspecified'] as $type) {
                $typeVisitors = count(array_filter($visitorTypes, fn (string $value) => $value === $type));
                $typeBuyers = count($orders['types'][$type]['buyer_ids'] ?? []);
                $typeSales = round((float) ($orders['types'][$type]['sales'] ?? 0), 2);
                if ($typeVisitors === 0 && $typeBuyers === 0 && $typeSales === 0.0) {
                    continue;
                }
                $types[] = [
                    'visit_type' => $type,
                    'unique_visitors' => $typeVisitors,
                    'buyers' => $typeBuyers,
                    'sales' => $typeSales,
                    'conversion_rate' => $this->rate($typeBuyers, $typeVisitors),
                ];
            }

            return [
                'name' => $key !== '' ? $key : null,
                'logo' => $source?->logo,
                'visits' => $visits,
                'unique_visitors' => $unique,
                'ad_visits' => $ad,
                'organic_visits' => $organic,
                'unspecified_visits' => max(0, $visits - $ad - $organic),
                'buyers' => $buyers,
                'orders' => (int) ($orders['orders'] ?? 0),
                'sales' => round((float) ($orders['sales'] ?? 0), 2),
                'conversion_rate' => $this->rate($buyers, $unique),
                'stayed_10s' => $stayed,
                'scroll_50' => $scroll,
                'whatsapp_clicks' => $whatsapp,
                'add_to_cart' => $cart,
                'checkout_reached' => $checkout,
                'orders_same_session' => $sameSession,
                'engaged_count' => $engaged,
                'orders_30_days' => (int) ($orders['orders'] ?? 0),
                'funnel' => $this->funnel->build(
                    $list,
                    $orders['same_session_buyer_ids'] ?? [],
                    $orders['later_buyer_ids'] ?? []
                ),
                'types' => $types,
                'links' => $this->sourceLinks($list, $orders['links'] ?? [], $ordersBySession, $linkNames),
            ];
        })->sortBy([
            ['visits', 'desc'],
            ['name', 'asc'],
        ])->values()->all();
    }

    /**
     * Links stay on the source of their sessions. Click IDs are stripped; utm and tt stay.
     *
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  array<string, array<string, array<string, mixed>>>  $orderLinks
     * @param  array<int, int>  $ordersBySession
     * @param  Collection<int, string>  $linkNames
     * @return list<array<string, mixed>>
     */
    protected function sourceLinks(Collection $sessions, array $orderLinks, array $ordersBySession, Collection $linkNames): array
    {
        $buckets = [];

        foreach ($sessions as $session) {
            $variant = $this->urls->variant($session->entry_url);
            $type = $this->visitTypeKey($session->visit_type);
            $key = $variant."\n".$type;
            $buckets[$key] ??= $this->emptyLinkBucket($variant, $type);
            $buckets[$key]['sessions'][] = $session;
            $buckets[$key]['visits']++;
            $visitorId = $this->countingId($session);
            if ($visitorId) {
                $buckets[$key]['visitor_ids'][$visitorId] = true;
            }
            if ($this->visibleDurationSeconds($session) >= 10) {
                $buckets[$key]['stayed_10s']++;
            }
            if ($session->eventLogs->contains('type', 'scroll_50')) {
                $buckets[$key]['scroll_50']++;
            }
            if ($session->eventLogs->contains('type', 'whatsapp_click')) {
                $buckets[$key]['whatsapp_clicks']++;
            }
            if ($session->eventLogs->contains('type', 'add_to_cart')) {
                $buckets[$key]['add_to_cart']++;
            }
            if ($session->eventLogs->contains('type', 'checkout_reached')) {
                $buckets[$key]['checkout_reached']++;
            }
            $sessionOrders = (int) ($ordersBySession[(int) $session->id] ?? 0);
            $buckets[$key]['orders_same_session'] += $sessionOrders;
            if ($this->isVisitPageEngaged($session, $sessionOrders > 0)) {
                $buckets[$key]['engaged_count']++;
            }
            $linkId = (int) ($session->tracking_link_id ?? 0);
            if ($linkId && $linkNames->has($linkId)) {
                $buckets[$key]['name'] = $linkNames->get($linkId);
            }
        }

        foreach ($orderLinks as $variant => $types) {
            foreach ($types as $type => $orders) {
                $key = $variant."\n".$type;
                $buckets[$key] ??= $this->emptyLinkBucket((string) $variant, (string) $type);
                $buckets[$key]['buyers'] = count($orders['buyer_ids'] ?? []);
                $buckets[$key]['sales'] = round((float) ($orders['sales'] ?? 0), 2);
                $buckets[$key]['orders_30_days'] = (int) ($orders['orders'] ?? 0);
                $buckets[$key]['same_session_buyer_ids'] = $orders['same_session_buyer_ids'] ?? [];
                $buckets[$key]['later_buyer_ids'] = $orders['later_buyer_ids'] ?? [];
                if (! $buckets[$key]['name'] && filled($orders['name'] ?? null)) {
                    $buckets[$key]['name'] = $orders['name'];
                }
            }
        }

        return collect($buckets)
            ->filter(fn (array $bucket) => $bucket['visits'] > 0 || $bucket['buyers'] > 0 || $bucket['sales'] > 0)
            ->map(function (array $bucket) {
                $unique = count($bucket['visitor_ids']);

                return [
                    'entry_url' => $bucket['entry_url'],
                    'name' => $bucket['name'],
                    'visit_type' => $bucket['visit_type'],
                    'unique_visitors' => $unique,
                    'buyers' => $bucket['buyers'],
                    'sales' => $bucket['sales'],
                    'visits' => $bucket['visits'],
                    'stayed_10s' => $bucket['stayed_10s'],
                    'scroll_50' => $bucket['scroll_50'],
                    'whatsapp_clicks' => $bucket['whatsapp_clicks'],
                    'add_to_cart' => $bucket['add_to_cart'],
                    'checkout_reached' => $bucket['checkout_reached'],
                    'orders_same_session' => $bucket['orders_same_session'],
                    'orders_30_days' => $bucket['orders_30_days'],
                    'engaged_count' => $bucket['engaged_count'],
                    'funnel' => $this->funnel->build(
                        collect($bucket['sessions'] ?? []),
                        $bucket['same_session_buyer_ids'] ?? [],
                        $bucket['later_buyer_ids'] ?? []
                    ),
                ];
            })
            ->sortBy([
                ['unique_visitors', 'desc'],
                ['entry_url', 'asc'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyLinkBucket(string $url, string $type): array
    {
        return [
            'entry_url' => $url,
            'name' => null,
            'visit_type' => $type,
            'visits' => 0,
            'visitor_ids' => [],
            'buyers' => 0,
            'sales' => 0.0,
            'stayed_10s' => 0,
            'scroll_50' => 0,
            'whatsapp_clicks' => 0,
            'add_to_cart' => 0,
            'checkout_reached' => 0,
            'orders_same_session' => 0,
            'orders_30_days' => 0,
            'engaged_count' => 0,
            'sessions' => [],
            'same_session_buyer_ids' => [],
            'later_buyer_ids' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function presentBaseRow(array $row): array
    {
        unset(
            $row['_visitor_ids'],
            $row['_buyer_ids'],
            $row['_cart_ids'],
            $row['_whatsapp_ids'],
            $row['_checkout_ids'],
            $row['_same_session_ids'],
            $row['_later_ids'],
            $row['_stayed_10s_ids'],
            $row['_scroll_50_ids'],
        );

        return $row;
    }

    protected function visitTypeKey(?string $type): string
    {
        return in_array($type, ['ad', 'organic'], true) ? $type : 'unspecified';
    }

    protected function isVisitPageEngaged(TrackingSession $session, bool $purchasedSameSession): bool
    {
        return $this->accounting->isEngaged($session, $purchasedSameSession);
    }

    /**
     * @return array<string, array{name: ?string, image_url: ?string}>
     */
    protected function productCatalog(int $storeId): array
    {
        $map = [];
        $products = Product::query()->where('store_id', $storeId)->get(['name', 'image_url', 'url']);

        foreach ($products as $product) {
            $key = $this->productPathKey($product->url);
            if ($key === null || isset($map[$key])) {
                continue;
            }

            $map[$key] = [
                'name' => $product->name,
                'image_url' => $product->image_url,
            ];
        }

        return $map;
    }

    protected function productPathKey(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        $path = rawurldecode(is_string($parts['path'] ?? null) ? $parts['path'] : '/');
        $path = trim($path, '/');
        if (str_starts_with($path, 'ar/')) {
            $path = substr($path, 3);
        }

        return $path;
    }

    protected function dominantPageTitle(Collection $sessions): ?string
    {
        $titles = $sessions->map(function (TrackingSession $session) {
            $title = $session->pageViews->sortBy('viewed_at')->first()?->title;

            return is_string($title) ? trim($title) : '';
        })->filter(fn (string $title) => $title !== '');

        if ($titles->isEmpty()) {
            return null;
        }

        $counts = $titles->countBy();
        $max = $counts->max();

        return $counts
            ->filter(fn (int $count) => $count === $max)
            ->keys()
            ->sort()
            ->first();
    }

    protected function baseSessionsQuery(int $storeId, ?string $entryUrl, string $from, string $to, bool $exact = false, bool $visitPeriod = false)
    {
        [$fromAt, $toAt] = $visitPeriod
            ? VisitReportPeriod::bounds($from, $to)
            : $this->dateRangeBounds($from, $to);

        $query = TrackingSession::query()
            ->where('store_id', $storeId)
            ->whereBetween('started_at', [$fromAt, $toAt]);

        if ($entryUrl) {
            if ($exact) {
                $query->where('entry_url', $entryUrl);
            } else {
                $query->where('entry_url', 'like', '%'.addcslashes($entryUrl, '%_\\').'%');
            }
        }

        return $query->with(['eventLogs', 'pageViews']);
    }

    protected function buildMetricsRow(int $storeId, string $entryUrl, Collection $sessions): array
    {
        $sessionIds = $sessions->pluck('id');
        $visits = $sessions->count();

        $stayed10 = $sessions->filter(fn (TrackingSession $session) => $this->visibleDurationSeconds($session) >= 10)->count();
        $bounced = $sessions->filter(fn (TrackingSession $session) => $this->visibleDurationSeconds($session) < 10)->count();
        $scrolled = $this->countEventType($sessionIds, 'scroll_50');
        $engaged = $sessions->filter(fn (TrackingSession $session) => $this->isQualifiedVisit($session))->count();

        $whatsapp = $this->countEventType($sessionIds, 'whatsapp_click');
        $addToCart = $this->countEventType($sessionIds, 'add_to_cart');
        $checkout = $this->countEventType($sessionIds, 'checkout_reached');

        $sameSessionOrders = Order::query()
            ->where('store_id', $storeId)
            ->whereIn('tracking_session_id', $sessionIds)
            ->count();

        $orders30Days = $this->ordersAttributedToFirstVisit($storeId, $entryUrl, $sessions);

        $lastVisit = $sessions->max('started_at');
        $lcpP75 = $this->lcpP75Seconds($sessions);

        return [
            'entry_url' => $entryUrl,
            'visits' => $visits,
            'lcp_p75' => $lcpP75,
            'lcp_rating' => $this->lcpRating($lcpP75),
            'bounce_count' => $bounced,
            'bounce_rate' => $this->rate($bounced, $visits),
            'stayed_10s' => $stayed10,
            'stayed_10s_rate' => $this->rate($stayed10, $visits),
            'scroll_50' => $scrolled,
            'scroll_50_rate' => $this->rate($scrolled, $visits),
            'engaged_count' => $engaged,
            'engaged_rate' => $this->rate($engaged, $visits),
            'whatsapp_clicks' => $whatsapp,
            'whatsapp_rate' => $this->rate($whatsapp, $visits),
            'add_to_cart' => $addToCart,
            'add_to_cart_rate' => $this->rate($addToCart, $visits),
            'checkout_reached' => $checkout,
            'checkout_rate' => $this->rate($checkout, $visits),
            'orders_same_session' => $sameSessionOrders,
            'orders_same_session_rate' => $this->rate($sameSessionOrders, $visits),
            'orders_30_days' => $orders30Days,
            'orders_30_days_rate' => $this->rate($orders30Days, $visits),
            'orders' => $orders30Days,
            'conversion_rate' => $this->rate($orders30Days, $visits),
            'last_visit_at' => $lastVisit instanceof Carbon ? $lastVisit->toIso8601String() : ($lastVisit ? Carbon::parse($lastVisit)->toIso8601String() : null),
            'badge' => null,
        ];
    }

    protected function isQualifiedVisit(TrackingSession $session): bool
    {
        return $this->visibleDurationSeconds($session) >= 10
            && $session->eventLogs->contains('type', 'scroll_50');
    }

    protected function visibleDurationSeconds(TrackingSession $session): int
    {
        return $this->accounting->visibleDurationSeconds($session);
    }

    protected function ordersAttributedToFirstVisit(int $storeId, string $entryUrl, Collection $periodSessions): int
    {
        if ($this->countingIds($periodSessions)->isEmpty()) {
            return 0;
        }

        $history = $this->sessionsForCounting($storeId, $periodSessions)
            ->orderBy('started_at')
            ->orderBy('id')
            ->get(['id', 'visitor_id', 'identity_id', 'entry_url', 'started_at', 'source_name']);

        $sessionsByIdentity = [];
        foreach ($history as $session) {
            $identity = $this->countingId($session);
            if ($identity) {
                $sessionsByIdentity[$identity][] = $session;
            }
        }

        return $this->ordersForCounting($storeId, $periodSessions)
            ->with('items')
            ->whereNotNull('ordered_at')
            ->get()
            ->filter(function (Order $order) use ($sessionsByIdentity, $entryUrl) {
                if (! $this->eligibility->isEligiblePurchase($order)) {
                    return false;
                }
                $first = $this->attribution->firstTouch($order, $sessionsByIdentity[$this->orderCountingId($order)] ?? []);

                return $first && $first->entry_url === $entryUrl;
            })
            ->count();
    }

    protected function countingId(TrackingSession $session): ?int
    {
        return $this->accounting->identity($session);
    }

    protected function orderCountingId(Order $order): ?int
    {
        return $this->accounting->orderIdentity($order);
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return Collection<int, int>
     */
    protected function countingIds(Collection $sessions): Collection
    {
        return $sessions
            ->map(fn (TrackingSession $session) => $this->countingId($session))
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * @param  Collection<int, TrackingSession>  $periodSessions
     */
    protected function sessionsForCounting(int $storeId, Collection $periodSessions)
    {
        $identityIds = $this->countingIds($periodSessions);
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();

        return TrackingSession::query()
            ->where('store_id', $storeId)
            ->where(function ($query) use ($identityIds, $visitorIds) {
                if ($identityIds->isNotEmpty()) {
                    $query->whereIn('identity_id', $identityIds->all());
                }
                if ($visitorIds->isNotEmpty()) {
                    $query->orWhere(function ($fallback) use ($visitorIds) {
                        $fallback->whereNull('identity_id')->whereIn('visitor_id', $visitorIds->all());
                    });
                }
                if ($identityIds->isEmpty() && $visitorIds->isEmpty()) {
                    $query->whereRaw('1 = 0');
                }
            });
    }

    /**
     * @param  Collection<int, TrackingSession>  $periodSessions
     */
    protected function ordersForCounting(int $storeId, Collection $periodSessions)
    {
        $identityIds = $this->countingIds($periodSessions);
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();

        return Order::query()
            ->where('store_id', $storeId)
            ->where(function ($query) use ($identityIds, $visitorIds) {
                if ($identityIds->isNotEmpty()) {
                    $query->whereIn('identity_id', $identityIds->all());
                }
                if ($visitorIds->isNotEmpty()) {
                    $query->orWhere(function ($fallback) use ($visitorIds) {
                        $fallback->whereNull('identity_id')->whereIn('visitor_id', $visitorIds->all());
                    });
                }
                if ($identityIds->isEmpty() && $visitorIds->isEmpty()) {
                    $query->whereRaw('1 = 0');
                }
            });
    }

    protected function lcpP75Seconds(Collection $sessions): ?float
    {
        $values = $sessions
            ->map(fn (TrackingSession $session) => $session->pageViews->sortBy('viewed_at')->first()?->lcp_ms)
            ->filter()
            ->sort()
            ->values();

        if ($values->isEmpty()) {
            return null;
        }

        $index = max(0, (int) ceil(0.75 * $values->count()) - 1);

        return round($values[$index] / 1000, 1);
    }

    protected function lcpRating(?float $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        if ($seconds <= 2.5) {
            return 'good';
        }

        if ($seconds <= 4) {
            return 'needs_improvement';
        }

        return 'poor';
    }

    protected function countEventType(Collection $sessionIds, string $type): int
    {
        if ($sessionIds->isEmpty()) {
            return 0;
        }

        return EventLog::query()
            ->whereIn('tracking_session_id', $sessionIds)
            ->where('type', $type)
            ->distinct('tracking_session_id')
            ->count('tracking_session_id');
    }

    protected function sortRows(Collection $rows, string $sortBy, string $sortDir): Collection
    {
        $allowed = [
            'visits',
            'unique_visitors',
            'buyers',
            'last_visit_at',
            'last_purchase_at',
            'orders',
            'conversion_rate',
            'orders_30_days',
            'orders_same_session',
            'engaged_rate',
            'bounce_rate',
            'stayed_10s',
            'scroll_50',
            'stayed_10s_unique_visitors',
            'scroll_50_unique_visitors',
            'add_to_cart',
            'whatsapp_clicks',
            'checkout_reached',
            'sales',
        ];
        if (! in_array($sortBy, $allowed, true)) {
            $sortBy = 'visits';
        }

        $direction = $sortDir === 'asc' ? 1 : -1;

        return $rows->sort(function (array $left, array $right) use ($sortBy, $direction) {
            $leftValue = $left[$sortBy] ?? null;
            $rightValue = $right[$sortBy] ?? null;
            $leftMissing = $leftValue === null || $leftValue === '';
            $rightMissing = $rightValue === null || $rightValue === '';
            if ($leftMissing !== $rightMissing) {
                return $leftMissing <=> $rightMissing;
            }

            return ($leftValue <=> $rightValue) * $direction;
        })->values();
    }

    protected function assignBadges(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $bestSeller = $rows->sortByDesc('orders')->first();
        $topConversion = $rows->sortByDesc('conversion_rate')->first();

        $rows->transform(function (array $row) use ($bestSeller, $topConversion) {
            if ($bestSeller && $row['entry_url'] === $bestSeller['entry_url'] && ($bestSeller['orders'] ?? 0) > 0) {
                $row['badge'] = 'best_seller';
            } elseif ($topConversion && $row['entry_url'] === $topConversion['entry_url'] && ($topConversion['conversion_rate'] ?? 0) > 0) {
                $row['badge'] = 'top_conversion';
            }

            return $row;
        });
    }

    protected function weightedSummary(Collection $rows): array
    {
        $visits = (int) $rows->sum('visits');
        $orders = (int) $rows->sum('orders');
        $addToCart = (int) $rows->sum('add_to_cart');
        $engaged = (int) $rows->sum('engaged_count');
        $bounced = (int) $rows->sum('bounce_count');
        $stayed = (int) $rows->sum('stayed_10s');
        $scroll = (int) $rows->sum('scroll_50');
        $whatsapp = (int) $rows->sum('whatsapp_clicks');
        $checkout = (int) $rows->sum('checkout_reached');
        $sameSession = (int) $rows->sum('orders_same_session');
        $orders30 = (int) $rows->sum('orders_30_days');
        $visitorIds = [];
        $buyerIds = [];
        $cartIds = [];
        $whatsappIds = [];
        $checkoutIds = [];
        $sameSessionIds = [];
        $laterIds = [];
        $stayedIds = [];
        $scrollIds = [];
        foreach ($rows as $row) {
            foreach ($row['_visitor_ids'] ?? [] as $id) {
                $visitorIds[(int) $id] = true;
            }
            foreach ($row['_buyer_ids'] ?? [] as $id) {
                $buyerIds[(int) $id] = true;
            }
            foreach ($row['_cart_ids'] ?? [] as $id) {
                $cartIds[(int) $id] = true;
            }
            foreach ($row['_whatsapp_ids'] ?? [] as $id) {
                $whatsappIds[(int) $id] = true;
            }
            foreach ($row['_checkout_ids'] ?? [] as $id) {
                $checkoutIds[(int) $id] = true;
            }
            foreach ($row['_same_session_ids'] ?? [] as $id) {
                $sameSessionIds[(int) $id] = true;
            }
            foreach ($row['_later_ids'] ?? [] as $id) {
                $laterIds[(int) $id] = true;
            }
            foreach ($row['_stayed_10s_ids'] ?? [] as $id) {
                $stayedIds[(int) $id] = true;
            }
            foreach ($row['_scroll_50_ids'] ?? [] as $id) {
                $scrollIds[(int) $id] = true;
            }
        }
        $uniqueVisitors = count($visitorIds);
        $buyers = count($buyerIds);
        $laterIds = array_diff_key($laterIds, $sameSessionIds);
        if ($cartIds !== [] || $rows->contains(fn (array $row) => array_key_exists('_cart_ids', $row))) {
            $addToCart = count($cartIds);
            $whatsapp = count($whatsappIds);
            $checkout = count($checkoutIds);
            $sameSession = count($sameSessionIds);
            $orders30 = count($laterIds);
        }

        $engagedRate = $this->rate($engaged, $visits);

        return [
            'link_count' => $rows->count(),
            'total_visits' => $visits,
            'total_unique_visitors' => $uniqueVisitors,
            'total_buyers' => $buyers,
            'total_add_to_cart' => $addToCart,
            'total_orders' => $orders,
            'total_bounce' => $bounced,
            'total_stayed_10s' => $stayed,
            'total_scroll_50' => $scroll,
            'total_stayed_10s_unique_visitors' => count($stayedIds),
            'total_scroll_50_unique_visitors' => count($scrollIds),
            'total_engaged' => $engaged,
            'total_whatsapp' => $whatsapp,
            'total_checkout' => $checkout,
            'total_orders_same_session' => $sameSession,
            'total_orders_30_days' => $orders30,
            'bounce_rate' => $this->rate($bounced, $visits),
            'stayed_10s_rate' => $this->rate($stayed, $visits),
            'scroll_50_rate' => $this->rate($scroll, $visits),
            'engaged_rate' => $engagedRate,
            'whatsapp_rate' => $this->rate($whatsapp, $visits),
            'add_to_cart_rate' => $this->rate($addToCart, $visits),
            'checkout_rate' => $this->rate($checkout, $visits),
            'orders_same_session_rate' => $this->rate($sameSession, $visits),
            'conversion_rate' => $this->rate($buyers, $uniqueVisitors),
            'avg_engagement_rate' => $engagedRate,
            'total_sales' => round((float) $rows->sum('sales'), 2),
        ];
    }

    protected function savedStoreLogo(int $storeId): ?string
    {
        $store = Store::query()->find($storeId);

        return $store ? StoreLogo::normalize($store->logo_url) : null;
    }

    protected function entryImageUrl(string $url, ?string $productImage, ?string $storeLogo): ?string
    {
        if (filled($productImage)) {
            return $productImage;
        }

        if ($storeLogo && ($this->isHomepageUrl($url) || $this->isCategoryUrl($url))) {
            return $storeLogo;
        }

        return null;
    }

    protected function isHomepageUrl(string $url): bool
    {
        $path = $this->urlPath($url);

        return $path === '' || in_array($path, ['ar', 'en'], true);
    }

    protected function isCategoryUrl(string $url): bool
    {
        $path = $this->urlPath($url);

        return (bool) preg_match('#(^|/)(categories|category)(/|$)#i', $path)
            || (bool) preg_match('#(^|/)c\d+(/|$)#i', $path);
    }

    protected function isEntryPageUrl(?string $url): bool
    {
        $path = $this->urlPath((string) $url);
        if ($path === '') {
            return true;
        }

        return ! preg_match('#(^|/)(cart|checkout|payment|invoice)(/|$)#i', $path)
            && ! preg_match('#order-completed|thank-you|thanks|/success(/|$)#i', $path);
    }

    protected function isCheckoutUrl(?string $url): bool
    {
        return (bool) preg_match('#(^|/)(checkout|payment)(/|$)#i', $this->urlPath((string) $url));
    }

    protected function urlPath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return trim(rawurldecode(is_string($path) ? $path : ''), '/');
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return list<int>
     */
    protected function uniqueEventIdentities(Collection $sessions, string $type): array
    {
        return $this->funnel->uniqueEventIdentities($sessions, $type);
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return list<int>
     */
    protected function uniqueCheckoutIdentities(Collection $sessions): array
    {
        return $this->funnel->uniqueCheckoutIdentities($sessions);
    }

    protected function sessionReachedCheckout(TrackingSession $session): bool
    {
        return $this->funnel->sessionReachedCheckout($session);
    }

    protected function purchasedInSession(Order $order, TrackingSession $session): bool
    {
        return $this->funnel->purchasedInSession($order, $session);
    }

    protected function rate(int $part, int $total): float
    {
        if ($total <= 0) {
            return 0;
        }

        return round(($part / $total) * 100, 2);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function dateRangeBounds(string $from, string $to): array
    {
        return [
            Carbon::parse($from)->startOfDay(),
            Carbon::parse($to)->endOfDay(),
        ];
    }
}
