<?php

namespace Database\Factories;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Models\CashTransaction;
use App\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashTransaction>
 */
class CashTransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Bawaan: uang masuk dari setoran langsung.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => '2026-11-02',
            'direction' => CashDirection::In,
            'amount' => 50000,
            'kind' => CashKind::DirectDeposit,
            'description' => 'Setoran langsung',
        ];
    }

    public function openingBalance(int $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'direction' => CashDirection::In,
            'kind' => CashKind::OpeningBalance,
            'amount' => $amount,
            'description' => 'Saldo awal',
        ]);
    }

    public function expense(?ExpenseCategory $category = null): static
    {
        return $this->state(fn (array $attributes) => [
            'direction' => CashDirection::Out,
            'kind' => CashKind::Expense,
            'expense_category_id' => $category?->getKey() ?? ExpenseCategory::factory(),
            'description' => 'Pengeluaran',
        ]);
    }
}
