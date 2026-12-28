<?php

namespace App\Services\Zid;

use App\Jobs\SyncZidCatalogJob;
use App\Models\Store;
use App\Models\User;
use App\Services\Stores\StoreLogo;
use App\Services\StoreClaimService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ZidOAuthService
{
    public function __construct(
        private readonly ZidClient $client,
        private readonly StoreClaimService $claims,
        private readonly ZidWebhookRegistrar $webhooks,
    ) {}

    public function isConfigured(): bool
    {
        return filled(config('services.zid.client_id')) && filled(config('services.zid.client_secret'));
    }

    public function authorizationUrl(User $user): string
    {
        if (! $this->isConfigured()) {
            throw new ZidApiException('لم يُضبط تطبيق زد على الخادم بعد.');
        }

        $state = Str::random(40);
        Cache::put($this->stateKey($state), ['user_id' => $user->id], now()->addMinutes(20));

        return 'https://oauth.zid.sa/oauth/authorize?'.http_build_query([
            'client_id' => config('services.zid.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    /**
     * @return array{user_id: int}|null
     */
    public function pullState(string $state): ?array
    {
        if ($state === '') {
            return null;
        }

        $payload = Cache::pull($this->stateKey($state));

        return is_array($payload) ? $payload : null;
    }

    public function connectFromCallback(string $code, ?int $userId): Store
    {
        $tokens = $this->exchange($code, 'authorization_code');
        $profile = $this->client->profile($tokens['access_token'], $tokens['authorization_token']);
        $storeProfile = $this->storeFromProfile($profile);
        $attributes = [
            'salla_store_id' => null,
            'zid_store_id' => $storeProfile['zid_store_id'],
            'name' => $storeProfile['name'],
            'domain' => $storeProfile['domain'],
            'merchant_email' => $storeProfile['merchant_email'],
            'access_token' => $tokens['access_token'],
        ];
        if ($storeProfile['logo_url'] !== null) {
            $attributes['logo_url'] = $storeProfile['logo_url'];
        }

        $store = Store::query()->updateOrCreate(
            [
                'platform' => 'zid',
                'external_store_id' => $storeProfile['external_store_id'],
            ],
            [
                ...$attributes,
                'refresh_token' => $tokens['refresh_token'],
                'authorization_token' => $tokens['authorization_token'],
                'token_expires_at' => $tokens['expires_at'],
                'status' => 'active',
            ]
        );

        $this->afterConnect($store);

        if ($userId) {
            $user = User::query()->find($userId);
            if (! $user) {
                throw new ZidApiException('تعذّر تحديد الحساب بعد التفويض.');
            }

            $ownedBySomeoneElse = $store->users()->where('users.id', '!=', $user->id)->exists();
            if ($ownedBySomeoneElse) {
                throw new ZidApiException('هذا المتجر مربوط بحساب آخر.');
            }

            $this->claims->attachUser($user, $store);

            return $store->fresh();
        }

        if ($store->users()->exists()) {
            $store->forceFill([
                'claim_code_hash' => null,
                'claim_code_expires_at' => null,
            ])->save();

            return $store->fresh();
        }

        $this->claims->issueAndSend($store);

        return $store->fresh();
    }

    public function refresh(Store $store): void
    {
        if (! $store->isZid() || ! filled($store->refresh_token)) {
            return;
        }

        try {
            $tokens = $this->exchange($store->refresh_token, 'refresh_token');
        } catch (ZidApiException) {
            $store->update(['status' => 'token_expired']);

            return;
        }

        $store->update([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'] ?: $store->refresh_token,
            'authorization_token' => $tokens['authorization_token'] ?: $store->authorization_token,
            'token_expires_at' => $tokens['expires_at'],
            'status' => 'active',
        ]);
    }

    public function frontendRedirect(string $status, ?string $message = null): string
    {
        $query = $status === 'connected'
            ? ['connected' => '1']
            : ['error' => $message ?: 'تعذّر ربط زد.'];

        return rtrim((string) config('tatabu.frontend_url'), '/').'/settings/zid?'.http_build_query($query);
    }

    /**
     * @return array{access_token: string, authorization_token: string, refresh_token: string, expires_at: \Illuminate\Support\Carbon}
     */
    protected function exchange(string $credential, string $grant): array
    {
        $payload = [
            'grant_type' => $grant,
            'client_id' => config('services.zid.client_id'),
            'client_secret' => config('services.zid.client_secret'),
            'redirect_uri' => $this->redirectUri(),
        ];

        if ($grant === 'refresh_token') {
            $payload['refresh_token'] = $credential;
        } else {
            $payload['code'] = $credential;
        }

        $response = \Illuminate\Support\Facades\Http::asForm()
            ->acceptJson()
            ->timeout(20)
            ->post('https://oauth.zid.sa/oauth/token', $payload);

        if (! $response->successful()) {
            throw new ZidApiException('تعذّر استبدال رمز زد.');
        }

        $json = $response->json();
        $accessToken = (string) ($json['access_token'] ?? '');
        $authorization = (string) ($json['Authorization'] ?? $json['authorization'] ?? '');

        if ($accessToken === '' || $authorization === '') {
            throw new ZidApiException('زد لم يُرجع توكن الوصول.');
        }

        return [
            'access_token' => $accessToken,
            'authorization_token' => $authorization,
            'refresh_token' => (string) ($json['refresh_token'] ?? ''),
            'expires_at' => $this->expiresAt($json['expires_in'] ?? null),
        ];
    }

    protected function expiresAt(mixed $expiresIn): \Illuminate\Support\Carbon
    {
        if (is_numeric($expiresIn)) {
            return now()->addSeconds(max((int) $expiresIn - 300, 300));
        }

        if (is_string($expiresIn) && strtotime($expiresIn)) {
            return \Illuminate\Support\Carbon::parse($expiresIn);
        }

        return now()->addYear();
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array{external_store_id: string, zid_store_id: ?int, name: string, domain: ?string, merchant_email: ?string, logo_url: ?string}
     */
    protected function storeFromProfile(array $profile): array
    {
        $user = is_array($profile['user'] ?? null) ? $profile['user'] : [];
        $store = is_array($user['store'] ?? null) ? $user['store'] : [];
        $uuid = (string) ($store['uuid'] ?? '');

        if ($uuid === '') {
            throw new ZidApiException('زد لم يُرجع معرّف المتجر.');
        }

        $domain = $store['url'] ?? $store['ssl'] ?? null;
        $numericId = $store['id'] ?? null;

        return [
            'external_store_id' => $uuid,
            'zid_store_id' => is_numeric($numericId) ? (int) $numericId : null,
            'name' => (string) ($store['title'] ?? 'متجر زد'),
            'domain' => is_string($domain) && $domain !== '' ? $domain : null,
            'merchant_email' => is_string($user['email'] ?? null) ? $user['email'] : (is_string($store['email'] ?? null) ? $store['email'] : null),
            'logo_url' => StoreLogo::normalize($store['logo'] ?? $store['icon'] ?? null),
        ];
    }

    protected function afterConnect(Store $store): void
    {
        try {
            $this->webhooks->register($store);
        } catch (ZidApiException $e) {
            Log::warning('zid.webhooks.register_failed', ['store_id' => $store->id, 'message' => $e->getMessage()]);
        }

        SyncZidCatalogJob::dispatch($store->id);
        \App\Jobs\SyncStoreOrdersJob::dispatch($store->id);
    }

    protected function redirectUri(): string
    {
        return (string) config('services.zid.redirect');
    }

    protected function stateKey(string $state): string
    {
        return 'zid_oauth:'.$state;
    }
}
