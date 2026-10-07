<?php

namespace Tests\Feature\Treasurer;

use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ResidentTest extends TestCase
{
    use RefreshDatabase;

    private const RESIDENTS = '/griya-demo/bendahara/warga';

    private Tenant $tenant;

    private TenantContext $context;

    private DuesType $jimpitan;

    /** @var array<string, House> */
    private array $houses = [];

    /** @var array<string, Occupancy> */
    private array $occupancies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Hari ke-10 Oktober; tarif Rp 500 per hari sejak mulai pakai 1 Sep.
        $this->travelTo(now()->parse('2026-10-10 09:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-09-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            DuesRate::factory()->for($this->jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-09-01']);

            // A-07 Bu Rina: masuk 1 Okt, belum pernah setor → menunggak 10 hari = −5.000.
            $this->occupy('A', '07', 'Bu Rina', '2026-10-01', phone: '081234567890');
            // A-08 Pak Lunas: masuk 1 Okt, setor 5.000 pada 3 Okt → lunas.
            $this->occupy('A', '08', 'Pak Lunas', '2026-10-01');
            $this->pay('A-08', '2026-10-03', 5000);
            // A-10 Pak Lebih: masuk 1 Sep (30 + 10 hari = 20.000), setor 15.000 + 8.000 → +3.000.
            $this->occupy('A', '10', 'Pak Lebih', '2026-09-01');
            $this->pay('A-10', '2026-09-05', 15000);
            $this->pay('A-10', '2026-10-02', 8000);
            // B-01 Pak Awal: masuk 5 Okt (6 hari = 3.000), saldo awal −2.000, wadah kosong (0) pada 6 Okt → −5.000.
            $this->occupy('B', '01', 'Pak Awal', '2026-10-05', opening: -2000, note: 'Tunggakan lama');
            $this->pay('B-01', '2026-10-06', 0);
            // B-02: Bu Lama tinggal 1–20 Sep (setor 12.000 → +2.000), lalu kosong.
            $this->occupy('B', '02', 'Bu Lama', '2026-09-01', '2026-09-20');
            $this->pay('B-02', '2026-09-02', 12000);
            // B-03: belum pernah dihuni.
            $this->houses['B-03'] = House::factory()->create(['block' => 'B', 'number' => '03']);
        });

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function occupy(string $block, string $number, string $name, string $from, ?string $to = null, int $opening = 0, ?string $note = null, ?string $phone = null): Occupancy
    {
        $code = "{$block}-{$number}";
        $this->houses[$code] ??= House::factory()->create(['block' => $block, 'number' => $number]);

        return $this->occupancies[$name] = Occupancy::factory()->for($this->houses[$code])->between($from, $to)
            ->create(['resident_name' => $name, 'opening_balance' => $opening, 'opening_note' => $note, 'phone' => $phone]);
    }

    private function pay(string $code, string $date, int $amount): void
    {
        $occupancy = Occupancy::query()->where('house_id', $this->houses[$code]->id)->activeOn($date)->firstOrFail();
        Contribution::factory()->forOccupancy($occupancy)->for($this->jimpitan, 'duesType')->create(['date' => $date, 'amount' => $amount]);
    }

    private function serviceBalance(string $name, string $asOf = '2026-10-10'): int
    {
        return $this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($this->occupancies[$name], $asOf)->balance);
    }

    // F07-18
    public function test_list_shows_every_house_with_its_balance_badge(): void
    {
        $this->get(self::RESIDENTS)->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Residents/Index')
            ->where('asOf', '2026-10-10')
            ->where('counts', ['occupied' => 4, 'arrears' => 2, 'overpaid' => 1, 'settled' => 1, 'vacant' => 2])
            ->where('blocks', ['A', 'B'])
            ->where('filters', ['status' => null, 'blok' => null])
            ->has('houses', 6)
            ->where('houses.0', [
                'id' => $this->houses['A-07']->id, 'code' => 'A-07', 'block' => 'A', 'resident' => 'Bu Rina',
                'balance' => -5000, 'status' => 'arrears', 'last_paid_on' => null, 'arrears_nights' => 10, 'vacant_since' => null,
            ])
            ->where('houses.1.resident', 'Pak Lunas')
            ->where('houses.1.balance', 0)
            ->where('houses.1.status', 'settled')
            ->where('houses.1.last_paid_on', '2026-10-03')
            ->where('houses.2.resident', 'Pak Lebih')
            ->where('houses.2.balance', 3000)
            ->where('houses.2.status', 'overpaid')
            ->where('houses.2.last_paid_on', '2026-10-02')
            ->where('houses.2.arrears_nights', 0)
            // Catatan wadah kosong (0) bukan "setor terakhir".
            ->where('houses.3.resident', 'Pak Awal')
            ->where('houses.3.balance', -5000)
            ->where('houses.3.last_paid_on', null)
            // Rumah tak dihuni di akhir.
            ->where('houses.4.code', 'B-02')
            ->where('houses.4.status', 'vacant')
            ->where('houses.4.resident', null)
            ->where('houses.4.balance', null)
            ->where('houses.4.vacant_since', '2026-09-21')
            ->where('houses.5.code', 'B-03')
            ->where('houses.5.vacant_since', null));
    }

    // F07-18
    public function test_status_and_block_filters_work_together(): void
    {
        $this->get(self::RESIDENTS.'?status=arrears')->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['status' => 'arrears', 'blok' => null])
            ->has('houses', 2)
            ->where('houses.0.code', 'A-07')
            ->where('houses.1.code', 'B-01')
            // Hitungan chip tidak ikut menyempit oleh filter status.
            ->where('counts.occupied', 4));

        $this->get(self::RESIDENTS.'?status=arrears&blok=B')->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['status' => 'arrears', 'blok' => 'B'])
            ->has('houses', 1)
            ->where('houses.0.code', 'B-01')
            // Hitungan chip mengikuti blok yang dipilih.
            ->where('counts', ['occupied' => 1, 'arrears' => 1, 'overpaid' => 0, 'settled' => 0, 'vacant' => 2]));

        $this->get(self::RESIDENTS.'?blok=A')->assertInertia(fn (Assert $page) => $page->has('houses', 3)->where('counts.vacant', 0));
        $this->get(self::RESIDENTS.'?status=overpaid')->assertInertia(fn (Assert $page) => $page->has('houses', 1)->where('houses.0.code', 'A-10'));
        $this->get(self::RESIDENTS.'?status=settled&blok=B')->assertInertia(fn (Assert $page) => $page->has('houses', 0));

        // Nilai filter yang tidak dikenal diabaikan.
        $this->get(self::RESIDENTS.'?status=vacant&blok=Z')->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['status' => null, 'blok' => null])
            ->has('houses', 6));
    }

    // F07-19
    public function test_detail_shows_balance_month_statistics_daily_breakdown_and_occupancy_history(): void
    {
        $occupancy = $this->occupancies['Pak Lebih'];

        $this->get(self::RESIDENTS."/{$this->houses['A-10']->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Residents/Show')
            ->where('house', ['id' => $this->houses['A-10']->id, 'code' => 'A-10', 'block' => 'A'])
            ->where('occupancy.id', $occupancy->id)
            ->where('occupancy.resident', 'Pak Lebih')
            ->where('occupancy.current', true)
            ->where('occupancy.as_of', '2026-10-10')
            ->where('occupancy.balance', 3000)
            ->where('occupancy.status', 'overpaid')
            ->where('occupancy.month', '2026-10')
            ->where('occupancy.months', ['2026-10', '2026-09'])
            // Oktober sampai tanggal 10: saldo awal 0 (15.000 − 30 hari), setor 8.000, kewajiban 10 hari.
            ->where('occupancy.summary.opening_balance', 0)
            ->where('occupancy.summary.contributed', 8000)
            ->where('occupancy.summary.obligation', 5000)
            ->where('occupancy.summary.closing_balance', 3000)
            ->where('occupancy.summary.active_days', 10)
            ->where('occupancy.summary.paid_days', 1)
            ->where('occupancy.summary.covered_days', 8)
            ->where('occupancy.summary.arrears_days', 1)
            // Rincian harian terbaru dulu, hanya sampai hari ini.
            ->has('occupancy.days', 10)
            ->where('occupancy.days.0', ['date' => '2026-10-10', 'active' => true, 'obligation' => 500, 'contributed' => 0, 'balance_after' => 3000, 'status' => 'covered'])
            ->where('occupancy.days.8', ['date' => '2026-10-02', 'active' => true, 'obligation' => 500, 'contributed' => 8000, 'balance_after' => 7000, 'status' => 'paid'])
            ->where('occupancy.days.9', ['date' => '2026-10-01', 'active' => true, 'obligation' => 500, 'contributed' => 0, 'balance_after' => -500, 'status' => 'arrears'])
            ->has('history', 1)
            ->where('history.0', ['id' => $occupancy->id, 'resident' => 'Pak Lebih', 'starts_on' => '2026-09-01', 'ends_on' => null, 'current' => true, 'balance' => 3000, 'status' => 'overpaid']));

        // Bulan lalu: sebulan penuh.
        $this->get(self::RESIDENTS."/{$this->houses['A-10']->id}?bulan=2026-09")->assertInertia(fn (Assert $page) => $page
            ->where('occupancy.month', '2026-09')
            ->where('occupancy.summary.opening_balance', 0)
            ->where('occupancy.summary.contributed', 15000)
            ->where('occupancy.summary.obligation', 15000)
            ->where('occupancy.summary.closing_balance', 0)
            ->where('occupancy.summary.active_days', 30)
            ->has('occupancy.days', 30));

        // Bulan di luar pilihan kembali ke bulan terbaru.
        $this->get(self::RESIDENTS."/{$this->houses['A-10']->id}?bulan=2026-01")->assertInertia(fn (Assert $page) => $page->where('occupancy.month', '2026-10'));
    }

    // F07-19
    public function test_detail_covers_opening_balance_former_residents_and_empty_houses(): void
    {
        $this->get(self::RESIDENTS."/{$this->houses['B-01']->id}")->assertInertia(fn (Assert $page) => $page
            ->where('occupancy.resident', 'Pak Awal')
            ->where('occupancy.balance', -5000)
            ->where('occupancy.status', 'arrears')
            ->where('occupancy.arrears_nights', 10)
            ->where('occupancy.opening_balance', -2000)
            ->where('occupancy.opening_note', 'Tunggakan lama')
            ->where('occupancy.months', ['2026-10'])
            ->where('occupancy.summary.opening_balance', -2000)
            ->where('occupancy.summary.active_days', 6)
            // 1–4 Okt belum tinggal: tidak aktif, tanpa kewajiban.
            ->where('occupancy.days.9.status', 'inactive')
            ->where('occupancy.days.9.obligation', 0));

        // Rumah kosong yang pernah dihuni: penghuni terakhir tampil per hari terakhirnya tinggal.
        $former = $this->occupancies['Bu Lama'];
        $this->get(self::RESIDENTS."/{$this->houses['B-02']->id}")->assertInertia(fn (Assert $page) => $page
            ->where('occupancy.id', $former->id)
            ->where('occupancy.current', false)
            ->where('occupancy.as_of', '2026-09-20')
            ->where('occupancy.ends_on', '2026-09-20')
            ->where('occupancy.balance', 2000)
            ->where('occupancy.months', ['2026-09'])
            ->has('occupancy.days', 20)
            ->where('history.0.current', false)
            ->where('history.0.balance', 2000));

        // Penghuni baru masuk: riwayat memuat keduanya, dan penghuni lama bisa dibuka lewat ?penghuni=.
        $new = $this->inTenant(fn () => $this->occupy('B', '02', 'Pak Baru', '2026-10-08'));
        $this->get(self::RESIDENTS."/{$this->houses['B-02']->id}")->assertInertia(fn (Assert $page) => $page
            ->where('occupancy.id', $new->id)
            ->where('occupancy.balance', -1500)
            ->has('history', 2)
            ->where('history.0.resident', 'Pak Baru')
            ->where('history.0.current', true)
            ->where('history.1.resident', 'Bu Lama')
            ->where('history.1.balance', 2000));
        $this->get(self::RESIDENTS."/{$this->houses['B-02']->id}?penghuni={$former->id}")->assertInertia(fn (Assert $page) => $page
            ->where('occupancy.id', $former->id)
            ->where('occupancy.current', false));
        // Penghuni rumah lain lewat ?penghuni= diabaikan.
        $this->get(self::RESIDENTS."/{$this->houses['B-02']->id}?penghuni={$this->occupancies['Bu Rina']->id}")->assertInertia(fn (Assert $page) => $page
            ->where('occupancy.id', $new->id));

        $this->get(self::RESIDENTS."/{$this->houses['B-03']->id}")->assertInertia(fn (Assert $page) => $page
            ->where('occupancy', null)
            ->where('history', []));
    }

    // F07-20
    public function test_numbers_on_the_pages_are_identical_to_the_balance_service(): void
    {
        $expected = ['Bu Rina' => -5000, 'Pak Lunas' => 0, 'Pak Lebih' => 3000, 'Pak Awal' => -5000];

        foreach ($expected as $name => $balance) {
            $this->assertSame($balance, $this->serviceBalance($name));
        }

        $list = $this->get(self::RESIDENTS)->viewData('page')['props']['houses'];

        foreach ($list as $row) {
            if ($row['resident'] === null) {
                continue;
            }

            $this->assertSame($this->serviceBalance($row['resident']), $row['balance'], "Daftar: {$row['code']}");

            $detail = $this->get(self::RESIDENTS."/{$row['id']}")->viewData('page')['props'];
            $this->assertSame($row['balance'], $detail['occupancy']['balance'], "Detail: {$row['code']}");
            $this->assertSame($row['status'], $detail['occupancy']['status']);
            $this->assertSame($row['balance'], $detail['occupancy']['summary']['closing_balance'], "Saldo akhir bulan berjalan: {$row['code']}");
            $this->assertSame($row['balance'], $detail['occupancy']['days'][0]['balance_after'], "Rincian harian terakhir: {$row['code']}");
            $this->assertSame($row['balance'], $detail['history'][0]['balance'], "Riwayat: {$row['code']}");

            // Ringkasan bulan: saldo awal + setoran − kewajiban = saldo akhir.
            $summary = $detail['occupancy']['summary'];
            $this->assertSame($summary['closing_balance'], $summary['opening_balance'] + $summary['contributed'] - $summary['obligation']);
        }

        // Sambungan antar bulan sama dengan ringkasan bulanan service.
        $service = $this->inTenant(fn () => $this->app->make(BalanceService::class)->monthlySummary($this->occupancies['Pak Lebih'], '2026-09'));
        $september = $this->get(self::RESIDENTS."/{$this->houses['A-10']->id}?bulan=2026-09")->viewData('page')['props']['occupancy']['summary'];
        $this->assertSame($service->closingBalance, $september['closing_balance']);
        $this->assertSame($service->paidDays, $september['paid_days']);
        $this->assertSame($service->coveredDays, $september['covered_days']);
        $this->assertSame($service->arrearsDays, $september['arrears_days']);
    }

    public function test_only_treasurers_of_this_tenant_can_see_resident_balances(): void
    {
        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => House::factory()->create());
        $this->get(self::RESIDENTS."/{$foreign->id}")->assertNotFound();
        $this->get(self::RESIDENTS.'/999999')->assertNotFound();

        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());

        $this->get(self::RESIDENTS)->assertForbidden();
        $this->get(self::RESIDENTS."/{$this->houses['A-07']->id}")->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get(self::RESIDENTS)->assertRedirect('/griya-demo/login');
        $this->get(self::RESIDENTS."/{$this->houses['A-07']->id}")->assertRedirect('/griya-demo/login');
    }
}
