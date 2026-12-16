<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrackingLink extends Model
{
    protected $fillable = [
        'store_id',
        'code',
        'name',
        'destination_url',
        'status',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TrackingSession::class);
    }

    public function archived(): bool
    {
        return $this->status === 'archived';
    }
}
