<?php

namespace App\Services\Balance;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Daftar tarif harian beserta tanggal mulai berlakunya (nilai murni, tanpa database).
 *
 * Tarif berlaku pada suatu tanggal = tarif dengan tanggal berlaku terbesar yang ≤ tanggal itu.
 * Sebelum tarif pertama berlaku, tarifnya 0.
 */
final readonly class RateSchedule
{
    /**
     * @var list<array{from: CarbonImmutable, amount: int}> urut naik berdasarkan tanggal berlaku
     */
    private array $rates;

    /**
     * @param  iterable<array{0: CarbonInterface|string, 1: int}>  $rates  pasangan [tanggal berlaku, nominal]
     */
    public function __construct(iterable $rates)
    {
        $normalized = [];

        foreach ($rates as [$effectiveFrom, $amount]) {
            $normalized[] = ['from' => self::day($effectiveFrom), 'amount' => (int) $amount];
        }

        usort($normalized, fn (array $a, array $b) => $a['from'] <=> $b['from']);

        $this->rates = $normalized;
    }

    public function rateOn(CarbonInterface|string $date): int
    {
        $date = self::day($date);
        $amount = 0;

        foreach ($this->rates as $rate) {
            if ($rate['from']->gt($date)) {
                break;
            }

            $amount = $rate['amount'];
        }

        return $amount;
    }

    /**
     * Total kewajiban dari $start s.d. $end (keduanya ikut dihitung).
     */
    public function totalBetween(CarbonInterface|string $start, CarbonInterface|string $end): int
    {
        $start = self::day($start);
        $end = self::day($end);

        if ($end->lt($start)) {
            return 0;
        }

        $total = 0;

        foreach ($this->rates as $index => $rate) {
            $next = $this->rates[$index + 1] ?? null;

            // Tarif ini berlaku dari tanggalnya sampai sehari sebelum tarif berikutnya.
            $segmentStart = $rate['from']->max($start);
            $segmentEnd = $next === null ? $end : $next['from']->subDay()->min($end);

            if ($segmentEnd->lt($segmentStart)) {
                continue;
            }

            $total += self::daysInclusive($segmentStart, $segmentEnd) * $rate['amount'];
        }

        return $total;
    }

    public static function daysInclusive(CarbonInterface $start, CarbonInterface $end): int
    {
        return $end->lt($start) ? 0 : (int) $start->diffInDays($end) + 1;
    }

    private static function day(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}
