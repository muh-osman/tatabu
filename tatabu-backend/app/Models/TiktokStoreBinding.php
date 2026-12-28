<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiktokStoreBinding extends Model
{
    protected $fillable = [
        'store_id',
        'tiktok_connection_id',
        'advertiser_id',
        'advertiser_name',
        'status',
        'binding_version',
    ];

    protected function casts(): array
    {
        return [
            'binding_version' => 'integer',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(TiktokConnection::class, 'tiktok_connection_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && filled($this->advertiser_id);
    }
}
