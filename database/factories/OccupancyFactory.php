<?php

namespace Database\Factories;

use App\Models\House;
use App\Models\Occupancy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Occupancy>
 */
class OccupancyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'house_id' => House::factory(),
            'resident_name' => fake()->name(),
            'phone' => null,
            'starts_on' => '2026-11-01',
            'ends_on' => null,
            'opening_balance' => 0,
            'opening_note' => null,
        ];
    }

    public function between(string $startsOn, ?string $endsOn = null): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);
    }
}
