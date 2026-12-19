<?php

namespace App\Services\Zid;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\TrackingSession;
use App\Services\Tracking\EntryUrlNormalizer;
use App\Services\Tracking\VisitAccounting;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ZidProductPerformance
{
    public function __construct(
        private readonly VisitAccounting $visits,
        private readonly EntryUrlNormalizer $urls,
        private readonly ProductInsightRules $insights,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function forStore(Store $store, Carbon $from, Carbon $to, int $soldDays): array
    {
        $context = $this->load($store);
        $rules = $context['rules'];
        $rows = [];

        foreach ($context['products'] as $product) {
            $rows[] = $this->present($product, $context, $from, $to, $soldDays, $rules);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Store $store, Product $product, Carbon $from, Carbon $to, int $soldDays): array
    {
        $context = $this->load($store);
        $rules = $context['rules'];
        $row = $this->present($product, $context, $from, $to, $soldDays, $rules);
        $sessions = $this->sessionsBetween($this->productSessions($product, $context), $from, $to);
        $lines = $this->linesBetween($this->productLines($product, $context), $from, $to);
        $measured = $this->measure($sessions, $lines, $product->external_product_id);

        return [
            'product' => $row,
            'chart' => $this->chart($product, $context),
            'sources' => $this->sources($sessions, $lines, $product->external_product_id, $context['session_index']),
            'behavior' => $this->behavior($measured, $sessions, $this->productLines($product, $context)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(Store $store): array
    {
        $products = Product::query()
            ->where('store_id', $store->id)
            ->where('status', '!=', 'deleted')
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

        $sessions = TrackingSession::query()
            ->where('store_id', $store->id)
            ->with(['eventLogs', 'pageViews', 'trackingLink'])
            ->get();

        $sessionIndex = [];
        $touch = [];
        foreach ($sessions as $session) {
            $sessionIndex[$session->id] = $session;
            $ids = [];
            foreach ($session->eventLogs as $event) {
                if (! in_array($event->type, ['product_view', 'add_to_cart'], true)) {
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
            foreach (array_keys($ids) as $productId) {
                $touch[$productId][$session->id] = $session;
            }
        }

        $lineGroups = [];
        $items = OrderItem::query()
            ->whereHas('order', fn ($query) => $query->where('store_id', $store->id))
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
            'products' => $products,
            'touch' => $touch,
            'lines' => $lineGroups,
            'session_index' => $sessionIndex,
            'rules' => $this->insights->normalize($store->product_insight_rules),
        ];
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
        $period = $this->measure(
            $this->sessionsBetween($allSessions, $from, $to),
            $this->linesBetween($allLines, $from, $to),
            $product->external_product_id,
        );

        $behavior = $this->window($rules['behaviorDays']);
        $change = $this->window($rules['changeDays']);
        $priorChange = $this->window($rules['changeDays'], $rules['changeDays']);
        $interest = $this->window($rules['interestDays']);
        $noView = $this->window($rules['noview']);
        $dead = $this->window($rules['dead']);
        $sold = $this->window($soldDays);

        $behaviorMeasure = $this->measure(
            $this->sessionsBetween($allSessions, $behavior[0], $behavior[1]),
            $this->linesBetween($allLines, $behavior[0], $behavior[1]),
            $product->external_product_id,
        );
        $changeVisitors = $this->measure(
            $this->sessionsBetween($allSessions, $change[0], $change[1]),
            collect(),
            $product->external_product_id,
        )['unique_visitors'];
        $priorVisitors = $this->measure(
            $this->sessionsBetween($allSessions, $priorChange[0], $priorChange[1]),
            collect(),
            $product->external_product_id,
        )['unique_visitors'];
        $recentQuantity = $this->quantity($this->linesBetween($allLines, $change[0], $change[1]));
        $priorQuantity = $this->quantity($this->linesBetween($allLines, $priorChange[0], $priorChange[1]));
        $soldWindow = $this->quantity($this->linesBetween($allLines, $sold[0], $sold[1]));

        $row = [
            'id' => $product->id,
            'external_product_id' => $product->external_product_id,
            'name' => $product->name,
            'sku' => $product->sku,
            'price' => (float) $product->price,
            'currency' => $product->currency,
            'image_url' => $product->image_url,
            'url' => $product->url,
            'status' => $product->status,
            'published' => $product->status === 'published',
            'category_name' => $product->category_name,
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
            'last_view_at' => $this->lastView($allSessions, $product),
            'last_purchase_at' => $this->lastPurchase($allLines),
            'sold_window' => $soldWindow,
            'trend' => $this->changeRate($recentQuantity, $priorQuantity),
            'prior_quantity' => $priorQuantity,
            'recent_quantity' => $recentQuantity,
            'cost_value' => $this->costValue($product),
            'retail_value' => $this->retailValue($product),
            'cover_days' => $this->coverDays($product, $soldWindow, $soldDays),
            'recent_visitors' => $behaviorMeasure['unique_visitors'],
            'recent_cart' => $behaviorMeasure['add_to_cart'],
            'recent_cart_rate' => $behaviorMeasure['add_to_cart_rate'],
            'recent_conversion_rate' => $behaviorMeasure['conversion_rate'],
            'recent_actual_quantity' => $behaviorMeasure['quantity_sold'],
            'recent_bounce' => $behaviorMeasure['bounce_rate'],
            'recent_sessions' => $behaviorMeasure['visits'],
            'interest_count' => $this->measure(
                $this->sessionsBetween($allSessions, $interest[0], $interest[1]),
                collect(),
                $product->external_product_id,
            )['unique_visitors'],
            'no_view_count' => $this->measure(
                $this->sessionsBetween($allSessions, $noView[0], $noView[1]),
                collect(),
                $product->external_product_id,
            )['unique_visitors'],
            'dead_quantity' => $this->quantity($this->linesBetween($allLines, $dead[0], $dead[1])),
            'prior_visitors' => $priorVisitors,
            'visit_trend' => $this->changeRate($changeVisitors, $priorVisitors),
        ];

        $row['matches'] = $this->insights->matches($row, $rules);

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
    private function sessionsBetween(Collection $sessions, Carbon $from, Carbon $to): Collection
    {
        return $sessions->filter(function (TrackingSession $session) use ($from, $to) {
            return $session->started_at && $session->started_at->betweenIncluded($from, $to);
        })->values();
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
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $lines
     * @return array<string, mixed>
     */
    private function measure(Collection $sessions, Collection $lines, string $externalId): array
    {
        $summary = $this->visits->summarize($sessions, $this->purchasedSessions($sessions, $lines));
        $cart = $this->cartVisitors($sessions, $externalId);
        $buyerIds = $this->buyerIds($lines);
        $visitedBuyers = 0;
        foreach (array_keys($buyerIds) as $buyerId) {
            if (isset($summary['identities'][$buyerId])) {
                $visitedBuyers++;
            }
        }
        $unique = $summary['unique_visitors'];
        $sales = $this->sales($lines);

        return [
            'unique_visitors' => $unique,
            'visits' => $summary['visits'],
            'add_to_cart' => $cart,
            'add_to_cart_rate' => $this->visits->rate($cart, $unique),
            'buyers' => count($buyerIds),
            'quantity_sold' => $this->quantity($lines),
            'sales' => $sales,
            'conversion_rate' => $this->visits->rate($visitedBuyers, $unique),
            'revenue_per_visitor' => $unique > 0 ? round($sales / $unique, 2) : null,
            'bounce_rate' => $summary['bounce_rate'],
            'engaged_rate' => $summary['engaged_rate'],
            'summary' => $summary,
            'cart_sessions' => $this->cartSessions($sessions, $externalId),
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $lines
     * @return array<int, true>
     */
    private function purchasedSessions(Collection $sessions, Collection $lines): array
    {
        $wanted = [];
        foreach ($sessions as $session) {
            $wanted[(int) $session->id] = true;
        }
        $purchased = [];
        foreach ($lines as $line) {
            $sessionId = (int) ($line->order?->tracking_session_id ?? 0);
            if ($sessionId > 0 && isset($wanted[$sessionId])) {
                $purchased[$sessionId] = true;
            }
        }

        return $purchased;
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     */
    private function cartVisitors(Collection $sessions, string $externalId): int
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

        return count($ids);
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
     * @param  Collection<int, OrderItem>  $lines
     */
    private function quantity(Collection $lines): int
    {
        return (int) $lines->sum('quantity');
    }

    /**
     * @param  Collection<int, OrderItem>  $lines
     */
    private function sales(Collection $lines): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            $amount = (float) $line->total;
            if ($amount <= 0) {
                $amount = (float) $line->unit_price * (int) $line->quantity;
            }
            $total += $amount;
        }

        return round($total, 2);
    }

    /**
     * @param  list<TrackingSession>  $sessions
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
        foreach ($lines as $line) {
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
        $end = now()->endOfDay()->subDays($shift);

        return [$end->copy()->startOfDay()->subDays($days - 1), $end];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function chart(Product $product, array $context): array
    {
        $start = now()->startOfDay()->subMonths(12);
        $sessionsByDay = [];
        foreach ($this->productSessions($product, $context) as $session) {
            if (! $session->started_at || $session->started_at->lt($start)) {
                continue;
            }
            $sessionsByDay[$session->started_at->toDateString()][] = $session;
        }
        $linesByDay = [];
        foreach ($this->productLines($product, $context) as $line) {
            $at = $line->order?->ordered_at;
            if (! $at || $at->lt($start)) {
                continue;
            }
            $linesByDay[$at->toDateString()][] = $line;
        }

        $points = [];
        for ($day = $start->copy(); $day->lte(now()->startOfDay()); $day->addDay()) {
            $key = $day->toDateString();
            $daySessions = collect($sessionsByDay[$key] ?? []);
            $dayLines = collect($linesByDay[$key] ?? []);
            if ($daySessions->isEmpty() && $dayLines->isEmpty()) {
                $points[] = $this->emptyPoint($key);
                continue;
            }
            $measured = $this->measure($daySessions, $dayLines, $product->external_product_id);
            $points[] = [
                'date' => $key,
                'quantity_sold' => $measured['quantity_sold'],
                'sales' => $measured['sales'],
                'unique_visitors' => $measured['unique_visitors'],
                'add_to_cart' => $measured['add_to_cart'],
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
    private function sources(Collection $sessions, Collection $lines, string $externalId, array $sessionIndex): array
    {
        $groups = [];
        foreach ($sessions as $session) {
            [$source, $child] = $this->sourceKey($session);
            $groups[$source]['sessions'][$session->id] = $session;
            $groups[$source]['children'][$child]['sessions'][$session->id] = $session;
        }
        foreach ($lines as $line) {
            $session = $sessionIndex[(int) ($line->order?->tracking_session_id ?? 0)] ?? null;
            [$source, $child] = $session ? $this->sourceKey($session) : ['', 'unspecified'];
            $groups[$source]['lines'][] = $line;
            $groups[$source]['children'][$child]['lines'][] = $line;
        }

        $rows = [];
        foreach ($groups as $source => $group) {
            $children = [];
            foreach ($group['children'] ?? [] as $name => $child) {
                $children[] = array_merge(
                    ['name' => (string) $name],
                    $this->sourceMetrics(collect(array_values($child['sessions'] ?? [])), collect($child['lines'] ?? []), $externalId),
                );
            }
            usort($children, fn (array $a, array $b) => $b['visits'] <=> $a['visits']);
            $rows[] = array_merge(
                ['source' => $source === '' ? null : (string) $source, 'children' => $children],
                $this->sourceMetrics(collect(array_values($group['sessions'] ?? [])), collect($group['lines'] ?? []), $externalId),
            );
        }
        usort($rows, fn (array $a, array $b) => $b['visits'] <=> $a['visits']);

        return $rows;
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
    private function sourceMetrics(Collection $sessions, Collection $lines, string $externalId): array
    {
        $measured = $this->measure($sessions, $lines, $externalId);

        return [
            'unique_visitors' => $measured['unique_visitors'],
            'visits' => $measured['visits'],
            'buyers' => $measured['buyers'],
            'conversion_rate' => $measured['conversion_rate'],
            'sales' => $measured['sales'],
        ];
    }

    /**
     * @param  array<string, mixed>  $measured
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $allLines
     * @return array<string, mixed>
     */
    private function behavior(array $measured, Collection $sessions, Collection $allLines): array
    {
        $summary = $measured['summary'];
        $visits = $summary['visits'];
        $within30 = $this->purchasedWithin30Days($sessions, $allLines);
        $steps = [
            ['key' => 'visits', 'count' => $visits],
            ['key' => 'stayed_10s', 'count' => $summary['stayed_10s']],
            ['key' => 'scroll_50', 'count' => $summary['scroll_50']],
            ['key' => 'whatsapp', 'count' => $summary['whatsapp']],
            ['key' => 'add_to_cart', 'count' => $measured['cart_sessions']],
            ['key' => 'checkout', 'count' => $summary['checkout']],
            ['key' => 'purchased_same_session', 'count' => $summary['purchased_same_session']],
            ['key' => 'purchased_30_days', 'count' => $within30],
        ];

        return [
            'bounce_rate' => $summary['bounce_rate'],
            'engaged_rate' => $summary['engaged_rate'],
            'steps' => array_map(function (array $step) use ($visits) {
                $step['rate'] = $this->visits->rate((int) $step['count'], $visits);

                return $step;
            }, $steps),
        ];
    }

    /**
     * @param  Collection<int, TrackingSession>  $sessions
     * @param  Collection<int, OrderItem>  $lines
     */
    private function purchasedWithin30Days(Collection $sessions, Collection $lines): int
    {
        $byVisitor = [];
        foreach ($lines as $line) {
            $visitorId = (int) ($line->order ? ($this->visits->orderIdentity($line->order) ?? 0) : 0);
            $orderedAt = $line->order?->ordered_at;
            if ($visitorId > 0 && $orderedAt) {
                $byVisitor[$visitorId][] = $orderedAt;
            }
        }

        $buyers = [];
        foreach ($sessions as $session) {
            $identity = $this->visits->identity($session);
            if ($identity === null || isset($buyers[$identity]) || ! $session->started_at) {
                continue;
            }
            $until = $session->started_at->copy()->addDays(30);
            foreach ($byVisitor[$identity] ?? [] as $orderedAt) {
                if ($orderedAt->betweenIncluded($session->started_at, $until)) {
                    $buyers[$identity] = true;
                    break;
                }
            }
        }

        return count($buyers);
    }
}
