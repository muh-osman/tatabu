<?php

namespace App\Services\Zid;

use App\Models\Store;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ZidClient
{
    /**
     * @return array<string, mixed>
     */
    public function profile(string $accessToken, string $authorizationToken): array
    {
        $response = $this->request($accessToken, $authorizationToken)
            ->get($this->url('managers/account/profile'));

        return $this->json($response);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(Store $store, string $path, array $query = []): array
    {
        $request = $this->forStore($store);

        $normalized = ltrim($path, '/');
        if (str_starts_with($normalized, 'products')
            || str_starts_with($normalized, 'managers/store')
            || str_starts_with($normalized, 'categories')) {
            $request = $request->withHeaders([
                'Store-Id' => $this->numericStoreId($store),
            ]);
        }

        $response = $request->get($this->url($path), $query);

        return $this->json($response);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function post(Store $store, string $path, array $body = []): array
    {
        $response = $this->forStore($store)->post($this->url($path), $body);

        return $this->json($response);
    }

    public function forStore(Store $store): \Illuminate\Http\Client\PendingRequest
    {
        if (! filled($store->access_token) || ! filled($store->authorization_token)) {
            throw new ZidApiException('توكن زد غير مكتمل لهذا المتجر.');
        }

        return $this->request($store->access_token, $store->authorization_token);
    }

    protected function request(string $accessToken, string $authorizationToken): \Illuminate\Http\Client\PendingRequest
    {
        $authorization = str_starts_with($authorizationToken, 'Bearer ')
            ? $authorizationToken
            : 'Bearer '.$authorizationToken;

        return Http::acceptJson()
            ->timeout(20)
            ->withHeaders([
                'Authorization' => $authorization,
                'X-Manager-Token' => $accessToken,
                'Access-Token' => $accessToken,
                'Accept-Language' => 'ar',
                'Role' => 'Manager',
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(Response $response): array
    {
        if (! $response->successful()) {
            $message = $response->json('message')
                ?? $response->json('detail')
                ?? 'تعذّر الاتصال بواجهة زد.';

            throw new ZidApiException(is_string($message) ? $message : 'تعذّر الاتصال بواجهة زد.');
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    protected function numericStoreId(Store $store): string
    {
        return Cache::remember('zid.numeric_store_id.'.$store->id, now()->addDay(), function () use ($store) {
            $profile = $this->profile($store->access_token, $store->authorization_token);
            $id = data_get($profile, 'user.store.id');

            if (! is_numeric($id)) {
                throw new ZidApiException('زد لم يُرجع رقم المتجر.');
            }

            return (string) $id;
        });
    }

    protected function url(string $path): string
    {
        return 'https://api.zid.sa/v1/'.ltrim($path, '/');
    }
}
