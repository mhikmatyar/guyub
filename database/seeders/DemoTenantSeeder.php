<?php

namespace Database\Seeders;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\ContributionSource;
use App\Enums\DuesPeriod;
use App\Enums\PatrolSessionStatus;
use App\Enums\Role;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Loan;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\PolicyNote;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Perumahan contoh "Griya Demo": 100 rumah, 7 kelompok ronda, dan data September 2026.
 *
 *   php artisan db:seed --class=DemoTenantSeeder
 *
 * Aman dijalankan berulang: bila perumahan demo sudah ada, seeder tidak mengubah apa pun.
 * Angka dibuat deterministik (tanpa acak sungguhan) supaya bisa diuji.
 */
class DemoTenantSeeder extends Seeder
{
    public const BLOCKS = ['A', 'B', 'C', 'D', 'E'];

    public const HOUSES_PER_BLOCK = 20;

    public const MEMBERS_PER_GROUP = 8;

    public const OPENING_CASH = 2350000;

    private const MONTH_START = '2026-09-01';

    private const MONTH_END = '2026-09-30';

    /** Malam tanpa ronda (tetap ada kewajiban). */
    private const NO_SESSION_DATE = '2026-09-12';

    /** Sesi yang uang fisiknya kurang Rp500 dari catatan. */
    private const DIFFERENCE_DATE = '2026-09-18';

    /** Rumah kosong sepanjang September. */
    private const VACANT_CODES = ['E-17', 'E-18', 'E-19', 'E-20'];

    /** Rumah yang berganti penghuni: lama keluar 15/09, baru masuk 20/09. */
    private const TURNOVER_CODE = 'C-05';

    private const FIRST_NAMES = [
        'Agus', 'Budi', 'Cahyo', 'Dedi', 'Eko', 'Fajar', 'Gunawan', 'Hadi', 'Imam', 'Joko',
        'Kurniawan', 'Lukman', 'Mulyono', 'Nugroho', 'Oki', 'Purnomo', 'Rahmat', 'Slamet', 'Teguh', 'Wahyu',
    ];

