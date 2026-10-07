<?php

namespace Tests\Feature\Report;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\BookClosingService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ResidentReportTest extends TestCase
{
    use RefreshDatabase;

    private const RESIDENTS = '/griya-demo/laporan/penghuni';

    private const DAILY = '/griya-demo/laporan/harian';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private DuesType $jimpitan;

    private PatrolGroup $group;

    /** @var array<string, House> */
    private array $houses = [];

    /** @var array<string, Occupancy> */
    private array $occupancies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 5 Desember 2026; mulai pakai 1 November; tarif Rp 500.
        $this->travelTo(now()->parse('2026-12-05 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-11-01']);
            $this->group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-11-01', 'ends_on' => '2026-12-31']), 'period')->numbered(1, 1)->create();
            PatrolMember::factory()->create(['patrol_group_id' => $this->group->id, 'name' => 'Pak Anwar']);

            // A-07 Bu Rina: penuh November (kewajiban 15.000), saldo awal +1.000.
            $this->occupy('A', '07', 'Bu Rina', '2026-11-01', opening: 1000, note: 'Titipan');
            // A-08 Pak Telat: penuh November, tidak pernah setor.
            $this->occupy('A', '08', 'Pak Telat', '2026-11-01');
            // B-01 Pak Baru: masuk 21 Nov (10 hari = 5.000).
            $this->occupy('B', '01', 'Pak Baru', '2026-11-21');
            // B-02: Bu Lama sampai 10 Nov, lalu Pak Ganti mulai 16 Nov.
            $this->occupy('B', '02', 'Bu Lama', '2026-11-01', '2026-11-10');
            $this->occupy('B', '02', 'Pak Ganti', '2026-11-16');
            // C-01: tidak pernah dihuni.
            $this->houses['C-01'] = House::factory()->create(['block' => 'C', 'number' => '01']);

            // Malam November: 3 Nov & 10 Nov ada setoran; 12 Nov tidak ada ronda; 20 Nov terlewat; lainnya sesi kosong.
            foreach (range(1, 30) as $day) {
                $date = sprintf('2026-11-%02d', $day);

                match (true) {
                    $day === 3 => $this->night($date, ['Bu Rina' => 10000, 'Pak Telat' => 0, 'Bu Lama' => 3000], received: 13000),
                    $day === 10 => $this->night($date, ['Bu Rina' => 2000, 'Bu Lama' => 1000], received: 2500, note: 'Receh tercecer'),
                    $day === 12 => PatrolSession::factory()->noSession('Hujan deras')->create(['date' => $date]),
                    $day === 20 => null,
                    default => $this->night($date, []),
                };
            }

            // Setoran langsung Pak Baru 25 Nov.
            Contribution::factory()->forOccupancy($this->occupancies['Pak Baru'])->for($this->jimpitan, 'duesType')->create(['date' => '2026-11-25', 'amount' => 6000]);
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function occupy(string $block, string $number, string $name, string $from, ?string $to = null, int $opening = 0, ?string $note = null): void
    {
        $code = "{$block}-{$number}";
        $this->houses[$code] ??= House::factory()->create(['block' => $block, 'number' => $number]);
        $this->occupancies[$name] = Occupancy::factory()->for($this->houses[$code])->between($from, $to)->create(['resident_name' => $name, 'opening_balance' => $opening, 'opening_note' => $note]);
    }

    /**
     * @param  array<string, int>  $records
     */
    private function night(string $date, array $records, ?int $received = null, ?string $note = null): PatrolSession
    {
        $total = array_sum($records);
        $received ??= $total;
        $session = PatrolSession::factory()->create([
            'date' => $date, 'patrol_group_id' => $this->group->id, 'status' => PatrolSessionStatus::Confirmed,
            'recorded_total' => $total, 'received_amount' => $received, 'difference' => $received - $total, 'difference_note' => $note,
        ]);
        $session->attendees()->attach(PatrolMember::query()->first());

        foreach ($records as $name => $amount) {
            Contribution::factory()->forOccupancy($this->occupancies[$name])->for($this->jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);
        }

        if ($received > 0) {
            CashTransaction::factory()->create(['date' => $date, 'direction' => CashDirection::In, 'kind' => CashKind::PatrolDeposit, 'amount' => $received, 'patrol_session_id' => $session->id]);
        }

        return $session;
    }

