<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesDashboardStore;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Store;
use App\Services\Salla\SallaPerformanceBootstrap;
use App\Services\Tracking\VisitReportPeriod;
use App\Services\Zid\ProductInsightRules;
use App\Services\Zid\ZidProductPerformance;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductsController extends Controller
{
    use ResolvesDashboardStore;

    public function __construct(
        private readonly ZidProductPerformance $performance,
        private readonly ProductInsightRules $insights,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $store = $this->store($request);
        [$from, $to, $soldDays] = $this->bounds($request);

        $rows = $this->performance->forStore($store, $from, $to, $soldDays);
        $rules = $this->insights->normalize($store->product_insight_rules);

        return response()->json([
            'data' => array_map(function (array $row) {
                unset($row['visitor_ids'], $row['buyer_ids'], $row['converted_visitor_ids']);

                return $row;
            }, $rows),
            'categories' => $this->performance->categories($store, $from, $to, $soldDays, $rows),
            'rules' => $rules,
            'card_availability' => app(\App\Services\Zid\ProductDataCoverage::class)->cardAvailability($store, $rules),
            'from' => $from->copy()->timezone((string) config('tatabu.analytics_timezone', 'Asia/Riyadh'))->toDateString(),
            'to' => $to->copy()->timezone((string) config('tatabu.analytics_timezone', 'Asia/Riyadh'))->toDateString(),
            'sold_days' => $soldDays,
        ]);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $store = $this->store($request);
        if ($product->store_id !== $store->id || $product->status === 'deleted') {
            abort(404);
        }
        [$from, $to, $soldDays] = $this->bounds($request);

        return response()->json([
            'data' => $this->performance->detail($store, $product, $from, $to, $soldDays),
        ]);
    }

    public function rules(Request $request): JsonResponse
    {
        $store = $this->store($request);

        return response()->json([
            'rules' => $this->insights->normalize($store->product_insight_rules),
        ]);
    }

    public function updateRules(Request $request): JsonResponse
    {
        $store = $this->store($request);
        $rules = $this->insights->validate($request->all());
        $store->update(['product_insight_rules' => $rules]);

        return response()->json(['rules' => $rules]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: int}
     */
    private function bounds(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'sold_days' => ['nullable', 'integer'],
        ]);

        $tz = (string) config('tatabu.analytics_timezone', 'Asia/Riyadh');
        $fromDate = isset($validated['from'])
            ? Carbon::parse($validated['from'], $tz)->toDateString()
            : now($tz)->subDays(29)->toDateString();
        $toDate = isset($validated['to'])
            ? Carbon::parse($validated['to'], $tz)->toDateString()
            : now($tz)->toDateString();

        if ($fromDate > $toDate) {
            abort(422, 'تاريخ البداية يجب أن يسبق تاريخ النهاية.');
        }

        [$from, $to] = VisitReportPeriod::bounds($fromDate, $toDate);

        $soldDays = (int) ($validated['sold_days'] ?? 30);
        if (! in_array($soldDays, [1, 7, 30, 60, 90, 360], true)) {
            $soldDays = 30;
        }

        return [$from, $to, $soldDays];
    }

    private function store(Request $request): Store
    {
        $store = $this->resolveStore($request);
        if (! $store->isZid()) {
            app(SallaPerformanceBootstrap::class)->ensure($store);
        } elseif ($store->orders_sync_status !== 'complete') {
            \App\Jobs\SyncStoreOrdersJob::dispatch($store->id);
        }

        return $store;
    }
}
