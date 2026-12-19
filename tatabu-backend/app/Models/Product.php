<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'store_id',
        'external_product_id',
        'name',
        'sku',
        'price',
        'currency',
        'image_url',
        'url',
        'status',
        'inventory_quantity',
        'inventory_infinite',
        'cost',
        'category_name',
        'has_description',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'inventory_quantity' => 'integer',
            'inventory_infinite' => 'boolean',
            'cost' => 'decimal:2',
            'has_description' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(StoreCategory::class, 'category_product');
    }
}
