<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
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
     * Tanpa tenant aktif di TenantContext, panggil ->for($tenant) agar tenant_id terisi.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '08'.fake()->unique()->numerify('##########'),
            'pin_hash' => static::$pinHash ??= Hash::make(self::DEFAULT_PIN),
            'roles' => [Role::Admin->value],
            'is_active' => true,
            'preferred_theme' => 'light',
            'remember_token' => Str::random(10),
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (array $attributes) => [
            'tenant_id' => $tenant->getKey(),
        ]);
    }

    public function treasurer(): static
    {
        return $this->state(fn (array $attributes) => [
            'roles' => [Role::Treasurer->value],
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
