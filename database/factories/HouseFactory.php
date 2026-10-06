<?php

namespace Database\Factories;

use App\Models\House;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<House>
 */
class HouseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'block' => fake()->randomElement(['A', 'B', 'C', 'D', 'E']),
            'number' => str_pad((string) fake()->unique()->numberBetween(1, 9999), 2, '0', STR_PAD_LEFT),
            'notes' => null,
        ];
    }
}
