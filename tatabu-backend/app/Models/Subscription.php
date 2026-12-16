<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $fillable = [
        'user_id',
        'plan_id',
        'price',
        'starts_on',
        'ends_on',
        'store_limit',
        'pending_trial',
        'admin_note',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'store_limit' => 'integer',
            'pending_trial' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
