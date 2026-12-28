<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Store extends Model
{
    use HasFactory;
    protected $fillable = [
        'platform',
        'salla_store_id',
        'external_store_id',
        'zid_store_id',
        'name',
        'domain',
        'logo_url',
        'merchant_email',
        'claim_code_hash',
        'claim_code_expires_at',
        'access_token',
        'refresh_token',
        'authorization_token',
        'token_expires_at',
        'status',
        'product_insight_rules',
        'catalog_synced_at',
        'catalog_sync_error',
        'catalog_sync_status',
        'tracking_started_at',
        'orders_coverage_from',
        'orders_coverage_to',
        'orders_sync_status',
        'orders_sync_error',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
        'authorization_token',
        'claim_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'authorization_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'claim_code_expires_at' => 'datetime',
            'product_insight_rules' => 'array',
            'catalog_synced_at' => 'datetime',
            'tracking_started_at' => 'datetime',
            'orders_coverage_from' => 'datetime',
            'orders_coverage_to' => 'datetime',
        ];
    }

    public function isZid(): bool
    {
        return $this->platform === 'zid';
    }

    public function platformName(): string
    {
        return $this->isZid() ? 'زد' : 'سلة';
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(StoreCategory::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function visitors(): HasMany
    {
        return $this->hasMany(Visitor::class);
    }

    public function trackingSessions(): HasMany
    {
        return $this->hasMany(TrackingSession::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tiktokBinding(): HasOne
    {
        return $this->hasOne(TiktokStoreBinding::class);
    }

    public function tokenExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }
}
