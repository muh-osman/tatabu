<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreClaimService;
use App\Services\Zid\ZidApiException;
use App\Services\Zid\ZidOAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ZidIntegrationController extends Controller
{
    public function __construct(
        private readonly ZidOAuthService $oauth,
        private readonly StoreClaimService $claims,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'configured' => $this->oauth->isConfigured(),
            'install_url' => config('services.zid.install_url') ?: null,
            'connected' => $user->accessibleStores()
                ->where('platform', 'zid')
                ->get(['stores.id', 'stores.platform', 'stores.external_store_id', 'stores.name', 'stores.domain']),
        ]);
    }

    public function connect(Request $request): JsonResponse
    {
        try {
            $url = $this->oauth->authorizationUrl($request->user());
        } catch (ZidApiException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['url' => $url]);
    }

    public function claim(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $this->claims->claimByCode($request->user(), $validated['code'], 'zid');

        return response()->json([
            'ok' => true,
            'user' => $request->user()->fresh()->toDashboardArray(),
        ]);
    }

    public function sendClaimCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'external_store_id' => ['required', 'string', 'max:80'],
        ]);

        $this->claims->resendForExternalStore($validated['external_store_id'], 'zid');

        return response()->json([
            'message' => 'إذا كان المتجر مثبّتاً وغير مربوط، أرسلنا رمز الربط إلى إيميل التاجر في زد.',
        ]);
    }
}
