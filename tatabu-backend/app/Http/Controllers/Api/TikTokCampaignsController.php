<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\TiktokConnection;
use App\Services\TikTok\TikTokCampaignMerger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TikTokCampaignsController extends Controller
{
    public function __construct(
        private readonly TikTokCampaignMerger $merger,
    ) {}

    public function index(Request $request): JsonResponse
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

        $validated = $request->validate([
            'entry_url' => ['nullable', 'string'],
            'q' => ['nullable', 'string'],
            'exact' => ['nullable', 'boolean'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'sort_by' => ['nullable', 'in:visits,last_visit_at,orders,conversion_rate,spend,impressions,clicks'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $exact = $request->boolean('exact');

        $result = $this->merger->merge(
            $this->trackingStore($request),
            $connection,
            $validated['entry_url'] ?? null,
            $validated['from'],
            $validated['to'],
            $validated['limit'] ?? 10,
            $validated['offset'] ?? 0,
            $validated['sort_by'] ?? 'spend',
            $validated['sort_dir'] ?? 'desc',
            $exact,
            $exact ? null : ($validated['q'] ?? $validated['entry_url'] ?? null)
        );

        return response()->json($result);
    }

    /**
     * Visits and orders stay on the store chosen in the dashboard.
     * The TikTok account itself is not tied to that store.
     */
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
}