    private const LAST_NAMES = ['Santoso', 'Wibowo', 'Prasetyo', 'Hidayat', 'Saputra', 'Setiawan', 'Susanto'];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoTenantSeeder tidak boleh dijalankan di environment production.');
        }

        $slug = config('guyub.demo.slug');

        if (Tenant::query()->where('slug', $slug)->exists()) {
            $this->command?->warn("Perumahan demo [{$slug}] sudah ada; seeder dilewati.");

            return;
        }

        DB::transaction(function () use ($slug): void {
            $tenant = Tenant::query()->create([
                'name' => 'Griya Demo',
                'slug' => $slug,
                'go_live_date' => self::MONTH_START,
                'timezone' => 'Asia/Jakarta',
                'settings' => ['quick_amounts' => [500, 1000, 2000, 5000]],
            ]);

            app(TenantContext::class)->run($tenant, function (): void {
                [, $treasurer] = $this->seedUsers();
                $jimpitan = $this->seedDues();
                $categories = $this->seedCategories();
                $occupancies = $this->seedHouses();
                $groups = $this->seedPatrolGroups();

                $this->seedCash($categories, $treasurer);
                $this->seedSeptember($occupancies, $groups, $jimpitan, $treasurer);
                $this->seedDirectDeposit($occupancies, $jimpitan, $treasurer);
            });
        });

        $this->command?->info("Perumahan demo [{$slug}] dibuat. PIN akun demo ada di konfigurasi guyub.demo.pin (DEMO_PIN).");
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function seedUsers(): array
    {
        $pin = (string) config('guyub.demo.pin');

        $admin = User::query()->create([
            'name' => 'Pak Admin Demo',
            'phone' => '081200000001',
            'pin_hash' => $pin,
            'roles' => [Role::Admin->value],
        ]);

        $treasurer = User::query()->create([
            'name' => 'Pak Bendahara Demo',
            'phone' => '081200000002',
            'pin_hash' => $pin,
            'roles' => [Role::Treasurer->value],
        ]);

        return [$admin, $treasurer];
    }

    private function seedDues(): DuesType
    {
        $jimpitan = DuesType::query()->create([
            'code' => DuesType::JIMPITAN,
            'name' => 'Jimpitan',
            'period' => DuesPeriod::Daily,
            'is_active' => true,
        ]);

        DuesRate::query()->create([
            'dues_type_id' => $jimpitan->id,
            'amount' => 500,
            'effective_from' => self::MONTH_START,
        ]);

        return $jimpitan;
    }

    /**
     * @return Collection<string, ExpenseCategory> dengan kunci nama kategori
     */
    private function seedCategories(): Collection
    {
        return Collection::make(ExpenseCategory::DEFAULTS)
            ->mapWithKeys(fn (string $name, int $index) => [
                $name => ExpenseCategory::query()->create(['name' => $name, 'sort' => $index + 1]),
            ]);
    }

    /**
     * 100 rumah (blok A–E × 20). Mengembalikan periode penghunian yang aktif di bulan September.
     *
     * @return Collection<int, Occupancy>
     */
    private function seedHouses(): Collection
    {
        $occupancies = new Collection;
        $index = 0;

        foreach (self::BLOCKS as $block) {
            foreach (range(1, self::HOUSES_PER_BLOCK) as $number) {
                $house = House::query()->create([
                    'block' => $block,
                    'number' => str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                ]);
                $index++;

                if (in_array($house->code, self::VACANT_CODES, true)) {
                    continue;
                }

                if ($house->code === self::TURNOVER_CODE) {
                    $occupancies->push($this->occupancy($house, $index, '2026-01-01', '2026-09-15'));
                    $occupancies->push($this->occupancy($house, $index + 500, '2026-09-20'));

                    continue;
                }

                $occupancies->push($this->occupancy($house, $index, '2026-01-01', null, match ($house->code) {
                    'A-03' => [10000, 'Titip sebelum mulai pakai aplikasi'],
                    'B-11' => [-5000, 'Tunggakan lama, disepakati rapat warga'],
                    default => [0, null],
                }));
            }
        }

        return $occupancies;
    }

    /**
     * @param  array{0: int, 1: ?string}  $opening
     */
    private function occupancy(House $house, int $index, string $startsOn, ?string $endsOn = null, array $opening = [0, null]): Occupancy
    {
        return Occupancy::query()->create([
            'house_id' => $house->id,
            'resident_name' => $this->personName($index),
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'opening_balance' => $opening[0],
            'opening_note' => $opening[1],
        ]);
    }

    /**
     * 7 kelompok (satu per hari) dalam periode Sep–Des 2026, masing-masing 8 anggota.
     *
     * @return Collection<int, PatrolGroup> dengan kunci weekday (0 = Minggu .. 6 = Sabtu)
     */
    private function seedPatrolGroups(): Collection
    {
        $period = PatrolPeriod::query()->create([
            'starts_on' => self::MONTH_START,
            'ends_on' => '2026-12-31',
            'is_active' => true,
        ]);

        $groups = new Collection;

        foreach (range(1, 7) as $number) {
            // Kelompok 1 = Senin, ..., Kelompok 6 = Sabtu, Kelompok 7 = Minggu.
            $weekday = $number % 7;

            $group = PatrolGroup::query()->create([
                'patrol_period_id' => $period->id,
                'number' => $number,
                'weekday' => $weekday,
                'pin_hash' => (string) config('guyub.demo.pin'),
                'display_name' => 'Kelompok '.$number,
            ]);

            foreach (range(1, self::MEMBERS_PER_GROUP) as $position) {
                PatrolMember::query()->create([
                    'patrol_group_id' => $group->id,
                    'name' => $this->personName($number * 31 + $position * 7),
                ]);
            }

            $groups->put($weekday, $group);
        }

        return $groups;
    }

    /**
     * Saldo kas awal, pengeluaran September, pinjaman berjalan, dan catatan kebijakan.
     *
     * @param  Collection<string, ExpenseCategory>  $categories
     */
    private function seedCash(Collection $categories, User $treasurer): void
    {
        CashTransaction::query()->create([
            'date' => self::MONTH_START,
            'direction' => CashDirection::In,
            'amount' => self::OPENING_CASH,
            'kind' => CashKind::OpeningBalance,
            'description' => 'Saldo awal kas jimpitan',
            'recorded_by' => $treasurer->id,
        ]);

        $expenses = [
            ['2026-09-07', 'Pembangunan fasum', 800000, 'Beli semen dan pasir untuk pos ronda'],
            ['2026-09-14', 'Konsumsi ronda', 150000, 'Kopi, gula, dan camilan ronda'],
            ['2026-09-21', 'Lainnya', 50000, 'Fotokopi laporan untuk rapat warga'],
        ];

        foreach ($expenses as [$date, $category, $amount, $description]) {
            CashTransaction::query()->create([
                'date' => $date,
                'direction' => CashDirection::Out,
                'amount' => $amount,
                'kind' => CashKind::Expense,
                'expense_category_id' => $categories[$category]->id,
                'description' => $description,
                'recorded_by' => $treasurer->id,
            ]);
        }

        // Utang lama: dibayarkan langsung oleh Kas Bapak-bapak, jadi tidak pernah masuk kas jimpitan.
        Loan::query()->create([
            'lender_name' => 'Kas Bapak-bapak',
            'purpose' => 'Pembangunan gapura',
            'purpose_category_id' => $categories['Pembangunan fasum']->id,
            'principal' => 1500000,
            'borrowed_on' => '2026-08-01',
            'disbursed_to_cash' => false,
            'note' => 'Saldo awal pinjaman saat mulai memakai aplikasi.',
        ]);

        PolicyNote::query()->create([
            'body' => 'Mulai Okt 2026, sekitar 80% jimpitan dipakai untuk pembangunan fasum sesuai rapat warga.',
            'effective_from' => '2026-10-01',
        ]);
    }

    /**
     * Sesi ronda tiap malam di bulan September beserta setoran per rumah.
     *
     * @param  Collection<int, Occupancy>  $occupancies
     * @param  Collection<int, PatrolGroup>  $groups
     */
    private function seedSeptember(Collection $occupancies, Collection $groups, DuesType $jimpitan, User $treasurer): void
    {
        $members = PatrolMember::query()->orderBy('id')->get()->groupBy('patrol_group_id');
        $end = CarbonImmutable::parse(self::MONTH_END);

        for ($date = CarbonImmutable::parse(self::MONTH_START); $date->lte($end); $date = $date->addDay()) {
            $day = $date->toDateString();

            if ($day === self::NO_SESSION_DATE) {
                PatrolSession::query()->create([
                    'date' => $day,
                    'patrol_group_id' => null,
                    'status' => PatrolSessionStatus::NoSession,
                    'no_session_reason' => 'Hujan deras sepanjang malam',
                ]);

                continue;
            }

            $group = $groups[$date->dayOfWeek];
            $session = PatrolSession::query()->create([
                'date' => $day,
                'patrol_group_id' => $group->id,
                'status' => PatrolSessionStatus::Open,
            ]);

            // Dua atau tiga anggota hadir, bergiliran.
            $attending = $members[$group->id]->slice($date->day % 5, 2 + $date->day % 2);
            $session->attendees()->attach($attending->pluck('id'));

            $rows = [];
            $recorded = 0;
            $timestamp = $date->setTime(22, 30)->toDateTimeString();

            foreach ($occupancies as $occupancy) {
                if (! $occupancy->isActiveOn($date)) {
                    continue;
                }

                $amount = $this->amountFor($occupancy->house_id, $date->day);
                $recorded += $amount;

                $rows[] = [
                    'tenant_id' => $occupancy->tenant_id,
                    'occupancy_id' => $occupancy->id,
                    'house_id' => $occupancy->house_id,
                    'dues_type_id' => $jimpitan->id,
                    'date' => $day,
                    'amount' => $amount,
                    'source' => ContributionSource::Patrol->value,
                    'patrol_session_id' => $session->id,
                    'recorded_by_type' => $group->getMorphClass(),
                    'recorded_by_id' => $group->id,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }

            // Sisip massal (tanpa event model): tenant_id sudah diisi manual di atas.
            Contribution::query()->insert($rows);

            $difference = $day === self::DIFFERENCE_DATE ? -500 : 0;
            $received = $recorded + $difference;
            $confirmedAt = $date->addDay()->setTime(7, 0);

            $deposit = CashTransaction::query()->create([
                'date' => $day,
                'direction' => CashDirection::In,
                'amount' => $received,
                'kind' => CashKind::PatrolDeposit,
                'patrol_session_id' => $session->id,
                'description' => 'Jimpitan '.$group->display_name,
                'recorded_by' => $treasurer->id,
            ]);

            $session->update([
                'status' => PatrolSessionStatus::Confirmed,
                'recorded_total' => $recorded,
                'received_amount' => $received,
                'difference' => $difference,
                'difference_note' => $difference === 0 ? null : 'Uang fisik kurang Rp500, kemungkinan terselip',
                'submitted_at' => $date->setTime(23, 15),
                'confirmed_by' => $treasurer->id,
                'confirmed_at' => $confirmedAt,
                'cash_transaction_id' => $deposit->id,
            ]);
        }
    }

    /**
     * Satu warga titip Rp15.000 langsung ke bendahara sebelum mudik.
     *
     * @param  Collection<int, Occupancy>  $occupancies
     */
    private function seedDirectDeposit(Collection $occupancies, DuesType $jimpitan, User $treasurer): void
    {
        $houseId = House::query()->where('code', 'D-08')->value('id');
        $occupancy = $occupancies->firstWhere('house_id', $houseId);

        $contribution = new Contribution([
            'occupancy_id' => $occupancy->id,
            'house_id' => $occupancy->house_id,
            'dues_type_id' => $jimpitan->id,
            'date' => '2026-09-10',
            'amount' => 15000,
            'source' => ContributionSource::Direct,
            'note' => 'Titip sebelum mudik',
        ]);
        $contribution->recordedBy()->associate($treasurer);
        $contribution->save();

        CashTransaction::query()->create([
            'date' => '2026-09-10',
            'direction' => CashDirection::In,
            'amount' => 15000,
            'kind' => CashKind::DirectDeposit,
            'contribution_id' => $contribution->id,
            'description' => 'Setoran langsung D-08 (titip sebelum mudik)',
            'recorded_by' => $treasurer->id,
        ]);
    }

    /**
     * Nominal jimpitan satu rumah pada satu malam. Deterministik: pola bergantung
     * pada rumah dan tanggal, sehingga ada rumah rajin, rumah yang sering kosong,
     * rumah yang bayar sekaligus, dan rumah yang menunggak.
     */
    private function amountFor(int $houseId, int $day): int
    {
        return match ($houseId % 10) {
            // Tidak pernah setor: menunggak penuh.
            0 => 0,
            // Bayar sekaligus di awal bulan, lalu kosong (tertutup saldo).
            1 => $day === 1 ? 15000 : 0,
            // Seminggu sekali Rp5.000 (lebih bayar).
            2 => $day % 7 === 1 ? 5000 : 0,
            // Rapel di tengah bulan, lalu rutin.
            3 => match (true) {
                $day < 15 => 0,
                $day === 15 => 7500,
                default => 500,
            },
            // Selang-seling Rp1.000.
            4 => $day % 2 === 0 ? 1000 : 0,
            // Sering lupa: setor 2 dari 3 malam.
            5 => $day % 3 === 0 ? 0 : 500,
            // Rajin Rp500 tiap malam; uang malam tanpa ronda (12/09) ikut terambil di malam berikutnya.
            default => $day === 13 ? 1000 : 500,
        };
    }

    private function personName(int $index): string
    {
        return 'Pak '
            .self::FIRST_NAMES[$index % count(self::FIRST_NAMES)].' '
            .self::LAST_NAMES[intdiv($index, count(self::FIRST_NAMES)) % count(self::LAST_NAMES)];
    }
}
