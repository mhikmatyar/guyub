<?php

namespace Database\Factories;

use App\Enums\LoanStatus;
use App\Models\Loan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lender_name' => 'Kas Bapak-bapak',
            'purpose' => 'Pembangunan gapura',
            'purpose_category_id' => null,
            'principal' => 1500000,
            'borrowed_on' => '2026-09-01',
            'disbursed_to_cash' => false,
            'status' => LoanStatus::Active,
            'note' => null,
        ];
    }
}
