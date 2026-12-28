<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesDashboardStore;
use App\Http\Controllers\Controller;
use App\Models\Identity;
use App\Models\Order;
use App\Models\Product;
use App\Services\Stores\StoreLogo;
use App\Services\Tracking\JourneyAttribution;
use App\Services\Tracking\JourneyVisitPresenter;
use App\Services\Tracking\MetricsCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    use ResolvesDashboardStore;

    public function __construct(
        protected MetricsCalculator $metrics,
        protected JourneyVisitPresenter $visitPages,
        protected StoreLogo $storeLogo,
    ) {}

    public function orders(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $orders = Order::query()
            ->where('store_id', $store->id)
            ->with(['visitor', 'identity']);

        $term = trim((string) ($validated['q'] ?? ''));
        if ($term !== '') {
            $like = $this->likeContains($term);
            $digits = preg_replace('/\D+/', '', $term) ?? '';
            $numericQuery = $digits !== '' && preg_match('/^[\d\s+\-()]+$/u', $term) === 1;

            $orders->where(function ($inner) use ($like, $digits, $numericQuery) {
                $inner->where('customer_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('external_order_id', 'like', $like)
                    ->orWhere('external_order_code', 'like', $like);

                if ($numericQuery) {
                    $digitLike = $this->likeContains($digits);
                    $inner->orWhere('phone', 'like', $digitLike)
                        ->orWhere('salla_order_id', 'like', $digitLike)
                        ->orWhere('external_order_id', 'like', $digitLike);
                }
            });
        }

        if (! empty($validated['from'])) {
            $orders->where('ordered_at', '>=', Carbon::parse($validated['from'])->startOfDay());
        }

        if (! empty($validated['to'])) {
            $orders->where('ordered_at', '<=', Carbon::parse($validated['to'])->endOfDay());
        }

        $matched = $orders
            ->orderByDesc('ordered_at')
            ->orderByDesc('id')
            ->get();

        $cards = $matched
            ->groupBy(fn (Order $order) => JourneyAttribution::customerKey($order))
            ->map(fn ($group) => $this->presentCustomer($group))
            ->sortByDesc(fn (array $card) => $card['ordered_at'] ?? '')
            ->values();

        $perPage = (int) ($validated['per_page'] ?? 10);
        $page = max(1, (int) ($validated['page'] ?? 1));
        $total = $cards->count();
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min($page, $lastPage);

        return response()->json([
            'data' => $cards->slice(($page - 1) * $perPage, $perPage)->values()->all(),
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $total,
        ]);
    }

    public function identityJourney(Request $request, int $identityId): JsonResponse
    {
        $store = $this->resolveStore($request);
        $identity = Identity::query()
            ->where('store_id', $store->id)
            ->whereKey($identityId)
            ->firstOrFail();

        $order = Order::query()
            ->where('store_id', $store->id)
            ->where('identity_id', $identity->id)
            ->orderByDesc('ordered_at')
            ->orderByDesc('id')
            ->firstOrFail();

        return $this->orderJourney($request, $order->id);
    }

    public function orderJourney(Request $request, int $orderId): JsonResponse
    {
        $store = $this->resolveStore($request);

        $order = Order::query()
            ->where('store_id', $store->id)
            ->where('id', $orderId)
            ->with(['store', 'visitor', 'identity'])
            ->firstOrFail();

        $customerOrders = $this->customerOrders($order);
        $sessions = JourneyAttribution::sessionsForCustomer($order)
            ->load(['pageViews', 'eventLogs', 'trackingLink'])
            ->values();

        $presented = $this->presentCustomer($customerOrders, $sessions);
        $pageIndex = $this->visitPages->index(Product::query()
            ->where('store_id', $store->id)
            ->get(['external_product_id', 'name', 'image_url', 'url']));
        $storeName = $order->store?->name;
        $purchaseSessionIds = $customerOrders
            ->pluck('tracking_session_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        return response()->json([
            'order' => $presented,
            'orders' => $customerOrders->map(fn (Order $item) => [
                'id' => $item->id,
                'display_order_id' => $item->displayOrderId(),
                'total' => $item->total,
                'ordered_at' => $item->ordered_at?->toIso8601String(),
                'tracking_session_id' => $item->tracking_session_id,
            ])->values()->all(),
            'store_logo_url' => $this->storeLogo->url($store),
            'sessions' => $sessions->map(function ($session, int $index) use ($purchaseSessionIds, $pageIndex, $storeName) {
                $page = $this->visitPages->describe($session, $storeName, $pageIndex);

                return [
                    'id' => $session->id,
                    'session_id' => $session->session_id,
                    'session_number' => $index + 1,
                    'entry_url' => $session->entry_url,
                    'source_name' => $session->source_name,
                    'source_method' => $session->source_method,
                    'tracking_link_name' => JourneyAttribution::trackingLinkName($session),
                    'visit_type' => $session->visit_type ?: 'unspecified',
                    'page_title' => $page['page_title'],
                    'product_image_url' => $page['product_image_url'],
                    'is_product' => $page['is_product'],
                    'started_at' => $session->started_at->toIso8601String(),
                    'ended_at' => $session->ended_at?->toIso8601String(),
                    'duration_seconds' => $session->durationSeconds(),
                    'page_views_count' => $session->pageViews->count(),
                    'is_purchase_session' => in_array((int) $session->id, $purchaseSessionIds, true),
                    'page_views' => $session->pageViews
                        ->sortBy('viewed_at')
                        ->values()
                        ->map(fn ($pv) => [
                            'url' => $pv->url,
                            'viewed_at' => $pv->viewed_at->toIso8601String(),
                            'duration_seconds' => $pv->duration_seconds,
                            'is_thank_you' => $this->isThankYouUrl($pv->url),
                        ]),
                    'events' => $session->eventLogs
                        ->sortBy('occurred_at')
                        ->values()
                        ->map(fn ($e) => [
                            'type' => $e->type,
                            'meta' => $e->meta,
                            'occurred_at' => $e->occurred_at->toIso8601String(),
                        ]),
                ];
            }),
        ]);
    }

    public function campaigns(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);

        $validated = $request->validate([
            'entry_url' => ['nullable', 'string'],
            'q' => ['nullable', 'string'],
            'exact' => ['nullable', 'boolean'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'sort_by' => ['nullable', 'in:visits,last_visit_at,orders,conversion_rate'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $exact = $request->boolean('exact');
        $filter = $exact
            ? ($validated['entry_url'] ?? null)
            : ($validated['q'] ?? $validated['entry_url'] ?? null);

        if ($exact && filled($filter)) {
            return response()->json([
                'data' => [$this->metrics->findBaseLink(
                    $store->id,
                    $filter,
                    $validated['from'],
                    $validated['to']
                )],
                'total' => 1,
                'has_more' => false,
            ]);
        }

        $result = $this->metrics->campaignMetrics(
            $store->id,
            $filter,
            $validated['from'],
            $validated['to'],
            $validated['limit'] ?? 10,
            $validated['offset'] ?? 0,
            $validated['sort_by'] ?? 'visits',
            $validated['sort_dir'] ?? 'desc',
            $exact
        );

        return response()->json($result);
    }

    public function entryLinks(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);

        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'sort_by' => ['nullable', 'in:visits,unique_visitors,buyers,last_visit_at,last_purchase_at,orders,conversion_rate,engaged_rate,bounce_rate,stayed_10s,scroll_50,stayed_10s_unique_visitors,scroll_50_unique_visitors,add_to_cart,whatsapp_clicks,checkout_reached,orders_same_session,orders_30_days,sales'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:5,10,25,50,100'],
            'min_visits' => ['nullable', 'integer', 'min:0'],
            'q' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = $this->metrics->entryLinks(
            $store->id,
            $validated['from'],
            $validated['to'],
            $validated['sort_by'] ?? 'visits',
            $validated['sort_dir'] ?? 'desc',
            $validated['page'] ?? 1,
            $validated['per_page'] ?? 5,
            $validated['min_visits'] ?? 0,
            $validated['q'] ?? null
        );

        return response()->json($result);
    }

    public function entryUrlSuggestions(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);

        $urls = \App\Models\TrackingSession::query()
            ->where('store_id', $store->id)
            ->select('entry_url')
            ->distinct()
            ->orderBy('entry_url')
            ->limit(100)
            ->pluck('entry_url');

        return response()->json(['data' => $urls]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Order>  $orders
     * @param  \Illuminate\Support\Collection<int, \App\Models\TrackingSession>|null  $sessions
     * @return array<string, mixed>
     */
    protected function presentCustomer($orders, $sessions = null): array
    {
        $latest = $orders->sortByDesc(fn (Order $order) => [$order->ordered_at?->timestamp ?? 0, $order->id])->first();
        $sessions ??= JourneyAttribution::sessionsForCustomer($latest);
        $sessions->loadMissing('trackingLink');

        $summary = JourneyAttribution::summary($latest, $sessions);
        $payload = $latest->makeHidden(['visitor'])->toArray();
        $payload['display_order_id'] = $latest->displayOrderId();
        $payload['total'] = number_format((float) $orders->sum(fn (Order $order) => (float) $order->total), 2, '.', '');
        $payload['orders_count'] = $orders->count();
        $payload['customer_name'] = $orders->first(fn (Order $order) => filled($order->customer_name))?->customer_name ?? $latest->customer_name;
        $payload['phone'] = $orders->first(fn (Order $order) => filled($order->phone))?->phone ?? $latest->phone;
        $payload['identity_id'] = $latest->identity_id;
        $payload['journey_duration_seconds'] = JourneyAttribution::durationSeconds(
            $sessions->first()?->started_at,
            $latest->ordered_at
        );

        return array_merge($payload, $summary);
    }

    /**
     * @return \Illuminate\Support\Collection<int, Order>
     */
    protected function customerOrders(Order $order)
    {
        $query = Order::query()
            ->where('store_id', $order->store_id)
            ->with(['visitor', 'identity']);

        $identityId = app(\App\Services\Tracking\IdentityResolver::class)->orderIdentityId($order);
        if ($identityId) {
            $query->where(function ($inner) use ($identityId, $order) {
                $inner->where('identity_id', $identityId);
                if ($order->visitor_id) {
                    $inner->orWhere(function ($fallback) use ($order) {
                        $fallback->whereNull('identity_id')->where('visitor_id', $order->visitor_id);
                    });
                }
            });
        } elseif ($order->visitor_id) {
            $query->where('visitor_id', $order->visitor_id);
        } else {
            $query->where('id', $order->id);
        }

        return $query->orderBy('ordered_at')->orderBy('id')->get();
    }

    protected function isThankYouUrl(string $url): bool
    {
        return (bool) preg_match('/thank|success|complete|order-complete|thanks/i', $url);
    }

    protected function likeContains(string $value): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);

        return '%'.$escaped.'%';
    }

}
