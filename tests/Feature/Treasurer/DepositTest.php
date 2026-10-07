<?php

namespace Tests\Feature\Treasurer;

use App\Enums\CashDirection;
use App\Enums\CashKind;
use App\Enums\PatrolSessionStatus;
use App\Models\CashTransaction;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CashService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DepositTest extends TestCase
{
    use RefreshDatabase;

    private const DEPOSITS = '/griya-demo/bendahara/setoran';

    private Tenant $tenant;

    private TenantContext $context;

    private User $treasurer;

    private PatrolGroup $group;

    private DuesType $jimpitan;

    /** @var list<Occupancy> penghuni A-01, A-02, B-01 */
    private array $occupancies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-13 23:30:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);
        $this->treasurer = User::factory()->forTenant($this->tenant)->treasurer()->create(['name' => 'Bu Sari']);

        $this->inTenant(function (): void {
            $this->jimpitan = DuesType::jimpitan();
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            $this->group = PatrolGroup::factory()->for($period, 'period')->numbered(2, 2)->create();

            $this->occupancies = collect([['A', '01'], ['A', '02'], ['B', '01']])->map(fn (array $code) => Occupancy::factory()
                ->for(House::factory()->create(['block' => $code[0], 'number' => $code[1]]))
                ->between('2026-10-01')
                ->create())
                ->all();
        });

        $this->actingAs($this->treasurer);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    /**
     * Sesi dengan catatan untuk A-01, A-02, B-01 (sesuai urutan $amounts).
     *
     * @param  list<int>  $amounts
     */
    private function night(array $amounts = [20000, 28500, 0], PatrolSessionStatus $status = PatrolSessionStatus::Submitted, string $date = '2026-10-13'): PatrolSession
    {
        return $this->inTenant(function () use ($amounts, $status, $date): PatrolSession {
            $session = PatrolSession::factory()->create([
                'date' => $date,
                'patrol_group_id' => $this->group->id,
                'status' => $status,
                'recorded_total' => $status === PatrolSessionStatus::Open ? 0 : array_sum($amounts),
                'submitted_at' => $status === PatrolSessionStatus::Open ? null : now(),
            ]);

            foreach (['Pak Yanto', 'Pak Darto'] as $name) {
                $session->attendees()->attach(PatrolMember::query()->firstOrCreate(['patrol_group_id' => $this->group->id, 'name' => $name]));
            }

            foreach ($amounts as $index => $amount) {
                Contribution::factory()->forOccupancy($this->occupancies[$index])->for($this->jimpitan, 'duesType')->forSession($session)->create(['amount' => $amount]);
            }

            return $session;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function confirm(PatrolSession $session, array $data): TestResponse
    {
        return $this->post(self::DEPOSITS."/{$session->id}/konfirmasi", $data);
    }

    private function cashBalance(): int
    {
        return $this->inTenant(fn () => $this->app->make(CashService::class)->balanceAsOf('2026-12-31'));
    }

    /**
     * @return Collection<int, CashTransaction>
     */
    private function deposits()
    {
        return $this->inTenant(fn () => CashTransaction::query()->where('kind', CashKind::PatrolDeposit)->get());
    }

    // F05-04
    public function test_matching_amount_confirms_the_session_and_adds_one_cash_entry(): void
    {
        $session = $this->night();

        $this->confirm($session, ['received_amount' => 48500])
            ->assertRedirect(self::DEPOSITS."/{$session->id}")
            ->assertSessionHas('status');

        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(PatrolSessionStatus::Confirmed, $session->status);
        $this->assertSame(48500, $session->recorded_total);
        $this->assertSame(48500, $session->received_amount);
        $this->assertSame(0, $session->difference);
        $this->assertNull($session->difference_note);
        $this->assertSame($this->treasurer->id, $session->confirmed_by);
        $this->assertNotNull($session->confirmed_at);

        $deposits = $this->deposits();
        $this->assertCount(1, $deposits);
        $this->assertSame($deposits[0]->id, $session->cash_transaction_id);
        $this->assertSame(48500, $deposits[0]->amount);
        $this->assertSame(CashDirection::In, $deposits[0]->direction);
        $this->assertSame('2026-10-13', $deposits[0]->date->toDateString());
        $this->assertSame($session->id, $deposits[0]->patrol_session_id);
        $this->assertSame($this->treasurer->id, $deposits[0]->recorded_by);
        $this->assertSame('Jimpitan Kelompok 2', $deposits[0]->description);
        $this->assertSame(48500, $this->cashBalance());
    }

    // F05-05
    public function test_shortage_is_stored_with_its_note_and_cash_gets_the_received_amount(): void
    {
        $session = $this->night();

        $this->confirm($session, ['received_amount' => 48000, 'difference_note' => '  Receh blok B tercecer  '])->assertSessionHasNoErrors();

        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(PatrolSessionStatus::Confirmed, $session->status);
        $this->assertSame(48000, $session->received_amount);
        $this->assertSame(-500, $session->difference);
        $this->assertSame('Receh blok B tercecer', $session->difference_note);
        $this->assertSame(48000, $this->cashBalance());
    }

    // F05-06
    public function test_excess_is_stored_with_its_note(): void
    {
        $session = $this->night();

        $this->confirm($session, ['received_amount' => 49000, 'difference_note' => 'Ada uang titipan tanpa nama'])->assertSessionHasNoErrors();

        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(500, $session->difference);
        $this->assertSame('Ada uang titipan tanpa nama', $session->difference_note);
        $this->assertSame(49000, $this->cashBalance());
    }

    // F05-07
    public function test_difference_without_note_is_rejected(): void
    {
        $session = $this->night();

        foreach ([[], ['difference_note' => ''], ['difference_note' => '   ']] as $note) {
            $this->confirm($session, ['received_amount' => 48000, ...$note])->assertSessionHasErrors('difference_note');
        }

        $this->assertSame(PatrolSessionStatus::Submitted, $this->inTenant(fn () => $session->fresh())->status);
        $this->assertCount(0, $this->deposits());
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        $session = $this->night();

        foreach ([null, '', -1, 48500.5, '48.500', 'banyak', 100000001] as $amount) {
            $this->confirm($session, ['received_amount' => $amount, 'difference_note' => 'x'])->assertSessionHasErrors('received_amount');
        }

        $this->confirm($session, ['received_amount' => 48000, 'difference_note' => str_repeat('a', 501)])->assertSessionHasErrors('difference_note');

        $this->assertCount(0, $this->deposits());
    }

    // F05-08
    public function test_confirming_twice_creates_only_one_cash_entry(): void
    {
        $session = $this->night();

        $this->confirm($session, ['received_amount' => 48500])->assertSessionHasNoErrors();
        $this->confirm($session, ['received_amount' => 48500])->assertSessionHasNoErrors()->assertRedirect(self::DEPOSITS."/{$session->id}");

        $this->assertCount(1, $this->deposits());
        $this->assertSame(48500, $this->cashBalance());
    }

    // F05-09
    public function test_confirmed_session_cannot_be_changed_through_this_endpoint(): void
    {
        $session = $this->night();
        $this->confirm($session, ['received_amount' => 48500]);
        $confirmedAt = $this->inTenant(fn () => $session->fresh())->confirmed_at;

        $this->travel(5)->minutes();
        $this->confirm($session, ['received_amount' => 40000, 'difference_note' => 'Ralat'])->assertSessionHasErrors('session');

        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(48500, $session->received_amount);
        $this->assertSame(0, $session->difference);
        $this->assertNull($session->difference_note);
        $this->assertTrue($confirmedAt->equalTo($session->confirmed_at));
        $this->assertCount(1, $this->deposits());
        $this->assertSame(48500, $this->cashBalance());
    }

    // F05-10
    public function test_open_or_no_session_night_cannot_be_confirmed(): void
    {
        $open = $this->night([1000], PatrolSessionStatus::Open);
        $none = $this->inTenant(fn () => PatrolSession::factory()->noSession()->create(['date' => '2026-10-12']));

        $this->confirm($open, ['received_amount' => 1000])->assertSessionHasErrors('session');
        $this->confirm($none, ['received_amount' => 0])->assertSessionHasErrors('session');

        $this->assertSame(PatrolSessionStatus::Open, $this->inTenant(fn () => $open->fresh())->status);
        $this->assertSame(PatrolSessionStatus::NoSession, $this->inTenant(fn () => $none->fresh())->status);
        $this->assertCount(0, $this->deposits());
    }

    public function test_nothing_received_locks_the_session_without_a_cash_entry(): void
    {
        $empty = $this->night([0, 0, 0]);

        $this->confirm($empty, ['received_amount' => 0])->assertSessionHasNoErrors();

        $empty = $this->inTenant(fn () => $empty->fresh());
        $this->assertSame(PatrolSessionStatus::Confirmed, $empty->status);
        $this->assertSame(0, $empty->difference);
        $this->assertNull($empty->cash_transaction_id);
        $this->assertCount(0, $this->deposits());
    }

    public function test_recorded_total_follows_the_contributions_at_confirmation(): void
    {
        $session = $this->night();
        // Angka ringkasan di sesi usang; yang dipegang adalah catatan per rumah.
        $this->inTenant(fn () => $session->update(['recorded_total' => 1]));

        $this->confirm($session, ['received_amount' => 48500])->assertSessionHasNoErrors();

        $session = $this->inTenant(fn () => $session->fresh());
        $this->assertSame(48500, $session->recorded_total);
        $this->assertSame(0, $session->difference);
    }

    public function test_list_groups_sessions_by_what_the_treasurer_must_do(): void
    {
        $older = $this->night([1000, 0, 0], PatrolSessionStatus::Submitted, '2026-10-06');
        $newer = $this->night();
        $open = $this->night([500], PatrolSessionStatus::Open, '2026-10-12');
        $locked = $this->night([2000, 2000, 2000], PatrolSessionStatus::Submitted, '2026-10-05');
        $this->confirm($locked, ['received_amount' => 5500, 'difference_note' => 'Kurang 500']);
        $this->inTenant(fn () => PatrolSession::factory()->noSession()->create(['date' => '2026-10-07']));
        $this->context->run(Tenant::factory()->create(['slug' => 'lain']), fn () => PatrolSession::factory()->create(['date' => '2026-10-08', 'status' => PatrolSessionStatus::Submitted]));

        $this->get(self::DEPOSITS)->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Deposits/Index')
            ->has('waiting', 2)
            ->where('waiting.0.id', $older->id)
            ->where('waiting.0.recorded_total', 1000)
            ->where('waiting.1.id', $newer->id)
            ->where('waiting.1.date', '2026-10-13')
            ->where('waiting.1.group', 'Kelompok 2')
            ->where('waiting.1.recorded_total', 48500)
            ->where('waiting.1.houses_checked', 3)
            ->where('waiting.1.attendees', ['Pak Darto', 'Pak Yanto'])
            ->has('open', 1)
            ->where('open.0.id', $open->id)
            ->where('open.0.recorded_total', 500)
            ->has('confirmed', 1)
            ->where('confirmed.0.id', $locked->id)
            ->where('confirmed.0.received_amount', 5500)
            ->where('confirmed.0.difference', -500));
    }

    public function test_reconcile_page_shows_the_officers_record(): void
    {
        $session = $this->night();

        $this->get(self::DEPOSITS."/{$session->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Treasurer/Deposits/Show')
            ->where('session.id', $session->id)
            ->where('session.status', 'submitted')
            ->where('session.group', 'Kelompok 2')
            ->where('session.recorded_total', 48500)
            ->where('session.houses_checked', 3)
            ->where('session.houses', 3)
            ->where('session.attendees', ['Pak Darto', 'Pak Yanto'])
            ->where('session.received_amount', null)
            ->where('session.confirmed_by', null));

        $this->confirm($session, ['received_amount' => 48000, 'difference_note' => 'Kurang 500']);

        $this->get(self::DEPOSITS."/{$session->id}")->assertInertia(fn (Assert $page) => $page
            ->where('session.status', 'confirmed')
            ->where('session.received_amount', 48000)
            ->where('session.difference', -500)
            ->where('session.difference_note', 'Kurang 500')
            ->where('session.confirmed_by', 'Bu Sari'));

        $none = $this->inTenant(fn () => PatrolSession::factory()->noSession()->create(['date' => '2026-10-12']));
        $this->get(self::DEPOSITS."/{$none->id}")->assertNotFound();
    }

    public function test_session_of_another_tenant_cannot_be_opened_or_confirmed(): void
    {
        $foreign = $this->context->run(
            Tenant::factory()->create(['slug' => 'lain']),
            fn () => PatrolSession::factory()->create(['date' => '2026-10-13', 'status' => PatrolSessionStatus::Submitted]),
        );

        $this->get(self::DEPOSITS."/{$foreign->id}")->assertNotFound();
        $this->confirm($foreign, ['received_amount' => 0])->assertNotFound();

        $this->assertSame('submitted', $foreign->newQuery()->withoutGlobalScopes()->find($foreign->id)->status->value);
    }

    public function test_only_treasurers_can_open_or_confirm_deposits(): void
    {
        $session = $this->night();
        $admin = User::factory()->forTenant($this->tenant)->create();

        auth()->logout();
        $this->flushSession();
        $this->actingAs($admin);

        $this->get(self::DEPOSITS)->assertForbidden();
        $this->get(self::DEPOSITS."/{$session->id}")->assertForbidden();
        $this->confirm($session, ['received_amount' => 48500])->assertForbidden();

        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get(self::DEPOSITS)->assertRedirect('/griya-demo/login');
        $this->confirm($session, ['received_amount' => 48500])->assertRedirect('/griya-demo/login');

        $this->assertSame(PatrolSessionStatus::Submitted, $this->inTenant(fn () => $session->fresh())->status);
        $this->assertCount(0, $this->deposits());
    }

    public function test_treasurer_tabs_render(): void
    {
        $this->get('/griya-demo/bendahara')->assertInertia(fn (Assert $page) => $page->component('Treasurer/Home'));
        $this->get('/griya-demo/bendahara/kas')->assertInertia(fn (Assert $page) => $page->component('Treasurer/ComingSoon')->where('tab', 'kas'));
        $this->get('/griya-demo/bendahara/warga')->assertInertia(fn (Assert $page) => $page->component('Treasurer/ComingSoon')->where('tab', 'warga'));
    }
}
