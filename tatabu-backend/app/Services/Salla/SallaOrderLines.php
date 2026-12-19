<?php

namespace App\Services\Salla;

class SallaOrderLines
{
    /**
     * @param  array<string, mixed>  $order
     * @return list<array<string, mixed>>
     */
    public function from(array $order): array
    {
        $rows = $order['items'] ?? $order['products'] ?? [];
        if (! is_array($rows)) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $product = is_array($row['product'] ?? null) ? $row['product'] : [];
            $externalId = (string) ($product['id'] ?? $row['product_id'] ?? '');
            if ($externalId === '') {
                continue;
            }

            $quantity = max((int) ($row['quantity'] ?? 1), 1);
            $unit = $this->money($row['amounts']['price_without_tax'] ?? $row['price'] ?? $product['price'] ?? 0);
            $total = array_key_exists('amounts', $row) && is_array($row['amounts']) && array_key_exists('total', $row['amounts'])
                ? $this->money($row['amounts']['total'])
                : (array_key_exists('total', $row) ? $this->money($row['total']) : $unit * $quantity);

            $returnedQty = $this->returnedQuantity($row);
            $returnedTotal = array_key_exists('returned_total', $row) || array_key_exists('refunded_amount', $row)
                ? $this->money($row['returned_total'] ?? $row['refunded_amount'] ?? 0)
                : ($returnedQty > 0 ? round($unit * $returnedQty, 2) : 0.0);

            $items[] = [
                'external_product_id' => $externalId,
                'name' => $this->name($row['name'] ?? $product['name'] ?? null),
                'sku' => isset($row['sku']) ? (string) $row['sku'] : (isset($product['sku']) ? (string) $product['sku'] : null),
                'quantity' => $quantity,
                'returned_quantity' => min($quantity, $returnedQty),
                'unit_price' => $unit,
                'total' => $total,
                'returned_total' => $returnedTotal,
                'image_url' => $this->image($product),
                'url' => is_string($product['url'] ?? null) ? $product['url'] : null,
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

    /**
     * @param  array<string, mixed>  $product
     */
    protected function image(array $product): ?string
    {
        foreach (['thumbnail', 'main_image'] as $key) {
            $value = $product[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function returnedQuantity(array $row): int
    {
        foreach (['returned_quantity', 'quantity_returned', 'refunded_quantity', 'reversed_quantity'] as $key) {
            if (isset($row[$key]) && is_numeric($row[$key])) {
                return max(0, (int) $row[$key]);
            }
        }

        return 0;
    }

    protected function money(mixed $value): float
    {
        if (is_array($value)) {
            return $this->money($value['amount'] ?? 0);
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return round((float) $value, 2);
        }

        return 0.0;
    }
}
