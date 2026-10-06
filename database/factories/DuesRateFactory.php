<?php

namespace Database\Factories;

use App\Models\DuesRate;
use App\Models\DuesType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DuesRate>
 */
class DuesRateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dues_type_id' => DuesType::factory(),
            'amount' => 500,
            'effective_from' => '2026-11-01',
        ];
    }
}
