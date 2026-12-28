<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiktokCatalogItem extends Model
{
    protected $fillable = [
        'tiktok_connection_id',
        'advertiser_id',
        'level',
        'external_id',
        'creative_id',
        'ad_id_v2',
        'parent_id',
        'campaign_id',
        'name',
        'operation_status',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(TiktokConnection::class, 'tiktok_connection_id');
    }
}
