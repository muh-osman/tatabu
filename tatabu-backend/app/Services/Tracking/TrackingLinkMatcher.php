<?php

namespace App\Services\Tracking;

use App\Models\Store;
use App\Models\TrackingLink;

class TrackingLinkMatcher
{
    public function __construct(private EntryUrlNormalizer $urls) {}

    public function idFor(Store $store, string $url): ?int
    {
        $code = $this->codeFrom($url);
        if ($code === null) {
            return null;
        }

        $link = TrackingLink::query()
            ->where('store_id', $store->id)
            ->where('code', $code)
            ->where('status', 'active')
            ->first();

        if (! $link || ! $this->sameTarget($url, $link->destination_url)) {
            return null;
        }

        return $link->id;
    }

    public function codeFrom(string $url): ?string
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (! is_string($query) || $query === '') {
            return null;
        }

        parse_str($query, $params);
        $code = $params['tt'] ?? $params['ttid'] ?? null;
        if (! is_string($code) || ! preg_match('/^[a-z0-9]{5}$/', $code)) {
            return null;
        }

        return $code;
    }

    public function sameTarget(string $left, string $right): bool
    {
        $leftKey = $this->targetKey($left);
        $rightKey = $this->targetKey($right);

        return $leftKey !== '' && $leftKey === $rightKey;
    }

    public function sameStoreHost(Store $store, string $url): bool
    {
        $storeHost = $this->hostOf($store->domain);
        $urlHost = $this->hostOf($url);

        return $storeHost !== '' && $storeHost === $urlHost;
    }

    public function appendCode(string $destination, string $code): string
    {
        $parts = parse_url($destination);
        if (! is_array($parts) || empty($parts['host'])) {
            return $destination;
        }

        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        unset($query['tt'], $query['ttid']);
        $query['tt'] = $code;

        $scheme = ($parts['scheme'] ?? 'https').'://';
        $host = $parts['host'];
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $scheme.$host.$port.$path.'?'.http_build_query($query).$fragment;
    }

    public function targetKey(string $url): string
    {
        $canonical = $this->urls->canonical($url);
        $parts = parse_url($canonical);
        if (! is_array($parts) || empty($parts['host'])) {
            return '';
        }

        $host = preg_replace('/^www\./', '', strtolower((string) $parts['host'])) ?? '';
        $path = rawurldecode(is_string($parts['path'] ?? null) ? $parts['path'] : '/');
        $path = trim($path, '/');
        if (str_starts_with($path, 'ar/')) {
            $path = substr($path, 3);
        }
        $query = is_string($parts['query'] ?? null) ? $parts['query'] : '';

        return $host.'/'.$path.($query !== '' ? '?'.$query : '');
    }

    public function hostOf(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (! str_contains($value, '://')) {
            $value = 'https://'.$value;
        }
        $host = parse_url($value, PHP_URL_HOST);

        return is_string($host) ? (preg_replace('/^www\./', '', strtolower($host)) ?? '') : '';
    }
}
