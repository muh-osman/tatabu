<?php

namespace App\Services\TikTok;

class TikTokUrlMatcher
{
    /** @var list<string> */
    protected const TRACKING_PARAMS = [
        'ttclid',
        'fbclid',
        'gclid',
        'gbraid',
        'wbraid',
        'msclkid',
        'twclid',
        '_ga',
        '_gl',
        'mc_cid',
        'mc_eid',
    ];

    /** @var list<string> */
    protected const IDENTITY_PARAMS = [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'utm_id',
    ];

    public function isTikTokTraffic(string $url): bool
    {
        $lower = strtolower($url);

        return str_contains($lower, 'ttclid=')
            || str_contains($lower, 'utm_source=tiktok')
            || str_contains($lower, 'utm_medium=tiktok')
            || (str_contains($lower, 'utm_medium=paid') && str_contains($lower, 'tiktok'));
    }

    public function fingerprint(string $url): string
    {
        $parts = $this->parts($url);
        if (! $parts) {
            return strtolower(trim($url));
        }

        return $parts['host'].$parts['path'];
    }

    public function identityKey(string $url): string
    {
        $parts = $this->parts($url);
        if (! $parts) {
            return strtolower(trim($url));
        }

        $pairs = [];
        foreach (self::IDENTITY_PARAMS as $key) {
            if (isset($parts['query'][$key]) && $parts['query'][$key] !== '') {
                $pairs[] = $key.'='.$parts['query'][$key];
            }
        }

        return $parts['host'].$parts['path'].($pairs ? '?'.implode('&', $pairs) : '');
    }

    /**
     * @return array{utm_campaign:?string,utm_id:?string,utm_source:?string}
     */
    public function campaignHints(string $url): array
    {
        $parts = $this->parts($url);
        $query = $parts['query'] ?? [];

        return [
            'utm_campaign' => $query['utm_campaign'] ?? null,
            'utm_id' => $query['utm_id'] ?? null,
            'utm_source' => $query['utm_source'] ?? null,
        ];
    }

    /**
     * Score how well an entry URL matches a TikTok ad. Higher is better. 0 = no match.
     *
     * @param  array{campaign_id:?string,campaign_name:?string,landing_page_url:?string}  $ad
     */
    public function score(string $entryUrl, array $ad): int
    {
        $landing = (string) ($ad['landing_page_url'] ?? '');
        $campaignId = strtolower((string) ($ad['campaign_id'] ?? ''));
        $campaignName = strtolower((string) ($ad['campaign_name'] ?? ''));
        $hints = $this->campaignHints($entryUrl);

        $score = 0;

        if ($landing !== '' && $this->identityKey($entryUrl) === $this->identityKey($landing)) {
            $score += 100;
        } elseif ($landing !== '' && $this->fingerprint($entryUrl) === $this->fingerprint($landing)) {
            $score += 60;
        }

        $utmCampaign = strtolower((string) ($hints['utm_campaign'] ?? ''));
        $utmId = strtolower((string) ($hints['utm_id'] ?? ''));

        if ($utmId !== '' && $campaignId !== '' && $utmId === $campaignId) {
            $score += 40;
        }

        if ($utmCampaign !== '' && $campaignId !== '' && $utmCampaign === $campaignId) {
            $score += 35;
        }

        if ($utmCampaign !== '' && $campaignName !== '' && $utmCampaign === $campaignName) {
            $score += 35;
        }

        return $score;
    }

    /**
     * @return array{host:string,path:string,query:array<string,string>}|null
     */
    protected function parts(string $url): ?array
    {
        $parsed = parse_url($url);
        if (! is_array($parsed) || empty($parsed['host'])) {
            return null;
        }

        $query = [];
        parse_str($parsed['query'] ?? '', $query);

        $normalized = [];
        foreach ($query as $key => $value) {
            $name = strtolower((string) $key);
            if (in_array($name, self::TRACKING_PARAMS, true)) {
                continue;
            }
            $normalized[$name] = is_array($value)
                ? strtolower(implode(',', $value))
                : strtolower(trim((string) $value));
        }

        $path = '/'.trim(strtolower($parsed['path'] ?? '/'), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return [
            'host' => strtolower($parsed['host']),
            'path' => $path === '' ? '/' : $path,
            'query' => $normalized,
        ];
    }
}
