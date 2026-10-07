<?php

namespace Tests\Feature\Treasurer;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\ContributionSource;
use App\Models\BookClosing;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesRate;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DirectDepositTest extends TestCase
{
    use RefreshDatabase;

    private const DIRECT = '/griya-demo/bendahara/setoran/langsung';

    private const DEPOSITS = '/griya-demo/bendahara/setoran';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    /** A-07: dihuni Bu Rina sejak mulai pakai. */
    private House $house;

    private Occupancy $occupancy;

    /** A-08: kosong sampai 10 Okt, lalu dihuni. */
    private House $lateHouse;

    /** B-01: tidak pernah dihuni. */
    private House $vacantHouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-13 10:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-09-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create();

        $this->inTenant(function (): void {
            DuesRate::factory()->for(DuesType::jimpitan(), 'duesType')->create(['amount' => 500, 'effective_from' => '2026-09-01']);
            $this->house = House::factory()->create(['block' => 'A', 'number' => '07']);
            $this->occupancy = Occupancy::factory()->for($this->house)->between('2026-10-01')->create(['resident_name' => 'Bu Rina']);
            $this->lateHouse = House::factory()->create(['block' => 'A', 'number' => '08']);
            Occupancy::factory()->for($this->lateHouse)->between('2026-10-10')->create(['resident_name' => 'Pak Baru']);
            $this->vacantHouse = House::factory()->create(['block' => 'B', 'number' => '01']);
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function deposit(array $overrides = []): TestResponse
    {
        return $this->from(self::DIRECT)->post(self::DIRECT, [
            'house_id' => $this->house->id,
            'amount' => 15000,
            'date' => '2026-10-13',
            'note' => 'Titip sebelum mudik',
            'client_uuid' => (string) Str::uuid(),
            ...$overrides,
        ]);
    }

    private function balance(): int
    {
        return $this->inTenant(fn () => $this->app->make(BalanceService::class)->balance($this->occupancy, '2026-10-13')->balance);
    }

    private function cashBalance(): int
    {
        return $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-12-31'));
    }

    private function deposits(): int
    {
        return $this->inTenant(fn () => Contribution::query()->count());
    }

    // F06-01
    public function test_direct_deposit_raises_the_resident_balance_and_the_cash(): void
    {
        // 13 hari (1–13 Okt) × Rp 500, belum ada setoran.
        $this->assertSame(-6500, $this->balance());

        $this->deposit()->assertRedirect(self::DEPOSITS)->assertSessionHas('status', 'Setoran Rp 15.000 untuk A-07 (Bu Rina) tersimpan.');

        $this->assertSame(8500, $this->balance());
        $this->assertSame(15000, $this->cashBalance());

        $contribution = $this->inTenant(fn () => Contribution::query()->sole());
        $this->assertSame(ContributionSource::Direct, $contribution->source);
        $this->assertSame($this->occupancy->id, $contribution->occupancy_id);
        $this->assertSame($this->house->id, $contribution->house_id);
        $this->assertSame('2026-10-13', $contribution->date->toDateString());
        $this->assertSame(15000, $contribution->amount);
        $this->assertSame('Titip sebelum mudik', $contribution->note);
        $this->assertNull($contribution->patrol_session_id);
        $this->assertTrue($this->inTenant(fn () => $contribution->recordedBy->is($this->treasurer)));

        $cash = $this->inTenant(fn () => CashTransaction::query()->sole());
        $this->assertSame(CashKind::DirectDeposit, $cash->kind);
        $this->assertSame(CashDirection::In, $cash->direction);
        $this->assertSame(15000, $cash->amount);
        $this->assertSame('2026-10-13', $cash->date->toDateString());
        $this->assertSame($contribution->id, $cash->contribution_id);
        $this->assertSame($this->treasurer->id, $cash->recorded_by);
        $this->assertSame('Setoran langsung A-07 · Titip sebelum mudik', $cash->description);
    }

    public function test_note_is_optional_and_past_dates_are_allowed(): void
    {
        $this->deposit(['note' => null, 'date' => '2026-10-02', 'amount' => 500])->assertSessionHasNoErrors();

        $this->assertNull($this->inTenant(fn () => Contribution::query()->sole())->note);
        $this->assertSame('Setoran langsung A-07', $this->inTenant(fn () => CashTransaction::query()->sole())->description);
        $this->assertSame(-6000, $this->balance());
    }

    // F06-02
    public function test_required_fields_and_invalid_amounts_are_rejected(): void
    {
        $this->deposit(['house_id' => null])->assertSessionHasErrors('house_id');
        $this->deposit(['house_id' => 'A-07'])->assertSessionHasErrors('house_id');
        $this->deposit(['house_id' => 999999])->assertNotFound();

        foreach ([null, '', 0, -500, 1500.5, '15.000', 'banyak', 10000001] as $amount) {
            $this->deposit(['amount' => $amount])->assertSessionHasErrors('amount');
        }

        $this->deposit(['date' => null])->assertSessionHasErrors('date');
        $this->deposit(['note' => str_repeat('a', 151)])->assertSessionHasErrors('note');
        $this->deposit(['client_uuid' => null])->assertSessionHasErrors('client_uuid');
        $this->deposit(['client_uuid' => 'bukan-uuid'])->assertSessionHasErrors('client_uuid');

        $this->assertSame(0, $this->deposits());
        $this->assertSame(0, $this->cashBalance());
    }

    // F06-03
    public function test_house_without_active_resident_on_that_date_is_rejected(): void
    {
        $this->deposit(['house_id' => $this->vacantHouse->id])->assertSessionHasErrors('house_id');
        // A-08 baru dihuni 10 Okt: tanggal 9 ditolak, tanggal 10 diterima.
        $this->deposit(['house_id' => $this->lateHouse->id, 'date' => '2026-10-09'])->assertSessionHasErrors('house_id');
        $this->assertSame(0, $this->deposits());

        $this->deposit(['house_id' => $this->lateHouse->id, 'date' => '2026-10-10'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->deposits());
    }

    public function test_deposit_goes_to_the_resident_living_there_on_that_date(): void
    {
        // A-07 berganti penghuni: Bu Rina sampai 5 Okt, Pak Ganti mulai 6 Okt.
        $next = $this->inTenant(function (): Occupancy {
            $this->occupancy->update(['ends_on' => '2026-10-05']);

            return Occupancy::factory()->for($this->house)->between('2026-10-06')->create(['resident_name' => 'Pak Ganti']);
        });

        $this->deposit(['date' => '2026-10-04'])->assertSessionHas('status', 'Setoran Rp 15.000 untuk A-07 (Bu Rina) tersimpan.');
        $this->deposit(['date' => '2026-10-12'])->assertSessionHas('status', 'Setoran Rp 15.000 untuk A-07 (Pak Ganti) tersimpan.');

        $owners = $this->inTenant(fn () => Contribution::query()->orderBy('date')->pluck('occupancy_id')->all());
        $this->assertSame([$this->occupancy->id, $next->id], $owners);
    }

    // F06-04
    public function test_double_submit_creates_only_one_deposit(): void
    {
        $uuid = (string) Str::uuid();

        $this->deposit(['client_uuid' => $uuid])->assertRedirect(self::DEPOSITS);
        $this->deposit(['client_uuid' => $uuid])->assertRedirect(self::DEPOSITS)->assertSessionHasNoErrors();

        $this->assertSame(1, $this->deposits());
        $this->assertSame(1, $this->inTenant(fn () => CashTransaction::query()->count()));
        $this->assertSame(15000, $this->cashBalance());

        // Form baru (UUID baru) memang setoran baru.
        $this->deposit()->assertSessionHasNoErrors();
        $this->assertSame(2, $this->deposits());
    }

    // F06-05
    public function test_date_in_a_closed_month_is_rejected_and_points_to_correction(): void
    {
        $this->inTenant(fn () => BookClosing::factory()->create(['month' => '2026-09', 'closed_by' => $this->treasurer->id]));
        $this->inTenant(fn () => $this->occupancy->update(['starts_on' => '2026-09-01']));

        $response = $this->deposit(['date' => '2026-09-30']);
        $response->assertSessionHasErrors('date');
        $this->assertStringContainsString('koreksi', session('errors')->first('date'));

        $this->assertSame(0, $this->deposits());
        $this->assertSame(0, $this->cashBalance());

        // Bulan berjalan tidak terpengaruh.
        $this->deposit(['date' => '2026-10-01'])->assertSessionHasNoErrors();
    }

    // F06-06
    public function test_future_dates_and_dates_before_go_live_are_rejected(): void
    {
        $this->inTenant(fn () => $this->occupancy->update(['starts_on' => '2026-08-01']));

        foreach (['2026-10-14', '2027-01-01', '2026-08-31', '13/10/2026', 'kemarin', '2026-02-30'] as $date) {
            $this->deposit(['date' => $date])->assertSessionHasErrors('date');
        }

        $this->assertSame(0, $this->deposits());

        // Batas: hari ini dan tanggal mulai pakai diterima.
        $this->deposit(['date' => '2026-10-13'])->assertSessionHasNoErrors();
        $this->deposit(['date' => '2026-09-01'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->deposits());
    }

    public function test_form_lists_houses_with_todays_resident_and_balance(): void
    {
        $this->get(self::DIRECT)->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Deposits/Direct')
            ->where('today', '2026-10-13')
            ->where('minDate', '2026-09-01')
            ->where('dailyRate', 500)
            ->where('quickAmounts', [5000, 10000, 15000, 30000])
            ->has('houses', 3)
            ->where('houses.0.code', 'A-07')
            ->where('houses.0.resident', 'Bu Rina')
            ->where('houses.0.balance', -6500)
            ->where('houses.0.status', 'arrears')
            ->where('houses.1.code', 'A-08')
            ->where('houses.1.balance', -2000)
            ->where('houses.2.code', 'B-01')
            ->where('houses.2.resident', null)
            ->where('houses.2.balance', null));
    }

    public function test_recent_direct_deposits_show_on_the_deposits_tab(): void
    {
        $this->deposit(['date' => '2026-10-12', 'amount' => 5000, 'note' => null]);
        $this->deposit();

        $this->get(self::DEPOSITS)->assertInertia(fn (Assert $page) => $page
            ->has('direct', 2)
            ->where('direct.0.date', '2026-10-13')
            ->where('direct.0.house', 'A-07')
            ->where('direct.0.resident', 'Bu Rina')
            ->where('direct.0.amount', 15000)
            ->where('direct.0.note', 'Titip sebelum mudik')
            ->where('direct.1.amount', 5000));
    }

    public function test_only_treasurers_of_this_tenant_can_record_direct_deposits(): void
    {
        $foreign = $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => House::factory()->create());
        $this->deposit(['house_id' => $foreign->id])->assertNotFound();

        auth()->logout();
        $this->flushSession();
        $this->actingAs(User::factory()->forTenant($this->tenant)->create());

        $this->get(self::DIRECT)->assertForbidden();
        $this->deposit()->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get(self::DIRECT)->assertRedirect('/griya-demo/login');
        $this->deposit()->assertRedirect('/griya-demo/login');

        $this->assertSame(0, $this->deposits());
    }
}
