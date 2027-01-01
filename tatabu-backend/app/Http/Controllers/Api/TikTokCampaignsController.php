<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncTikTokInsightsJob;
use App\Models\Store;
use App\Models\TiktokAdInsight;
use App\Models\TiktokConnection;
use App\Services\TikTok\SimpleXlsx;
use App\Services\TikTok\TikTokCampaignReport;
use App\Services\TikTok\TikTokStoreBindingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TikTokCampaignsController extends Controller
{
    /** @var array<string, string> */
    protected const COLUMN_MAP = [
        'status' => 'status',
        'spend' => 'spend',
        'cpm' => 'cpm',
        'impressions' => 'impressions',
        'clicks' => 'landing_page_views',
        'ctr' => 'landing_page_view_rate',
        'cpc' => 'cost_per_landing_page_view',
        'landingPageViews' => 'landing_page_views',
        'lpvRate' => 'landing_page_view_rate',
        'lpvCost' => 'cost_per_landing_page_view',
        'tiktokSales' => 'purchase_value',
        'sales' => 'sales',
        'tiktokCart' => 'tiktok_add_to_cart',
        'tiktokCheckout' => 'tiktok_initiate_checkout',
        'tiktokOrders' => 'complete_payment',
        'tiktokConv' => 'tiktok_conversion_rate',
        'tiktokCpa' => 'tiktok_cpa',
        'tiktokRoas' => 'tiktok_roas',
        'unique' => 'unique_visitors',
        'engagement' => 'engaged_rate',
        'bounceRate' => 'bounce_rate',
        'stayed10' => 'stayed_10s_unique_visitors',
        'scroll50' => 'scroll_50_unique_visitors',
        'whatsapp' => 'whatsapp_clicks',
        'cart' => 'add_to_cart',
        'checkout' => 'checkout_reached',
        'buyers' => 'buyers',
        'orders' => 'orders',
        'conv' => 'conversion_rate',
        'cpa' => 'cpa',
        'roas' => 'roas',
        'purchase_value' => 'purchase_value',
        'complete_payment' => 'complete_payment',
        'add_to_cart' => 'tiktok_add_to_cart',
        'initiate_checkout' => 'tiktok_initiate_checkout',
    ];

    public function __construct(
        private readonly TikTokCampaignReport $report,
        private readonly SimpleXlsx $xlsx,
        private readonly TikTokStoreBindingService $bindings,
        private readonly \App\Services\TikTok\TikTokInsightsService $insights,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $resolved = $this->resolve($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        $filters = $this->filters($request, $resolved['store'], $resolved['connection']);
        $result = $this->report->list($resolved['store'], $resolved['connection'], $filters);
        unset($result['rows']);

        return response()->json($result);
    }

    public function show(Request $request): JsonResponse
    {
        $resolved = $this->resolve($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        $filters = $this->filters($request, $resolved['store'], $resolved['connection']);
        $request->validate(['id' => ['required', 'string']]);
        $filters['id'] = $request->string('id')->toString();

        return response()->json($this->report->analysis($resolved['store'], $resolved['connection'], $filters));
    }

    public function resync(Request $request): JsonResponse
    {
        $resolved = $this->resolve($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        $filters = $this->filters($request, $resolved['store'], $resolved['connection']);
        $advertiserId = $this->bindings->advertiserId($resolved['connection']);
        $syncing = in_array($resolved['connection']->sync_status, ['pending', 'running'], true)
            && $resolved['connection']->updated_at
            && $resolved['connection']->updated_at->gt(now()->subMinutes(3));
        if ($syncing) {
            return response()->json([
                'ok' => true,
                'sync_status' => $resolved['connection']->sync_status,
                'message' => 'المزامنة جارية.',
            ]);
        }

        $this->insights->forgetAttempt($resolved['connection'], $advertiserId, $filters['from'], $filters['to']);
        $resolved['connection']->update(['sync_status' => 'pending']);
        SyncTikTokInsightsJob::dispatch(
            $resolved['connection']->id,
            $advertiserId,
            $filters['from'],
            $filters['to']
        );

        return response()->json([
            'ok' => true,
            'sync_status' => 'pending',
        ]);
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $resolved = $this->resolve($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        $filters = $this->filters($request, $resolved['store'], $resolved['connection']);
        $filters['limit'] = 10000;
        $filters['offset'] = 0;
        if (filled($filters['q'] ?? null)) {
            $filters['status'] = 'all';
        }
        $result = $this->report->list($resolved['store'], $resolved['connection'], $filters);
        $columns = array_values(array_filter(explode(',', (string) $request->query('columns', ''))));
        if ($columns === []) {
            $columns = ['status', 'spend', 'cpm', 'impressions', 'landingPageViews', 'lpvRate', 'lpvCost', 'tiktokSales', 'sales'];
        }

        $lang = $request->query('lang') === 'en' ? 'en' : 'ar';
        $headers = array_merge([$lang === 'en' ? 'Name' : 'الاسم'], array_map(
            fn (string $column) => $this->columnLabel($column, $lang),
            $columns
        ));
        $rows = [];
        foreach ($result['rows'] as $row) {
            $line = [$row['name']];
            foreach ($columns as $column) {
                $line[] = $this->exportValue($row, $column);
            }
            $rows[] = $line;
        }
        $total = [$lang === 'en' ? 'Total' : 'الإجمالي'];
        foreach ($columns as $column) {
            $total[] = $this->exportValue(['tiktok' => $result['summary'], ...$result['summary'], 'status_label' => ''], $column);
        }
        $rows[] = $total;

        try {
            $binary = $this->xlsx->build($headers, $rows);
        } catch (\Throwable) {
            return response()->json(['message' => 'تعذّر تصدير الملف.'], 500);
        }

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, 'campaigns.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request, ?Store $store, TiktokConnection $connection): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'level' => ['nullable', 'in:campaign,adgroup,ad'],
            'status' => ['nullable', 'in:on,off,all'],
            'q' => ['nullable', 'string'],
            'campaign_id' => ['nullable', 'string'],
            'adgroup_id' => ['nullable', 'string'],
            'ids' => ['nullable', 'string'],
            'sort_by' => ['nullable', 'string'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
            'offset' => ['nullable', 'integer', 'min:0'],
            'preset' => ['nullable', 'string'],
            'refresh' => ['nullable', 'boolean'],
        ]);

        $tz = (string) config('tatabu.analytics_timezone', 'Asia/Riyadh');
        $to = $validated['to'] ?? now($tz)->toDateString();
        $from = $validated['from'] ?? $to;
        if (($validated['preset'] ?? null) === 'all') {
            $advertiserId = $this->bindings->advertiserId($connection);
            $tiktokFrom = TiktokAdInsight::query()
                ->where('tiktok_connection_id', $connection->id)
                ->where('advertiser_id', $advertiserId)
                ->min('report_from');
            $from = $tiktokFrom ? substr((string) $tiktokFrom, 0, 10) : '2012-01-01';
        }

        $sortBy = (string) ($validated['sort_by'] ?? 'spend');
        $sortBy = self::COLUMN_MAP[$sortBy] ?? $sortBy;

        return [
            'from' => $from,
            'to' => $to,
            'level' => $validated['level'] ?? 'campaign',
            'status' => $validated['status'] ?? 'on',
            'q' => $validated['q'] ?? null,
            'campaign_id' => $validated['campaign_id'] ?? null,
            'adgroup_id' => $validated['adgroup_id'] ?? null,
            'ids' => filled($validated['ids'] ?? null) ? explode(',', (string) $validated['ids']) : [],
            'sort_by' => $sortBy,
            'sort_dir' => $validated['sort_dir'] ?? 'desc',
            'limit' => $validated['limit'] ?? 10,
            'offset' => $validated['offset'] ?? 0,
            'refresh' => (bool) ($validated['refresh'] ?? false),
        ];
    }

    /**
     * @return array{store: Store, connection: TiktokConnection}|JsonResponse
     */
    protected function resolve(Request $request): array|JsonResponse
    {
        $store = $this->trackingStore($request);
        if (! $store) {
            return response()->json([
                'message' => 'اختر المتجر أولاً.',
                'connected' => false,
                'data' => [],
                'total' => 0,
                'has_more' => false,
            ], 409);
        }

        $connection = $this->bindings->connectionForStore($store);
        if (! $connection) {
            $userConnection = TiktokConnection::query()->where('user_id', $request->user()->id)->first();

            return response()->json([
                'message' => $userConnection?->isActive()
                    ? 'اختر الحساب الإعلاني لهذا المتجر من إعدادات TikTok.'
                    : 'اربط حساب TikTok أولاً من إعدادات التتبع.',
                'connected' => (bool) $userConnection?->isActive(),
                'store_bound' => false,
                'data' => [],
                'total' => 0,
                'has_more' => false,
            ], 409);
        }

        return ['store' => $store, 'connection' => $connection];
    }

    protected function trackingStore(Request $request): ?Store
    {
        $storeId = $request->integer('store_id') ?: (int) $request->header('X-Store-Id');
        if ($storeId <= 0) {
            return null;
        }

        $user = $request->user();
        if ($user->isAdmin()) {
            return Store::query()->whereKey($storeId)->where('status', 'active')->first();
        }

        return $user->stores()->where('stores.id', $storeId)->where('status', 'active')->first();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function exportValue(array $row, string $column): string|int|float|null
    {
        $key = self::COLUMN_MAP[$column] ?? $column;
        if ($key === 'status') {
            return $row['status_label'] ?? $row['status'] ?? null;
        }

        if (array_key_exists($key, $row) && ! is_array($row[$key])) {
            return $row[$key];
        }

        return $row['tiktok'][$key] ?? null;
    }

    protected function columnLabel(string $column, string $lang): string
    {
        $ar = [
            'status' => 'الحالة',
            'spend' => 'الإنفاق',
            'cpm' => 'تكلفة 1000 ظهور',
            'impressions' => 'مرات الظهور',
            'landingPageViews' => 'زيارات صفحة الهبوط',
            'lpvRate' => 'نسبة زيارات صفحة الهبوط',
            'lpvCost' => 'تكلفة زيارة صفحة الهبوط',
            'clicks' => 'زيارات صفحة الهبوط',
            'ctr' => 'نسبة زيارات صفحة الهبوط',
            'cpc' => 'تكلفة زيارة صفحة الهبوط',
            'tiktokSales' => 'مبيعات TikTok',
            'sales' => 'مبيعات تتبع',
            'tiktokCart' => 'إضافات للسلة – TikTok',
            'tiktokCheckout' => 'الوصول للدفع – TikTok',
            'tiktokOrders' => 'الطلبات – TikTok',
            'tiktokConv' => 'معدل التحويل – TikTok',
            'tiktokCpa' => 'تكلفة الشراء – TikTok',
            'tiktokRoas' => 'ROAS – TikTok',
            'unique' => 'الزوار الفريدون',
            'engagement' => 'معدل التفاعل',
            'bounceRate' => 'معدل الارتداد',
            'stayed10' => 'جلس 10 ثوانٍ فأكثر',
            'scroll50' => 'نزل 50% من الصفحة',
            'whatsapp' => 'ضغط زر الواتساب',
            'cart' => 'إضافات للسلة – تتبع',
            'checkout' => 'الوصول للدفع – تتبع',
            'buyers' => 'المشترون الفريدون',
            'orders' => 'الطلبات – تتبع',
            'conv' => 'معدل التحويل – تتبع',
            'cpa' => 'تكلفة الشراء – تتبع',
            'roas' => 'ROAS – تتبع',
        ];
        $en = [
            'status' => 'Status',
            'spend' => 'Spend',
            'cpm' => 'CPM',
            'impressions' => 'Impressions',
            'landingPageViews' => 'Landing page views',
            'lpvRate' => 'Landing page view rate',
            'lpvCost' => 'Cost per landing page view',
            'clicks' => 'Landing page views',
            'ctr' => 'Landing page view rate',
            'cpc' => 'Cost per landing page view',
            'tiktokSales' => 'TikTok sales',
            'sales' => 'Tatabu sales',
            'tiktokCart' => 'Add to cart – TikTok',
            'tiktokCheckout' => 'Checkout – TikTok',
            'tiktokOrders' => 'Orders – TikTok',
            'tiktokConv' => 'TikTok conversion rate',
            'tiktokCpa' => 'TikTok cost per purchase',
            'tiktokRoas' => 'TikTok ROAS',
            'unique' => 'Unique visitors',
            'engagement' => 'Engagement rate',
            'bounceRate' => 'Bounce rate',
            'stayed10' => 'Stayed 10 seconds or more',
            'scroll50' => 'Scrolled 50%',
            'whatsapp' => 'WhatsApp clicks',
            'cart' => 'Add to cart – Tatabu',
            'checkout' => 'Reached checkout – Tatabu',
            'buyers' => 'Unique buyers',
            'orders' => 'Orders – Tatabu',
            'conv' => 'Tatabu conversion rate',
            'cpa' => 'Tatabu cost per purchase',
            'roas' => 'Tatabu ROAS',
        ];

        return ($lang === 'en' ? $en : $ar)[$column] ?? $column;
    }
}
