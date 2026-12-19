<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'salla_order_id',
        'external_order_id',
        'external_order_code',
        'store_id',
        'tracking_session_id',
        'visitor_id',
        'identity_id',
        'platform_customer_id',
        'customer_name',
        'phone',
        'total',
        'first_entry_url',
        'last_entry_url',
        'sessions_count',
        'ordered_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'ordered_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function trackingSession(): BelongsTo
    {
        return $this->belongsTo(TrackingSession::class);
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function displayOrderId(): string
    {
        if (filled($this->external_order_id)) {
            return (string) $this->external_order_id;
        }

        return (string) ($this->salla_order_id ?? '');
    }
}
