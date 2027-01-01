<?php

namespace App\Services\Zid;

use App\Models\EventLog;
use App\Models\OrderItem;
use App\Models\PageView;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\TrackingSession;
use App\Services\Tracking\EntryUrlNormalizer;
use App\Services\Tracking\OrderEligibility;
use App\Services\Tracking\VisitAccounting;
use App\Services\Tracking\VisitReportPeriod;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ZidProductPerformance
{
    public function __construct(
        private readonly VisitAccounting $visits,
        private readonly EntryUrlNormalizer $urls,
        private readonly ProductInsightRules $insights,
        private readonly OrderEligibility $orders,
        private readonly ProductDataCoverage $coverage,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function forStore(Store $store, Carbon $from, Carbon $to, int $soldDays): array
    {
        $context = $this->load($store, $from, $to, $soldDays, false);
        $rules = $context['rules'];
        $rows = [];

        foreach ($context['products'] as $product) {
            $rows[] = $this->present($product, $context, $from, $to, $soldDays, $rules);
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     * @return list<array<string, mixed>>
     */
    public function categories(Store $store, Carbon $from, Carbon $to, int $soldDays, ?array $rows = null): array
    {
        $context = $this->load($store, $from, $to, $soldDays, false);
        if ($rows === null) {
            $rows = [];
            foreach ($context['products'] as $product) {
                $rows[] = $this->present($product, $context, $from, $to, $soldDays, $context['rules']);
            }
        }

        return $this->categoryRows($store, $rows, $context, $from, $to);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Store $store, Product $product, Carbon $from, Carbon $to, int $soldDays): array
    {
        $context = $this->load($store, $from, $to, $soldDays, true);
        $rules = $context['rules'];
        $row = $this->present($product, $context, $from, $to, $soldDays, $rules);
        unset($row['visitor_ids'], $row['buyer_ids'], $row['converted_visitor_ids']);
        $sessions = $this->sessionsBetween($this->productSessions($product, $context), $from, $to, $product);
        $lines = $this->eligibleLines($this->linesBetween($this->productLines($product, $context), $from, $to));
        $measured = $this->measure($sessions, $lines, $product, $this->productLines($product, $context));

        return [
            'product' => $row,
            'chart' => $this->chart($product, $context),
            'sources' => $this->sources($sessions, $lines, $product, $store, $from, $to),
            'behavior' => $this->behavior($measured, $sessions, $this->productLines($product, $context), $product, $context, $from, $to),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(Store $store, Carbon $from, Carbon $to, int $soldDays, bool $forDetail): array
    {
        $rules = $this->insights->normalize($store->product_insight_rules);
        $products = Product::query()
            ->where('store_id', $store->id)
            ->where('status', '!=', 'deleted')
            ->with('categories')
            ->orderBy('name')
            ->get();

        $byExternal = [];
        $urlMap = [];
        foreach ($products as $product) {
            $byExternal[$product->external_product_id] = $product->id;
            if ($product->url) {
                $urlMap[$this->urls->canonical($product->url)] = $product->id;
            }
        }

        $this->coverage->ensureTrackingStarted($store);
        $store->refresh();

        $lookback = $this->lookbackStart($from, $rules, $soldDays, $forDetail);
        $sessions = TrackingSession::query()
            ->where('store_id', $store->id)
            ->where(function ($query) use ($lookback) {
                $query->where('started_at', '>=', $lookback)
                    ->orWhere('last_activity_at', '>=', $lookback);
            })
            ->with(['eventLogs', 'pageViews', 'trackingLink'])
            ->get();

        $sessionIndex = [];
        $touch = [];
        foreach ($sessions as $session) {
            $sessionIndex[$session->id] = $session;
            $ids = $this->viewedProductIds($session, $byExternal, $urlMap);
            foreach (array_keys($ids) as $productId) {
                $touch[$productId][$session->id] = $session;
            }
        }

        $lineGroups = [];
        $orderUntil = $to->copy();
        $today = now()->endOfDay();
        if ($today->gt($orderUntil)) {
            $orderUntil = $today;
        }
        $items = OrderItem::query()
            ->whereHas('order', function ($query) use ($store, $lookback, $orderUntil) {
                $query->where('store_id', $store->id)
                    ->whereBetween('ordered_at', [$lookback, $orderUntil]);
            })
            ->with('order')
            ->get();
        foreach ($items as $item) {
            $external = (string) ($item->external_product_id ?? '');
            if ($external === '' || ! isset($byExternal[$external])) {
                continue;
            }
            $lineGroups[$byExternal[$external]][] = $item;
        }

        return [
            'store' => $store,
            'products' => $products,
            'touch' => $touch,
            'lines' => $lineGroups,
            'session_index' => $sessionIndex,
            'sessions' => $sessions,
            'rules' => $rules,
            'url_map' => $urlMap,
            'last_views' => $this->lastViewMap($store, $products),
            'last_purchases' => $this->lastPurchaseMap($store),
            'availability' => $this->coverage->cardAvailability($store, $rules),
        ];
    }

    /**
     * @param  array<string, int>  $rules
     */
    private function lookbackStart(Carbon $from, array $rules, int $soldDays, bool $forDetail): Carbon
    {
        $days = max(
            $soldDays,
            $rules['changeDays'] * 2,
            $rules['behaviorDays'],
            $rules['interestDays'],
            $rules['noview'],
            $rules['dead'],
            30,
        );
        $tz = $this->coverage->timezone();
        $start = now($tz)->subDays($days + 1)->startOfDay()->utc();
        if ($from->lt($start)) {
            $start = $from->copy();
        }
        if ($forDetail) {
            $chartStart = now($tz)->startOfDay()->subMonths(12)->utc();
            if ($chartStart->lt($start)) {
                $start = $chartStart;
            }
        }

        return $start;
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, int>  $rules
     * @return array<string, mixed>
     */
    private function present(Product $product, array $context, Carbon $from, Carbon $to, int $soldDays, array $rules): array
    {
        $allSessions = $this->productSessions($product, $context);
        $allLines = $this->productLines($product, $context);
        $periodSessions = $this->sessionsBetween($allSessions, $from, $to, $product);
        $period = $this->measure(
            $periodSessions,
            $this->eligibleLines($this->linesBetween($allLines, $from, $to)),
            $product,
            $allLines,
        );
        $cartIds = $this->cartIdentitiesBetween($context['sessions'], (string) $product->external_product_id, $from, $to);
        $viewedCart = count(array_intersect_key($cartIds, array_flip($period['visitor_ids'])));
        $period['add_to_cart'] = count($cartIds);
        $period['add_to_cart_rate'] = $this->visits->rate($viewedCart, (int) $period['unique_visitors']);

        $behavior = $this->completedWindow($rules['behaviorDays']);
        $change = $this->completedWindow($rules['changeDays']);
        $priorChange = $this->completedWindow($rules['changeDays'], $rules['changeDays']);
        $interest = $this->completedWindow($rules['interestDays']);
        $noView = $this->completedWindow($rules['noview']);
        $sold = $this->window($soldDays);

        $behaviorMeasure = $this->measure(
            $this->sessionsBetween($allSessions, $behavior[0], $behavior[1], $product),
            $this->eligibleLines($this->linesBetween($allLines, $behavior[0], $behavior[1])),
            $product,
            $allLines,
        );
        $changeVisitors = $this->measure(
            $this->sessionsBetween($allSessions, $change[0], $change[1], $product),
            collect(),
            $product,
            $allLines,
        )['unique_visitors'];
        $priorVisitors = $this->measure(
            $this->sessionsBetween($allSessions, $priorChange[0], $priorChange[1], $product),
            collect(),
            $product,
            $allLines,
        )['unique_visitors'];
        $recentQuantity = $this->quantity($this->eligibleLines($this->linesBetween($allLines, $change[0], $change[1])));
        $priorQuantity = $this->quantity($this->eligibleLines($this->linesBetween($allLines, $priorChange[0], $priorChange[1])));
        $soldWindow = $this->quantity($this->eligibleLines($this->linesBetween($allLines, $sold[0], $sold[1])));
        $interestQty = $this->quantity($this->eligibleLines($this->linesBetween($allLines, $interest[0], $interest[1])));
        $noViewCount = $this->measure(
            $this->sessionsBetween($allSessions, $noView[0], $noView[1], $product),
            collect(),
            $product,
            $allLines,
        )['unique_visitors'];

        $categoryNames = $product->categories->pluck('name')->filter()->values()->all();
        if ($categoryNames === [] && filled($product->category_name)) {
            $categoryNames = [$product->category_name];
        }

        $row = [
            'id' => $product->id,
            'external_product_id' => $product->external_product_id,
            'name' => $product->name,
            'sku' => $product->sku,
            'price' => $product->price === null || (float) $product->price <= 0 ? null : (float) $product->price,
            'currency' => $product->currency,
            'image_url' => $product->image_url,
            'url' => $product->url,
            'status' => $product->status,
            'published' => $product->status === 'published',
            'category_name' => $categoryNames[0] ?? $product->category_name,
            'category_names' => $categoryNames,
            'category_ids' => $product->categories->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'inventory_quantity' => $product->inventory_quantity,
            'inventory_infinite' => (bool) $product->inventory_infinite,
            'cost' => $product->cost === null ? null : (float) $product->cost,
            'has_description' => (bool) $product->has_description,
            'has_image' => filled($product->image_url),
            'has_title' => filled($product->name),
            'unique_visitors' => $period['unique_visitors'],
            'visits' => $period['visits'],
            'add_to_cart' => $period['add_to_cart'],
            'add_to_cart_rate' => $period['add_to_cart_rate'],
            'buyers' => $period['buyers'],
            'quantity_sold' => $period['quantity_sold'],
            'sales' => $period['sales'],
            'conversion_rate' => $period['conversion_rate'],
            'revenue_per_visitor' => $period['revenue_per_visitor'],
            'bounce_rate' => $period['bounce_rate'],
            'engaged_rate' => $period['engaged_rate'],
            'last_view_at' => $context['last_views'][$product->id] ?? $this->lastView($allSessions, $product),
            'last_purchase_at' => $context['last_purchases'][$product->external_product_id] ?? $this->lastPurchase($allLines),
            'sold_window' => $soldWindow,
            'trend' => $this->changeRate($recentQuantity, $priorQuantity),
            'prior_quantity' => $priorQuantity,
            'recent_quantity' => $recentQuantity,
            'cost_value' => $this->costValue($product),
            'retail_value' => $this->retailValue($product),
            'cover_days' => $this->coverDays($product, $soldWindow, $soldDays),
            'recent_visitors' => $behaviorMeasure['unique_visitors'],
            'recent_cart' => count($this->cartIdentitiesBetween($context['sessions'], (string) $product->external_product_id, $behavior[0], $behavior[1])),
            'recent_cart_rate' => $behaviorMeasure['add_to_cart_rate'],
            'recent_conversion_rate' => $behaviorMeasure['conversion_rate'],
            'recent_actual_quantity' => $behaviorMeasure['quantity_sold'],
            'recent_bounce' => $behaviorMeasure['bounce_rate'],
            'recent_sessions' => $behaviorMeasure['visits'],
            'interest_count' => $interestQty,
            'no_view_count' => $noViewCount,
            'prior_visitors' => $priorVisitors,
            'visit_trend' => $this->changeRate($changeVisitors, $priorVisitors),
            'published_long_enough' => $product->status === 'published'
                && $product->created_at
                && $product->created_at->lte(now($this->coverage->timezone())->subDays(30)),
            'tracking_covered' => $this->coverage->trackingCovers($context['store'], $noView[0], $noView[1]),
            'change_covered' => $this->coverage->ordersCover($context['store'], $priorChange[0], $change[1]),
            'orders_change_covered' => $this->coverage->ordersCover($context['store'], $priorChange[0], $change[1]),
            'visit_change_covered' => $this->coverage->trackingCovers($context['store'], $priorChange[0], $priorChange[1])
                && $this->coverage->trackingCovers($context['store'], $change[0], $change[1]),
            'behavior_tracking_covered' => $this->coverage->trackingCovers($context['store'], $behavior[0], $behavior[1]),
            'behavior_orders_covered' => $this->coverage->ordersCover($context['store'], $behavior[0], $behavior[1]),
            'interest_orders_covered' => $this->coverage->ordersCover($context['store'], $interest[0], $interest[1]),
            'catalog_ready' => $this->coverage->catalogReady($context['store']),
            'visitor_ids' => $period['visitor_ids'],
            'buyer_ids' => $period['buyer_ids'],
            'converted_visitor_ids' => $period['converted_visitor_ids'],
        ];

        $availability = $context['availability'] ?? [];
        $row['matches'] = array_values(array_filter(
            $this->insights->matches($row, $rules),
            fn (string $key) => (bool) ($availability[$key]['ready'] ?? true),
        ));

        return $row;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, TrackingSession>
     */
    private function productSessions(Product $product, array $context): Collection
    {
        return collect(array_values($context['touch'][$product->id] ?? []));
    }

    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, OrderItem>
     */
    private function productLines(Product $product, array $context): Collection
    {
        return collect($context['lines'][$product->id] ?? []);
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return Collection<int, TrackingSession>
     */
    private function sessionsBetween(Collection $sessions, Carbon $from, Carbon $to, ?Product $product = null): Collection
    {
        return $sessions->filter(function (TrackingSession $session) use ($from, $to, $product) {
            if ($product) {
                return $this->viewedBetween($session, $product, $from, $to);
            }

            return $session->started_at && $session->started_at->betweenIncluded($from, $to);
        })->values();
    }

    private function viewedBetween(TrackingSession $session, Product $product, Carbon $from, Carbon $to): bool
    {
        $canonical = $product->url ? $this->urls->canonical($product->url) : '';
        foreach ($session->eventLogs as $event) {
            if ($event->type !== 'product_view' || ! $event->occurred_at) {
                continue;
            }
            $meta = is_array($event->meta) ? $event->meta : [];
            if ((string) ($meta['product_id'] ?? '') !== (string) $product->external_product_id) {
                continue;
            }
            if ($event->occurred_at->betweenIncluded($from, $to)) {
                return true;
            }
        }
        foreach ($session->pageViews as $view) {
            if ($canonical === '' || ! $view->viewed_at || $this->urls->canonical($view->url) !== $canonical) {
                continue;
            }
            if ($view->viewed_at->betweenIncluded($from, $to)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @return array<int, true>
     */
    private function cartIdentitiesBetween(Collection $sessions, string $externalId, Carbon $from, Carbon $to): array
    {
        $ids = [];
        foreach ($sessions as $session) {
            foreach ($session->eventLogs as $event) {
                if ($event->type !== 'add_to_cart' || ! $event->occurred_at || ! $event->occurred_at->betweenIncluded($from, $to)) {
                    continue;
                }
                $meta = is_array($event->meta) ? $event->meta : [];
                if ((string) ($meta['product_id'] ?? '') !== $externalId) {
                    continue;
                }
                $identity = $this->visits->identity($session);
                if ($identity) {
                    $ids[$identity] = true;
                }
            }
        }

        return $ids;
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     * @return Collection<int, OrderItem>
     */
    private function linesBetween(Collection $lines, Carbon $from, Carbon $to): Collection
    {
        return $lines->filter(function (OrderItem $line) use ($from, $to) {
            $at = $line->order?->ordered_at;

            return $at && $at->betweenIncluded($from, $to);
        })->values();
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     * @return Collection<int, OrderItem>
     */
    private function eligibleLines(Collection $lines): Collection
    {
        return $lines->filter(fn (OrderItem $line) => $this->orders->countsTowardSales($line->order) && $this->orders->netQuantity($line) > 0)->values();
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $lines
     * @param  Collection<int, OrderItem>  $allLines
     * @return array<string, mixed>
     */
    private function measure(Collection $sessions, Collection $lines, Product $product, Collection $allLines): array
    {
        $identities = [];
        $engaged = 0;
        $stayed = 0;
        $scroll = 0;
        $whatsapp = 0;
        $checkout = 0;
        $purchased = 0;
        $canonical = $product->url ? $this->urls->canonical($product->url) : '';

        foreach ($sessions as $session) {
            $identity = $this->visits->identity($session);
            if ($identity !== null) {
                $identities[$identity] = true;
            }
            $bought = $this->sessionPurchasedProduct($session, $lines);
            if ($bought) {
                $purchased++;
            }
            $duration = $this->productDuration($session, $canonical);
            $didScroll = $this->eventOnProduct($session, 'scroll_50', $canonical);
            $didWhatsapp = $this->eventOnProduct($session, 'whatsapp_click', $canonical);
            $added = $this->sessionAddedProduct($session, $product->external_product_id);
            if ($duration >= 10) {
                $stayed++;
            }
            if ($didScroll) {
                $scroll++;
            }
            if ($didWhatsapp) {
                $whatsapp++;
            }
            if ($session->eventLogs->contains('type', 'checkout_reached')) {
                $checkout++;
            }
            if ($bought || $added || $didWhatsapp || ($duration >= 10 && $didScroll)) {
                $engaged++;
            }
        }

        $visits = $sessions->count();
        $unique = count($identities);
        $cartIds = $this->cartVisitorIds($sessions, $product->external_product_id);
        $buyerIds = $this->buyerIds($lines);
        $converted = $this->convertedVisitorIds($sessions, $lines, $identities, $product);
        $sales = $this->sales($lines);
        $bounce = max(0, $visits - $engaged);

        return [
            'unique_visitors' => $unique,
            'visits' => $visits,
            'add_to_cart' => count($cartIds),
            'add_to_cart_rate' => $this->visits->rate(count($cartIds), $unique),
            'buyers' => count($buyerIds),
            'quantity_sold' => $this->quantity($lines),
            'sales' => $sales,
            'conversion_rate' => $this->visits->rate(count($converted), $unique),
            'revenue_per_visitor' => $unique > 0 ? round($sales / $unique, 2) : null,
            'bounce_rate' => $this->visits->rate($bounce, $visits),
            'engaged_rate' => $this->visits->rate($engaged, $visits),
            'visitor_ids' => array_map('intval', array_keys($identities)),
            'buyer_ids' => array_map('intval', array_keys($buyerIds)),
            'converted_visitor_ids' => array_map('intval', array_keys($converted)),
            'summary' => [
                'visits' => $visits,
                'unique_visitors' => $unique,
                'engaged' => $engaged,
                'bounce' => $bounce,
                'bounce_rate' => $this->visits->rate($bounce, $visits),
                'engaged_rate' => $this->visits->rate($engaged, $visits),
                'stayed_10s' => $stayed,
                'scroll_50' => $scroll,
                'whatsapp' => $whatsapp,
                'checkout' => $checkout,
                'purchased_same_session' => $purchased,
                'identities' => $identities,
            ],
            'cart_sessions' => $this->cartSessions($sessions, $product->external_product_id),
        ];
    }

    /**
     * @param  array<string, int>  $byExternal
     * @param  array<string, int>  $urlMap
     * @return array<int, true>
     */
    private function viewedProductIds(TrackingSession $session, array $byExternal, array $urlMap): array
    {
        $ids = [];
        foreach ($session->eventLogs as $event) {
            if ($event->type !== 'product_view') {
                continue;
            }
            $meta = is_array($event->meta) ? $event->meta : [];
            $external = (string) ($meta['product_id'] ?? '');
            if ($external !== '' && isset($byExternal[$external])) {
                $ids[$byExternal[$external]] = true;
            }
        }
        foreach ($session->pageViews as $view) {
            $canonical = $this->urls->canonical($view->url);
            if (isset($urlMap[$canonical])) {
                $ids[$urlMap[$canonical]] = true;
            }
        }

        return $ids;
    }

    private function productDuration(TrackingSession $session, string $canonical): int
    {
        if ($canonical === '') {
            return 0;
        }
        $seconds = 0;
        foreach ($session->pageViews as $view) {
            if ($this->urls->canonical($view->url) === $canonical) {
                $seconds += (int) ($view->duration_seconds ?? 0);
            }
        }

        return $seconds;
    }

    private function eventOnProduct(TrackingSession $session, string $type, string $canonical): bool
    {
        foreach ($session->eventLogs as $event) {
            if ($event->type !== $type) {
                continue;
            }
            $meta = is_array($event->meta) ? $event->meta : [];
            $url = (string) ($meta['url'] ?? '');
            if ($url === '') {
                continue;
            }
            if ($canonical !== '' && $this->urls->canonical($url) === $canonical) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     */
    private function sessionPurchasedProduct(TrackingSession $session, Collection $lines): bool
    {
        foreach ($lines as $line) {
            if ((int) ($line->order?->tracking_session_id ?? 0) === (int) $session->id) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  array<int, true>  $visitorIds
     * @return array<int, true>
     */
    private function cartVisitorIds(Collection $sessions, string $externalId): array
    {
        $ids = [];
        foreach ($sessions as $session) {
            if (! $this->sessionAddedProduct($session, $externalId)) {
                continue;
            }
            $identity = $this->visits->identity($session);
            if ($identity !== null) {
                $ids[$identity] = true;
            }
        }

        return $ids;
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     */
    private function cartSessions(Collection $sessions, string $externalId): int
    {
        return $sessions->filter(fn (TrackingSession $session) => $this->sessionAddedProduct($session, $externalId))->count();
    }

    private function sessionAddedProduct(TrackingSession $session, string $externalId): bool
    {
        foreach ($session->eventLogs as $event) {
            if ($event->type !== 'add_to_cart') {
                continue;
            }
            $meta = is_array($event->meta) ? $event->meta : [];
            if ((string) ($meta['product_id'] ?? '') === $externalId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     * @return array<int, true>
     */
    private function buyerIds(Collection $lines): array
    {
        $ids = [];
        foreach ($lines as $line) {
            $visitorId = $line->order ? $this->visits->orderIdentity($line->order) : null;
            if ($visitorId) {
                $ids[(int) $visitorId] = true;
            }
        }

        return $ids;
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $allLines
     * @param  array<int, true>  $visitorIds
     * @return array<int, true>
     */
    private function convertedVisitorIds(Collection $sessions, Collection $lines, array $visitorIds, ?Product $product = null, ?int $withinDays = null): array
    {
        $purchases = [];
        foreach ($this->eligibleLines($lines) as $line) {
            $identity = $line->order ? $this->visits->orderIdentity($line->order) : null;
            $orderedAt = $line->order?->ordered_at;
            if ($identity && $orderedAt) {
                $purchases[$identity][] = $orderedAt;
            }
        }

        $converted = [];
        foreach ($sessions as $session) {
            $identity = $this->visits->identity($session);
            if ($identity === null || ! isset($visitorIds[$identity]) || isset($converted[$identity])) {
                continue;
            }
            $viewedAt = $product ? $this->firstViewAt($session, $product) : $session->started_at;
            if (! $viewedAt) {
                continue;
            }
            $until = $withinDays ? $viewedAt->copy()->addDays($withinDays) : null;
            foreach ($purchases[$identity] ?? [] as $orderedAt) {
                if ($orderedAt->lt($viewedAt)) {
                    continue;
                }
                if ($until && $orderedAt->gt($until)) {
                    continue;
                }
                $converted[$identity] = true;
                break;
            }
        }

        return $converted;
    }

    private function firstViewAt(TrackingSession $session, Product $product): ?Carbon
    {
        $canonical = $product->url ? $this->urls->canonical($product->url) : '';
        $first = null;
        foreach ($session->eventLogs as $event) {
            if ($event->type !== 'product_view' || ! $event->occurred_at) {
                continue;
            }
            $meta = is_array($event->meta) ? $event->meta : [];
            if ((string) ($meta['product_id'] ?? '') !== (string) $product->external_product_id) {
                continue;
            }
            if ($first === null || $event->occurred_at->lt($first)) {
                $first = $event->occurred_at;
            }
        }
        foreach ($session->pageViews as $view) {
            if ($canonical === '' || ! $view->viewed_at || $this->urls->canonical($view->url) !== $canonical) {
                continue;
            }
            if ($first === null || $view->viewed_at->lt($first)) {
                $first = $view->viewed_at;
            }
        }

        return $first ?? ($session->started_at ? Carbon::parse($session->started_at) : null);
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     */
    private function quantity(Collection $lines): int
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += $this->orders->netQuantity($line);
        }

        return $total;
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     */
    private function sales(Collection $lines): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $total += $this->orders->netSales($line);
        }

        return round($total, 2);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<int, string>
     */
    private function lastViewMap(Store $store, Collection $products): array
    {
        $byExternal = [];
        $urlMap = [];
        foreach ($products as $product) {
            $byExternal[$product->external_product_id] = $product->id;
            if ($product->url) {
                $urlMap[$this->urls->canonical($product->url)] = $product->id;
            }
        }

        $latest = [];
        $events = EventLog::query()
            ->where('type', 'product_view')
            ->whereHas('trackingSession', fn ($query) => $query->where('store_id', $store->id))
            ->get(['meta', 'occurred_at']);
        foreach ($events as $event) {
            $meta = is_array($event->meta) ? $event->meta : [];
            $external = (string) ($meta['product_id'] ?? '');
            if ($external === '' || ! isset($byExternal[$external]) || ! $event->occurred_at) {
                continue;
            }
            $productId = $byExternal[$external];
            if (! isset($latest[$productId]) || $event->occurred_at->gt($latest[$productId])) {
                $latest[$productId] = $event->occurred_at;
            }
        }

        $views = PageView::query()
            ->whereHas('trackingSession', fn ($query) => $query->where('store_id', $store->id))
            ->get(['url', 'viewed_at']);
        foreach ($views as $view) {
            $canonical = $this->urls->canonical($view->url);
            if (! isset($urlMap[$canonical]) || ! $view->viewed_at) {
                continue;
            }
            $productId = $urlMap[$canonical];
            if (! isset($latest[$productId]) || $view->viewed_at->gt($latest[$productId])) {
                $latest[$productId] = $view->viewed_at;
            }
        }

        return array_map(fn (Carbon $at) => $at->toIso8601String(), $latest);
    }

    /**
     * @return array<string, string>
     */
    private function lastPurchaseMap(Store $store): array
    {
        $latest = [];
        $items = OrderItem::query()
            ->whereHas('order', fn ($query) => $query->where('store_id', $store->id))
            ->with('order')
            ->get();
        foreach ($items as $item) {
            if (! $this->orders->countsTowardSales($item->order) || $this->orders->netQuantity($item) <= 0) {
                continue;
            }
            $external = (string) ($item->external_product_id ?? '');
            $at = $item->order?->ordered_at;
            if ($external === '' || ! $at) {
                continue;
            }
            if (! isset($latest[$external]) || $at->gt($latest[$external])) {
                $latest[$external] = $at;
            }
        }

        return array_map(fn (Carbon $at) => $at->toIso8601String(), $latest);
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     */
    private function lastView(Collection $sessions, Product $product): ?string
    {
        $max = null;
        $canonical = $product->url ? $this->urls->canonical($product->url) : '';
        foreach ($sessions as $session) {
            foreach ($session->eventLogs as $event) {
                if ($event->type !== 'product_view' || ! $event->occurred_at) {
                    continue;
                }
                $meta = is_array($event->meta) ? $event->meta : [];
                if ((string) ($meta['product_id'] ?? '') !== $product->external_product_id) {
                    continue;
                }
                if ($max === null || $event->occurred_at->gt($max)) {
                    $max = $event->occurred_at;
                }
            }
            if ($canonical === '') {
                continue;
            }
            foreach ($session->pageViews as $view) {
                if (! $view->viewed_at || $this->urls->canonical($view->url) !== $canonical) {
                    continue;
                }
                if ($max === null || $view->viewed_at->gt($max)) {
                    $max = $view->viewed_at;
                }
            }
        }

        return $max?->toIso8601String();
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     */
    private function lastPurchase(Collection $lines): ?string
    {
        $max = null;
        foreach ($this->eligibleLines($lines) as $line) {
            $at = $line->order?->ordered_at;
            if ($at && ($max === null || $at->gt($max))) {
                $max = $at;
            }
        }

        return $max?->toIso8601String();
    }

    private function costValue(Product $product): ?float
    {
        if ($product->inventory_infinite || $product->inventory_quantity === null || $product->cost === null) {
            return null;
        }

        return round((int) $product->inventory_quantity * (float) $product->cost, 2);
    }

    private function retailValue(Product $product): ?float
    {
        if ($product->inventory_infinite || $product->inventory_quantity === null) {
            return null;
        }

        return round((int) $product->inventory_quantity * (float) $product->price, 2);
    }

    private function coverDays(Product $product, int $soldWindow, int $soldDays): ?float
    {
        if ($product->inventory_infinite || $product->inventory_quantity === null) {
            return null;
        }
        if ((int) $product->inventory_quantity === 0) {
            return 0.0;
        }
        if ($soldWindow <= 0 || $soldDays <= 0) {
            return null;
        }

        return round($product->inventory_quantity / ($soldWindow / $soldDays), 2);
    }

    private function changeRate(int $recent, int $prior): ?float
    {
        if ($prior <= 0) {
            return null;
        }

        return round((($recent - $prior) / $prior) * 100, 2);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function window(int $days, int $shift = 0): array
    {
        $days = max(1, $days);
        $tz = $this->coverage->timezone();
        $end = now($tz)->endOfDay()->subDays($shift);
        $start = $end->copy()->startOfDay()->subDays($days - 1);

        return [$start->copy()->utc(), $end->copy()->utc()];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function completedWindow(int $days, int $shift = 0): array
    {
        $days = max(1, $days);
        return $this->coverage->completedWindow($days, $shift);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function storeCovered(array $context, Carbon $from, Carbon $to): bool
    {
        $end = $to->gt(now()) ? now() : $to;
        $coversStart = false;
        $coversEnd = false;
        foreach ($context['sessions'] as $session) {
            if (! $session->started_at) {
                continue;
            }
            if ($session->started_at->lte($from->copy()->endOfDay())) {
                $coversStart = true;
            }
            if ($session->started_at->gte($end->copy()->startOfDay())) {
                $coversEnd = true;
            }
        }

        return $coversStart && $coversEnd;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function chart(Product $product, array $context): array
    {
        $tz = $this->coverage->timezone();
        $start = now($tz)->startOfDay()->subMonths(12);
        $end = now($tz)->startOfDay();
        $points = [];

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            [$fromAt, $toAt] = VisitReportPeriod::bounds($key, $key);
            $daySessions = $this->sessionsBetween($this->productSessions($product, $context), $fromAt, $toAt, $product);
            $dayLines = $this->eligibleLines($this->linesBetween($this->productLines($product, $context), $fromAt, $toAt));
            $cartIds = $this->cartIdentitiesBetween($context['sessions'], (string) $product->external_product_id, $fromAt, $toAt);
            if ($daySessions->isEmpty() && $dayLines->isEmpty() && $cartIds === []) {
                $points[] = $this->emptyPoint($key);
                continue;
            }
            $measured = $this->measure($daySessions, $dayLines, $product, $this->productLines($product, $context));
            $points[] = [
                'date' => $key,
                'quantity_sold' => $measured['quantity_sold'],
                'sales' => $measured['sales'],
                'unique_visitors' => $measured['unique_visitors'],
                'add_to_cart' => count($cartIds),
                'buyers' => $measured['buyers'],
                'conversion_rate' => $measured['conversion_rate'],
                'bounce_rate' => $measured['bounce_rate'],
            ];
        }

        return $points;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPoint(string $date): array
    {
        return [
            'date' => $date,
            'quantity_sold' => 0,
            'sales' => 0,
            'unique_visitors' => 0,
            'add_to_cart' => 0,
            'buyers' => 0,
            'conversion_rate' => null,
            'bounce_rate' => null,
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $lines
     * @param  array<int, TrackingSession>  $sessionIndex
     * @return list<array<string, mixed>>
     */
    private function sources(Collection $sessions, Collection $lines, Product $product, Store $store, Carbon $from, Carbon $to): array
    {
        $groups = [];
        foreach ($sessions as $session) {
            [$source, $child] = $this->sourceKey($session);
            $groups[$source]['sessions'][$session->id] = $session;
            $groups[$source]['children'][$child]['sessions'][$session->id] = $session;
            $linkKey = $this->linkKey($session);
            $groups[$source]['links'][$linkKey]['sessions'][$session->id] = $session;
            $groups[$source]['links'][$linkKey]['url'] = $this->urls->variant($session->entry_url ?: $product->url);
            $groups[$source]['links'][$linkKey]['visit_type'] = (string) ($session->visit_type ?: 'unspecified');
        }

        $touches = $this->firstProductTouches($store, $product);
        $purchaseLines = $this->eligibleLines($lines);
        foreach ($lines as $line) {
            $identity = $line->order ? $this->visits->orderIdentity($line->order) : null;
            $orderedAt = $line->order?->ordered_at;
            $session = ($identity && $orderedAt) ? ($touches[$identity]['session'] ?? null) : null;
            if ($session && $touches[$identity]['at']->gte($orderedAt)) {
                $session = null;
            }
            [$source, $child] = $session ? $this->sourceKey($session) : ['', 'unspecified'];
            $groups[$source]['lines'][] = $line;
            $groups[$source]['children'][$child]['lines'][] = $line;
            if ($session) {
                $linkKey = $this->linkKey($session);
                $groups[$source]['links'][$linkKey]['lines'][] = $line;
                $groups[$source]['links'][$linkKey]['url'] = $this->urls->variant($session->entry_url ?: $product->url);
                $groups[$source]['links'][$linkKey]['visit_type'] = (string) ($session->visit_type ?: 'unspecified');
            } else {
                $groups[$source]['links']['unknown']['lines'][] = $line;
                $groups[$source]['links']['unknown']['url'] = '';
                $groups[$source]['links']['unknown']['visit_type'] = 'unspecified';
            }
        }

        $rows = [];
        foreach ($groups as $source => $group) {
            $children = [];
            foreach ($group['children'] ?? [] as $name => $child) {
                $children[] = array_merge(
                    ['name' => (string) $name],
                    $this->sourceMetrics(collect(array_values($child['sessions'] ?? [])), collect($child['lines'] ?? []), $product, $purchaseLines),
                );
            }
            usort($children, fn (array $a, array $b) => $b['visits'] <=> $a['visits']);
            $links = [];
            foreach ($group['links'] ?? [] as $linkKey => $link) {
                $links[] = array_merge(
                    [
                        'id' => (string) $linkKey,
                        'entry_url' => (string) ($link['url'] ?? ''),
                        'name' => (string) ($link['url'] ?? ''),
                        'visit_type' => (string) ($link['visit_type'] ?? 'unspecified'),
                    ],
                    $this->sourceMetrics(collect(array_values($link['sessions'] ?? [])), collect($link['lines'] ?? []), $product, $purchaseLines),
                );
            }
            usort($links, fn (array $a, array $b) => $b['visits'] <=> $a['visits']);
            $rows[] = array_merge(
                [
                    'source' => $source === '' ? null : (string) $source,
                    'children' => $children,
                    'links' => $links,
                ],
                $this->sourceMetrics(collect(array_values($group['sessions'] ?? [])), collect($group['lines'] ?? []), $product, $purchaseLines),
            );
        }
        usort($rows, fn (array $a, array $b) => $b['visits'] <=> $a['visits']);

        return $rows;
    }

    private function linkKey(TrackingSession $session): string
    {
        $variant = $this->urls->variant($session->entry_url);
        $type = (string) ($session->visit_type ?: 'unspecified');

        return $variant.'|'.$type;
    }

    /**
     * @return array<int, array{session: TrackingSession, at: Carbon}>
     */
    private function firstProductTouches(Store $store, Product $product): array
    {
        $sessions = TrackingSession::query()
            ->where('store_id', $store->id)
            ->with(['eventLogs', 'pageViews', 'trackingLink'])
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();

        $touches = [];
        foreach ($sessions as $session) {
            $identity = $this->visits->identity($session);
            if (! $identity) {
                continue;
            }
            $viewedAt = $this->firstViewAt($session, $product);
            if (! $viewedAt || ! $this->sessionViewedProduct($session, $product)) {
                continue;
            }
            if (! isset($touches[$identity]) || $viewedAt->lt($touches[$identity]['at'])
                || ($viewedAt->eq($touches[$identity]['at']) && $session->id < $touches[$identity]['session']->id)
            ) {
                $touches[$identity] = ['session' => $session, 'at' => $viewedAt];
            }
        }

        return $touches;
    }

    private function sessionViewedProduct(TrackingSession $session, Product $product): bool
    {
        $canonical = $product->url ? $this->urls->canonical($product->url) : '';
        foreach ($session->eventLogs as $event) {
            if ($event->type !== 'product_view') {
                continue;
            }
            $meta = is_array($event->meta) ? $event->meta : [];
            if ((string) ($meta['product_id'] ?? '') === (string) $product->external_product_id) {
                return true;
            }
        }
        if ($canonical === '') {
            return false;
        }
        foreach ($session->pageViews as $view) {
            if ($this->urls->canonical($view->url) === $canonical) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function sourceKey(TrackingSession $session): array
    {
        $source = (string) ($session->source_name ?? '');
        $child = $session->trackingLink?->name ?: (string) ($session->visit_type ?: 'unspecified');

        return [$source, $child];
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $lines
     * @return array<string, mixed>
     */
    private function sourceMetrics(Collection $sessions, Collection $lines, Product $product, Collection $purchaseLines): array
    {
        $measured = $this->measure($sessions, $this->eligibleLines($lines), $product, $lines);
        $identities = [];
        foreach ($sessions as $session) {
            $identity = $this->visits->identity($session);
            if ($identity !== null) {
                $identities[$identity] = true;
            }
        }
        $converted = $this->convertedVisitorIds($sessions, $purchaseLines, $identities, $product);

        return [
            'unique_visitors' => $measured['unique_visitors'],
            'visits' => $measured['visits'],
            'buyers' => $measured['buyers'],
            'conversion_rate' => $this->visits->rate(count($converted), (int) $measured['unique_visitors']),
            'sales' => $measured['sales'],
        ];
    }

    /**
     * @param  array<string, mixed>  $measured
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $allLines
     * @return array<string, mixed>
     */
    private function behavior(array $measured, Collection $sessions, Collection $allLines, Product $product, array $context, Carbon $from, Carbon $to): array
    {
        $summary = $measured['summary'];
        $visits = $summary['visits'];
        $viewers = $summary['identities'];
        $canonical = $product->url ? $this->urls->canonical($product->url) : '';
        $periodLines = $this->eligibleLines($this->linesBetween($allLines, $from, $to));

        $stayed = [];
        $scroll = [];
        $whatsapp = [];
        $sameSession = [];
        foreach ($sessions as $session) {
            $identity = $this->visits->identity($session);
            if (! $identity || ! isset($viewers[$identity])) {
                continue;
            }
            if ($this->productDuration($session, $canonical) >= 10) {
                $stayed[$identity] = true;
            }
            if ($this->eventOnProduct($session, 'scroll_50', $canonical)) {
                $scroll[$identity] = true;
            }
            if ($this->eventOnProduct($session, 'whatsapp_click', $canonical)) {
                $whatsapp[$identity] = true;
            }
            if ($this->sessionPurchasedProduct($session, $periodLines)) {
                $sameSession[$identity] = true;
            }
        }

        $cartIds = array_intersect_key(
            $this->cartIdentitiesBetween($context['sessions'], (string) $product->external_product_id, $from, $to),
            $viewers,
        );
        $checkout = $this->checkoutIdentitiesForProduct($context['sessions'], $viewers, $product, $from, $to);
        $converted = $this->convertedVisitorIds($sessions, $periodLines, $viewers, $product);
        $sameSession = array_intersect_key($sameSession, $converted);
        $later = array_diff_key($converted, $sameSession);
        $unique = count($viewers);

        $steps = [
            ['key' => 'unique_visitors', 'count' => $unique],
            ['key' => 'stayed_10s', 'count' => count($stayed)],
            ['key' => 'scroll_50', 'count' => count($scroll)],
            ['key' => 'whatsapp', 'count' => count($whatsapp)],
            ['key' => 'add_to_cart', 'count' => count($cartIds)],
            ['key' => 'checkout', 'count' => $checkout['count'], 'ready' => $checkout['ready']],
            ['key' => 'purchased_same_session', 'count' => count($sameSession)],
            ['key' => 'purchased_later', 'count' => count($later)],
        ];

        return [
            'bounce_rate' => $summary['bounce_rate'],
            'engaged_rate' => $summary['engaged_rate'],
            'engaged_count' => $summary['engaged'],
            'bounce_count' => $summary['bounce'],
            'visits' => $visits,
            'funnel' => [
                'unique_visitors' => $unique,
                'steps' => array_map(function (array $step) use ($unique) {
                    $ready = $step['ready'] ?? true;
                    $step['rate'] = $ready && $step['count'] !== null
                        ? $this->visits->rate((int) $step['count'], $unique)
                        : null;

                    return $step;
                }, $steps),
            ],
            'steps' => array_map(function (array $step) use ($unique) {
                $ready = $step['ready'] ?? true;
                $step['rate'] = $ready && $step['count'] !== null
                    ? $this->visits->rate((int) $step['count'], $unique)
                    : null;

                return $step;
            }, $steps),
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  array<int, true>  $viewers
     * @return array{count: ?int, ready: bool}
     */
    private function checkoutIdentitiesForProduct(Collection $sessions, array $viewers, Product $product, Carbon $from, Carbon $to): array
    {
        $confirmed = [];
        $sawCheckout = false;
        $sawUnconfirmed = false;

        foreach ($sessions as $session) {
            $identity = $this->visits->identity($session);
            if (! $identity || ! isset($viewers[$identity])) {
                continue;
            }
            foreach ($session->eventLogs as $event) {
                if ($event->type !== 'checkout_reached' || ! $event->occurred_at || ! $event->occurred_at->betweenIncluded($from, $to)) {
                    continue;
                }
                $sawCheckout = true;
                $ids = $this->checkoutProductIds($event);
                if ($ids === null) {
                    $sawUnconfirmed = true;
                    continue;
                }
                if (in_array((string) $product->external_product_id, $ids, true)) {
                    $confirmed[$identity] = true;
                }
            }
        }

        if ($sawUnconfirmed && $confirmed === []) {
            return ['count' => null, 'ready' => false];
        }
        if (! $sawCheckout) {
            return ['count' => 0, 'ready' => true];
        }

        return ['count' => count($confirmed), 'ready' => true];
    }

    /**
     * @return list<string>|null
     */
    private function checkoutProductIds(EventLog $event): ?array
    {
        $meta = is_array($event->meta) ? $event->meta : [];
        $ids = [];
        foreach (['product_ids', 'products'] as $key) {
            if (! isset($meta[$key]) || ! is_array($meta[$key])) {
                continue;
            }
            foreach ($meta[$key] as $item) {
                if (is_array($item)) {
                    $id = (string) ($item['product_id'] ?? $item['id'] ?? '');
                } else {
                    $id = (string) $item;
                }
                if ($id !== '') {
                    $ids[] = $id;
                }
            }
        }
        if (isset($meta['product_id']) && (string) $meta['product_id'] !== '') {
            $ids[] = (string) $meta['product_id'];
        }
        if (isset($meta['checkouts']) && is_array($meta['checkouts'])) {
            foreach ($meta['checkouts'] as $checkout) {
                if (! is_array($checkout) || ! isset($checkout['product_ids']) || ! is_array($checkout['product_ids'])) {
                    continue;
                }
                foreach ($checkout['product_ids'] as $id) {
                    if ((string) $id !== '') {
                        $ids[] = (string) $id;
                    }
                }
            }
        }

        return $ids === [] ? null : array_values(array_unique($ids));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function categoryRows(Store $store, array $rows, array $context, Carbon $from, Carbon $to): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $byId[$row['id']] = $row;
        }

        $categories = StoreCategory::query()
            ->where('store_id', $store->id)
            ->with('products')
            ->orderBy('name')
            ->get();

        $result = [];
        foreach ($categories as $category) {
            $productIds = $category->products->pluck('id')->all();
            $visitors = [];
            $buyers = [];
            $sales = 0.0;
            $count = 0;
            foreach ($productIds as $productId) {
                $row = $byId[$productId] ?? null;
                if (! $row) {
                    continue;
                }
                $count++;
                foreach ($row['visitor_ids'] as $id) {
                    $visitors[$id] = true;
                }
                foreach ($row['buyer_ids'] as $id) {
                    $buyers[$id] = true;
                }
                $sales += (float) $row['sales'];
            }
            $converted = [];
            foreach ($productIds as $productId) {
                $row = $byId[$productId] ?? null;
                if (! $row) {
                    continue;
                }
                foreach ($row['converted_visitor_ids'] ?? [] as $id) {
                    $converted[$id] = true;
                }
            }
            $converted = array_intersect_key($converted, $visitors);
            $unique = count($visitors);
            $buyerCount = count($buyers);
            $result[] = [
                'id' => $category->id,
                'name' => $category->name,
                'products_count' => $count,
                'unique_visitors' => $unique,
                'buyers' => $buyerCount,
                'conversion_rate' => $this->visits->rate(count($converted), $unique),
                'sales' => round($sales, 2),
            ];
        }

        usort($result, fn (array $a, array $b) => $b['products_count'] <=> $a['products_count']);

        return $result;
    }
}
