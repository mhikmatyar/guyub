<?php

namespace Tests\Unit\Balance;

use App\Enums\BalanceStatus;
use App\Services\Balance\OccupancyBalance;
use App\Services\Balance\RateSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class RateScheduleTest extends TestCase
{
    public function test_single_rate_counts_both_end_dates(): void
    {
        $schedule = new RateSchedule([['2026-11-01', 500]]);

        $this->assertSame(500, $schedule->totalBetween('2026-11-01', '2026-11-01'));
        $this->assertSame(5000, $schedule->totalBetween('2026-11-01', '2026-11-10'));
        $this->assertSame(15000, $schedule->totalBetween('2026-11-01', '2026-11-30'));
    }

    // F07-05
    public function test_rate_change_in_the_middle_of_a_month(): void
    {
        $schedule = new RateSchedule([['2026-11-16', 1000], ['2026-11-01', 500]]);

        $this->assertSame(500, $schedule->rateOn('2026-11-15'));
        $this->assertSame(1000, $schedule->rateOn('2026-11-16'));
        $this->assertSame(22500, $schedule->totalBetween('2026-11-01', '2026-11-30'));
        $this->assertSame(1500, $schedule->totalBetween('2026-11-15', '2026-11-16'));
    }

    public function test_three_rates_across_months(): void
    {
        $schedule = new RateSchedule([['2026-11-01', 500], ['2026-12-01', 1000], ['2027-01-01', 2000]]);

        // Nov 30 × 500 + Des 31 × 1.000 + Jan 31 × 2.000
        $this->assertSame(15000 + 31000 + 62000, $schedule->totalBetween('2026-11-01', '2027-01-31'));
    }

    public function test_days_before_the_first_rate_cost_nothing(): void
    {
        $schedule = new RateSchedule([['2026-11-01', 500]]);

        $this->assertSame(0, $schedule->rateOn('2026-10-31'));
        $this->assertSame(0, $schedule->totalBetween('2026-10-01', '2026-10-31'));
        $this->assertSame(1000, $schedule->totalBetween('2026-10-25', '2026-11-02'));
    }

    public function test_empty_schedule_and_reversed_range_are_zero(): void
    {
        $this->assertSame(0, (new RateSchedule([]))->totalBetween('2026-11-01', '2026-11-30'));
        $this->assertSame(0, (new RateSchedule([['2026-11-01', 500]]))->totalBetween('2026-11-10', '2026-11-09'));
    }

    public function test_leap_day_and_year_boundary_are_counted(): void
    {
        $schedule = new RateSchedule([['2026-01-01', 500]]);

        $this->assertSame(366 * 500, $schedule->totalBetween('2028-01-01', '2028-12-31'));
        $this->assertSame(2 * 500, $schedule->totalBetween('2026-12-31', '2027-01-01'));
    }

    public function test_days_inclusive(): void
    {
        $day = fn (string $date) => CarbonImmutable::parse($date);

        $this->assertSame(1, RateSchedule::daysInclusive($day('2026-11-01'), $day('2026-11-01')));
        $this->assertSame(30, RateSchedule::daysInclusive($day('2026-11-01'), $day('2026-11-30')));
        $this->assertSame(0, RateSchedule::daysInclusive($day('2026-11-02'), $day('2026-11-01')));
    }

    public function test_balance_value_object_derives_balance_and_status(): void
    {
        $asOf = CarbonImmutable::parse('2026-11-10');

        $arrears = new OccupancyBalance(1, $asOf, 0, 0, 5000, 10);
        $settled = new OccupancyBalance(1, $asOf, 0, 5000, 5000, 10);
        $overpaid = new OccupancyBalance(1, $asOf, 10000, 0, 5000, 10);

        $this->assertSame(-5000, $arrears->balance);
        $this->assertSame(BalanceStatus::Arrears, $arrears->status);
        $this->assertSame(5000, $arrears->arrears());
        $this->assertSame(BalanceStatus::Settled, $settled->status);
        $this->assertSame(0, $settled->arrears());
        $this->assertSame(5000, $overpaid->balance);
        $this->assertSame(BalanceStatus::Overpaid, $overpaid->status);
        $this->assertSame('Lebih bayar', $overpaid->status->label());
        $this->assertSame('overpaid', $overpaid->toArray()['status']);
    }
}
