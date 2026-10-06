<?php

namespace Database\Factories;

use App\Models\PatrolPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatrolPeriod>
 */
class PatrolPeriodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'starts_on' => '2026-10-01',
            'ends_on' => '2026-12-31',
            'is_active' => true,
        ];
    }
}
