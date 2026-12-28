<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TiktokConnection extends Model
{
    protected $fillable = [
        'user_id',
        'advertiser_id',
        'advertiser_name',
        'currency',
        'timezone',
        'advertisers',
        'advertiser_profiles',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
        'status',
        'last_success_at',
        'sync_status',
        'catalog_sync_status',
        'report_sync_status',
        'sync_error',
    ];

    protected function casts(): array
    {
        return [
            'advertisers' => 'array',
            'advertiser_profiles' => 'array',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_success_at' => 'datetime',
            'scopes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function insights(): HasMany
    {
        return $this->hasMany(TiktokAdInsight::class);
    }

    public function bindings(): HasMany
    {
        return $this->hasMany(TiktokStoreBinding::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && filled($this->access_token);
    }

    public function tokenExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }
}
