<?php

namespace App\Services\Tracking;

use App\Models\TrackingSession;
use App\Models\TrafficRule;
use Illuminate\Support\Collection;

class TrafficClassifier
{
    public const TYPE_AD = 'ad';

    public const TYPE_ORGANIC = 'organic';

    public const TYPE_UNSPECIFIED = 'unspecified';

    public const TRACKING_LINK_METHOD = 'tracking_link';

    public const TRACKING_LINK_SOURCE = 'رابط تتبع';

    /** @var list<string> */
    private const SENSITIVE_PARAMS = [
        'email',
        'e-mail',
        'phone',
        'mobile',
        'tel',
        'token',
        'password',
        'pass',
        'access_token',
        'refresh_token',
        'otp',
        'auth',
        'authorization',
    ];

    /**
     * @param  Collection<int, TrafficRule>|null  $rules
     * @return array{
     *     click_ids: list<string>,
     *     utm_source: ?string,
     *     utm_medium: ?string,
     *     referrer_host: ?string,
     *     source_method: ?string,
     *     source_name: ?string,
     *     visit_type_method: ?string,
     *     visit_type: string,
     *     traffic_classified_at: \Illuminate\Support\Carbon
     * }
     */
    public function attributesFor(string $url, ?string $referrer, ?string $storeDomain, ?Collection $rules = null): array
    {
        $rules ??= TrafficRule::query()->get();
        $signals = $this->extract($url, $referrer, $storeDomain, $rules);
        $source = $this->resolve($rules, 'source', $signals);
        $type = $this->resolve($rules, 'type', $signals);

        return [
            'click_ids' => $signals['click_ids'],
            'utm_source' => $signals['utm_source'],
            'utm_medium' => $signals['utm_medium'],
            'referrer_host' => $signals['referrer_host'],
            'source_method' => $source['method'],
            'source_name' => $source['result'],
            'visit_type_method' => $type['method'],
            'visit_type' => $type['result'] ?? self::TYPE_UNSPECIFIED,
            'traffic_classified_at' => now(),
        ];
    }

    public function classifyUnclassified(int $max = 5000): void
    {
        $rules = TrafficRule::query()->get();
        $remaining = $max;

        while ($remaining > 0) {
            $batch = TrackingSession::query()
                ->whereNull('traffic_classified_at')
                ->with('store:id,domain')
                ->orderBy('id')
                ->limit(min(200, $remaining))
                ->get();

            if ($batch->isEmpty()) {
                break;
            }

            foreach ($batch as $session) {
                $session->update($this->attributesFor(
                    $session->entry_url,
                    null,
                    $session->store?->domain,
                    $rules
                ));
            }

            $remaining -= $batch->count();
        }
    }

