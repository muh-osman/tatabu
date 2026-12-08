<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesDashboardStore;
use App\Http\Controllers\Controller;
use App\Services\Zid\ZidProductPerformance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductsController extends Controller
{
    use ResolvesDashboardStore;

    public function __construct(private readonly ZidProductPerformance $performance) {}

    public function index(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);

        if (! $store->isZid()) {
            return response()->json([
                'message' => 'أداء المنتجات متاح لمتاجر زد.',
            ], 404);
        }

        return response()->json([
            'data' => $this->performance->forStore($store),
        ]);
    }
}
