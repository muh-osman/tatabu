<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<\App\Models\TrackingSession> */
class TrackingSessionFactory extends Factory
{
    protected $model = \App\Models\TrackingSession::class;

    public function definition(): array
    {
        return [
            'session_id' => (string) Str::uuid(),
            'visitor_id' => Visitor::factory(),
            'store_id' => Store::factory(),
            'identity_id' => null,
            'entry_url' => 'https://demo.salla.sa/',
            'started_at' => now(),
            'last_activity_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (\App\Models\TrackingSession $session) {
            if ($session->identity_id) {
                return;
            }

            $visitor = Visitor::query()->find($session->visitor_id);
            if ($visitor?->identity_id) {
                $session->forceFill(['identity_id' => $visitor->identity_id])->save();
            }
        });
    }
}
