<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrafficRule extends Model
{
    protected $fillable = [
        'kind',
        'method',
        'match_value',
        'result',
        'priority',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'enabled' => 'boolean',
        ];
    }
}
