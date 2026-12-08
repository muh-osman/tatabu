<?php

namespace App\Services\TikTok;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class TikTokClient
{
    public const BASE = 'https://business-api.tiktok.com/open_api/v1.3';

    public const AUTH_URL = 'https://business-api.tiktok.com/portal/auth';

    public function __construct(
        private readonly ?string $accessToken = null,
    ) {}

    public function withToken(string $accessToken): self
    {
        return new self($accessToken);
    }

    public function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query);
    }

    public function post(string $path, array $payload = []): array
    {
        return $this->send('post', $path, $payload);
    }

    protected function send(string $method, string $path, array $data = []): array
    {
        $request = $this->http();
        $url = self::BASE.'/'.ltrim($path, '/');

        $response = $method === 'get'
            ? $request->get($url, $data)
            : $request->post($url, $data);

        $body = $response->json() ?? [];

        if (! $response->successful() || (int) ($body['code'] ?? 1) !== 0) {
            throw new TikTokApiException(
                $body['message'] ?? 'فشل طلب TikTok Marketing API.',
                (int) ($body['code'] ?? $response->status()),
                $body,
            );
        }

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    protected function http(): PendingRequest
    {
        $request = Http::timeout(45)
            ->acceptJson()
            ->asJson();

        if ($this->accessToken) {
            $request = $request->withHeaders(['Access-Token' => $this->accessToken]);
        }

        return $request;
    }
}
