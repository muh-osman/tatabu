<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalTouch extends Model
{
    protected $fillable = [
        'store_id',
        'identity_id',
        'tracking_session_id',
        'occurred_at',
        'original_entry_url',
        'tracking_link_id',
        'source_name',
        'is_paid',
        'advertiser_id',
        'campaign_id',
        'adgroup_id',
        'ad_id',
        'mapping_status',
        'mapping_evidence',
        'source_event_id',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'is_paid' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TrackingSession::class, 'tracking_session_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
