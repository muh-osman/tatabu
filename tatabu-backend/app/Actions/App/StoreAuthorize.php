<?php

namespace App\Actions\App;

use App\Actions\BaseAction;
use App\Models\Store;
use App\Services\SallaAuthService;
use App\Services\StoreClaimService;
use App\Services\Stores\StoreLogo;
use League\OAuth2\Client\Token\AccessToken;

class StoreAuthorize extends BaseAction
{
    public function handle(): void
    {
        /** @var SallaAuthService $service */
        $service = app('salla.auth');

        if (! $service->isEasyMode()) {
            return;
        }

        $storeDetails = $service->getResourceOwner(new AccessToken($this->data));
        $sallaStoreId = (int) $storeDetails->getStoreId();
        $merchantEmail = $storeDetails->getEmail() ?: null;
        $attributes = [
            'name' => method_exists($storeDetails, 'getStoreName')
                ? ($storeDetails->getStoreName() ?: 'متجر سلة')
                : 'متجر سلة',
            'domain' => method_exists($storeDetails, 'getStoreUrl')
                ? $storeDetails->getStoreUrl()
                : null,
            'merchant_email' => $merchantEmail,
        ];
        $logo = StoreLogo::normalize(method_exists($storeDetails, 'getStoreAvatar') ? $storeDetails->getStoreAvatar() : null);
        if ($logo !== null) {
            $attributes['logo_url'] = $logo;
        }

        $store = Store::query()->updateOrCreate(
            ['salla_store_id' => $sallaStoreId],
            [
                ...$attributes,
                'access_token' => $this->data['access_token'],
                'refresh_token' => $this->data['refresh_token'],
                'token_expires_at' => isset($this->data['expires'])
                    ? now()->setTimestamp((int) $this->data['expires'])
                    : now()->addDays(14),
                'status' => 'active',
            ]
        );

        \App\Jobs\SyncSallaCatalogJob::dispatch($store->id);
        \App\Jobs\SyncStoreOrdersJob::dispatch($store->id);

        if ($store->users()->exists()) {
            $store->forceFill([
                'claim_code_hash' => null,
                'claim_code_expires_at' => null,
            ])->save();

            return;
        }

        app(StoreClaimService::class)->issueAndSend($store);
    }
}
