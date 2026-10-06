<?php

namespace Database\Factories;

use App\Enums\DuesPeriod;
use App\Models\DuesType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DuesType>
 */
class DuesTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => DuesType::JIMPITAN,
            'name' => 'Jimpitan',
            'period' => DuesPeriod::Daily,
            'is_active' => true,
        ];
    }
}