    // F09-06
    public function test_resident_recap_has_one_row_per_resident_with_the_seven_columns_and_a_total(): void
    {
        $this->get(self::RESIDENTS.'/2026-11')->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Residents')
            ->where('report.month', '2026-11')
            ->where('report.blocks', ['A', 'B'])
            ->where('report.block', null)
            // Lima penghuni (B-02 dua kali); rumah yang tidak pernah dihuni tidak ikut.
            ->has('report.rows', 5)
            ->where('report.rows.0', [
                'house_id' => $this->houses['A-07']->id, 'house' => 'A-07', 'block' => 'A', 'resident' => 'Bu Rina',
                'opening_balance' => 1000, 'contributed' => 12000, 'obligation' => 15000, 'closing_balance' => -2000,
                'status' => 'arrears', 'paid_days' => 2, 'covered_days' => 24, 'arrears_days' => 4,
            ])
            ->where('report.rows.1.resident', 'Pak Telat')
            ->where('report.rows.1.contributed', 0)
            ->where('report.rows.1.closing_balance', -15000)
            ->where('report.rows.1.paid_days', 0)
            ->where('report.rows.1.arrears_days', 30)
            ->where('report.rows.2.resident', 'Pak Baru')
            ->where('report.rows.2.obligation', 5000)
            ->where('report.rows.2.closing_balance', 1000)
            ->where('report.rows.3.resident', 'Bu Lama')
            ->where('report.rows.3.obligation', 5000)
            ->where('report.rows.3.closing_balance', -1000)
            ->where('report.rows.4.resident', 'Pak Ganti')
            ->where('report.rows.4.obligation', 7500)
            ->where('months', ['2026-12', '2026-11']));
    }

    // F09-07
    public function test_total_row_equals_the_sum_of_every_column(): void
    {
        $report = $this->get(self::RESIDENTS.'/2026-11')->viewData('page')['props']['report'];

        foreach (['opening_balance', 'contributed', 'obligation', 'closing_balance', 'paid_days', 'covered_days', 'arrears_days'] as $column) {
            $this->assertSame(array_sum(array_column($report['rows'], $column)), $report['totals'][$column], $column);
        }

        $this->assertSame(22000, $report['totals']['contributed']);
        $this->assertSame(47500, $report['totals']['obligation']);
        $this->assertSame(1000, $report['totals']['opening_balance']);
        $this->assertSame(-24500, $report['totals']['closing_balance']);
        $this->assertSame($report['totals']['closing_balance'], $report['totals']['opening_balance'] + $report['totals']['contributed'] - $report['totals']['obligation']);
    }

    // F09-08
    public function test_house_detail_shows_daily_breakdown_with_the_right_classification(): void
    {
        $this->get(self::RESIDENTS."/2026-11/rumah/{$this->houses['A-07']->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Reports/ResidentDetail')
            ->where('report.house.code', 'A-07')
            ->has('report.residents', 1)
            ->where('report.residents.0.resident', 'Bu Rina')
            ->where('report.residents.0.summary.opening_balance', 1000)
            ->where('report.residents.0.summary.closing_balance', -2000)
            ->has('report.residents.0.days', 30)
            // 1 Nov: tanpa setoran, saldo 1.000 − 500 = 500 → tertutup saldo.
            ->where('report.residents.0.days.0', ['date' => '2026-11-01', 'active' => true, 'obligation' => 500, 'contributed' => 0, 'balance_after' => 500, 'status' => 'covered'])
            // 2 Nov: saldo 0 → masih tertutup.
            ->where('report.residents.0.days.1.status', 'covered')
            ->where('report.residents.0.days.1.balance_after', 0)
            // 3 Nov: setor 10.000.
            ->where('report.residents.0.days.2', ['date' => '2026-11-03', 'active' => true, 'obligation' => 500, 'contributed' => 10000, 'balance_after' => 9500, 'status' => 'paid'])
            // 27 Nov: saldo habis → menunggak.
            ->where('report.residents.0.days.26.status', 'arrears')
            ->where('report.residents.0.days.26.balance_after', -500)
            ->where('report.residents.0.days.29.balance_after', -2000));

        // Rumah yang berganti penghuni di tengah bulan: dua bagian, hari di luar masa tinggal "tidak aktif".
        $this->get(self::RESIDENTS."/2026-11/rumah/{$this->houses['B-02']->id}")->assertInertia(fn (Assert $page) => $page
            ->has('report.residents', 2)
            ->where('report.residents.0.resident', 'Bu Lama')
            ->where('report.residents.0.ends_on', '2026-11-10')
            ->where('report.residents.0.summary.active_days', 10)
            ->where('report.residents.0.days.10.status', 'inactive')
            ->where('report.residents.0.days.10.obligation', 0)
            ->where('report.residents.1.resident', 'Pak Ganti')
            ->where('report.residents.1.days.0.status', 'inactive')
            ->where('report.residents.1.summary.active_days', 15));

        // Rumah tak berpenghuni: kosong, bukan galat. Rumah perumahan lain: 404.
        $this->get(self::RESIDENTS."/2026-11/rumah/{$this->houses['C-01']->id}")->assertInertia(fn (Assert $page) => $page->where('report.residents', []));
        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => House::factory()->create());
        $this->get(self::RESIDENTS."/2026-11/rumah/{$foreign->id}")->assertNotFound();
    }

    // F09-09
    public function test_daily_recap_shows_total_group_and_difference_per_night(): void
    {
        $this->get(self::DAILY.'/2026-11')->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Daily')
            ->has('report.rows', 30)
            ->where('report.rows.2.date', '2026-11-03')
            ->where('report.rows.2.status', 'confirmed')
            ->where('report.rows.2.group', 'Kelompok 1')
            ->where('report.rows.2.attendees', ['Pak Anwar'])
            ->where('report.rows.2.houses_paid', 2)
            ->where('report.rows.2.recorded', 13000)
            ->where('report.rows.2.received', 13000)
            ->where('report.rows.2.difference', 0)
            ->where('report.rows.9.recorded', 3000)
            ->where('report.rows.9.received', 2500)
            ->where('report.rows.9.difference', -500)
            ->where('report.rows.9.difference_note', 'Receh tercecer')
            // Tidak ada ronda dan malam terlewat.
            ->where('report.rows.11.status', 'no_session')
            ->where('report.rows.11.reason', 'Hujan deras')
            ->where('report.rows.11.session_id', null)
            ->where('report.rows.11.received', null)
            ->where('report.rows.19.status', 'none')
            ->where('report.rows.19.group', null)
            ->where('report.totals', ['nights' => 28, 'recorded' => 16000, 'received' => 15500, 'difference' => -500]));
    }

    // F09-10
    public function test_month_and_block_filters_and_empty_months(): void
    {
        $this->get(self::RESIDENTS.'/2026-11?blok=B')->assertInertia(fn (Assert $page) => $page
            ->where('report.block', 'B')
            ->has('report.rows', 3)
            ->where('report.rows.0.house', 'B-01')
            ->where('report.totals.contributed', 10000)
            ->where('report.totals.obligation', 17500));

        // Blok yang tidak ada diabaikan.
        $this->get(self::RESIDENTS.'/2026-11?blok=Z')->assertInertia(fn (Assert $page) => $page->where('report.block', null)->has('report.rows', 5));

        // Desember (berjalan, hari ke-5): dihitung sampai hari ini; Bu Lama sudah keluar.
        $this->get(self::RESIDENTS.'/2026-12')->assertInertia(fn (Assert $page) => $page
            ->has('report.rows', 4)
            ->where('report.rows.0.resident', 'Bu Rina')
            ->where('report.rows.0.opening_balance', -2000)
            ->where('report.rows.0.obligation', 2500)
            ->where('report.rows.0.closing_balance', -4500));
        $this->get(self::DAILY.'/2026-12')->assertInertia(fn (Assert $page) => $page
            // Sampai malam ini (5 Des pukul 10.00 masih malam 4 Des).
            ->has('report.rows', 4)
            ->where('report.rows.3.date', '2026-12-04')
            ->where('report.rows.3.tonight', true)
            ->where('report.totals.nights', 0));

        // Bulan tanpa penghuni: empty state, bukan galat.
        $this->inTenant(function (): void {
            Contribution::query()->delete();
            Occupancy::query()->delete();
        });
        $this->get(self::RESIDENTS.'/2026-11')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('report.rows', [])
            ->where('report.blocks', [])
            ->where('report.totals.contributed', 0));

        // Di luar pembukuan: 404.
        foreach ([self::RESIDENTS.'/2026-10', self::RESIDENTS.'/2027-01', self::DAILY.'/2026-10', self::DAILY.'/ngawur'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    // F07-20b
    public function test_recap_numbers_are_identical_to_the_balance_service(): void
    {
        $rows = collect($this->get(self::RESIDENTS.'/2026-11')->viewData('page')['props']['report']['rows']);
        $service = $this->app->make(BalanceService::class);

        foreach ($this->occupancies as $name => $occupancy) {
            $row = $rows->firstWhere('resident', $name);
            $asOf = $occupancy->ends_on?->toDateString() ?? '2026-11-30';
            $summary = $this->inTenant(fn () => $service->monthlySummary($occupancy, '2026-11'));

            $this->assertSame($this->inTenant(fn () => $service->balance($occupancy, min($asOf, '2026-11-30'))->balance), $row['closing_balance'], $name);
            $this->assertSame($summary->openingBalance, $row['opening_balance'], $name);
            $this->assertSame($summary->contributed, $row['contributed'], $name);
            $this->assertSame($summary->obligation, $row['obligation'], $name);
            $this->assertSame([$summary->paidDays, $summary->coveredDays, $summary->arrearsDays], [$row['paid_days'], $row['covered_days'], $row['arrears_days']], $name);
        }

        // Sama juga dengan tab Warga bendahara untuk bulan berjalan.
        $december = collect($this->get(self::RESIDENTS.'/2026-12')->viewData('page')['props']['report']['rows']);
        $warga = collect($this->get('/griya-demo/bendahara/warga')->viewData('page')['props']['houses']);
        $this->assertSame($warga->firstWhere('code', 'A-07')['balance'], $december->firstWhere('house', 'A-07')['closing_balance']);
        $this->assertSame($warga->firstWhere('code', 'B-01')['balance'], $december->firstWhere('house', 'B-01')['closing_balance']);
    }

    public function test_closed_month_reads_resident_rows_from_the_snapshot(): void
    {
        // 20 Nov diberi keterangan supaya buku bisa ditutup.
        $this->inTenant(fn () => PatrolSession::factory()->noSession('Lupa dicatat')->create(['date' => '2026-11-20']));
        $live = $this->get(self::RESIDENTS.'/2026-11')->viewData('page')['props']['report'];

        $this->inTenant(fn () => $this->app->make(BookClosingService::class)->close('2026-11', $this->treasurer));
        $closed = $this->get(self::RESIDENTS.'/2026-11')->viewData('page')['props']['report'];

        $this->assertTrue($closed['closing']['from_snapshot']);
        // Potret disimpan sebagai JSON, yang tidak menjamin urutan kunci: dibandingkan tanpa urutan.
        $this->assertEquals($live['rows'], $closed['rows']);
        $this->assertSame($live['totals'], $closed['totals']);

        // Filter blok tetap bekerja di atas potret.
        $this->get(self::RESIDENTS.'/2026-11?blok=A')->assertInertia(fn (Assert $page) => $page->has('report.rows', 2)->where('report.blocks', ['A', 'B']));
    }

    public function test_reports_are_for_treasurer_and_admin_only(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());
        $this->get(self::RESIDENTS.'/2026-11')->assertOk();
        $this->get(self::DAILY.'/2026-11')->assertOk();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get(self::RESIDENTS.'/2026-11')->assertRedirect('/griya-demo/login');
        $this->get(self::DAILY.'/2026-11')->assertRedirect('/griya-demo/login');
        $this->get(self::RESIDENTS."/2026-11/rumah/{$this->houses['A-07']->id}")->assertRedirect('/griya-demo/login');
    }
}
