<?php

namespace Database\Factories;

use App\Enums\ContributionSource;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\Occupancy;
use App\Models\PatrolSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contribution>
 */
class ContributionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Bawaan: setoran langsung ke bendahara. Pakai ->forSession() untuk setoran ronda.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'occupancy_id' => Occupancy::factory(),
            'house_id' => fn (array $attributes) => Occupancy::query()->findOrFail($attributes['occupancy_id'])->house_id,
            'dues_type_id' => DuesType::factory(),
            'date' => '2026-11-02',
            'amount' => 500,
            'source' => ContributionSource::Direct,
            'patrol_session_id' => null,
            'client_uuid' => null,
            'note' => null,
        ];
    }

    public function forOccupancy(Occupancy $occupancy): static
    {
        return $this->state(fn (array $attributes) => [
            'occupancy_id' => $occupancy->getKey(),
            'house_id' => $occupancy->house_id,
        ]);
    }

    public function forSession(PatrolSession $session): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => ContributionSource::Patrol,
            'patrol_session_id' => $session->getKey(),
            'date' => $session->date->toDateString(),
        ]);
    }
}
