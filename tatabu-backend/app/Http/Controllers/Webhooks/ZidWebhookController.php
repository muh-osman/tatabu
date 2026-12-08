<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessOrderWebhookJob;
use App\Models\Store;
use App\Services\Zid\ZidOrderNormalizer;
use App\Services\Zid\ZidProductMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class ZidWebhookController extends Controller
{
    public function __construct(
        private readonly ZidOrderNormalizer $orders,
        private readonly ZidProductMapper $products,
    ) {}

    public function __invoke(Request $request): Response
    {
        $event = $this->eventName($request);

        if ($this->isStoreEvent($event) && ! $this->authorized($request)) {
            abort(403);
        }

        $store = $this->storeFrom($request);

        if (! $store) {
            Log::warning('zid.webhook.store_not_found', [
                'event' => $event,
                'store_uuid' => $request->input('store_uuid'),
                'store_id' => $request->input('store_id'),
                'data_store_uuid' => $request->input('data.store_uuid'),
                'data_store_id' => $request->input('data.store_id'),
                'keys' => array_keys($request->all()),
                'headers' => [
                    'x-zid-event' => $request->header('X-Zid-Event'),
                    'x-event' => $request->header('X-Event'),
                ],
            ]);

            return response('Ok, but without store');
        }

        if ($event === '' && $this->looksLikeOrder($request->all())) {
            $event = 'order.create';
        }

        if (str_starts_with($event, 'order.')) {
            $payload = $this->orderPayload($request);
            if ($payload === []) {
                Log::warning('zid.webhook.order_payload_missing', [
                    'event' => $event,
                    'store_id' => $store->id,
                    'keys' => array_keys($request->all()),
                ]);

                return response('Ok, but without order');
            }

            // Process inline so orders appear even when the queue worker/cron is down.
            ProcessOrderWebhookJob::dispatchSync($store->id, $this->orders->normalize($payload), $event);
        }

        if (str_starts_with($event, 'product.')) {
            $payload = $this->productPayload($request);
            if ($event === 'product.delete') {
                $this->products->markDeleted($store, $payload);
            } elseif ($payload !== []) {
                $status = $event === 'product.publish' ? 'published' : null;
                $this->products->upsert($store, $payload, $status);
            }
        }

        if ($event === 'app.market.application.uninstall') {
            $store->update(['status' => 'inactive']);
        }

        if ($event === 'app.market.application.install') {
            $store->update(['status' => 'active']);
        }

        return response('OK');
    }

    protected function isStoreEvent(string $event): bool
    {
        return str_starts_with($event, 'order.') || str_starts_with($event, 'product.');
    }

    protected function eventName(Request $request): string
    {
        $candidates = [
            $request->input('event'),
            $request->input('event_name'),
            $request->input('eventName'),
            $request->header('X-Zid-Event'),
            $request->header('X-Event'),
            $request->header('X-Webhook-Event'),
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    protected function authorized(Request $request): bool
    {
        $user = (string) config('services.zid.webhook_user');
        $password = (string) config('services.zid.webhook_password');

        if ($user === '' || $password === '') {
            return app()->environment('local', 'testing');
        }

        return hash_equals($user, (string) $request->getUser())
            && hash_equals($password, (string) $request->getPassword());
    }

    protected function storeFrom(Request $request): ?Store
    {
        $ids = array_values(array_filter(array_map(
            fn ($value) => is_scalar($value) ? (string) $value : null,
            [
                $request->input('store_uuid'),
                $request->input('store_id'),
                $request->input('data.store_uuid'),
                $request->input('data.store_id'),
                $request->input('order.store_uuid'),
                $request->input('order.store_id'),
                $request->header('X-Store-Id'),
                $request->header('X-Zid-Store-Id'),
            ]
        )));

        if ($ids === []) {
            return null;
        }

        $numericIds = array_values(array_filter(
            $ids,
            fn (string $id) => ctype_digit($id)
        ));

        return Store::query()
            ->where('platform', 'zid')
            ->where(function ($query) use ($ids, $numericIds) {
                $query->whereIn('external_store_id', $ids);

                if ($numericIds !== []) {
                    $query->orWhereIn('zid_store_id', array_map('intval', $numericIds));
                }
            })
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function orderPayload(Request $request): array
    {
        $candidates = [
            $request->input('data'),
            $request->input('order'),
            $request->input('data.order'),
            $request->input('payload'),
            $request->all(),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate)) {
                $decoded = json_decode($candidate, true);
                $candidate = is_array($decoded) ? $decoded : null;
            }

            if (! is_array($candidate)) {
                continue;
            }

            if (isset($candidate['data']) && is_array($candidate['data']) && $this->looksLikeOrder($candidate['data'])) {
                return $candidate['data'];
            }

            if ($this->looksLikeOrder($candidate)) {
                return $candidate;
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function looksLikeOrder(array $payload): bool
    {
        if (! isset($payload['id']) && ! isset($payload['invoice_number']) && ! isset($payload['order_id'])) {
            return false;
        }

        return isset($payload['customer'])
            || isset($payload['order_total'])
            || isset($payload['order_status'])
            || isset($payload['products'])
            || isset($payload['invoice_number']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function productPayload(Request $request): array
    {
        $data = $request->input('data');

        if (is_array($data) && isset($data['product']) && is_array($data['product'])) {
            return $data['product'];
        }

        if (is_array($data) && (isset($data['id']) || isset($data['sku']))) {
            return $data;
        }

        return [];
    }
}
