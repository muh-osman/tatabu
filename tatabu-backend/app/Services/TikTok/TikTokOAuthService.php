<?php

namespace App\Services\TikTok;

use App\Models\TiktokConnection;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TikTokOAuthService
{
    public function __construct(
        private readonly TikTokClient $client = new TikTokClient,
    ) {}

    public function isConfigured(): bool
    {
        return filled(config('services.tiktok.app_id')) && filled(config('services.tiktok.app_secret'));
    }

    public function authorizationUrl(User $user): string
    {
        if (! $this->isConfigured()) {
            throw new TikTokApiException('لم يُضبط تطبيق TikTok على الخادم بعد.');
        }

        $state = Str::random(40);
        Cache::put($this->stateKey($state), [
            'user_id' => $user->id,
        ], now()->addMinutes(20));

        return TikTokClient::AUTH_URL.'?'.http_build_query([
            'app_id' => config('services.tiktok.app_id'),
            'redirect_uri' => config('services.tiktok.redirect'),
            'state' => $state,
        ]);
    }

    /**
     * @return array{user_id: int}|null
     */
    public function pullState(string $state): ?array
    {
        $key = $this->stateKey($state);
        $payload = Cache::pull($key);

        return is_array($payload) ? $payload : null;
    }

    public function exchangeAndStore(User $user, string $authCode): TiktokConnection
    {
        $data = $this->client->post('oauth2/access_token/', [
            'app_id' => config('services.tiktok.app_id'),
            'secret' => config('services.tiktok.app_secret'),
            'auth_code' => $authCode,
        ]);

        $accessToken = (string) ($data['access_token'] ?? '');
        if ($accessToken === '') {
            throw new TikTokApiException('TikTok لم يُرجع رمز وصول.');
        }

        $advertiserIds = array_values(array_filter(array_map(
            'strval',
            $data['advertiser_ids'] ?? []
        )));

        $advertisers = $this->advertisersForToken($accessToken, $advertiserIds);
        $selected = $advertisers[0] ?? null;

        $expiresIn = (int) ($data['expires_in'] ?? 86400);

        return TiktokConnection::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'advertiser_id' => $selected['id'] ?? ($advertiserIds[0] ?? null),
                'advertiser_name' => $selected['name'] ?? null,
                'advertisers' => $advertisers,
                'access_token' => $accessToken,
                'refresh_token' => $data['refresh_token'] ?? null,
                'token_expires_at' => now()->addSeconds(max($expiresIn - 300, 300)),
                'scopes' => $data['scope'] ?? null,
                'status' => 'active',
            ]
        );
    }

    public function validAccessToken(TiktokConnection $connection): string
    {
        if ($connection->tokenExpired() && filled($connection->refresh_token)) {
            $this->refresh($connection);
        }

        if (! $connection->isActive()) {
            throw new TikTokApiException('انتهت صلاحية ربط TikTok. أعد الربط من الإعدادات.');
        }

        return $connection->access_token;
    }

    public function refresh(TiktokConnection $connection): void
    {
        try {
            $data = $this->client->post('oauth2/refresh_token/', [
                'app_id' => config('services.tiktok.app_id'),
                'secret' => config('services.tiktok.app_secret'),
                'refresh_token' => $connection->refresh_token,
            ]);
        } catch (TikTokApiException $e) {
            $connection->update(['status' => 'expired']);
            throw $e;
        }

        $expiresIn = (int) ($data['expires_in'] ?? 86400);

        $connection->update([
            'access_token' => $data['access_token'] ?? $connection->access_token,
            'refresh_token' => $data['refresh_token'] ?? $connection->refresh_token,
            'token_expires_at' => now()->addSeconds(max($expiresIn - 300, 300)),
            'status' => 'active',
        ]);
    }

    /**
     * @param  list<string>  $advertiserIds
     * @return list<array{id: string, name: string}>
     */
    public function advertisersForToken(string $accessToken, array $advertiserIds = []): array
    {
        try {
            $data = $this->client->withToken($accessToken)->get('oauth2/advertiser/get/', [
                'app_id' => config('services.tiktok.app_id'),
                'secret' => config('services.tiktok.app_secret'),
            ]);
        } catch (TikTokApiException) {
            return array_map(
                fn (string $id) => ['id' => $id, 'name' => $id],
                $advertiserIds
            );
        }

        $list = $data['list'] ?? [];
        $advertisers = [];

        foreach ($list as $item) {
            $id = (string) ($item['advertiser_id'] ?? '');
            if ($id === '') {
                continue;
            }

            $advertisers[] = [
                'id' => $id,
                'name' => (string) ($item['advertiser_name'] ?? $id),
            ];
        }

        if ($advertisers === [] && $advertiserIds !== []) {
            return array_map(
                fn (string $id) => ['id' => $id, 'name' => $id],
                $advertiserIds
            );
        }

        return $advertisers;
    }

    public function frontendRedirect(string $status, ?string $message = null): string
    {
        $query = $status === 'connected'
            ? ['connected' => '1']
            : ['error' => $message ?: 'تعذّر ربط TikTok.'];

        return rtrim((string) config('tatabu.frontend_url'), '/').'/settings/tiktok?'.http_build_query($query);
    }

    protected function stateKey(string $state): string
    {
        return 'tiktok_oauth:'.$state;
    }
}
