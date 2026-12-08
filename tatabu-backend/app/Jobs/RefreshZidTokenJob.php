<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\Zid\ZidOAuthService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshZidTokenJob implements ShouldQueue
{
    use Queueable;

    public function handle(ZidOAuthService $oauth): void
    {
        Store::query()
            ->where('platform', 'zid')
            ->where('status', 'active')
            ->whereNotNull('refresh_token')
            ->where(function ($query) {
                $query->whereNull('token_expires_at')
                    ->orWhere('token_expires_at', '<=', now()->addDays(30));
            })
            ->each(fn (Store $store) => $oauth->refresh($store));
    }
}
