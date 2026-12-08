<?php

namespace App\Jobs;

use App\Services\StoreTokenService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshSallaTokenJob implements ShouldQueue
{
    use Queueable;

    public function handle(StoreTokenService $service): void
    {
        $service->refreshAllExpiring();
    }
}
