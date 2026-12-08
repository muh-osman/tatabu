<?php

namespace App\Services;

use App\Mail\StoreClaimMail;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreClaimService
{
    public const CODE_TTL_HOURS = 24;

    public function issueCode(Store $store): string
    {
        $code = $this->generateCode();

        $store->forceFill([
            'claim_code_hash' => Hash::make($code),
            'claim_code_expires_at' => now()->addHours(self::CODE_TTL_HOURS),
        ])->save();

        return $code;
    }

    public function sendCode(Store $store, string $code): void
    {
        if (! $store->merchant_email) {
            return;
        }

        Mail::to($store->merchant_email)->send(new StoreClaimMail($store, $code));
    }

    public function issueAndSend(Store $store): ?string
    {
        $code = $this->issueCode($store);
        $this->sendCode($store, $code);

        return $store->merchant_email ? $code : null;
    }

    public function claimByCode(User $user, string $code, ?string $platform = null): Store
    {
        $code = Str::upper(trim($code));

        $candidates = Store::query()
            ->whereNotNull('claim_code_hash')
            ->where('claim_code_expires_at', '>', now())
            ->when($platform, fn ($query) => $query->where('platform', $platform))
            ->whereDoesntHave('users')
            ->get();

        foreach ($candidates as $store) {
            if (Hash::check($code, $store->claim_code_hash)) {
                $this->attachUser($user, $store);

                return $store;
            }
        }

        throw ValidationException::withMessages([
            'code' => ['رمز الربط غير صالح أو منتهٍ.'],
        ]);
    }

    public function resendForSallaStore(int $sallaStoreId): void
    {
        $store = Store::query()
            ->where('platform', 'salla')
            ->where('salla_store_id', $sallaStoreId)
            ->whereDoesntHave('users')
            ->first();

        if (! $store) {
            return;
        }

        $this->issueAndSend($store);
    }

    public function resendForExternalStore(string $externalStoreId, string $platform = 'zid'): void
    {
        $store = Store::query()
            ->where('platform', $platform)
            ->where('external_store_id', $externalStoreId)
            ->whereDoesntHave('users')
            ->first();

        if (! $store) {
            return;
        }

        $this->issueAndSend($store);
    }

    public function attachUser(User $user, Store $store): void
    {
        $store->users()->syncWithoutDetaching([$user->id]);
        $store->forceFill([
            'claim_code_hash' => null,
            'claim_code_expires_at' => null,
        ])->save();
    }

    private function generateCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';

        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
