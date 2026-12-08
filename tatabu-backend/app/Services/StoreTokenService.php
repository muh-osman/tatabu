<?php

namespace App\Services;

use App\Models\Store;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;

class StoreTokenService
{
    public function __construct(protected SallaAuthService $authService) {}

    public function refreshIfNeeded(Store $store): Store
    {
        if (! $store->access_token || ! $store->refresh_token) {
            return $store;
        }

        if ($store->token_expires_at && $store->token_expires_at->isAfter(now()->addDay())) {
            return $store;
        }

        try {
            $provider = $this->authService->getProvider();
            $token = $provider->getAccessToken('refresh_token', [
                'refresh_token' => $store->refresh_token,
            ]);

            $store->update([
                'access_token' => $token->getToken(),
                'refresh_token' => $token->getRefreshToken() ?: $store->refresh_token,
                'token_expires_at' => now()->setTimestamp($token->getExpires()),
            ]);
        } catch (IdentityProviderException) {
            $store->update(['status' => 'token_expired']);
        }

        return $store->fresh();
    }

    public function refreshAllExpiring(): int
    {
        $stores = Store::query()
            ->where('status', 'active')
            ->where(function ($query) {
                $query->where('platform', 'salla')->orWhereNull('platform');
            })
            ->where(function ($q) {
                $q->whereNull('token_expires_at')
                    ->orWhere('token_expires_at', '<=', now()->addDays(2));
            })
            ->get();

        foreach ($stores as $store) {
            $this->refreshIfNeeded($store);
        }

        return $stores->count();
    }
}
