<?php

namespace Database\Factories;

use App\Models\BookClosing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookClosing>
 */
class BookClosingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'month' => '2026-11',
            'closed_by' => null,
            'closed_at' => '2026-12-01 08:00:00',
            'revised_at' => null,
            'snapshot' => ['cash' => [], 'occupancies' => []],
        ];
    }
}
