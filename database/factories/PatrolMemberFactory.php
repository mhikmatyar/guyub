<?php

namespace Database\Factories;

use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatrolMember>
 */
class PatrolMemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patrol_group_id' => PatrolGroup::factory(),
            'name' => fake()->name('male'),
            'phone' => null,
        ];
    }
}
