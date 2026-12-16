<?php

namespace App\Services\Stores;

use App\Models\Store;
use App\Services\Zid\ZidClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class StoreLogo
{
    public function __construct(private ZidClient $zid) {}

    public static function normalize(mixed $value): ?string
    {
        if (is_array($value)) {
            foreach (['full_size', 'large', 'medium', 'small', 'thumbnail', 'url', 'src', 'image'] as $key) {
                if (! array_key_exists($key, $value)) {
                    continue;
                }
                $found = self::normalize($value[$key]);
                if ($found !== null) {
                    return $found;
                }
            }

            foreach ($value as $item) {
                $found = self::normalize($item);
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        }

        $url = trim((string) $value);
        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        return $url;
    }

    public function url(Store $store): ?string
    {
        $saved = self::normalize($store->logo_url);
        if ($saved !== null) {
            return $saved;
        }

        if (Cache::has($this->missKey($store))) {
            return null;
        }

        $fetched = $this->fetch($store);
        if ($fetched !== null) {
            $store->forceFill(['logo_url' => $fetched])->save();

            return $fetched;
        }

        Cache::put($this->missKey($store), true, now()->addDay());

        return null;
    }

    private function fetch(Store $store): ?string
    {
        try {
            if ($store->isZid()) {
                if (! filled($store->access_token) || ! filled($store->authorization_token)) {
                    return null;
                }

                $profile = $this->zid->profile($store->access_token, $store->authorization_token);

                return self::normalize(data_get($profile, 'user.store.logo'))
                    ?? self::normalize(data_get($profile, 'user.store.logos'))
                    ?? self::normalize(data_get($profile, 'user.store.icon'))
                    ?? $this->fromStorefront($store);
            }

            if (! filled($store->access_token) || $store->status !== 'active') {
                return null;
            }

            $response = Http::withToken($store->access_token)
                ->acceptJson()
                ->timeout(8)
                ->get('https://api.salla.dev/admin/v2/store/info');

            if (! $response->successful()) {
                return null;
            }

            return self::normalize($response->json('data.avatar'))
                ?? self::normalize($response->json('data.logo'))
                ?? $this->fromStorefront($store);
        } catch (\Throwable) {
            return null;
        }
    }

    private function fromStorefront(Store $store): ?string
    {
        $origin = $this->origin($store->domain);
        if ($origin === null) {
            return null;
        }

        $response = Http::accept('text/html')
            ->timeout(8)
            ->get($origin.'/');

        if (! $response->successful()) {
            return null;
        }

        $html = $response->body();
        if (preg_match('#<a\b[^>]*\bhref=(["\'])/\1[^>]*>\s*<img\b[^>]*\bsrc=(["\'])([^"\']+)\2#is', $html, $matches) !== 1) {
            return null;
        }

        return $this->imageUrl(html_entity_decode($matches[3], ENT_QUOTES));
    }

    private function imageUrl(string $src): ?string
    {
        if (preg_match('#https://(?:media\.zid\.store|cdn\.salla\.sa)/[^"\s]+#', $src, $matches) === 1) {
            return self::normalize($matches[0]);
        }

        return self::normalize($src);
    }

    private function origin(?string $domain): ?string
    {
        $domain = trim((string) $domain);
        if (preg_match('#^https?://#i', $domain) !== 1) {
            return null;
        }

        $parts = parse_url($domain);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return ($parts['scheme'] ?? 'https').'://'.$parts['host'].$port;
    }

    private function missKey(Store $store): string
    {
        return 'store.logo.miss.'.$store->id;
    }
}
