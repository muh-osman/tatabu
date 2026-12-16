<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrackingSession;
use App\Models\TrafficRule;
use App\Models\TrafficSource;
use App\Services\Tracking\TrackingLinkMatcher;
use App\Services\Tracking\TrafficClassifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTrafficController extends Controller
{
    public function __construct(
        private TrafficClassifier $classifier,
        private TrackingLinkMatcher $trackingLinks,
    ) {}

    public function sources(): JsonResponse
    {
        $sources = TrafficSource::query()
            ->orderBy('name')
            ->get(['id', 'name', 'logo']);

        return response()->json(['data' => $sources]);
    }

    public function storeSource(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'logo' => ['nullable', 'string'],
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            return response()->json(['message' => 'اكتب اسم المصدر'], 422);
        }

        $exists = TrafficSource::query()
            ->get(['id', 'name'])
            ->contains(fn (TrafficSource $source) => strcasecmp($source->name, $name) === 0);

        if ($exists) {
            return response()->json(['message' => 'هذا المصدر موجود مسبقًا'], 422);
        }

        $source = TrafficSource::query()->create([
            'name' => $name,
            'logo' => $this->logo($data['logo'] ?? null),
        ]);

        return response()->json(['data' => $source], 201);
    }

    public function rules(): JsonResponse
    {
        $rules = TrafficRule::query()
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $rules]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        $data = $this->validateRule($request);
        $match = $this->classifier->normalizeMatch($data['method'], $data['match_value']);
        if ($match === '') {
            return response()->json(['message' => 'شرط المطابقة مطلوب'], 422);
        }

        $duplicate = TrafficRule::query()
            ->where('kind', $data['kind'])
            ->where('method', $data['method'])
            ->where('match_value', $match)
            ->exists();

        if ($duplicate) {
            return response()->json(['message' => 'القاعدة موجودة بالفعل'], 422);
        }

        $result = $this->normalizeResult($data['kind'], $data['result']);
        if ($result instanceof JsonResponse) {
            return $result;
        }

        $rule = TrafficRule::query()->create([
            'kind' => $data['kind'],
            'method' => $data['method'],
            'match_value' => $match,
            'result' => $result,
            'priority' => $this->priorityFor($data['method']),
            'enabled' => true,
        ]);

        return response()->json(['data' => $rule], 201);
    }

    public function updateRule(Request $request, TrafficRule $rule): JsonResponse
    {
        $data = $request->validate([
            'match_value' => ['sometimes', 'string', 'max:190'],
            'result' => ['sometimes', 'string', 'max:190'],
            'enabled' => ['sometimes', 'boolean'],
        ]);

        $changes = [];

        if (array_key_exists('match_value', $data)) {
            $match = $this->classifier->normalizeMatch($rule->method, $data['match_value']);
            if ($match === '') {
                return response()->json(['message' => 'شرط المطابقة مطلوب'], 422);
            }

            $duplicate = TrafficRule::query()
                ->where('kind', $rule->kind)
                ->where('method', $rule->method)
                ->where('match_value', $match)
                ->whereKeyNot($rule->id)
                ->exists();

            if ($duplicate) {
                return response()->json(['message' => 'القاعدة موجودة بالفعل'], 422);
            }

            $changes['match_value'] = $match;
        }

        if (array_key_exists('result', $data)) {
            $result = $this->normalizeResult($rule->kind, $data['result']);
            if ($result instanceof JsonResponse) {
                return $result;
            }
            $changes['result'] = $result;
        }

        if (array_key_exists('enabled', $data)) {
            $changes['enabled'] = $request->boolean('enabled');
        }

        $rule->update($changes);

        return response()->json(['data' => $rule->fresh()]);
    }

    public function visits(Request $request): JsonResponse
    {
        $kind = $request->string('kind')->toString() ?: 'source';
        if (! in_array($kind, ['source', 'type'], true)) {
            $kind = 'source';
        }

        $filter = $request->string('result')->toString();

        $base = TrackingSession::query()->whereNotNull('traffic_classified_at');

        $stats = [
            'total' => (clone $base)->count(),
            'known' => (clone $base)->whereNotNull('source_name')->count(),
            'unknown' => (clone $base)->whereNull('source_name')->count(),
            'ad' => (clone $base)->where('visit_type', TrafficClassifier::TYPE_AD)->count(),
            'organic' => (clone $base)->where('visit_type', TrafficClassifier::TYPE_ORGANIC)->count(),
            'unspecified' => (clone $base)->where(function ($query) {
                $query->where('visit_type', TrafficClassifier::TYPE_UNSPECIFIED)
                    ->orWhereNull('visit_type');
            })->count(),
        ];

        $query = TrackingSession::query()
            ->with(['store:id,name', 'trackingLink:id,code,name'])
            ->whereNotNull('traffic_classified_at')
            ->latest('started_at');

        if ($kind === 'source') {
            if ($filter === 'known') {
                $query->whereNotNull('source_name');
            } elseif ($filter === 'unknown') {
                $query->whereNull('source_name');
            }
        } elseif (in_array($filter, ['ad', 'organic', 'unspecified'], true)) {
            if ($filter === 'unspecified') {
                $query->where(function ($inner) {
                    $inner->where('visit_type', 'unspecified')->orWhereNull('visit_type');
                });
            } else {
                $query->where('visit_type', $filter);
            }
        }

        $paginator = $query->paginate(20)->withQueryString();

        return response()->json([
            'stats' => $stats,
            'data' => $paginator->getCollection()->map(function (TrackingSession $session) {
                $attached = $session->tracking_link_id !== null;
                $code = $session->trackingLink?->code ?? $this->trackingLinks->codeFrom($session->entry_url);
                $original = $session->original_source_name
                    ?? ($attached && $session->source_method !== TrafficClassifier::TRACKING_LINK_METHOD ? $session->source_name : null);

                return [
                    'id' => $session->id,
                    'store_name' => $session->store?->name,
                    'url' => $this->classifier->redactUrl($session->entry_url, $session->click_ids ?? []),
                    'click_ids' => $session->click_ids ?? [],
                    'tracking_code' => $code,
                    'tracking_name' => $attached ? $session->trackingLink?->name : null,
                    'utm_source' => $session->utm_source,
                    'utm_medium' => $session->utm_medium,
                    'referrer_host' => $session->referrer_host,
                    'source_method' => $attached ? TrafficClassifier::TRACKING_LINK_METHOD : $session->source_method,
                    'source_name' => $attached ? TrafficClassifier::TRACKING_LINK_SOURCE : $session->source_name,
                    'original_source_name' => $attached ? $original : $session->source_name,
                    'visit_type_method' => $session->visit_type_method,
                    'visit_type' => $session->visit_type ?: TrafficClassifier::TYPE_UNSPECIFIED,
                    'started_at' => $session->started_at?->toIso8601String(),
                ];
            })->values(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ]);
    }

    /**
     * @return array{kind: string, method: string, match_value: string, result: string}
     */
    private function validateRule(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['source', 'type'])],
            'method' => ['required', Rule::in(['click_id', 'utm', 'referrer'])],
            'match_value' => ['required', 'string', 'max:190'],
            'result' => ['required', 'string', 'max:190'],
        ]);

        if ($data['kind'] === 'type' && $data['method'] === 'referrer') {
            abort(422, 'نوع الزيارة لا يستخدم Referrer');
        }

        return $data;
    }

    private function normalizeResult(string $kind, string $result): string|JsonResponse
    {
        $result = trim($result);
        if ($kind === 'type') {
            if (! in_array($result, ['ad', 'organic', 'unspecified'], true)) {
                return response()->json(['message' => 'نوع الزيارة غير صالح'], 422);
            }

            return $result;
        }

        $source = TrafficSource::query()
            ->get(['name'])
            ->first(fn (TrafficSource $item) => strcasecmp($item->name, $result) === 0);

        if (! $source) {
            return response()->json(['message' => 'اختر مصدر زيارة معروف'], 422);
        }

        return $source->name;
    }

    private function priorityFor(string $method): int
    {
        return match ($method) {
            'click_id' => 1,
            'utm' => 2,
            default => 3,
        };
    }

    private function logo(?string $logo): ?string
    {
        if ($logo === null || trim($logo) === '') {
            return null;
        }

        if (! preg_match('#^data:image/(png|jpeg|webp|svg\+xml);base64,#', $logo)) {
            abort(422, 'صيغة الشعار غير مدعومة. استخدم PNG أو JPEG أو WebP أو SVG.');
        }

        if (strlen($logo) > 600_000) {
            abort(422, 'حجم الشعار كبير. الحد الأقصى حوالي 400 كيلوبايت.');
        }

        return $logo;
    }
}
