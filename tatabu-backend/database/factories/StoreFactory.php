<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Store> */
class StoreFactory extends Factory
{
    protected $model = Store::class;

    public function definition(): array
    {
        return [
            'platform' => 'salla',
            'salla_store_id' => fake()->unique()->numberBetween(100000, 999999),
            'name' => fake()->company(),
            'domain' => 'https://'.fake()->domainName(),
            'status' => 'active',
            'catalog_synced_at' => now(),
            'catalog_sync_status' => 'complete',
            'tracking_started_at' => now()->subDays(90),
            'orders_coverage_from' => now()->subDays(90),
            'orders_coverage_to' => now(),
            'orders_sync_status' => 'complete',
        ];
    }

    public function zid(): static
    {
        return $this->state(fn () => [
            'platform' => 'zid',
            'salla_store_id' => null,
            'external_store_id' => (string) Str::uuid(),
            'zid_store_id' => fake()->unique()->numberBetween(1000000, 9999999),
            'domain' => 'https://'.fake()->unique()->lexify('????????').'.zid.store',
        ]);
    }
}
