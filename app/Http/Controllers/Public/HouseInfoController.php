<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\House;
use App\Models\Tenant;
use App\Services\Balance\DayEntry;
use App\Services\Balance\MonthlySummary;
use App\Services\BalanceService;
use App\Services\HousePinService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Cek rumah untuk warga (PRD F-12): pilih nomor rumah, masukkan PIN rumah.
 * Hanya satu rumah yang ditampilkan, dan hanya setelah PIN benar. HP yang sudah benar
 * mengingat rumah itu lewat cookie yang terikat pada hash PIN (ganti PIN = cookie lama mati).
 */
class HouseInfoController extends Controller
{
    /** Percobaan PIN: 5 kali salah per 5 menit per perumahan + IP. */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 300;

    /** Riwayat yang ditampilkan: bulan berjalan dan lima bulan sebelumnya (sejak penghuni masuk). */
    private const MONTHS_SHOWN = 6;

    public function __construct(
        private readonly TenantContext $context,
        private readonly BalanceService $balances,
        private readonly HousePinService $pins,
    ) {}

    public function show(Request $request): Response
    {
        $tenant = $this->context->require();
        $house = $request->integer('rumah') > 0 ? House::query()->find($request->integer('rumah')) : null;
        $unlocked = $house !== null && $this->unlocked($request, $tenant, $house);
        $summary = $unlocked ? $this->summary($house, $tenant) : null;

        // Rincian harian satu bulan dari pilihan dropdown. Bulan yang tidak ada di daftar memakai bulan terbaru.
        if ($summary !== null && ! $summary['kosong'] && $summary['months'] !== []) {
            $available = array_column($summary['months'], 'month');
            $bulan = $request->query('bulan');
            $bulan = is_string($bulan) && in_array($bulan, $available, true) ? $bulan : $available[0];

            $summary['bulan'] = $bulan;
            $summary['days'] = $this->days($house, $tenant, $bulan);
        }

        return Inertia::render('Public/HouseInfo', [
            'houses' => House::query()->orderBy('block')->orderBy('number')->get(['id', 'code'])
                ->map(fn (House $item) => ['id' => $item->id, 'code' => $item->code])
                ->values(),
            'selected' => $house === null ? null : [
                'id' => $house->id,
                'code' => $house->code,
                'hasPin' => $house->info_pin_hash !== null,
            ],
            'summary' => $summary,
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $tenant = $this->context->require();

        $data = $request->validate([
            'rumah' => ['required', 'integer'],
            'pin' => ['required', 'digits:'.HousePinService::LENGTH],
        ], [], ['rumah' => 'rumah', 'pin' => 'PIN']);

        $house = House::query()->find($data['rumah']);

        if ($house === null) {
            throw ValidationException::withMessages(['rumah' => 'Nomor rumah tidak ditemukan.']);
        }

        if ($house->info_pin_hash === null) {
            throw ValidationException::withMessages(['pin' => 'PIN untuk rumah ini belum dibuat. Hubungi bendahara.']);
        }

        $key = "house-pin|{$tenant->getKey()}|{$request->ip()}";

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            throw ValidationException::withMessages(['pin' => "Terlalu banyak percobaan. Coba lagi dalam {$minutes} menit."]);
        }

        if (! $this->pins->matches($house, $data['pin'])) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages(['pin' => 'PIN salah. Tanyakan ke bendahara.']);
        }

        RateLimiter::clear($key);

        return redirect(TenantUrl::route('public.info.house').'?rumah='.$house->id)
            ->withCookie($this->cookie($tenant, $house));
    }

    private function unlocked(Request $request, Tenant $tenant, House $house): bool
    {
        if ($house->info_pin_hash === null) {
            return false;
        }

        $cookie = $request->cookie($this->cookieName($tenant, $house));

        return is_string($cookie) && hash_equals($this->token($house), $cookie);
    }

    /**
     * Saldo dan riwayat rumah itu saja. Nama penghuni tidak ditampilkan.
     *
     * @return array<string, mixed>
     */
    private function summary(House $house, Tenant $tenant): array
    {
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        $occupancy = $house->occupancyOn($today);

        if ($occupancy === null) {
            return ['kosong' => true, 'code' => $house->code];
        }

        $balance = $this->balances->balance($occupancy, $today);

        // Bulan dimulai dari tanggal mulai pakai aplikasi (go-live) atau tanggal masuk penghuni, mana yang lebih baru.
        // Saldo sebelum tanggal mulai pakai sudah ikut terbawa sebagai saldo awal bulan pertama.
        $start = CarbonImmutable::parse($occupancy->starts_on)->startOfMonth();

        if ($tenant->go_live_date !== null) {
            $goLive = CarbonImmutable::parse($tenant->go_live_date)->startOfMonth();
            $start = $goLive->gt($start) ? $goLive : $start;
        }

        $months = [];
        $current = CarbonImmutable::parse($today)->startOfMonth();

        for ($month = $current; $month->gte($start); $month = $month->subMonth()) {
            $summary = $this->balances->monthlySummaryUpTo($occupancy, $month->format('Y-m'), $today);
            $months[] = $this->monthRow($month->format('Y-m'), $summary);
        }

        return [
            'kosong' => false,
            'code' => $house->code,
            'balance' => $balance->balance,
            'status' => $balance->status->value,
            'months' => $months,
        ];
    }

    /**
     * Setiap hari aktif di bulan itu: nominal setoran dan keadaannya (setor, tertutup saldo, menunggak).
     *
     * @return list<array{date: string, amount: int, status: string}>
     */
    private function days(House $house, Tenant $tenant, string $month): array
    {
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $occupancy = $house->occupancyOn($today->toDateString());

        if ($occupancy === null) {
            return [];
        }

        $from = CarbonImmutable::createFromFormat('Y-m', $month, $tenant->timezone)->startOfMonth();
        $to = $from->endOfMonth()->lt($today) ? $from->endOfMonth() : $today;

        if ($to->lt($from)) {
            return [];
        }

        $entries = $this->balances->dailyLedger($occupancy, $from->toDateString(), $to->toDateString());

        return collect($entries)
            ->filter(fn (DayEntry $entry) => $entry->active)
            ->map(fn (DayEntry $entry) => [
                'date' => $entry->date->toDateString(),
                'amount' => $entry->contributed,
                'status' => $entry->status->value,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{month: string, closing: int, status: string, paid_days: int, arrears_days: int}
     */
    private function monthRow(string $month, MonthlySummary $summary): array
    {
        return [
            'month' => $month,
            'closing' => $summary->closingBalance,
            'status' => $summary->status->value,
            'paid_days' => $summary->paidDays,
            'arrears_days' => $summary->arrearsDays,
        ];
    }

    private function cookie(Tenant $tenant, House $house): Cookie
    {
        return cookie($this->cookieName($tenant, $house), $this->token($house), 30 * 24 * 60, '/'.$tenant->slug, null, null, true, false, 'lax');
    }

    private function cookieName(Tenant $tenant, House $house): string
    {
        return 'guyub_house_'.$tenant->getKey().'_'.$house->getKey();
    }

    /**
     * Isi cookie diturunkan dari hash PIN, jadi mengganti PIN otomatis membatalkan cookie lama.
     */
    private function token(House $house): string
    {
        return hash('sha256', (string) $house->info_pin_hash);
    }
}
