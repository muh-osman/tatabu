<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\TiktokConnection;
use App\Models\TrackingSession;
use App\Services\TikTok\SimpleXlsx;
use App\Services\TikTok\TikTokCampaignReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TikTokCampaignsController extends Controller
{
    public function __construct(
        private readonly TikTokCampaignReport $report,
        private readonly SimpleXlsx $xlsx,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        if ($connection instanceof JsonResponse) {
            return $connection;
        }

        $filters = $this->filters($request);
        $result = $this->report->list($this->trackingStore($request), $connection, $filters);
        unset($result['rows']);

        return response()->json($result);
    }

    public function show(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        if ($connection instanceof JsonResponse) {
            return $connection;
        }

        $filters = $this->filters($request);
        $request->validate(['id' => ['required', 'string']]);
        $filters['id'] = $request->string('id')->toString();

        return response()->json($this->report->analysis($this->trackingStore($request), $connection, $filters));
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $connection = $this->connection($request);
        if ($connection instanceof JsonResponse) {
            return $connection;
        }

        $filters = $this->filters($request);
        $filters['limit'] = 10000;
        $filters['offset'] = 0;
        $result = $this->report->list($this->trackingStore($request), $connection, $filters);
        $columns = array_values(array_filter(explode(',', (string) $request->query('columns', ''))));
        if ($columns === []) {
            $columns = ['status', 'spend', 'cpm', 'impressions', 'clicks', 'ctr', 'cpc', 'purchase_value', 'sales'];
        }

        $headers = array_merge(['name'], $columns);
        $rows = [];
        foreach ($result['rows'] as $row) {
            $line = [$row['name']];
            foreach ($columns as $column) {
                $line[] = $this->exportValue($row, $column);
            }
            $rows[] = $line;
        }
        $total = ['الإجمالي'];
        foreach ($columns as $column) {
            $total[] = $this->exportValue(['tiktok' => $result['summary'], ...$result['summary'], 'status_label' => ''], $column);
        }
        $rows[] = $total;

        $binary = $this->xlsx->build($headers, $rows);

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, 'campaigns.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request): array
    {
        $store = $this->trackingStore($request);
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
        ]);

        $to = $validated['to'] ?? now()->toDateString();
        $from = $validated['from'] ?? $to;
        if (($validated['preset'] ?? null) === 'all' && $store) {
            $first = TrackingSession::query()->where('store_id', $store->id)->min('started_at');
            $from = $first ? substr((string) $first, 0, 10) : $from;
        }

        return [
            'from' => $from,
            'to' => $to,
            'level' => $validated['level'] ?? 'campaign',
            'status' => $validated['status'] ?? 'on',
            'q' => $validated['q'] ?? null,
            'campaign_id' => $validated['campaign_id'] ?? null,
            'adgroup_id' => $validated['adgroup_id'] ?? null,
            'ids' => filled($validated['ids'] ?? null) ? explode(',', (string) $validated['ids']) : [],
            'sort_by' => $validated['sort_by'] ?? 'spend',
            'sort_dir' => $validated['sort_dir'] ?? 'desc',
            'limit' => $validated['limit'] ?? 10,
            'offset' => $validated['offset'] ?? 0,
        ];
    }

    protected function connection(Request $request): TiktokConnection|JsonResponse
    {
        $connection = TiktokConnection::query()->where('user_id', $request->user()->id)->first();

        if (! $connection?->isActive()) {
            return response()->json([
                'message' => 'اربط حساب TikTok أولاً من إعدادات التتبع.',
                'connected' => false,
                'data' => [],
                'total' => 0,
                'has_more' => false,
            ], 409);
        }

        return $connection;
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
        return match ($column) {
            'status' => $row['status_label'] ?? $row['status'] ?? null,
            'spend', 'cpm', 'impressions', 'clicks', 'ctr', 'cpc', 'purchase_value', 'complete_payment', 'add_to_cart', 'initiate_checkout' => $row['tiktok'][$column === 'purchase_value' ? 'purchase_value' : $column] ?? $row[$column] ?? null,
            default => $row[$column] ?? null,
        };
    }
}
