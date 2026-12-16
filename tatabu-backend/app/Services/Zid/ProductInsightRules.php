<?php

namespace App\Services\Zid;

use Illuminate\Validation\ValidationException;

class ProductInsightRules
{
    /** @var array<string, int> */
    public const DEFAULTS = [
        'interest' => 3,
        'interestDays' => 30,
        'low' => 3,
        'dead' => 60,
        'noview' => 30,
        'changeDays' => 30,
        'growth' => 30,
        'decline' => 30,
        'minQty' => 5,
        'minVisits' => 30,
        'visitGrowth' => 30,
        'visitDecline' => 30,
        'behaviorDays' => 30,
        'noSales' => 30,
        'noCart' => 30,
        'cart' => 5,
        'highConv' => 5,
        'highMin' => 100,
        'smallMin' => 30,
        'smallMax' => 99,
        'lowConv' => 1,
        'lowMin' => 100,
        'cartRate' => 15,
        'cartConv' => 2,
        'bounce' => 70,
        'bounceMin' => 50,
    ];

    /** @var array<string, array{0: int, 1: int}> */
    public const BOUNDS = [
        'interest' => [3, 50],
        'interestDays' => [1, 180],
        'low' => [1, 10],
        'dead' => [1, 180],
        'noview' => [1, 180],
        'changeDays' => [1, 180],
        'growth' => [1, 1000],
        'decline' => [1, 100],
        'minQty' => [1, 1000],
        'minVisits' => [1, 10000],
        'visitGrowth' => [1, 1000],
        'visitDecline' => [1, 100],
        'behaviorDays' => [1, 180],
        'noSales' => [1, 10000],
        'noCart' => [1, 10000],
        'cart' => [1, 10000],
        'highConv' => [1, 100],
        'highMin' => [1, 10000],
        'smallMin' => [1, 10000],
        'smallMax' => [1, 10000],
        'lowConv' => [0, 100],
        'lowMin' => [1, 10000],
        'cartRate' => [1, 100],
        'cartConv' => [0, 100],
        'bounce' => [1, 100],
        'bounceMin' => [1, 10000],
    ];

