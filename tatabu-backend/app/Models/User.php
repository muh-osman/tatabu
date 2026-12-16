<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property-read OauthToken|null $token
 */
#[Fillable(['name', 'email', 'phone', 'password', 'must_set_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_set_password' => 'boolean',
            'last_login_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function token(): HasOne
    {
        return $this->hasOne(OauthToken::class);
    }

    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class);
    }

    public function tiktokConnection(): HasOne
    {
        return $this->hasOne(TiktokConnection::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isAdmin(): bool
    {
        return in_array($this->email, config('tatabu.admin_emails', []), true);
    }

    public function accessibleStores()
    {
        if ($this->isAdmin()) {
            return Store::query()
                ->where('status', 'active')
                ->where(function ($query) {
                    $query->where('salla_store_id', '>', 0)
                        ->orWhere('platform', 'zid');
                })
                ->orderByDesc('id');
        }

        return $this->stores()->where('status', 'active')->orderByDesc('stores.id');
    }

    /**
     * @return array{id: int, name: string, email: string, is_admin: bool, stores: Collection}
     */
    public function toDashboardArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_admin' => $this->isAdmin(),
            'stores' => $this->accessibleStores()->get([
                'stores.id',
                'stores.platform',
                'stores.salla_store_id',
                'stores.external_store_id',
                'stores.name',
                'stores.domain',
            ]),
        ];
    }
}
