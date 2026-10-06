<?php

namespace Database\Factories;

use App\Enums\PatrolSessionStatus;
use App\Models\PatrolGroup;
use App\Models\PatrolSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatrolSession>
 */
class PatrolSessionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => '2026-11-02',
            'patrol_group_id' => PatrolGroup::factory(),
            'status' => PatrolSessionStatus::Open,
            'recorded_total' => 0,
        ];
    }

    public function noSession(string $reason = 'Hujan deras'): static
    {
        return $this->state(fn (array $attributes) => [
            'patrol_group_id' => null,
            'status' => PatrolSessionStatus::NoSession,
            'no_session_reason' => $reason,
        ]);
    }
}
