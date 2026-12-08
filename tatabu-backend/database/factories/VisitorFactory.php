<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Visitor> */
class VisitorFactory extends Factory
{
    protected $model = Visitor::class;

    public function definition(): array
    {
        return [
            'visitor_id' => (string) Str::uuid(),
            'store_id' => Store::factory(),
            'first_seen_at' => now(),
        ];
    }
}
