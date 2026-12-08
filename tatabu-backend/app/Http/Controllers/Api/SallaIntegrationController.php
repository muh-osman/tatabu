<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreClaimService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SallaIntegrationController extends Controller
{
    public function __construct(
        private readonly StoreClaimService $claims,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'install_url' => config('services.salla.install_url') ?: null,
            'connected' => $user->accessibleStores()->get(['stores.id', 'stores.salla_store_id', 'stores.name', 'stores.domain']),
        ]);
    }

    public function claim(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $this->claims->claimByCode($request->user(), $validated['code'], 'salla');

        $user = $request->user()->fresh();

        return response()->json([
            'ok' => true,
            'user' => $user->toDashboardArray(),
        ]);
    }

    public function sendClaimCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'salla_store_id' => ['required', 'integer'],
        ]);

        $this->claims->resendForSallaStore((int) $validated['salla_store_id']);

        return response()->json([
            'message' => 'إذا كان المتجر مثبّتاً وغير مربوط، أرسلنا رمز الربط إلى إيميل التاجر في سلة.',
        ]);
    }
}
