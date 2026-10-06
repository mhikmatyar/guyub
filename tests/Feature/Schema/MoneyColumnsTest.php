<?php

namespace Tests\Feature\Schema;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * DB-04: uang selalu BIGINT rupiah, tidak pernah float/desimal.
 * Tambahkan kolom uang baru ke daftar ini setiap kali membuat migrasi.
 */
class MoneyColumnsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function moneyColumns(): array
    {
        return [
            'occupancies.opening_balance' => ['occupancies', 'opening_balance'],
            'dues_rates.amount' => ['dues_rates', 'amount'],
            'patrol_sessions.recorded_total' => ['patrol_sessions', 'recorded_total'],
            'patrol_sessions.received_amount' => ['patrol_sessions', 'received_amount'],
            'patrol_sessions.difference' => ['patrol_sessions', 'difference'],
            'contributions.amount' => ['contributions', 'amount'],
            'loans.principal' => ['loans', 'principal'],
            'cash_transactions.amount' => ['cash_transactions', 'amount'],
        ];
    }

    #[DataProvider('moneyColumns')]
    public function test_money_column_is_bigint(string $table, string $column): void
    {
        $this->assertSame('bigint', Schema::getColumnType($table, $column));
    }

    public function test_no_table_uses_float_or_decimal_columns(): void
    {
        $offenders = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getColumns($table) as $column) {
                if (in_array($column['type_name'], ['float', 'double', 'decimal', 'real'], true)) {
                    $offenders[] = $table.'.'.$column['name'];
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
