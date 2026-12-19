<?php

namespace Database\Factories;

use App\Models\Identity;
use App\Models\IdentityLink;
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

    public function configure(): static
    {
        return $this->afterCreating(function (Visitor $visitor) {
            if ($visitor->identity_id) {
                return;
            }

            $identity = Identity::query()->create(['store_id' => $visitor->store_id]);
            $visitor->forceFill(['identity_id' => $identity->id])->save();
            IdentityLink::query()->create([
                'store_id' => $visitor->store_id,
                'identity_id' => $identity->id,
                'identifier_type' => IdentityLink::TYPE_VISITOR,
                'identifier_value' => (string) $visitor->visitor_id,
                'linked_at' => $visitor->first_seen_at ?? now(),
            ]);
        });
    }
}
