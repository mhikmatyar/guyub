<?php

namespace Database\Factories;

use App\Models\PatrolGroup;
use App\Models\PatrolPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<PatrolGroup>
 */
class PatrolGroupFactory extends Factory
{
    /**
     * PIN bawaan factory (hanya untuk test & data demo).
     */
    public const DEFAULT_PIN = '123456';

    /**
     * The current PIN hash being used by the factory.
     */
    protected static ?string $pinHash;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patrol_period_id' => PatrolPeriod::factory(),
            'number' => 1,
            'weekday' => 1,
            'pin_hash' => static::$pinHash ??= Hash::make(self::DEFAULT_PIN),
            'display_name' => 'Kelompok 1',
        ];
    }

    /**
     * Kelompok ke-N dengan hari tugas tertentu (0 = Minggu .. 6 = Sabtu).
     */
    public function numbered(int $number, int $weekday): static
    {
        return $this->state(fn (array $attributes) => [
            'number' => $number,
            'weekday' => $weekday,
            'display_name' => 'Kelompok '.$number,
        ]);
    }
}
