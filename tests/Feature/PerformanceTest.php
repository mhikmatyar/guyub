<?php

namespace Tests\Feature;

use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\ExpenseCategory;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Performa dengan data seukuran pilot setelah setahun dipakai (QA §5): 100 rumah × 12 bulan,
 * satu sesi ronda tiap malam (±36.000 catatan setoran, ±370 transaksi kas).
 *
 * Yang diukur selalu satu permintaan HTTP utuh: waktu jawab dan jumlah query. Batas jumlah query
 * tidak bergantung pada jumlah rumah, jadi N+1 yang baru masuk membuat test ini gagal.
 */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSES = 100;

    private Tenant $tenant;

    private TenantContext $context;

    private PatrolGroup $tonightGroup;

    private PatrolSession $tonight;

    /** @var list<int> */
    private array $houseIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Kamis malam 31 Desember 2026; mulai pakai 1 Januari 2026, jadi pembukuan genap 12 bulan.
        $this->travelTo(now()->parse('2026-12-31 22:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-01-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->context->run($this->tenant, fn () => $this->seedYear());
    }

    // PERF-01 (sisi server), PERF-02, PERF-03, PERF-05. Digabung dalam satu test supaya data setahun
    // cukup disiapkan sekali; semuanya hanya membaca.
    public function test_reports_and_patrol_screen_stay_fast_with_a_year_of_data(): void
    {
        $this->loginAsTonightGroup();
        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        // PERF-02: rekap penghuni bulanan (100 rumah × 31 hari).
        [$response, $seconds, $queries] = $this->measure(fn () => $this->get('/griya-demo/laporan/penghuni/2026-12'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Residents')
            ->has('report.rows', self::HOUSES)
            ->where('report.totals.obligation', self::HOUSES * 31 * 500));
        $this->assertLessThan(2.0, $seconds, "Rekap penghuni bulanan butuh {$seconds} detik.");
        $this->assertLessThanOrEqual(25, $queries, "Rekap penghuni bulanan memakai {$queries} query.");

        // PERF-03: laporan tahunan (100 rumah × 12 bulan). Jumlah query tidak bertambah per rumah.
        [$response, $seconds, $queries] = $this->measure(fn () => $this->get('/griya-demo/laporan/tahunan/2026'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Yearly')
            ->has('report.rows', self::HOUSES)
            ->has('report.rows.0.months', 12)
            ->where('report.totals.obligation', self::HOUSES * 365 * 500));
        $this->assertLessThan(5.0, $seconds, "Laporan tahunan butuh {$seconds} detik.");
        $this->assertLessThanOrEqual(70, $queries, "Laporan tahunan memakai {$queries} query.");

        // PERF-01: layar input petugas (kecepatan di HP diperiksa manual).
        [$response, $seconds, $queries] = $this->measure(fn () => $this->get('/griya-demo/ronda/input'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Input')
            ->has('blocks', 5)
            ->has('blocks.0.houses', 20));
        $this->assertLessThan(1.0, $seconds, "Layar input butuh {$seconds} detik.");
        $this->assertLessThanOrEqual(15, $queries, "Layar input memakai {$queries} query.");

        // PERF-05: ekspor bulanan (target PRD: di bawah 1 menit).
        $exports = [
            'kas/2026-12/pdf' => 'application/pdf',
            'penghuni/2026-12/pdf' => 'application/pdf',
            'kas/2026-12/excel' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'penghuni/2026-12/excel' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];

        foreach ($exports as $path => $type) {
            [$response, $seconds] = $this->measure(fn () => $this->get("/griya-demo/laporan/{$path}"));

            $response->assertOk()->assertHeader('content-type', $type);
            $this->assertLessThan(60.0, $seconds, "Ekspor {$path} butuh {$seconds} detik.");
        }
    }

    // PERF-04
    public function test_syncing_a_batch_of_100_records_takes_under_a_second(): void
    {
        $this->loginAsTonightGroup();

        $entries = array_map(fn (int $houseId) => [
            'client_uuid' => (string) Str::uuid(),
            'house_id' => $houseId,
            'amount' => 500,
            'updated_at' => now()->parse('2026-12-31 21:30:00', 'Asia/Jakarta')->toIso8601String(),
        ], $this->houseIds);

        [$response, $seconds, $queries] = $this->measure(fn () => $this->postJson("/griya-demo/ronda/sesi/{$this->tonight->id}/sync", ['entries' => $entries]));

        $response->assertOk()->assertJsonCount(self::HOUSES, 'results')->assertJsonPath('session.recorded_total', self::HOUSES * 500);
        $this->assertSame(self::HOUSES, collect($response->json('results'))->where('status', 'saved')->count());
        $this->assertLessThan(1.0, $seconds, "Sinkron 100 catatan butuh {$seconds} detik.");
        // Satu INSERT per catatan + sejumlah query tetap; tidak ada pencarian per catatan.
        $this->assertLessThanOrEqual(self::HOUSES + 20, $queries, "Sinkron 100 catatan memakai {$queries} query.");

        // Kiriman ulang batch yang sama (sinyal putus sebelum jawaban tiba) tidak menulis apa pun.
        [$again, $seconds, $queries] = $this->measure(fn () => $this->postJson("/griya-demo/ronda/sesi/{$this->tonight->id}/sync", ['entries' => $entries]));

        $again->assertOk()->assertJsonPath('session.recorded_total', self::HOUSES * 500);
        $this->assertLessThan(1.0, $seconds, "Kiriman ulang 100 catatan butuh {$seconds} detik.");
        $this->assertLessThanOrEqual(20, $queries, "Kiriman ulang 100 catatan memakai {$queries} query.");
    }

    /**
     * @param  callable(): TestResponse  $request
     * @return array{0: TestResponse, 1: float, 2: int} jawaban, detik, jumlah query
     */
    private function measure(callable $request): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = microtime(true);

        $response = $request();

        $seconds = round(microtime(true) - $start, 3);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$response, $seconds, $queries];
    }

    private function loginAsTonightGroup(): void
    {
        $this->post('/griya-demo/login/kelompok', ['group_id' => $this->tonightGroup->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN])
            ->assertRedirect('/griya-demo/ronda');
        $this->app['auth']->forgetGuards();
    }

    /**
     * 100 rumah berpenghuni sejak sebelum mulai pakai, sesi ronda terkonfirmasi tiap malam
     * 1 Jan – 30 Des 2026, dan sesi malam ini (31 Des) yang masih terbuka. Baris massal disisipkan
     * langsung ke tabel (tanpa event model) supaya penyiapan data tidak memakan waktu test.
     */
    private function seedYear(): void
    {
        $tenantId = $this->tenant->id;
        $jimpitan = DuesType::jimpitan();
        DuesRate::factory()->for($jimpitan, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-01-01']);
        $category = ExpenseCategory::factory()->create(['name' => 'Pembangunan fasum']);
        $treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();

        $occupancies = [];

        foreach (['A', 'B', 'C', 'D', 'E'] as $block) {
            foreach (range(1, intdiv(self::HOUSES, 5)) as $number) {
                $house = House::factory()->create(['block' => $block, 'number' => sprintf('%02d', $number)]);
                $occupancies[] = Occupancy::factory()->for($house)->between('2025-06-01')->create();
                $this->houseIds[] = $house->id;
            }
        }

        $period = PatrolPeriod::factory()->create(['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        $groups = [];

        foreach (range(0, 6) as $weekday) {
            $groups[$weekday] = PatrolGroup::factory()->for($period, 'period')->numbered($weekday + 1, $weekday)->create();
        }

        $now = now()->toDateTimeString();
        // Pola campuran: tidak pernah setor (wadah kosong tetap dicatat), selang-seling Rp 1.000, dan rajin Rp 500.
        $amountFor = fn (int $index, CarbonImmutable $date): int => match ($index % 4) {
            0 => 0,
            1 => $date->day % 2 === 0 ? 1000 : 0,
            default => 500,
        };
        $nights = [];

        for ($date = CarbonImmutable::parse('2026-01-01'); $date->toDateString() <= '2026-12-30'; $date = $date->addDay()) {
            $nights[] = $date;
        }

        DB::table('patrol_sessions')->insert(array_map(function (CarbonImmutable $date) use ($tenantId, $groups, $occupancies, $amountFor, $treasurer, $now): array {
            $recorded = array_sum(array_map(fn (int $index) => $amountFor($index, $date), array_keys($occupancies)));

            return [
                'tenant_id' => $tenantId, 'date' => $date->toDateString(), 'patrol_group_id' => $groups[$date->dayOfWeek]->id,
                'status' => 'confirmed', 'recorded_total' => $recorded, 'received_amount' => $recorded, 'difference' => 0,
                'submitted_at' => $now, 'confirmed_by' => $treasurer->id, 'confirmed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ];
        }, $nights));

        $sessions = DB::table('patrol_sessions')->where('tenant_id', $tenantId)->get()->keyBy(fn (object $row) => substr((string) $row->date, 0, 10));
        $cash = [];
        $contributions = [];

        foreach ($nights as $date) {
            $day = $date->toDateString();
            $session = $sessions[$day];
            $group = $groups[$date->dayOfWeek];

            foreach ($occupancies as $index => $occupancy) {
                $contributions[] = [
                    'tenant_id' => $tenantId, 'occupancy_id' => $occupancy->id, 'house_id' => $occupancy->house_id,
                    'dues_type_id' => $jimpitan->id, 'date' => $day, 'amount' => $amountFor($index, $date), 'source' => 'patrol',
                    'patrol_session_id' => $session->id, 'recorded_by_type' => $group->getMorphClass(),
                    'recorded_by_id' => $group->id, 'created_at' => $now, 'updated_at' => $now,
                ];
            }

            $cash[] = [
                'tenant_id' => $tenantId, 'date' => $day, 'direction' => 'in', 'amount' => $session->recorded_total, 'kind' => 'patrol_deposit',
                'expense_category_id' => null, 'patrol_session_id' => $session->id, 'description' => 'Jimpitan '.$group->display_name,
                'recorded_by' => $treasurer->id, 'created_at' => $now, 'updated_at' => $now,
            ];

            // Satu pengeluaran tiap tanggal 15.
            if ($date->day === 15) {
                $cash[] = [
                    'tenant_id' => $tenantId, 'date' => $day, 'direction' => 'out', 'amount' => 250000, 'kind' => 'expense',
                    'expense_category_id' => $category->id, 'patrol_session_id' => null, 'description' => 'Perbaikan pos ronda',
                    'recorded_by' => $treasurer->id, 'created_at' => $now, 'updated_at' => $now,
                ];
            }

            // Disisipkan tiap ±2.000 baris supaya seluruh setahun tidak ditahan di memori test.
            if (count($contributions) >= 2000) {
                DB::table('contributions')->insert($contributions);
                $contributions = [];
            }
        }

        DB::table('contributions')->insert($contributions);
        DB::table('cash_transactions')->insert($cash);

        // Malam ini: kelompok hari Kamis sudah absen dan mulai keliling.
        $this->tonightGroup = $groups[CarbonImmutable::parse('2026-12-31')->dayOfWeek];
        $this->tonight = PatrolSession::factory()->create(['date' => '2026-12-31', 'patrol_group_id' => $this->tonightGroup->id]);
        $this->tonight->attendees()->attach(PatrolMember::factory()->for($this->tonightGroup, 'group')->create());
    }
}