    /**
     * @param  list<string>  $clickIds
     */
    public function redactUrl(string $url, array $clickIds = []): string
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['query'])) {
            return $url;
        }

        parse_str($parts['query'], $query);
        $known = array_map(fn ($name) => strtolower((string) $name), $clickIds);

        foreach ($query as $key => $value) {
            $name = strtolower((string) $key);
            if (in_array($name, $known, true) || $this->looksLikeClickId($name) || in_array($name, self::SENSITIVE_PARAMS, true)) {
                $query[$key] = 'redacted';
            }
        }

        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        $queryString = http_build_query($query);

        return $scheme.$host.$port.$path.($queryString !== '' ? '?'.$queryString : '');
    }

    public function normalizeMatch(string $method, string $value): string
    {
        $value = trim($value);
        if ($method === 'referrer') {
            $host = str_contains($value, '://')
                ? (parse_url($value, PHP_URL_HOST) ?: $value)
                : explode('/', $value)[0];

            return $this->normalizeHost((string) $host);
        }

        return strtolower($value);
    }

    /**
     * @param  Collection<int, TrafficRule>  $rules
     * @return array{click_ids: list<string>, utm_source: ?string, utm_medium: ?string, referrer_host: ?string}
     */
    private function extract(string $url, ?string $referrer, ?string $storeDomain, Collection $rules): array
    {
        $parts = parse_url($url);
        $query = [];
        if (is_array($parts) && ! empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        $clickIds = [];
        $utmSource = null;
        $utmMedium = null;

        foreach ($query as $key => $value) {
            $name = strtolower((string) $key);
            if ($name === 'utm_source') {
                $utmSource = $this->cleanToken($value);
            } elseif ($name === 'utm_medium') {
                $utmMedium = $this->cleanToken($value);
            } elseif ($this->isClickId($name, $rules)) {
                $clickIds[] = $name;
            }
        }

        return [
            'click_ids' => array_values(array_unique($clickIds)),
            'utm_source' => $utmSource,
            'utm_medium' => $utmMedium,
            'referrer_host' => $this->externalHost($referrer, $storeDomain, is_array($parts) ? ($parts['host'] ?? null) : null),
        ];
    }

    /**
     * @param  Collection<int, TrafficRule>  $rules
     * @param  array{click_ids: list<string>, utm_source: ?string, utm_medium: ?string, referrer_host: ?string}  $signals
     * @return array{method: ?string, result: ?string}
     */
    private function resolve(Collection $rules, string $kind, array $signals): array
    {
        $steps = $kind === 'source'
            ? [
                ['click_id', $signals['click_ids']],
                ['utm', $signals['utm_source']],
                ['referrer', $signals['referrer_host']],
            ]
            : [
                ['click_id', $signals['click_ids']],
                ['utm', $signals['utm_medium']],
            ];

        foreach ($steps as [$method, $value]) {
            $matched = $this->matchRules($rules, $kind, $method, $value);
            if ($matched->isEmpty()) {
                continue;
            }

            $results = $matched->pluck('result')->unique()->values();
            if ($results->count() === 1) {
                return ['method' => $method, 'result' => $results->first()];
            }

            return ['method' => null, 'result' => null];
        }

        return ['method' => null, 'result' => null];
    }

    /**
     * @param  Collection<int, TrafficRule>  $rules
     */
    private function matchRules(Collection $rules, string $kind, string $method, mixed $value): Collection
    {
        $enabled = $rules
            ->where('kind', $kind)
            ->where('method', $method)
            ->filter(fn (TrafficRule $rule) => $rule->enabled)
            ->values();

        if ($method === 'click_id') {
            $names = collect(is_array($value) ? $value : [])
                ->map(fn ($name) => strtolower((string) $name))
                ->filter()
                ->values();

            if ($names->isEmpty()) {
                return collect();
            }

            return $enabled
                ->filter(fn (TrafficRule $rule) => $names->contains($rule->match_value))
                ->values();
        }

        if (! is_string($value) || $value === '') {
            return collect();
        }

        if ($method === 'referrer') {
            $matched = $enabled
                ->filter(fn (TrafficRule $rule) => $this->hostMatches($value, $rule->match_value))
                ->values();

            if ($matched->isEmpty()) {
                return $matched;
            }

            $longest = $matched->max(fn (TrafficRule $rule) => strlen($rule->match_value));

            return $matched
                ->filter(fn (TrafficRule $rule) => strlen($rule->match_value) === $longest)
                ->values();
        }

        return $enabled
            ->filter(fn (TrafficRule $rule) => $rule->match_value === $value)
            ->values();
    }

    /**
     * @param  Collection<int, TrafficRule>  $rules
     */
    private function isClickId(string $name, Collection $rules): bool
    {
        if ($this->looksLikeClickId($name)) {
            return true;
        }

        return $rules->contains(
            fn (TrafficRule $rule) => $rule->method === 'click_id' && $rule->match_value === $name
        );
    }

    private function looksLikeClickId(string $name): bool
    {
        return str_ends_with($name, 'clid') || str_ends_with($name, 'braid');
    }

    private function hostMatches(string $host, string $ruleHost): bool
    {
        return $host === $ruleHost || str_ends_with($host, '.'.$ruleHost);
    }

    private function externalHost(?string $referrer, ?string $storeDomain, ?string $entryHost): ?string
    {
        if (! $referrer) {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = $this->normalizeHost($host);
        if ($host === '') {
            return null;
        }

        foreach ([$storeDomain, $entryHost] as $candidate) {
            if (! is_string($candidate) || $candidate === '') {
                continue;
            }

            $blocked = str_contains($candidate, '://')
                ? (parse_url($candidate, PHP_URL_HOST) ?: $candidate)
                : $candidate;
            $blocked = $this->normalizeHost((string) $blocked);
            if ($blocked !== '' && ($host === $blocked || str_ends_with($host, '.'.$blocked))) {
                return null;
            }
        }

        return $host;
    }

    private function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        return rtrim($host, '.');
    }

    private function cleanToken(mixed $value): ?string
    {
        $token = strtolower(trim((string) $value));
        if ($token === '') {
            return null;
        }

        return mb_substr($token, 0, 190);
    }
}
