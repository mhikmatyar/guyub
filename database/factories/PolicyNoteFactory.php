<?php

namespace Database\Factories;

use App\Models\PolicyNote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PolicyNote>
 */
class PolicyNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'body' => 'Mulai Okt 2026, sekitar 80% jimpitan untuk pembangunan fasum sesuai rapat warga.',
            'effective_from' => '2026-10-01',
        ];
    }
}
