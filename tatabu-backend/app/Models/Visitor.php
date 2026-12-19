<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visitor extends Model
{
    use HasFactory;
    protected $fillable = [
        'visitor_id',
        'store_id',
        'identity_id',
        'last_customer_id',
        'first_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'visitor_id' => 'string',
            'first_seen_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }

    public function trackingSessions(): HasMany
    {
        return $this->hasMany(TrackingSession::class)->orderBy('started_at');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
