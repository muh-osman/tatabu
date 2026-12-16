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

            $items[] = [
                'external_product_id' => $externalId,
                'name' => $this->name($row['name'] ?? $product['name'] ?? null),
                'sku' => isset($row['sku']) ? (string) $row['sku'] : (isset($product['sku']) ? (string) $product['sku'] : null),
                'quantity' => $quantity,
                'unit_price' => $unit,
                'total' => $total,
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
