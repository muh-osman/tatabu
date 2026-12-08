<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TiktokAdInsight extends Model
{
    protected $fillable = [
        'tiktok_connection_id',
        'advertiser_id',
        'report_from',
        'report_to',
        'ad_id',
        'campaign_id',
        'campaign_name',
        'objective_type',
        'landing_page_url',
        'spend',
        'cpm',
        'impressions',
        'clicks',
        'cpc',
        'ctr',
        'add_to_cart',
        'initiate_checkout',
        'complete_payment',
        'complete_payment_roas',
        'cost_per_complete_payment',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'report_from' => 'date',
            'report_to' => 'date',
            'spend' => 'float',
            'cpm' => 'float',
            'impressions' => 'integer',
            'clicks' => 'integer',
            'cpc' => 'float',
            'ctr' => 'float',
            'add_to_cart' => 'integer',
            'initiate_checkout' => 'integer',
            'complete_payment' => 'integer',
            'complete_payment_roas' => 'float',
            'cost_per_complete_payment' => 'float',
            'fetched_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(TiktokConnection::class, 'tiktok_connection_id');
    }
}
