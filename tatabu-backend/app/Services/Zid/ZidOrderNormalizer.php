<?php

namespace App\Services\Zid;

class ZidOrderNormalizer
{
    /**
     * Map a Zid order payload to the shape stored by ProcessOrderWebhookJob.
     *
     * Fields follow the Order schema: id, customer.name, customer.mobile,
     * order_status.code, order_total, created_at, and products[]
     * (id, name, sku, quantity, price, total).
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public function normalize(array $order): array
    {
        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $status = is_array($order['order_status'] ?? null) ? $order['order_status'] : [];
        $total = $this->money($order['order_total'] ?? $order['transaction_amount'] ?? 0);

        $marketing = is_array($order['marketing_source'] ?? null) ? $order['marketing_source'] : [];

        $code = $order['code'] ?? null;

        return [
            'id' => $order['id'] ?? $order['invoice_number'] ?? $order['order_id'] ?? null,
            'code' => is_string($code) && $code !== '' ? $code : null,
            'customer' => [
                'id' => $customer['id'] ?? $order['customer_id'] ?? null,
                'name' => $customer['name'] ?? $customer['full_name'] ?? null,
                'mobile' => $customer['mobile'] ?? null,
            ],
            'amounts' => [
                'total' => ['amount' => $total],
            ],
            'created_at' => $order['created_at'] ?? $order['issue_date'] ?? null,
            'status' => [
                'slug' => $status['code'] ?? $status['name'] ?? null,
            ],
            'visitor_id' => $marketing['visitor_id']
                ?? $order['visitor_id']
                ?? null,
            'line_items' => $this->lineItems($order['products'] ?? []),
        ];
    }

    /**
     * @return list<array{external_product_id: string, name: ?string, sku: ?string, quantity: int, unit_price: float, total: float}>
     */
    protected function lineItems(mixed $products): array
    {
        if (! is_array($products)) {
            return [];
        }

        $items = [];

        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }

            $externalId = (string) ($product['id'] ?? $product['parent_id'] ?? '');
            if ($externalId === '') {
                continue;
            }

            $quantity = max((int) ($product['quantity'] ?? 1), 1);
            $unit = $this->money($product['price'] ?? $product['net_price'] ?? 0);
            $lineTotal = array_key_exists('total', $product)
                ? $this->money($product['total'])
                : $unit * $quantity;

            $items[] = [
                'external_product_id' => $externalId,
                'name' => $this->name($product['name'] ?? null),
                'sku' => isset($product['sku']) ? (string) $product['sku'] : null,
                'quantity' => $quantity,
                'unit_price' => $unit,
                'total' => $lineTotal,
            ];
        }

        return $items;
    }

    protected function name(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_array($value)) {
            $localized = $value['ar'] ?? $value['en'] ?? null;

            return is_string($localized) && $localized !== '' ? $localized : null;
        }

        return null;
    }

    protected function money(mixed $value): float
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return round((float) $value, 2);
        }

        if (is_string($value) && preg_match('/-?\d+(?:[.,]\d+)?/', $value, $match)) {
            return round((float) str_replace(',', '', $match[0]), 2);
        }

        return 0;
    }
}
