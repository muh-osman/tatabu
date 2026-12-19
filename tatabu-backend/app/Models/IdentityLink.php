<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdentityLink extends Model
{
    public const TYPE_VISITOR = 'visitor';

    public const TYPE_CUSTOMER = 'customer';

    protected $fillable = [
        'store_id',
        'identity_id',
        'identifier_type',
        'identifier_value',
        'linked_at',
        'unlinked_at',
    ];

    protected function casts(): array
    {
        return [
            'linked_at' => 'datetime',
            'unlinked_at' => 'datetime',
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

    public function scopeActive($query)
    {
        return $query->whereNull('unlinked_at');
    }
}
