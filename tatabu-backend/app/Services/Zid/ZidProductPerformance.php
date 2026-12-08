<?php

namespace App\Services\Zid;

use App\Models\EventLog;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Collection;

class ZidProductPerformance
{
    /**
     * @return list<array<string, mixed>>
     */
    public function forStore(Store $store): array
    {
        $products = Product::query()
            ->where('store_id', $store->id)
            ->orderBy('name')
            ->get();

        if ($products->isEmpty()) {
            return [];
        }

        $events = EventLog::query()
            ->whereHas('trackingSession', fn ($query) => $query->where('store_id', $store->id))
            ->whereIn('type', ['product_view', 'add_to_cart', 'scroll_50'])
            ->with('trackingSession:id,store_id,entry_url')
            ->get();

        $items = OrderItem::query()
            ->whereHas('order', fn ($query) => $query->where('store_id', $store->id))
            ->with('order.trackingSession:id,entry_url')
            ->get()
            ->groupBy('external_product_id');

        return $products->map(function (Product $product) use ($events, $items) {
            $productEvents = $events->filter(function (EventLog $event) use ($product) {
                if ($event->type === 'scroll_50') {
                    return false;
                }

                return (string) ($event->meta['product_id'] ?? '') === $product->external_product_id;
            });

            $viewSessionIds = $productEvents
                ->where('type', 'product_view')
                ->pluck('tracking_session_id')
                ->unique();

            $cartCount = $productEvents->where('type', 'add_to_cart')->count();

            $interactions = $viewSessionIds->filter(function ($sessionId) use ($events, $product) {
                return $events->contains(function (EventLog $event) use ($sessionId, $product) {
                    if ((int) $event->tracking_session_id !== (int) $sessionId) {
                        return false;
                    }

                    if ($event->type === 'scroll_50') {
                        return true;
                    }

                    return $event->type === 'add_to_cart'
                        && (string) ($event->meta['product_id'] ?? '') === $product->external_product_id;
                });
            })->count();

            $lines = $items->get($product->external_product_id, collect());
            $purchases = (int) $lines->sum('quantity');

            return [
                'id' => $product->id,
                'external_product_id' => $product->external_product_id,
                'name' => $product->name,
                'sku' => $product->sku,
                'price' => $product->price,
                'currency' => $product->currency,
                'image_url' => $product->image_url,
                'url' => $product->url,
                'status' => $product->status,
                'views' => $productEvents->where('type', 'product_view')->count(),
                'interactions' => $interactions,
                'add_to_cart' => $cartCount,
                'purchases' => $purchases,
                'top_source' => $this->topSource($viewSessionIds, $lines, $events),
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, mixed>  $viewSessionIds
     * @param  Collection<int, OrderItem>  $lines
     * @param  Collection<int, EventLog>  $events
     * @return array{entry_url: string, count: int}|null
     */
    protected function topSource(Collection $viewSessionIds, Collection $lines, Collection $events): ?array
    {
        $counts = [];

        foreach ($viewSessionIds as $sessionId) {
            $event = $events->first(fn (EventLog $row) => (int) $row->tracking_session_id === (int) $sessionId);
            $url = $event?->trackingSession?->entry_url;
            if (! $url) {
                continue;
            }
            $counts[$url] = ($counts[$url] ?? 0) + 1;
        }

        foreach ($lines as $line) {
            $url = $line->order?->trackingSession?->entry_url;
            if (! $url) {
                continue;
            }
            $counts[$url] = ($counts[$url] ?? 0) + 1;
        }

        if ($counts === []) {
            return null;
        }

        arsort($counts);
        $url = (string) array_key_first($counts);

        return [
            'entry_url' => $url,
            'count' => $counts[$url],
        ];
    }
}
