<?php

namespace App\Services\Tracking;

class EntryUrlNormalizer
{
    /** @var list<string> */
    private const EXTRA_TRACKING_PARAMS = [
        'gbraid',
        'wbraid',
        'sccid',
        'mc_cid',
        'mc_eid',
        'dclid',
        'gclsrc',
        'igshid',
        'li_fat_id',
        'epik',
        'irclickid',
        'yclid',
        '_ga',
        '_gl',
        '_gid',
        'fb_action_ids',
        'fb_action_types',
        'fb_source',
        'si',
    ];

    public function canonical(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return $url;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower((string) $parts['host']);
        $port = $this->portSuffix($scheme, $parts['port'] ?? null);
        $path = $this->path($parts['path'] ?? null);
        $query = $this->query($parts['query'] ?? null);

        return $scheme.'://'.$host.$port.$path.$query;
    }

    /**
     * URL shown under a visit source: click IDs and analytics params are removed,
     * while utm_* and the tracking-link code stay so each link stays on its source.
     */
    public function variant(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return $url;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower((string) $parts['host']);
        $port = $this->portSuffix($scheme, $parts['port'] ?? null);
        $path = $this->path($parts['path'] ?? null);
        $query = $this->variantQuery($parts['query'] ?? null);

        return $scheme.'://'.$host.$port.$path.$query;
    }

    public function isTrackingParam(string $name): bool
    {
        $name = strtolower($name);

        return str_starts_with($name, 'utm_')
            || str_ends_with($name, 'clid')
            || in_array($name, ['tt', 'ttid'], true)
            || in_array($name, self::EXTRA_TRACKING_PARAMS, true);
    }

    private function portSuffix(string $scheme, mixed $port): string
    {
        if (! is_int($port) && ! (is_string($port) && ctype_digit($port))) {
            return '';
        }

        $port = (int) $port;
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            return '';
        }

        return ':'.$port;
    }

    private function path(mixed $path): string
    {
        $path = is_string($path) && $path !== '' ? rawurldecode($path) : '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    private function query(mixed $query): string
    {
        if (! is_string($query) || $query === '') {
            return '';
        }

        parse_str($query, $raw);
        $kept = [];
        foreach ($raw as $key => $value) {
            $name = strtolower((string) $key);
            if ($this->isTrackingParam($name)) {
                continue;
            }
            $kept[$name] = is_array($value) ? implode(',', $value) : (string) $value;
        }

        if ($kept === []) {
            return '';
        }

        ksort($kept);
        $pairs = [];
        foreach ($kept as $key => $value) {
            $pairs[] = rawurlencode($key).'='.rawurlencode($value);
        }

        return '?'.implode('&', $pairs);
    }

    private function variantQuery(mixed $query): string
    {
        if (! is_string($query) || $query === '') {
            return '';
        }

        parse_str($query, $raw);
        $kept = [];
        foreach ($raw as $key => $value) {
            $name = strtolower((string) $key);
            if ($this->isClickOrAnalyticsParam($name)) {
                continue;
            }
            $kept[$name] = is_array($value) ? implode(',', $value) : (string) $value;
        }

        if ($kept === []) {
            return '';
        }

        ksort($kept);
        $pairs = [];
        foreach ($kept as $key => $value) {
            $pairs[] = rawurlencode($key).'='.rawurlencode($value);
        }

        return '?'.implode('&', $pairs);
    }

    private function isClickOrAnalyticsParam(string $name): bool
    {
        return str_ends_with($name, 'clid') || in_array($name, self::EXTRA_TRACKING_PARAMS, true);
    }
}
