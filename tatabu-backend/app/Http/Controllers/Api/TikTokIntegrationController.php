<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TiktokConnection;
use App\Services\TikTok\TikTokApiException;
use App\Services\TikTok\TikTokOAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TikTokIntegrationController extends Controller
{
    public function __construct(
        private readonly TikTokOAuthService $oauth,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $connection = $this->connectionFor($request);

        return response()->json([
            'configured' => $this->oauth->isConfigured(),
            'connected' => (bool) $connection?->isActive(),
            'status' => $connection?->status,
            'advertiser_id' => $connection?->advertiser_id,
            'advertiser_name' => $connection?->advertiser_name,
            'advertisers' => $connection?->advertisers ?? [],
        ]);
    }

    public function connect(Request $request): JsonResponse
    {
        try {
            $url = $this->oauth->authorizationUrl($request->user());
        } catch (TikTokApiException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['url' => $url]);
    }

    public function update(Request $request): JsonResponse
    {
        $connection = $this->connectionFor($request);
        if (! $connection) {
            abort(404);
        }

        $validated = $request->validate([
            'advertiser_id' => ['required', 'string'],
        ]);

        $advertisers = collect($connection->advertisers ?? []);
        $selected = $advertisers->firstWhere('id', $validated['advertiser_id']);

        if (! $selected && $advertisers->isNotEmpty()) {
            return response()->json(['message' => 'الحساب الإعلاني غير مصرّح به.'], 422);
        }

        $connection->update([
            'advertiser_id' => $validated['advertiser_id'],
            'advertiser_name' => $selected['name'] ?? $connection->advertiser_name,
        ]);
        $connection->insights()->delete();

        return response()->json([
            'connected' => $connection->isActive(),
            'advertiser_id' => $connection->advertiser_id,
            'advertiser_name' => $connection->advertiser_name,
            'advertisers' => $connection->advertisers ?? [],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->connectionFor($request)?->delete();

        return response()->json(['ok' => true, 'connected' => false]);
    }

    protected function connectionFor(Request $request): ?TiktokConnection
    {
        return TiktokConnection::query()->where('user_id', $request->user()->id)->first();
    }
}
