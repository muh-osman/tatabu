<?php

namespace App\Services\Zid;

use App\Models\Store;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ZidWebhookRegistrar
{
    public function __construct(private readonly ZidClient $client) {}

    public function register(Store $store): void
    {
        $events = [
            'order.create',
            'order.status.update',
            'product.create',
            'product.update',
            'product.publish',
            'product.delete',
        ];

        foreach ($events as $event) {
            try {
                $this->client->post($store, 'managers/webhooks', [
                    'event' => $event,
                    'target_url' => rtrim((string) config('app.url'), '/').'/api/webhooks/zid',
                    'original_id' => 'tatabu-'.Str::of($event)->replace('.', '-'),
                    'username' => (string) config('services.zid.webhook_user'),
                    'password' => (string) config('services.zid.webhook_password'),
                ]);
            } catch (ZidApiException $e) {
                Log::warning('zid.webhooks.event_failed', [
                    'store_id' => $store->id,
                    'event' => $event,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }
}
