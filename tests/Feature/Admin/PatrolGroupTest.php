<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PatrolGroupTest extends TestCase
{
    use RefreshDatabase;

    private const GROUPS = '/griya-demo/admin/kelompok';

    private const PERIODS = '/griya-demo/admin/periode-ronda';

    private Tenant $tenant;

    private TenantContext $context;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-10-06 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo']);
        $this->context = $this->app->make(TenantContext::class);
        $this->admin = User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]);

        $this->actingAs($this->admin);
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function period(string $startsOn = '2026-10-01', string $endsOn = '2026-12-31'): PatrolPeriod
    {
        return $this->inTenant(fn () => PatrolPeriod::factory()->create(['starts_on' => $startsOn, 'ends_on' => $endsOn]));
    }

    private function group(PatrolPeriod $period, int $number, int $weekday): PatrolGroup
    {
        return $this->inTenant(fn () => PatrolGroup::factory()->for($period, 'period')->numbered($number, $weekday)->create());
    }

    private function addPeriod(mixed $startsOn, mixed $endsOn)
    {
        return $this->from(self::GROUPS)->post(self::PERIODS, ['starts_on' => $startsOn, 'ends_on' => $endsOn]);
    }

    private function addGroup(PatrolPeriod $period, array $data)
    {
        return $this->from(self::GROUPS)->post(self::PERIODS."/{$period->id}/kelompok", [
            'number' => 1,
            'weekday' => 1,
            'display_name' => '',
            'pin' => '246810',
            ...$data,
        ]);
    }

    private function changePin(PatrolGroup $group, mixed $pin)
    {
        return $this->from(self::GROUPS)->put(self::GROUPS."/{$group->id}/pin", ['pin' => $pin]);
    }

    private function groupCount(): int
    {
        return $this->inTenant(fn () => PatrolGroup::query()->count());
    }

    // F03-01
    public function test_admin_creates_a_schedule_period_and_it_is_active(): void
    {
        $response = $this->addPeriod('2026-10-01', '2026-12-31');

        $period = $this->inTenant(fn () => PatrolPeriod::query()->sole());

        $response
            ->assertRedirect(self::GROUPS.'?periode='.$period->id)
            ->assertSessionHas('status');

        $this->assertSame('2026-10-01', $period->starts_on->toDateString());
        $this->assertSame('2026-12-31', $period->ends_on->toDateString());
        $this->assertTrue($period->is_active);
        $this->assertSame($this->tenant->id, $period->tenant_id);

        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page
            ->component('Admin/PatrolGroups/Index')
            ->has('periods', 1)
            ->where('selected.id', $period->id)
            ->where('selected.status', 'current')
            ->where('selected.groups', []));
    }

    /**
     * @return array<string, array{mixed, mixed, string}>
     */
    public static function invalidPeriods(): array
    {
        return [
            'tanpa tanggal mulai' => ['', '2026-12-31', 'starts_on'],
            'tanpa tanggal selesai' => ['2026-10-01', '', 'ends_on'],
            'selesai sebelum mulai' => ['2026-12-31', '2026-10-01', 'ends_on'],
            'format salah' => ['01/10/2026', '2026-12-31', 'starts_on'],
            'tanggal tidak ada' => ['2026-10-01', '2026-02-31', 'ends_on'],
        ];
    }

    #[DataProvider('invalidPeriods')]
    public function test_invalid_period_is_rejected(mixed $startsOn, mixed $endsOn, string $field): void
    {
        $this->addPeriod($startsOn, $endsOn)->assertRedirect(self::GROUPS)->assertSessionHasErrors($field);

        $this->assertSame(0, $this->inTenant(fn () => PatrolPeriod::query()->count()));
    }

    public function test_period_overlapping_another_is_rejected_but_adjacent_is_allowed(): void
    {
        $this->period('2026-10-01', '2026-12-31');

        $this->addPeriod('2026-12-31', '2027-03-31')
            ->assertSessionHasErrors(['starts_on' => 'Tanggal beririsan dengan periode 01/10/2026 – 31/12/2026.']);
        $this->addPeriod('2026-09-01', '2026-10-01')->assertSessionHasErrors('starts_on');
        $this->addPeriod('2026-11-01', '2026-11-30')->assertSessionHasErrors('starts_on');

        $this->addPeriod('2027-01-01', '2027-03-31')->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant(fn () => PatrolPeriod::query()->count()));
    }

    public function test_admin_fixes_period_dates_without_stranding_recorded_sessions(): void
    {
        $period = $this->period('2026-10-01', '2026-12-31');
        $group = $this->group($period, 1, 1);
        $this->inTenant(fn () => PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $group->id]));

        $update = fn (string $startsOn, string $endsOn) => $this->from(self::GROUPS)
            ->put(self::PERIODS."/{$period->id}", ['starts_on' => $startsOn, 'ends_on' => $endsOn]);

        $update('2026-10-06', '2026-12-31')
            ->assertSessionHasErrors(['starts_on' => 'Sudah ada sesi ronda tanggal 05/10/2026 di periode ini.']);

        // Tidak dianggap beririsan dengan dirinya sendiri.
        $update('2026-10-05', '2026-12-30')->assertSessionHasNoErrors();

        $this->assertSame('2026-10-05', $period->refresh()->starts_on->toDateString());
        $this->assertSame('2026-12-30', $period->ends_on->toDateString());
    }

    // F03-02
    public function test_admin_creates_seven_groups_each_with_its_own_duty_day(): void
    {
        $period = $this->period();

        // Kelompok 1 = Senin ... Kelompok 6 = Sabtu, Kelompok 7 = Minggu (0).
        foreach (range(1, 7) as $number) {
            $this->addGroup($period, ['number' => $number, 'weekday' => $number % 7])
                ->assertRedirect(self::GROUPS)
                ->assertSessionHas('status', "Kelompok {$number} ditambahkan.");
        }

        $groups = $this->inTenant(fn () => PatrolGroup::query()->orderBy('number')->get());

        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $groups->pluck('number')->all());
        $this->assertSame([1, 2, 3, 4, 5, 6, 0], $groups->pluck('weekday')->all());
        $this->assertSame('Kelompok 3', $groups[2]->display_name);
        $this->assertTrue($groups->every(fn (PatrolGroup $group) => $group->patrol_period_id === $period->id
            && $group->tenant_id === $this->tenant->id));

        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page
            ->has('selected.groups', 7)
            ->where('selected.groups.0.weekday_label', 'Senin')
            ->where('selected.groups.6.weekday_label', 'Minggu')
            ->where('selected.groups.0.can_delete', true)
            ->where('periods.0.groups_count', 7));
    }

    public function test_group_can_have_a_custom_display_name(): void
    {
        $period = $this->period();

        $this->addGroup($period, ['display_name' => '  Regu Melati  '])->assertSessionHasNoErrors();

        $this->assertSame('Regu Melati', $this->inTenant(fn () => PatrolGroup::query()->sole()->display_name));
    }

    // F03-03
    public function test_duplicate_duty_day_or_number_in_a_period_is_rejected(): void
    {
        $period = $this->period();
        $this->group($period, 1, 1);

        $this->addGroup($period, ['number' => 2, 'weekday' => 1])
            ->assertRedirect(self::GROUPS)
            ->assertSessionHasErrors(['weekday' => 'Hari Senin sudah menjadi hari tugas Kelompok 1.']);

        $this->addGroup($period, ['number' => 1, 'weekday' => 2])
            ->assertSessionHasErrors(['number' => 'Nomor kelompok 1 sudah dipakai di periode ini.']);

        $this->assertSame(1, $this->groupCount());
    }

    public function test_same_duty_day_is_allowed_in_another_period(): void
    {
        $this->group($this->period('2026-10-01', '2026-12-31'), 1, 1);
        $next = $this->period('2027-01-01', '2027-03-31');

        $this->addGroup($next, ['number' => 1, 'weekday' => 1])->assertSessionHasNoErrors();

        $this->assertSame(2, $this->groupCount());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidGroups(): array
    {
        return [
            'tanpa nomor' => [['number' => ''], 'number'],
            'nomor 0' => [['number' => 0], 'number'],
            'nomor 8' => [['number' => 8], 'number'],
            'nomor bukan angka' => [['number' => 'dua'], 'number'],
            'tanpa hari' => [['weekday' => ''], 'weekday'],
            'hari 7' => [['weekday' => 7], 'weekday'],
            'nama terlalu panjang' => [['display_name' => str_repeat('a', 51)], 'display_name'],
        ];
    }

    #[DataProvider('invalidGroups')]
    public function test_invalid_group_is_rejected(array $data, string $field): void
    {
        $this->addGroup($this->period(), $data)->assertRedirect(self::GROUPS)->assertSessionHasErrors($field);

        $this->assertSame(0, $this->groupCount());
    }

    public function test_admin_edits_a_group_without_touching_its_pin(): void
    {
        $period = $this->period();
        $group = $this->group($period, 1, 1);
        $this->group($period, 2, 2);
        $pinHash = $group->pin_hash;

        $update = fn (array $data) => $this->from(self::GROUPS)->put(self::GROUPS."/{$group->id}", $data);

        $update(['number' => 2, 'weekday' => 1, 'display_name' => 'Kelompok 1'])->assertSessionHasErrors('number');
        $update(['number' => 1, 'weekday' => 2, 'display_name' => 'Kelompok 1'])->assertSessionHasErrors('weekday');

        // Nomor dan hari miliknya sendiri tidak dianggap duplikat; kiriman "pin" diabaikan.
        $update(['number' => 1, 'weekday' => 3, 'display_name' => 'Regu Rabu', 'pin' => '999999'])
            ->assertRedirect(self::GROUPS)
            ->assertSessionHas('status', 'Regu Rabu diperbarui.');

        $group->refresh();

        $this->assertSame(3, $group->weekday);
        $this->assertSame('Regu Rabu', $group->display_name);
        $this->assertSame($pinHash, $group->pin_hash);
    }

    // F03-04
    public function test_group_pin_is_stored_hashed_and_can_be_replaced(): void
    {
        $period = $this->period();
        $this->addGroup($period, ['pin' => '246810'])->assertSessionHasNoErrors();

        $group = $this->inTenant(fn () => PatrolGroup::query()->sole());

        $this->assertNotSame('246810', $group->pin_hash);
        $this->assertTrue(Hash::check('246810', $group->pin_hash));

        $this->changePin($group, '135790')
            ->assertRedirect(self::GROUPS)
            ->assertSessionHas('status');

        $group->refresh();

        $this->assertTrue(Hash::check('135790', $group->pin_hash));
        $this->assertFalse(Hash::check('246810', $group->pin_hash));

        // Penggantian PIN tercatat di jejak audit, tanpa PIN-nya.
        $log = $this->inTenant(fn () => AuditLog::query()->sole());

        $this->assertSame('patrol_group.pin_changed', $log->action);
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertNull($log->old_values);
        $this->assertNull($log->new_values);
    }

    // F03-04
    public function test_new_pin_works_for_group_login_and_the_old_one_does_not(): void
    {
        $group = $this->group($this->period(), 2, 2);
        $this->changePin($group, '135790')->assertSessionHasNoErrors();

        $login = fn (string $pin) => $this->from('/griya-demo/login')
            ->post('/griya-demo/login/kelompok', ['group_id' => $group->id, 'group_pin' => $pin]);

        $login('123456')->assertSessionHasErrors('group_pin');
        $login('135790')->assertRedirect('/griya-demo/ronda');
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPins(): array
    {
        return [
            'kosong' => [''],
            '3 digit' => ['123'],
            '7 digit' => ['1234567'],
            'huruf' => ['abcdef'],
            'campuran' => ['12a456'],
            'ada spasi' => ['12 456'],
        ];
    }

    // F03-05
    #[DataProvider('invalidPins')]
    public function test_invalid_pin_is_rejected_when_creating_or_changing(mixed $pin): void
    {
        $period = $this->period();

        $this->addGroup($period, ['pin' => $pin])->assertRedirect(self::GROUPS)->assertSessionHasErrors('pin');
        $this->assertSame(0, $this->groupCount());

        $group = $this->group($period, 1, 1);
        $pinHash = $group->pin_hash;

        $this->changePin($group, $pin)->assertRedirect(self::GROUPS)->assertSessionHasErrors('pin');
        $this->assertSame($pinHash, $group->refresh()->pin_hash);
    }

    public function test_pin_message_is_in_indonesian_and_pin_is_not_flashed_back(): void
    {
        $this->addGroup($this->period(), ['pin' => '123'])
            ->assertSessionHasErrors(['pin' => 'PIN harus 6 angka.'])
            ->assertSessionMissing('_old_input.pin');
    }

    public function test_pin_hash_is_never_sent_to_the_browser(): void
    {
        $this->group($this->period(), 1, 1);

        $content = $this->get(self::GROUPS)->assertOk()->getContent();

        $this->assertStringNotContainsString('pin_hash', $content);
        $this->assertStringNotContainsString('$2y$', $content);
    }

    public function test_admin_deletes_a_group_but_not_one_with_patrol_sessions(): void
    {
        $period = $this->period();
        $empty = $this->group($period, 1, 1);
        $used = $this->group($period, 2, 2);

        $this->inTenant(function () use ($empty, $used): void {
            PatrolMember::factory()->create(['patrol_group_id' => $empty->id]);
            PatrolSession::factory()->create(['date' => '2026-10-06', 'patrol_group_id' => $used->id]);
        });

        $this->from(self::GROUPS)->delete(self::GROUPS."/{$used->id}")
            ->assertSessionHasErrors(['group' => 'Kelompok 2 sudah punya riwayat sesi ronda, jadi tidak bisa dihapus.']);

        $this->from(self::GROUPS)->delete(self::GROUPS."/{$empty->id}")
            ->assertRedirect(self::GROUPS)
            ->assertSessionHas('status', 'Kelompok 1 dihapus.');

        $this->assertSame([2], $this->inTenant(fn () => PatrolGroup::query()->pluck('number')->all()));
        $this->assertSame(0, $this->inTenant(fn () => PatrolMember::query()->count()));

        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page->where('selected.groups.0.can_delete', false));
    }

    public function test_page_shows_the_running_period_by_default_and_any_period_on_request(): void
    {
        $past = $this->period('2026-07-01', '2026-09-30');
        $current = $this->period('2026-10-01', '2026-12-31');
        $upcoming = $this->period('2027-01-01', '2027-03-31');

        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page
            ->has('periods', 3)
            ->where('periods.0.status', 'upcoming')
            ->where('periods.1.status', 'current')
            ->where('periods.2.status', 'past')
            ->where('selected.id', $current->id));

        $this->get(self::GROUPS.'?periode='.$past->id)->assertInertia(fn (Assert $page) => $page->where('selected.id', $past->id));
        $this->get(self::GROUPS.'?periode='.$upcoming->id)->assertInertia(fn (Assert $page) => $page->where('selected.id', $upcoming->id));
        $this->get(self::GROUPS.'?periode=abc')->assertInertia(fn (Assert $page) => $page->where('selected.id', $current->id));
    }

    public function test_page_without_any_period_shows_nothing_selected(): void
    {
        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page
            ->where('periods', [])
            ->where('selected', null)
            ->where('maxGroups', 7)
            ->has('weekdays', 7)
            ->where('weekdays.0.label', 'Senin'));
    }

    public function test_groups_of_another_housing_estate_cannot_be_seen_or_changed(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain']);
        [$otherPeriod, $otherGroup] = $this->context->run($other, function (): array {
            $period = PatrolPeriod::factory()->create();

            return [$period, PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create()];
        });
        $pinHash = $otherGroup->pin_hash;

        $this->get(self::GROUPS.'?periode='.$otherPeriod->id)->assertInertia(fn (Assert $page) => $page
            ->where('periods', [])
            ->where('selected', null));

        $this->addGroup($otherPeriod, ['number' => 2, 'weekday' => 2])->assertNotFound();
        $this->put(self::PERIODS."/{$otherPeriod->id}", ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-31'])->assertNotFound();
        $this->put(self::GROUPS."/{$otherGroup->id}", ['number' => 3, 'weekday' => 3])->assertNotFound();
        $this->changePin($otherGroup, '999999')->assertNotFound();
        $this->delete(self::GROUPS."/{$otherGroup->id}")->assertNotFound();

        // Periode perumahan lain tidak ikut dihitung sebagai irisan.
        $this->addPeriod('2026-10-01', '2026-12-31')->assertSessionHasNoErrors();

        $this->assertSame($pinHash, $this->context->run($other, fn () => $otherGroup->refresh()->pin_hash));
        $this->assertSame(1, $this->context->run($other, fn () => PatrolGroup::query()->count()));
    }

    public function test_only_admins_can_manage_patrol_groups(): void
    {
        $period = $this->period();
        $group = $this->group($period, 1, 1);

        $attempts = fn () => [
            $this->get(self::GROUPS),
            $this->addPeriod('2027-01-01', '2027-03-31'),
            $this->addGroup($period, ['number' => 2, 'weekday' => 2]),
            $this->put(self::GROUPS."/{$group->id}", ['number' => 1, 'weekday' => 4]),
            $this->changePin($group, '999999'),
            $this->delete(self::GROUPS."/{$group->id}"),
        ];

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        foreach ($attempts() as $response) {
            $response->assertForbidden();
        }

        auth()->logout();

        foreach ($attempts() as $response) {
            $response->assertRedirect('/griya-demo/login');
        }

        $this->assertSame(1, $this->groupCount());
        $this->assertSame(1, $this->inTenant(fn () => $group->refresh()->weekday));
    }
}
