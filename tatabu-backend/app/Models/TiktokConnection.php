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
        'advertisers',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'advertisers' => 'array',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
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

    public function isActive(): bool
    {
        return $this->status === 'active' && filled($this->access_token);
    }

    public function tokenExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }
}
