<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\BookClosing;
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

/**
 * Periode penghunian (F02-05 s.d. F02-11). Tarif Rp500/hari, mulai pakai 01/11/2026,
 * "hari ini" = 20/11/2026.
 */
class OccupancyTest extends TestCase
{
    use RefreshDatabase;

    private const HOUSES = '/griya-demo/admin/rumah';

    private Tenant $tenant;

    private TenantContext $context;

    private DuesType $jimpitan;

    private House $house;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-11-20 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'go_live_date' => '2026-11-01']);
        $this->context = $this->app->make(TenantContext::class);

        [$this->jimpitan, $this->house] = $this->inTenant(function (): array {
            $type = DuesType::factory()->create();
            DuesRate::factory()->for($type, 'duesType')->create(['amount' => 500, 'effective_from' => '2026-11-01']);

            return [$type, House::factory()->create(['block' => 'A', 'number' => '07'])];
        });

        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function resident(string $name, string $startsOn, ?string $endsOn = null, ?House $house = null): Occupancy
    {
        return $this->inTenant(fn () => Occupancy::factory()
            ->for($house ?? $this->house)
            ->between($startsOn, $endsOn)
            ->create(['resident_name' => $name]));
    }

    private function pay(Occupancy $occupancy, string $date, int $amount): void
    {
        $this->inTenant(fn () => Contribution::factory()
            ->forOccupancy($occupancy)
            ->for($this->jimpitan, 'duesType')
            ->create(['date' => $date, 'amount' => $amount]));
    }

    private function occupy(array $data, ?House $house = null)
    {
        return $this->from(self::HOUSES)->post(self::HOUSES.'/'.($house ?? $this->house)->id.'/penghuni', $data);
    }

    private function replace(array $data, ?House $house = null)
    {
        return $this->from(self::HOUSES)->post(self::HOUSES.'/'.($house ?? $this->house)->id.'/ganti-penghuni', $data);
    }

    private function balanceOf(Occupancy $occupancy, string $asOf): int
    {
        return $this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($occupancy->fresh(), $asOf)->balance);
    }

    /**
     * @return list<array{string, string, ?string}>
     */
    private function periods(): array
    {
        return $this->inTenant(fn () => $this->house->occupancies()->orderBy('starts_on')->get()
            ->map(fn (Occupancy $o) => [$o->resident_name, $o->starts_on->toDateString(), $o->ends_on?->toDateString()])
            ->all());
    }

    // F02-05
    public function test_admin_adds_a_resident_to_a_vacant_house(): void
    {
        $this->occupy(['resident_name' => '  Pak Dodi  ', 'phone' => '+62 812-3456-7890', 'starts_on' => '2026-11-10'])
            ->assertRedirect(self::HOUSES)
            ->assertSessionHas('status', 'Pak Dodi dicatat sebagai penghuni A-07.');

        $occupancy = $this->inTenant(fn () => Occupancy::query()->sole());

        $this->assertSame('Pak Dodi', $occupancy->resident_name);
        $this->assertSame('081234567890', $occupancy->phone);
        $this->assertSame('2026-11-10', $occupancy->starts_on->toDateString());
        $this->assertNull($occupancy->ends_on);
        $this->assertSame(0, $occupancy->opening_balance);

        // Rumah menjadi aktif dan kewajiban berjalan sejak tanggal masuk (11 hari s.d. 20/11).
        $this->get(self::HOUSES)->assertInertia(fn (Assert $page) => $page
            ->where('houses.data.0.occupant.name', 'Pak Dodi')
            ->where('houses.data.0.occupant.since', '2026-11-10')
            ->where('houses.data.0.occupant.balance', -5500)
            ->where('houses.data.0.occupant.status', 'arrears')
            ->where('today', '2026-11-20')
        );
    }

    // F02-05
    public function test_phone_is_optional_but_name_and_start_date_are_required(): void
    {
        $this->occupy(['resident_name' => 'Pak Dodi', 'starts_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->assertNull($this->inTenant(fn () => Occupancy::query()->sole()->phone));

        $other = $this->inTenant(fn () => House::factory()->create(['block' => 'A', 'number' => '08']));

        $this->occupy(['resident_name' => '', 'starts_on' => ''], $other)->assertSessionHasErrors([
            'resident_name' => 'Nama penghuni wajib diisi.',
            'starts_on' => 'Tanggal mulai menghuni wajib diisi.',
        ]);
        $this->occupy(['resident_name' => 'Pak Eko', 'phone' => '12345', 'starts_on' => '2026-11-10'], $other)
            ->assertSessionHasErrors(['phone' => 'Nomor HP tidak benar. Contoh: 081234567890.']);
        $this->occupy(['resident_name' => 'Pak Eko', 'starts_on' => '10/11/2026'], $other)->assertSessionHasErrors('starts_on');
        $this->occupy(['resident_name' => str_repeat('a', 101), 'starts_on' => '2026-11-10'], $other)->assertSessionHasErrors('resident_name');

        $this->assertSame(1, $this->inTenant(fn () => Occupancy::query()->count()));
    }

    // F02-06
    public function test_closing_a_period_vacates_the_house_and_stops_the_obligation(): void
    {
        $resident = $this->resident('Pak Agus', '2026-11-01');

        $this->replace(['ends_on' => '2026-11-15', 'next' => 'vacant'])
            ->assertRedirect(self::HOUSES)
            ->assertSessionHas('status', 'Periode Pak Agus di A-07 ditutup. Rumah kosong sejak 16/11/2026.');

        $this->assertSame([['Pak Agus', '2026-11-01', '2026-11-15']], $this->periods());

        // 15 hari × 500, lalu berhenti.
        $this->assertSame(-7500, $this->balanceOf($resident, '2026-11-15'));
        $this->assertSame(-7500, $this->balanceOf($resident, '2026-11-20'));
        $this->assertSame(-7500, $this->balanceOf($resident, '2027-03-31'));

        $this->get(self::HOUSES)->assertInertia(fn (Assert $page) => $page->where('houses.data.0.occupant', null));
    }

    // F02-07
    public function test_changing_resident_keeps_old_balance_and_starts_new_one_at_zero(): void
    {
        $old = $this->resident('Pak Agus', '2026-11-01');
        $this->pay($old, '2026-11-05', 5500);

        $this->replace([
            'ends_on' => '2026-11-15',
            'next' => 'new',
            'resident_name' => 'Pak Budi',
            'phone' => '',
            'starts_on' => '2026-11-20',
        ])
            ->assertRedirect(self::HOUSES)
            ->assertSessionHas('status', 'Penghuni A-07 diganti: Pak Agus keluar, Pak Budi masuk.');

        $this->assertSame([
            ['Pak Agus', '2026-11-01', '2026-11-15'],
            ['Pak Budi', '2026-11-20', null],
        ], $this->periods());

        $new = $this->inTenant(fn () => Occupancy::query()->where('resident_name', 'Pak Budi')->sole());

        // A: 7.500 − 5.500 = −2.000 dan membeku. B mulai 0. 16–19/11 tanpa kewajiban.
        $this->assertSame(-2000, $this->balanceOf($old, '2026-11-30'));
        $this->assertSame(0, $new->opening_balance);
        $this->assertSame(0, $this->balanceOf($new, '2026-11-19'));
        $this->assertSame(-500, $this->balanceOf($new, '2026-11-20'));

        $this->inTenant(function () use ($old, $new): void {
            $service = $this->app->make(BalanceService::class);

            $this->assertSame(0, $service->obligationBetween($old->fresh(), '2026-11-16', '2026-11-19'));
            $this->assertSame(0, $service->obligationBetween($new, '2026-11-16', '2026-11-19'));
        });
    }

    // F02-08
    public function test_new_resident_cannot_start_before_the_old_one_has_left(): void
    {
        $this->resident('Pak Agus', '2026-11-01');

        foreach (['2026-11-10', '2026-11-15'] as $startsOn) {
            $this->replace(['ends_on' => '2026-11-15', 'next' => 'new', 'resident_name' => 'Pak Budi', 'starts_on' => $startsOn])
                ->assertRedirect(self::HOUSES)
                ->assertSessionHasErrors([
                    'starts_on' => 'Penghuni baru paling cepat mulai 16/11/2026, sehari setelah penghuni lama keluar.',
                ]);
        }

        // Tidak ada yang berubah: periode lama tetap terbuka.
        $this->assertSame([['Pak Agus', '2026-11-01', null]], $this->periods());

        // Sehari setelah keluar boleh.
        $this->replace(['ends_on' => '2026-11-15', 'next' => 'new', 'resident_name' => 'Pak Budi', 'starts_on' => '2026-11-16'])
            ->assertSessionHasNoErrors();
    }

    // F02-08
    public function test_resident_cannot_be_added_into_an_existing_period(): void
    {
        $this->resident('Pak Agus', '2026-11-01', '2026-11-15');

        $this->occupy(['resident_name' => 'Pak Budi', 'starts_on' => '2026-11-10'])->assertSessionHasErrors([
            'starts_on' => 'Tanggal itu bertabrakan dengan periode Pak Agus (01/11/2026–15/11/2026).',
        ]);

        $this->occupy(['resident_name' => 'Pak Budi', 'starts_on' => '2026-11-16'])->assertSessionHasNoErrors();

        // Rumah yang masih berpenghuni tidak bisa diisi lagi.
        $this->occupy(['resident_name' => 'Pak Cahyo', 'starts_on' => '2026-12-01'])->assertSessionHasErrors([
            'starts_on' => 'Tanggal itu bertabrakan dengan periode Pak Budi (16/11/2026–sekarang).',
        ]);

        $this->assertCount(2, $this->periods());
    }

    // F02-09
    public function test_exit_date_cannot_be_before_the_move_in_date(): void
    {
        $this->resident('Pak Agus', '2026-11-10');

        $this->replace(['ends_on' => '2026-11-09', 'next' => 'vacant'])->assertSessionHasErrors([
            'ends_on' => 'Tanggal keluar tidak boleh sebelum tanggal masuk (10/11/2026).',
        ]);
        $this->replace(['ends_on' => '', 'next' => 'vacant'])->assertSessionHasErrors(['ends_on' => 'Tanggal keluar wajib diisi.']);
        $this->replace(['ends_on' => '2026-11-15', 'next' => 'entah'])->assertSessionHasErrors('next');
        $this->replace(['ends_on' => '2026-11-15', 'next' => 'new'])->assertSessionHasErrors(['resident_name', 'starts_on']);

        $this->assertSame([['Pak Agus', '2026-11-10', null]], $this->periods());

        // Keluar di hari yang sama dengan masuk masih sah (satu hari menghuni).
        $this->replace(['ends_on' => '2026-11-10', 'next' => 'vacant'])->assertSessionHasNoErrors();
    }

    public function test_a_vacant_house_cannot_be_vacated_again(): void
    {
        $this->resident('Pak Agus', '2026-11-01', '2026-11-15');

        $this->replace(['ends_on' => '2026-11-18', 'next' => 'vacant'])
            ->assertSessionHasErrors(['ends_on' => 'Rumah A-07 sedang tidak berpenghuni.']);
    }

    // F02-10
    public function test_house_history_lists_every_period_with_its_final_balance(): void
    {
        $first = $this->resident('Pak Agus', '2026-11-01', '2026-11-10');
        $this->pay($first, '2026-11-03', 3000);
        $second = $this->resident('Pak Budi', '2026-11-12');
        $this->pay($second, '2026-11-12', 10000);

        $this->get(self::HOUSES.'/'.$this->house->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses/Show')
                ->where('house.code', 'A-07')
                ->where('today', '2026-11-20')
                ->has('occupancies', 2)
                // Terbaru di atas.
                ->where('occupancies.0.name', 'Pak Budi')
                ->where('occupancies.0.is_current', true)
                ->where('occupancies.0.ends_on', null)
                ->where('occupancies.0.obligation', 4500)
                ->where('occupancies.0.balance', 5500)
                ->where('occupancies.0.status', 'overpaid')
                ->where('occupancies.1.name', 'Pak Agus')
                ->where('occupancies.1.is_current', false)
                ->where('occupancies.1.starts_on', '2026-11-01')
                ->where('occupancies.1.ends_on', '2026-11-10')
                ->where('occupancies.1.contributed', 3000)
                ->where('occupancies.1.obligation', 5000)
                ->where('occupancies.1.balance', -2000)
                ->where('occupancies.1.status', 'arrears')
            );
    }

    // F02-11
    public function test_changing_status_today_does_not_change_earlier_days(): void
    {
        $resident = $this->resident('Pak Agus', '2026-11-01');
        $this->pay($resident, '2026-11-04', 2000);

        $before = $this->inTenant(function () use ($resident): array {
            $service = $this->app->make(BalanceService::class);

            return [
                'balance_10' => $service->balance($resident, '2026-11-10')->toArray(),
                'balance_20' => $service->balance($resident, '2026-11-20')->toArray(),
                'ledger' => array_map(fn ($day) => $day->toArray(), $service->dailyLedger($resident, '2026-11-01', '2026-11-20')),
            ];
        });

        $this->replace(['ends_on' => '2026-11-20', 'next' => 'new', 'resident_name' => 'Pak Budi', 'starts_on' => '2026-11-21'])
            ->assertSessionHasNoErrors();

        $after = $this->inTenant(function () use ($resident): array {
            $service = $this->app->make(BalanceService::class);
            $resident = $resident->fresh();

            return [
                'balance_10' => $service->balance($resident, '2026-11-10')->toArray(),
                'balance_20' => $service->balance($resident, '2026-11-20')->toArray(),
                'ledger' => array_map(fn ($day) => $day->toArray(), $service->dailyLedger($resident, '2026-11-01', '2026-11-20')),
            ];
        });

        $this->assertSame($before, $after);
        $this->assertSame(-8000, $after['balance_20']['balance']);
    }

    public function test_dates_inside_a_closed_month_are_rejected(): void
    {
        $this->travelTo('2026-12-05 10:00:00');
        $this->resident('Pak Agus', '2026-11-01');
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-11']));

        $this->replace(['ends_on' => '2026-11-30', 'next' => 'vacant'])->assertSessionHasErrors([
            'ends_on' => 'Tanggal keluar jatuh di bulan yang sudah tutup buku. Paling cepat 01/12/2026.',
        ]);

        $vacant = $this->inTenant(fn () => House::factory()->create(['block' => 'A', 'number' => '08']));

        $this->occupy(['resident_name' => 'Pak Budi', 'starts_on' => '2026-11-25'], $vacant)->assertSessionHasErrors([
            'starts_on' => 'Tanggal mulai menghuni jatuh di bulan yang sudah tutup buku. Paling cepat 01/12/2026.',
        ]);

        $this->replace(['ends_on' => '2026-12-01', 'next' => 'vacant'])->assertSessionHasNoErrors();
        $this->occupy(['resident_name' => 'Pak Budi', 'starts_on' => '2026-12-01'], $vacant)->assertSessionHasNoErrors();

        $this->get(self::HOUSES)->assertInertia(fn (Assert $page) => $page->where('earliestDate', '2026-12-01'));
    }

    public function test_admin_edits_resident_name_and_phone_without_touching_dates(): void
    {
        $resident = $this->resident('Pak Agsu', '2026-11-01');
        $show = self::HOUSES.'/'.$this->house->id;

        $this->from($show)->put('/griya-demo/admin/penghuni/'.$resident->id, ['resident_name' => 'Pak Agus', 'phone' => '6281200001111'])
            ->assertRedirect($show)
            ->assertSessionHas('status', 'Data penghuni diperbarui.');

        $fresh = $this->inTenant(fn () => $resident->fresh());

        $this->assertSame('Pak Agus', $fresh->resident_name);
        $this->assertSame('081200001111', $fresh->phone);
        $this->assertSame('2026-11-01', $fresh->starts_on->toDateString());

        $this->from($show)->put('/griya-demo/admin/penghuni/'.$resident->id, ['resident_name' => ''])
            ->assertSessionHasErrors(['resident_name' => 'Nama penghuni wajib diisi.']);
    }

    public function test_resident_changes_are_written_to_the_audit_log(): void
    {
        $this->resident('Pak Agus', '2026-11-01');

        $this->replace(['ends_on' => '2026-11-15', 'next' => 'new', 'resident_name' => 'Pak Budi', 'starts_on' => '2026-11-16']);

        $actions = $this->inTenant(fn () => AuditLog::query()->orderBy('id')->pluck('action')->all());

        $this->assertSame(['occupancy.closed', 'occupancy.started'], $actions);
    }

    public function test_houses_and_residents_of_another_housing_estate_are_out_of_reach(): void
    {
        [$foreignHouse, $foreignResident] = $this->context->run(Tenant::factory()->create(['slug' => 'perumahan-lain']), function (): array {
            $house = House::factory()->create(['block' => 'Z', 'number' => '01']);

            return [$house, Occupancy::factory()->for($house)->between('2026-11-01')->create(['resident_name' => 'Pak Asing'])];
        });

        $this->get(self::HOUSES.'/'.$foreignHouse->id)->assertNotFound();
        $this->occupy(['resident_name' => 'Pak Dodi', 'starts_on' => '2026-11-10'], $foreignHouse)->assertNotFound();
        $this->replace(['ends_on' => '2026-11-15', 'next' => 'vacant'], $foreignHouse)->assertNotFound();
        $this->put('/griya-demo/admin/penghuni/'.$foreignResident->id, ['resident_name' => 'Diubah'])->assertNotFound();

        $untouched = Occupancy::withoutGlobalScopes()->findOrFail($foreignResident->id);

        $this->assertSame('Pak Asing', $untouched->resident_name);
        $this->assertNull($untouched->ends_on);
    }

    public function test_only_admins_can_manage_residents(): void
    {
        $resident = $this->resident('Pak Agus', '2026-11-01');

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        $this->get(self::HOUSES.'/'.$this->house->id)->assertForbidden();
        $this->replace(['ends_on' => '2026-11-15', 'next' => 'vacant'])->assertForbidden();
        $this->put('/griya-demo/admin/penghuni/'.$resident->id, ['resident_name' => 'Diubah'])->assertForbidden();

        auth()->logout();

        $this->occupy(['resident_name' => 'Pak Dodi', 'starts_on' => '2026-11-10'])->assertRedirect('/griya-demo/login');

        $this->assertSame([['Pak Agus', '2026-11-01', null]], $this->periods());
    }
}