    /**
     * @param  array<string, mixed>|null  $stored
     * @return array<string, int>
     */
    public function normalize(?array $stored): array
    {
        $rules = self::DEFAULTS;
        if ($stored === null) {
            return $rules;
        }

        foreach (self::BOUNDS as $key => [$min, $max]) {
            if (! array_key_exists($key, $stored) || ! is_numeric($stored[$key])) {
                continue;
            }
            $rules[$key] = min($max, max($min, (int) $stored[$key]));
        }

        if ($rules['smallMin'] > $rules['smallMax']) {
            $rules['smallMax'] = $rules['smallMin'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, int>
     */
    public function validate(array $input): array
    {
        $rules = [];
        $errors = [];

        foreach (self::BOUNDS as $key => [$min, $max]) {
            if (! array_key_exists($key, $input) || ! is_numeric($input[$key])) {
                $errors[$key] = "القيمة مطلوبة بين {$min} و {$max}.";
                continue;
            }
            $value = (int) $input[$key];
            if ($value < $min || $value > $max) {
                $errors[$key] = "القيمة يجب أن تكون بين {$min} و {$max}.";
                continue;
            }
            $rules[$key] = $value;
        }

        if (($rules['smallMin'] ?? 0) > ($rules['smallMax'] ?? 0)) {
            $errors['smallMin'] = 'الحد الأدنى للزوار يجب ألا يتجاوز الحد الأعلى.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $rules
     * @return list<string>
     */
    public function matches(array $row, array $rules): array
    {
        $keys = [
            'count', 'qty', 'sales', 'inventory',
            'high', 'smallhigh', 'weak', 'lowconv', 'nocart', 'cart', 'cartweak', 'bounce',
            'up', 'down', 'visup', 'visdown', 'empty', 'out', 'low', 'dead', 'hidden',
            'nosale', 'noview', 'photo', 'title', 'desc', 'cost',
        ];

        return array_values(array_filter($keys, fn (string $key) => $this->matchesCard($key, $row, $rules)));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $rules
     */
    public function matchesCard(string $key, array $row, array $rules): bool
    {
        $published = (bool) ($row['published'] ?? false);
        $inStock = $this->inStock($row);
        $stockOut = $this->stockOut($row);
        $visitors = (int) ($row['recent_visitors'] ?? 0);
        $conv = $this->number($row['recent_conversion_rate'] ?? null);
        $cartRate = $this->number($row['recent_cart_rate'] ?? null);
        $bounce = $this->number($row['recent_bounce'] ?? null);
        $trend = $this->number($row['trend'] ?? null);
        $visitTrend = $this->number($row['visit_trend'] ?? null);

        return match ($key) {
            'count' => $published,
            'qty' => (int) ($row['quantity_sold'] ?? 0) > 0,
            'sales' => (float) ($row['sales'] ?? 0) > 0,
            'inventory' => $this->knownStock($row),
            'high' => $published && $inStock && $visitors >= $rules['highMin'] && $this->atLeast($conv, $rules['highConv']),
            'smallhigh' => $published && $inStock && $visitors >= $rules['smallMin'] && $visitors <= $rules['smallMax'] && $this->atLeast($conv, $rules['highConv']),
            'weak' => $published && $visitors >= $rules['lowMin'] && $this->below($conv, $rules['lowConv']),
            'lowconv' => $published && $visitors >= $rules['noSales'] && (int) ($row['recent_actual_quantity'] ?? 0) === 0,
            'nocart' => $published && $visitors >= $rules['noCart'] && (int) ($row['recent_cart'] ?? 0) === 0 && (int) ($row['recent_actual_quantity'] ?? 0) === 0,
            'cart' => (int) ($row['recent_cart'] ?? 0) >= $rules['cart'] && (int) ($row['recent_actual_quantity'] ?? 0) === 0,
            'cartweak' => $visitors >= $rules['lowMin'] && $this->atLeast($cartRate, $rules['cartRate']) && $this->below($conv, $rules['cartConv']),
            'bounce' => (int) ($row['recent_sessions'] ?? 0) >= $rules['bounceMin'] && $this->atLeast($bounce, $rules['bounce']),
            'up' => (int) ($row['prior_quantity'] ?? 0) >= $rules['minQty'] && $this->atLeast($trend, $rules['growth']),
            'down' => (int) ($row['prior_quantity'] ?? 0) >= $rules['minQty'] && $this->atMost($trend, -$rules['decline']),
            'visup' => (int) ($row['prior_visitors'] ?? 0) >= $rules['minVisits'] && $this->atLeast($visitTrend, $rules['visitGrowth']),
            'visdown' => (int) ($row['prior_visitors'] ?? 0) >= $rules['minVisits'] && $this->atMost($visitTrend, -$rules['visitDecline']),
            'empty' => $stockOut,
            'out' => $stockOut && (int) ($row['interest_count'] ?? 0) >= $rules['interest'],
            'low' => $this->finiteStock($row) && (int) $row['inventory_quantity'] <= $rules['low'],
            'dead' => $inStock && (int) ($row['dead_quantity'] ?? 0) === 0,
            'hidden' => ! $published && $inStock,
            'nosale' => $inStock && (int) ($row['recent_quantity'] ?? 0) === 0,
            'noview' => $published && $inStock && (int) ($row['no_view_count'] ?? 0) === 0,
            'photo' => ! ($row['has_image'] ?? false),
            'title' => ! ($row['has_title'] ?? false),
            'desc' => ! ($row['has_description'] ?? false),
            'cost' => ($row['cost'] ?? null) === null,
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function inStock(array $row): bool
    {
        if (($row['inventory_infinite'] ?? false) === true) {
            return true;
        }

        $quantity = $row['inventory_quantity'] ?? null;

        return $quantity !== null && (int) $quantity > 0;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function stockOut(array $row): bool
    {
        if (($row['inventory_infinite'] ?? false) === true) {
            return false;
        }

        $quantity = $row['inventory_quantity'] ?? null;

        return $quantity !== null && (int) $quantity === 0;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function knownStock(array $row): bool
    {
        return ($row['inventory_infinite'] ?? false) === true || ($row['inventory_quantity'] ?? null) !== null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function finiteStock(array $row): bool
    {
        if (($row['inventory_infinite'] ?? false) === true) {
            return false;
        }

        $quantity = $row['inventory_quantity'] ?? null;

        return $quantity !== null && (int) $quantity > 0;
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function atLeast(?float $value, int $limit): bool
    {
        return $value !== null && $value >= $limit;
    }

    private function atMost(?float $value, int $limit): bool
    {
        return $value !== null && $value <= $limit;
    }

    private function below(?float $value, int $limit): bool
    {
        return $value !== null && $value < $limit;
    }
}
