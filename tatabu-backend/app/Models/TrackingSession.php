<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrackingSession extends Model
{
    use HasFactory;
    protected $fillable = [
        'session_id',
        'visitor_id',
        'identity_id',
        'customer_id',
        'store_id',
        'tracking_link_id',
        'entry_url',
        'click_ids',
        'utm_source',
        'utm_medium',
        'referrer_host',
        'source_method',
        'source_name',
        'original_source_method',
        'original_source_name',
        'visit_type_method',
        'visit_type',
        'traffic_classified_at',
        'started_at',
        'last_activity_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'session_id' => 'string',
            'click_ids' => 'array',
            'started_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'ended_at' => 'datetime',
            'traffic_classified_at' => 'datetime',
        ];
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function trackingLink(): BelongsTo
    {
        return $this->belongsTo(TrackingLink::class);
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class)->orderBy('viewed_at');
    }

    public function eventLogs(): HasMany
    {
        return $this->hasMany(EventLog::class)->orderBy('occurred_at');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function durationSeconds(): int
    {
        $end = $this->ended_at ?? $this->last_activity_at;

        return max(0, $this->started_at->diffInSeconds($end));
    }
}
