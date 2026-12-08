<?php

namespace App\Services\Tracking;

use App\Models\EventLog;
use App\Models\Order;
use App\Models\TrackingSession;
use App\Models\TrafficSource;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MetricsCalculator
{
    public function __construct(protected EntryUrlNormalizer $urls) {}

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
        int $perPage = 25,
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
        $perPage = in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10;
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $suggestions = filled($query)
            ? $rows->take(6)->map(fn (array $row) => [
                'entry_url' => $row['entry_url'],
                'visits' => $row['visits'],
                'page_title' => $row['page_title'] ?? null,
            ])->values()->all()
            : [];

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
        $sessions = $this->baseSessionsQuery($storeId, null, $from, $to)->get();
        $logos = TrafficSource::query()->get()->keyBy(fn (TrafficSource $source) => mb_strtolower($source->name));
        $grouped = $sessions->groupBy(fn (TrackingSession $session) => $this->urls->canonical($session->entry_url));

        $rows = $grouped->map(function (Collection $group, string $url) use ($storeId, $logos) {
            return $this->buildBaseMetricsRow($storeId, $url, $group, $logos);
        })->values();

        $sorted = $this->sortRows($rows, $sortBy, $sortDir);
        $this->assignBadges($sorted);

        return $sorted;
    }

    /**
     * @param  Collection<string, TrafficSource>  $logos
     * @return array<string, mixed>
     */
    protected function buildBaseMetricsRow(int $storeId, string $baseUrl, Collection $sessions, Collection $logos): array
    {
        $row = $this->buildMetricsRow($storeId, $baseUrl, $sessions);
        $firstByVisitor = $this->firstSessionsOnBase($storeId, $baseUrl, $sessions);
        $attribution = $this->attributeBaseOrders($baseUrl, $sessions, $firstByVisitor);
        $ordersBySession = $this->sameSessionOrderCounts($storeId, $sessions);
        $orders = $attribution['count'];
        $visits = (int) $row['visits'];
        $engaged = $sessions->filter(function (TrackingSession $session) use ($ordersBySession) {
            return $this->isVisitPageEngaged($session, ($ordersBySession[(int) $session->id] ?? 0) > 0);
        })->count();
        $bounced = max(0, $visits - $engaged);
        $visitorIds = $sessions->pluck('visitor_id')->unique()->filter()->map(fn ($id) => (int) $id)->values();
        $buyers = count($attribution['buyer_ids']);

        $row['engaged_count'] = $engaged;
        $row['engaged_rate'] = $this->rate($engaged, $visits);
        $row['bounce_count'] = $bounced;
        $row['bounce_rate'] = $this->rate($bounced, $visits);
        $row['orders_30_days'] = $orders;
        $row['orders'] = $orders;
        $row['orders_30_days_rate'] = $this->rate($orders, $visits);
        $row['unique_visitors'] = $visitorIds->count();
        $row['buyers'] = $buyers;
        $row['conversion_rate'] = $this->rate($buyers, $visitorIds->count());
        $row['sales'] = $attribution['sales'];
        $row['page_title'] = $this->dominantPageTitle($sessions);
        $row['sources'] = $this->sourceBreakdown($sessions, $attribution['by_source'], $logos, $firstByVisitor, $ordersBySession);
        $row['_visitor_ids'] = $visitorIds->all();
        $row['_buyer_ids'] = $attribution['buyer_ids'];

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
            'unique_visitors' => 0,
            'buyers' => 0,
            'sources' => [],
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    protected function filterByQuery(Collection $rows, string $query): Collection
    {
        $needle = mb_strtolower(trim($query));
        if ($needle === '') {
            return $rows;
        }

        $exact = $rows->filter(fn (array $row) => mb_strtolower((string) $row['entry_url']) === $needle)->values();
        if ($exact->isNotEmpty()) {
            return $exact;
        }

        return $rows->filter(function (array $row) use ($needle) {
            $url = mb_strtolower((string) $row['entry_url']);
            $withoutScheme = (string) preg_replace('#^https?://#', '', $url);

            return str_contains($url, $needle) || str_contains($withoutScheme, $needle);
        })->values();
    }

    /**
     * @return array<int, TrackingSession>
     */
    protected function firstSessionsOnBase(int $storeId, string $baseUrl, Collection $periodSessions): array
    {
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();
        if ($visitorIds->isEmpty()) {
            return [];
        }

        $firstByVisitor = [];
        $history = TrackingSession::query()
            ->where('store_id', $storeId)
            ->whereIn('visitor_id', $visitorIds)
            ->orderBy('started_at')
            ->orderBy('id')
            ->get(['id', 'visitor_id', 'entry_url', 'started_at', 'source_name', 'visit_type']);

        foreach ($history as $session) {
            if ($this->urls->canonical($session->entry_url) !== $baseUrl) {
                continue;
            }
            $visitorId = (int) $session->visitor_id;
            if (! isset($firstByVisitor[$visitorId])) {
                $firstByVisitor[$visitorId] = $session;
            }
        }

        return $firstByVisitor;
    }

    /**
     * @param  array<int, TrackingSession>  $firstByVisitor
     * @return array{count: int, sales: float, buyer_ids: list<int>, by_source: array<string, array<string, mixed>>}
     */
    protected function attributeBaseOrders(string $baseUrl, Collection $periodSessions, array $firstByVisitor): array
    {
        $empty = ['count' => 0, 'sales' => 0.0, 'buyer_ids' => [], 'by_source' => []];
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();
        if ($visitorIds->isEmpty()) {
            return $empty;
        }

        $storeId = (int) $periodSessions->first()->store_id;
        $matched = Order::query()
            ->where('store_id', $storeId)
            ->whereIn('visitor_id', $visitorIds)
            ->whereNotNull('ordered_at')
            ->whereNotNull('first_entry_url')
            ->get(['id', 'visitor_id', 'ordered_at', 'total', 'first_entry_url'])
            ->filter(function (Order $order) use ($baseUrl, $firstByVisitor) {
                if ($this->urls->canonical($order->first_entry_url) !== $baseUrl) {
                    return false;
                }

                $first = $firstByVisitor[(int) $order->visitor_id] ?? null;
                if (! $first?->started_at) {
                    return false;
                }

                $start = Carbon::parse($first->started_at);

                return $order->ordered_at->betweenIncluded($start, $start->copy()->addDays(30));
            })
            ->values();

        $bySource = [];
        $buyerIds = [];
        foreach ($matched as $order) {
            $visitorId = (int) $order->visitor_id;
            $first = $firstByVisitor[$visitorId];
            $key = (string) ($first->source_name ?? '');
            $type = $this->visitTypeKey($first->visit_type);
            $bySource[$key] ??= $this->emptySourceOrders();
            $bySource[$key]['orders']++;
            $bySource[$key]['sales'] += (float) $order->total;
            $bySource[$key]['buyer_ids'][$visitorId] = true;
            $bySource[$key]['types'][$type]['orders']++;
            $bySource[$key]['types'][$type]['sales'] += (float) $order->total;
            $bySource[$key]['types'][$type]['buyer_ids'][$visitorId] = true;
            $buyerIds[$visitorId] = true;
        }

        foreach ($bySource as $key => $bucket) {
            $bySource[$key]['sales'] = round($bucket['sales'], 2);
            $bySource[$key]['buyer_ids'] = array_map('intval', array_keys($bucket['buyer_ids']));
            foreach ($bucket['types'] as $type => $typeBucket) {
                $bySource[$key]['types'][$type]['sales'] = round($typeBucket['sales'], 2);
                $bySource[$key]['types'][$type]['buyer_ids'] = array_map('intval', array_keys($typeBucket['buyer_ids']));
            }
        }

        return [
            'count' => $matched->count(),
            'sales' => round((float) $matched->sum(fn (Order $order) => (float) $order->total), 2),
            'buyer_ids' => array_map('intval', array_keys($buyerIds)),
            'by_source' => $bySource,
        ];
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
            'types' => [
                'ad' => $type(),
                'organic' => $type(),
                'unspecified' => $type(),
            ],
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
     * @return list<array<string, mixed>>
     */
    protected function sourceBreakdown(
        Collection $sessions,
        array $ordersBySource,
        Collection $logos,
        array $firstByVisitor,
        array $ordersBySession
    ): array {
        $groups = $sessions->groupBy(fn (TrackingSession $session) => (string) ($session->source_name ?? ''));
        $keys = $groups->keys()->merge(array_keys($ordersBySource))->unique()->values();

        return $keys->map(function (string $key) use ($groups, $ordersBySource, $logos, $firstByVisitor, $ordersBySession) {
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
                $visitorId = (int) $session->visitor_id;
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
                'types' => $types,
            ];
        })->sortBy([
            ['visits', 'desc'],
            ['name', 'asc'],
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function presentBaseRow(array $row): array
    {
        unset($row['_visitor_ids'], $row['_buyer_ids']);

        return $row;
    }

    protected function visitTypeKey(?string $type): string
    {
        return in_array($type, ['ad', 'organic'], true) ? $type : 'unspecified';
    }

    protected function isVisitPageEngaged(TrackingSession $session, bool $purchasedSameSession): bool
    {
        if ($purchasedSameSession) {
            return true;
        }

        if ($session->eventLogs->contains('type', 'whatsapp_click') || $session->eventLogs->contains('type', 'add_to_cart')) {
            return true;
        }

        return $this->visibleDurationSeconds($session) >= 10
            && $session->eventLogs->contains('type', 'scroll_50');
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

    protected function baseSessionsQuery(int $storeId, ?string $entryUrl, string $from, string $to, bool $exact = false)
    {
        [$fromAt, $toAt] = $this->dateRangeBounds($from, $to);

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

        $orders30Days = $this->ordersWithin30DaysOfFirstVisit($storeId, $entryUrl, $sessions);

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
        $fromPageViews = $session->pageViews
            ->sum(fn ($pageView) => (int) ($pageView->duration_seconds ?? 0));

        if ($fromPageViews > 0) {
            return $fromPageViews;
        }

        return $session->durationSeconds();
    }

    protected function ordersWithin30DaysOfFirstVisit(int $storeId, string $entryUrl, Collection $periodSessions): int
    {
        $visitorIds = $periodSessions->pluck('visitor_id')->unique()->filter()->values();

        if ($visitorIds->isEmpty()) {
            return 0;
        }

        $firstVisits = TrackingSession::query()
            ->where('store_id', $storeId)
            ->where('entry_url', $entryUrl)
            ->whereIn('visitor_id', $visitorIds)
            ->selectRaw('visitor_id, MIN(started_at) as first_visit_at')
            ->groupBy('visitor_id')
            ->get()
            ->keyBy('visitor_id');

        return Order::query()
            ->where('store_id', $storeId)
            ->where('first_entry_url', $entryUrl)
            ->whereIn('visitor_id', $visitorIds)
            ->whereNotNull('ordered_at')
            ->get(['id', 'visitor_id', 'ordered_at'])
            ->filter(function (Order $order) use ($firstVisits) {
                $first = $firstVisits->get($order->visitor_id);
                if (! $first?->first_visit_at) {
                    return false;
                }

                $start = Carbon::parse($first->first_visit_at);

                return $order->ordered_at->betweenIncluded($start, $start->copy()->addDays(30));
            })
            ->count();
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
        $allowed = ['visits', 'last_visit_at', 'orders', 'conversion_rate', 'orders_30_days', 'engaged_rate', 'sales'];
        if (! in_array($sortBy, $allowed, true)) {
            $sortBy = 'visits';
        }

        return $rows->sortBy(function (array $row) use ($sortBy) {
            return $row[$sortBy] ?? 0;
        }, SORT_REGULAR, $sortDir === 'desc')->values();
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
        foreach ($rows as $row) {
            foreach ($row['_visitor_ids'] ?? [] as $id) {
                $visitorIds[(int) $id] = true;
            }
            foreach ($row['_buyer_ids'] ?? [] as $id) {
                $buyerIds[(int) $id] = true;
            }
        }
        $uniqueVisitors = count($visitorIds);
        $buyers = count($buyerIds);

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
