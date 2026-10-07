<?php

namespace Tests\Feature\Patrol;

use App\Enums\ContributionSource;
use App\Enums\PatrolSessionStatus;
use App\Enums\Role;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SyncTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantContext $context;

    /** Kelompok 1 = Senin. 05/10/2026 adalah hari Senin. */
    private PatrolGroup $monday;

    private PatrolGroup $tuesday;

    private PatrolSession $session;

    /** @var list<House> rumah A-01 .. A-05, semuanya berpenghuni */
    private array $houses;

    private House $vacant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Pukul 22.00: semua waktu ubah di test (21.xx) sudah lewat, jadi tidak ada yang dianggap dari masa depan.
        $this->travelTo(now()->parse('2026-10-05 22:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $type = DuesType::factory()->create();
            DuesRate::factory()->for($type, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-10-01']);

            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->monday = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->tuesday = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();
            $this->session = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->monday->id]);

            $this->houses = collect(range(1, 5))->map(function (int $number): House {
                $house = House::factory()->create(['block' => 'A', 'number' => sprintf('%02d', $number)]);
                Occupancy::factory()->for($house)->between('2026-10-01')->create();

                return $house;
            })->all();

            $this->vacant = House::factory()->create(['block' => 'B', 'number' => '01']);
            // Penghuninya sudah keluar sebelum malam ini.
            Occupancy::factory()->for($this->vacant)->between('2026-09-01', '2026-10-03')->create();
        });
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function loginAs(PatrolGroup $group): static
    {
        auth('patrol')->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('/griya-demo/login/kelompok', ['group_id' => $group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN])
            ->assertRedirect('/griya-demo/ronda');
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /**
     * @return array{client_uuid: string, house_id: int, amount: mixed, updated_at: string}
     */
    private function entry(House|int $house, mixed $amount, string $localTime = '2026-10-05 21:00:00', ?string $uuid = null): array
    {
        return [
            'client_uuid' => $uuid ?? (string) Str::uuid(),
            'house_id' => $house instanceof House ? $house->id : $house,
            'amount' => $amount,
            'updated_at' => now()->parse($localTime, 'Asia/Jakarta')->toIso8601String(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function sync(array $entries, ?PatrolSession $session = null): TestResponse
    {
        return $this->postJson('/griya-demo/ronda/sesi/'.($session ?? $this->session)->id.'/sync', ['entries' => $entries]);
    }

    /**
     * @return array<string, int> kode rumah → nominal
     */
    private function recorded(): array
    {
        return $this->inTenant(fn () => Contribution::query()->with('house')->get()
            ->mapWithKeys(fn (Contribution $c) => [$c->house->code => $c->amount])->sortKeys()->all());
    }

    // F13-01
    public function test_a_batch_of_five_records_is_saved(): void
    {
        $this->loginAs($this->monday);
        $entries = [
            $this->entry($this->houses[0], 500),
            $this->entry($this->houses[1], 1000),
            $this->entry($this->houses[2], 0),
            $this->entry($this->houses[3], 2000),
            $this->entry($this->houses[4], 15000),
        ];

        $this->sync($entries)
            ->assertOk()
            ->assertJsonPath('session.id', $this->session->id)
            ->assertJsonPath('session.status', 'open')
            ->assertJsonPath('session.recorded_total', 18500)
            ->assertJsonCount(5, 'results')
            ->assertJsonPath('results.0.status', 'saved')
            ->assertJsonPath('results.0.client_uuid', $entries[0]['client_uuid'])
            ->assertJsonPath('results.2.amount', 0)
            ->assertJsonPath('results.4.amount', 15000);

        $this->assertSame(['A-01' => 500, 'A-02' => 1000, 'A-03' => 0, 'A-04' => 2000, 'A-05' => 15000], $this->recorded());
        $this->assertSame(18500, $this->session->fresh()->recorded_total);

        $row = $this->inTenant(fn () => Contribution::query()->where('house_id', $this->houses[0]->id)->sole());
        $occupancy = $this->inTenant(fn () => Occupancy::query()->where('house_id', $this->houses[0]->id)->sole());

        $this->assertSame($occupancy->id, $row->occupancy_id);
        $this->assertSame('2026-10-05', $row->date->toDateString());
        $this->assertSame(ContributionSource::Patrol, $row->source);
        $this->assertSame($this->session->id, $row->patrol_session_id);
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame($entries[0]['client_uuid'], $row->client_uuid);
        $this->assertTrue($this->monday->is($this->inTenant(fn () => $row->recordedBy)));

        // Setoran langsung memengaruhi saldo: 5 hari × Rp 500 kewajiban, setor Rp 15.000.
        $this->assertSame(12500, $this->inTenant(fn () => app(BalanceService::class)->balance(
            Occupancy::query()->where('house_id', $this->houses[4]->id)->sole(), '2026-10-05',
        )->balance));
    }

    // F13-02
    public function test_sending_the_same_batch_twice_creates_no_duplicates(): void
    {
        $this->loginAs($this->monday);
        $entries = [$this->entry($this->houses[0], 500), $this->entry($this->houses[1], 1000)];

        $this->sync($entries)->assertOk();
        $this->sync($entries)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'saved')
            ->assertJsonPath('results.1.status', 'saved')
            ->assertJsonPath('session.recorded_total', 1500);
        // Entri yang sama dua kali dalam satu batch juga tidak dobel.
        $this->sync([$entries[0], $entries[0]])->assertOk()->assertJsonPath('session.recorded_total', 1500);

        $this->assertSame(['A-01' => 500, 'A-02' => 1000], $this->recorded());
        $this->assertSame(2, $this->inTenant(fn () => Contribution::query()->count()));
    }

    // F04-15
    public function test_changing_an_amount_keeps_one_record_per_house(): void
    {
        $this->loginAs($this->monday);

        $this->sync([$this->entry($this->houses[0], 500, '2026-10-05 21:00:00')])->assertOk();
        $this->sync([$this->entry($this->houses[0], 2000, '2026-10-05 21:05:00')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'saved')
            ->assertJsonPath('results.0.amount', 2000)
            ->assertJsonPath('session.recorded_total', 2000);

        $this->assertSame(['A-01' => 2000], $this->recorded());
        $this->assertSame(1, $this->inTenant(fn () => Contribution::query()->count()));
    }

    // F13-03
    public function test_the_latest_change_wins_whatever_the_arrival_order(): void
    {
        // Jam server sudah melewati kedua waktu ubah di bawah ini.
        $this->travelTo(now()->parse('2026-10-05 21:30:00', 'Asia/Jakarta'));
        $this->loginAs($this->monday);
        $older = $this->entry($this->houses[0], 500, '2026-10-05 21:00:00');
        $newer = $this->entry($this->houses[0], 2000, '2026-10-05 21:10:00');

        // Yang baru tiba lebih dulu; yang lama menyusul dari HP lain.
        $this->sync([$newer])->assertOk()->assertJsonPath('results.0.status', 'saved');
        $this->sync([$older])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'stale')
            ->assertJsonPath('results.0.amount', 2000)
            ->assertJsonPath('session.recorded_total', 2000);
        $this->assertSame(['A-01' => 2000], $this->recorded());

        // Urutan sebaliknya untuk rumah lain: hasil akhirnya sama.
        $olderB = $this->entry($this->houses[1], 500, '2026-10-05 21:00:00');
        $newerB = $this->entry($this->houses[1], 2000, '2026-10-05 21:10:00');
        $this->sync([$olderB])->assertOk();
        $this->sync([$newerB])->assertOk()->assertJsonPath('results.0.status', 'saved');

        // Keduanya dalam satu batch, urutan terbalik.
        $this->sync([$this->entry($this->houses[2], 5000, '2026-10-05 21:10:00'), $this->entry($this->houses[2], 1000, '2026-10-05 21:00:00')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'saved')
            ->assertJsonPath('results.1.status', 'stale');

        $this->assertSame(['A-01' => 2000, 'A-02' => 2000, 'A-03' => 5000], $this->recorded());
        $this->assertSame(3, $this->inTenant(fn () => Contribution::query()->count()));
    }

    // F13-03
    public function test_changes_at_the_very_same_second_resolve_the_same_way_in_any_order(): void
    {
        $this->loginAs($this->monday);
        $low = $this->entry($this->houses[0], 500, uuid: '00000000-0000-4000-8000-000000000001');
        $high = $this->entry($this->houses[0], 2000, uuid: 'ffffffff-ffff-4fff-bfff-ffffffffffff');
        $lowB = [...$low, 'house_id' => $this->houses[1]->id, 'client_uuid' => '00000000-0000-4000-8000-000000000002'];
        $highB = [...$high, 'house_id' => $this->houses[1]->id, 'client_uuid' => 'ffffffff-ffff-4fff-bfff-fffffffffffe'];

        $this->sync([$low])->assertOk();
        $this->sync([$high])->assertOk();
        $this->sync([$highB])->assertOk();
        $this->sync([$lowB])->assertOk();

        $this->assertSame(['A-01' => 2000, 'A-02' => 2000], $this->recorded());
    }

    public function test_a_phone_clock_set_in_the_future_does_not_win_forever(): void
    {
        $this->loginAs($this->monday);

        $this->sync([$this->entry($this->houses[0], 500, '2030-01-01 00:00:00')])->assertOk();

        $this->travelTo(now()->parse('2026-10-05 22:30:00', 'Asia/Jakarta'));
        $this->sync([$this->entry($this->houses[0], 2000, '2026-10-05 22:30:00')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'saved');

        $this->assertSame(['A-01' => 2000], $this->recorded());
    }

    // F13-04
    public function test_sync_to_a_confirmed_session_is_rejected_and_the_client_is_told(): void
    {
        $this->loginAs($this->monday);
        $this->sync([$this->entry($this->houses[0], 500)])->assertOk();
        $this->inTenant(fn () => $this->session->update(['status' => PatrolSessionStatus::Confirmed]));

        $this->sync([$this->entry($this->houses[0], 2000, '2026-10-05 21:30:00'), $this->entry($this->houses[1], 1000)])
            ->assertStatus(409)
            ->assertJsonPath('locked', true)
            ->assertJsonPath('session.status', 'confirmed')
            ->assertJsonPath('message', 'Setoran malam ini sudah dikonfirmasi bendahara, jadi catatan tidak bisa diubah lagi.');

        $this->assertSame(['A-01' => 500], $this->recorded());
        $this->assertSame(500, $this->session->fresh()->recorded_total);
    }

    // F05-03
    public function test_amounts_cannot_be_changed_once_the_report_is_handed_over(): void
    {
        $this->loginAs($this->monday);
        $this->sync([$this->entry($this->houses[0], 500, '2026-10-05 21:00:00')])->assertOk();
        $this->inTenant(fn () => $this->session->update(['status' => PatrolSessionStatus::Submitted]));

        $this->sync([$this->entry($this->houses[0], 2000, '2026-10-05 21:30:00'), $this->entry($this->houses[1], 1000)])
            ->assertStatus(409)
            ->assertJsonPath('locked', true)
            ->assertJsonPath('session.status', 'submitted')
            ->assertJsonPath('message', 'Laporan malam ini sudah diserahkan, jadi catatan tidak bisa diubah lagi.');

        $this->assertSame(['A-01' => 500], $this->recorded());
        $this->assertSame(500, $this->session->fresh()->recorded_total);
    }

    // F13-05
    public function test_houses_outside_the_session_or_housing_estate_are_rejected(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain']);
        $foreign = $this->context->run($other, function (): House {
            $house = House::factory()->create(['block' => 'Z', 'number' => '09']);
            Occupancy::factory()->for($house)->between('2026-10-01')->create();

            return $house;
        });

        $this->loginAs($this->monday);

        $this->sync([
            $this->entry($foreign, 500),
            $this->entry($this->vacant, 500),
            $this->entry(999999, 500),
            $this->entry($this->houses[0], 1000),
        ])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.message', 'Rumah ini tidak berpenghuni pada malam itu atau tidak ada di perumahan ini.')
            ->assertJsonPath('results.1.status', 'rejected')
            ->assertJsonPath('results.2.status', 'rejected')
            // Satu catatan yang salah tidak menahan catatan lain di batch yang sama.
            ->assertJsonPath('results.3.status', 'saved')
            ->assertJsonPath('session.recorded_total', 1000);

        $this->assertSame(['A-01' => 1000], $this->recorded());
        $this->assertSame(0, $this->context->run($other, fn () => Contribution::query()->count()));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'negatif' => [-500],
            'desimal' => [500.5],
            'desimal teks' => ['500.5'],
            'teks' => ['seribu'],
            'berformat' => ['1.000'],
            'kosong' => [''],
            'null' => [null],
            'sangat besar' => [10_000_001],
            'melebihi BIGINT' => ['99999999999999999999'],
            'boolean' => [true],
            'daftar' => [[500]],
        ];
    }

    // F04-12
    #[DataProvider('invalidAmounts')]
    public function test_invalid_amount_is_rejected_by_the_server(mixed $amount): void
    {
        $this->loginAs($this->monday);

        $this->sync([$this->entry($this->houses[0], $amount)])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('session.recorded_total', 0);

        $this->assertSame([], $this->recorded());
    }

    public function test_largest_allowed_amount_and_numeric_strings_are_accepted(): void
    {
        $this->loginAs($this->monday);

        $this->sync([$this->entry($this->houses[0], 10_000_000), $this->entry($this->houses[1], '1500')])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'saved')
            ->assertJsonPath('results.1.amount', 1500);
    }

    public function test_malformed_records_are_rejected_one_by_one(): void
    {
        $this->loginAs($this->monday);
        $good = $this->entry($this->houses[0], 500);

        $this->sync([
            [...$good, 'client_uuid' => 'bukan-uuid'],
            [...$good, 'client_uuid' => null],
            [...$this->entry($this->houses[1], 500), 'updated_at' => 'tomorrow'],
            [...$this->entry($this->houses[1], 500), 'updated_at' => null],
            'bukan objek',
            $good,
        ])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.1.status', 'rejected')
            ->assertJsonPath('results.2.status', 'rejected')
            ->assertJsonPath('results.3.status', 'rejected')
            ->assertJsonPath('results.4.status', 'rejected')
            ->assertJsonPath('results.5.status', 'saved');

        $this->assertSame(['A-01' => 500], $this->recorded());
    }

    public function test_a_client_uuid_cannot_be_reused_for_another_house(): void
    {
        $this->loginAs($this->monday);
        $first = $this->entry($this->houses[0], 500);

        $this->sync([$first])->assertOk();
        $this->sync([[...$first, 'house_id' => $this->houses[1]->id]])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'rejected');

        $this->assertSame(['A-01' => 500], $this->recorded());
    }

    public function test_empty_or_oversized_batches_are_rejected(): void
    {
        $this->loginAs($this->monday);

        $this->sync([])->assertStatus(422);
        $this->postJson("/griya-demo/ronda/sesi/{$this->session->id}/sync", [])->assertStatus(422);
        $this->postJson("/griya-demo/ronda/sesi/{$this->session->id}/sync", ['entries' => 'semua'])->assertStatus(422);
        $this->sync(array_fill(0, 501, $this->entry($this->houses[0], 500)))->assertStatus(422);

        $this->assertSame([], $this->recorded());
    }

    // ROLE-05 (bagian sinkron)
    public function test_a_group_cannot_sync_into_another_groups_session(): void
    {
        $this->loginAs($this->tuesday);

        $this->sync([$this->entry($this->houses[0], 500)])
            ->assertForbidden()
            ->assertJsonPath('message', 'Sesi ini bukan milik kelompok Anda.');

        $otherSession = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => PatrolSession::factory()->create());
        $this->sync([$this->entry($this->houses[0], 500)], $otherSession)->assertNotFound();
        $this->postJson('/griya-demo/ronda/sesi/999999/sync', ['entries' => [$this->entry($this->houses[0], 500)]])->assertNotFound();

        $this->assertSame([], $this->recorded());
    }

    public function test_sync_needs_a_valid_patrol_login(): void
    {
        $entries = [$this->entry($this->houses[0], 500)];

        $this->sync($entries)->assertUnauthorized();

        // Pengurus (guard web) bukan akun kelompok.
        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value, Role::Treasurer->value]]));
        $this->sync($entries)->assertUnauthorized();

        // Login kelompok yang sudah lewat pukul 12.00 keesokan harinya.
        $this->loginAs($this->monday);
        $this->travelTo(now()->parse('2026-10-06 12:00:01', 'Asia/Jakarta'));
        $this->app['auth']->forgetGuards();
        $this->sync($entries)->assertUnauthorized();

        $this->assertSame([], $this->recorded());
    }

    public function test_response_carries_no_balance_data(): void
    {
        $this->loginAs($this->monday);

        $content = $this->sync([$this->entry($this->houses[0], 500)])->assertOk()->getContent();

        foreach (['balance', 'saldo', 'obligation', 'opening', 'resident', 'pin_hash'] as $word) {
            $this->assertStringNotContainsString($word, $content);
        }
    }
}
