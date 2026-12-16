<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesDashboardStore;
use App\Http\Controllers\Controller;
use App\Models\TrackingLink;
use App\Services\Tracking\TrackingLinkMatcher;
use App\Services\Tracking\TrackingLinkMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackingLinksController extends Controller
{
    use ResolvesDashboardStore;

    public function __construct(
        private TrackingLinkMatcher $links,
        private TrackingLinkMetrics $metrics,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:all,active,archived'],
            'q' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json($this->metrics->report(
            $store,
            $validated['from'],
            $validated['to'],
            $validated['status'] ?? 'all',
            $validated['q'] ?? null,
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'destination_url' => ['required', 'string', 'max:2000'],
        ]);

        $destination = trim($validated['destination_url']);
        $parts = parse_url($destination);
        $scheme = is_array($parts) ? ($parts['scheme'] ?? '') : '';
        if (! in_array($scheme, ['http', 'https'], true) || ! empty($parts['user']) || ! empty($parts['pass'])) {
            return response()->json(['message' => 'اختر رابطًا تابعًا للمتجر الحالي'], 422);
        }
        if (! $this->links->sameStoreHost($store, $destination)) {
            return response()->json(['message' => 'اختر رابطًا تابعًا للمتجر الحالي'], 422);
        }
        if ($this->links->codeFrom($destination) !== null) {
            return response()->json(['message' => 'الرابط يحتوي على معرف تتبع سابق'], 422);
        }

        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json(['message' => 'أدخل اسم الرابط'], 422);
        }

        $code = $this->uniqueCode($store->id);
        $link = TrackingLink::query()->create([
            'store_id' => $store->id,
            'code' => $code,
            'name' => $name,
            'destination_url' => $destination,
            'status' => 'active',
        ]);

        return response()->json([
            'data' => $this->present($link),
        ], 201);
    }

    public function update(Request $request, TrackingLink $trackingLink): JsonResponse
    {
        $store = $this->resolveStore($request);
        abort_unless($trackingLink->store_id === $store->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);
        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json(['message' => 'أدخل اسم الرابط'], 422);
        }

        $trackingLink->update(['name' => $name]);

        return response()->json(['data' => $this->present($trackingLink->fresh())]);
    }

    public function archive(Request $request, TrackingLink $trackingLink): JsonResponse
    {
        $store = $this->resolveStore($request);
        abort_unless($trackingLink->store_id === $store->id, 404);
        $trackingLink->update(['status' => 'archived']);

        return response()->json(['data' => $this->present($trackingLink->fresh())]);
    }

    public function restore(Request $request, TrackingLink $trackingLink): JsonResponse
    {
        $store = $this->resolveStore($request);
        abort_unless($trackingLink->store_id === $store->id, 404);
        $trackingLink->update(['status' => 'active']);

        return response()->json(['data' => $this->present($trackingLink->fresh())]);
    }

    public function behavior(Request $request, TrackingLink $trackingLink): JsonResponse
    {
        $store = $this->resolveStore($request);
        abort_unless($trackingLink->store_id === $store->id, 404);
        $validated = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        return response()->json([
            'data' => $this->metrics->behavior($store, $trackingLink, $validated['from'], $validated['to']),
        ]);
    }

    private function uniqueCode(int $storeId): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';

        do {
            $code = '';
            $bytes = random_bytes(5);
            for ($i = 0; $i < 5; $i++) {
                $code .= $alphabet[ord($bytes[$i]) % 36];
            }
        } while (TrackingLink::query()->where('store_id', $storeId)->where('code', $code)->exists());

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(TrackingLink $link): array
    {
        return [
            'id' => $link->id,
            'code' => $link->code,
            'name' => $link->name,
            'destination_url' => $link->destination_url,
            'url' => $this->links->appendCode($link->destination_url, $link->code),
            'status' => $link->status,
            'created_at' => $link->created_at?->toIso8601String(),
        ];
    }
}
