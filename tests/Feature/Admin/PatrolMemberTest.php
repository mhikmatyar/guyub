<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PatrolMemberTest extends TestCase
{
    use RefreshDatabase;

    private const GROUPS = '/griya-demo/admin/kelompok';

    private const MEMBERS = '/griya-demo/admin/anggota-ronda';

    private const PERIODS = '/griya-demo/admin/periode-ronda';

    private Tenant $tenant;

    private TenantContext $context;

    private PatrolPeriod $period;

    private PatrolGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-10-06 10:00:00');

        $this->tenant = Tenant::factory()->create(['slug' => 'griya-demo']);
        $this->context = $this->app->make(TenantContext::class);

        $this->period = $this->inTenant(fn () => PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']));
        $this->group = $this->groupIn($this->period, 1, 1);

        $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]));
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function groupIn(PatrolPeriod $period, int $number, int $weekday): PatrolGroup
    {
        return $this->inTenant(fn () => PatrolGroup::factory()->for($period, 'period')->numbered($number, $weekday)->create());
    }

    private function member(string $name, ?PatrolGroup $group = null, ?string $phone = null): PatrolMember
    {
        return $this->inTenant(fn () => PatrolMember::factory()->create([
            'patrol_group_id' => ($group ?? $this->group)->id,
            'name' => $name,
            'phone' => $phone,
        ]));
    }

    private function show(?PatrolGroup $group = null): string
    {
        return self::GROUPS.'/'.($group ?? $this->group)->id;
    }

    private function add(array $data, ?PatrolGroup $group = null)
    {
        return $this->from($this->show($group))->post($this->show($group).'/anggota', $data);
    }

    private function edit(PatrolMember $member, array $data)
    {
        return $this->from($this->show())->put(self::MEMBERS."/{$member->id}", $data);
    }

    /**
     * @return list<string>
     */
    private function names(?PatrolGroup $group = null): array
    {
        return $this->inTenant(fn () => ($group ?? $this->group)->members()->orderBy('name')->pluck('name')->all());
    }

    private function attend(PatrolMember $member, PatrolGroup $group, string $date): PatrolSession
    {
        return $this->inTenant(function () use ($member, $group, $date): PatrolSession {
            $session = PatrolSession::factory()->create(['date' => $date, 'patrol_group_id' => $group->id]);
            $session->attendees()->attach($member);

            return $session;
        });
    }

    // F03-06
    public function test_admin_adds_edits_and_removes_members(): void
    {
        $this->add(['name' => '  Pak Dodi  ', 'phone' => '0812-3456-7890'])
            ->assertRedirect($this->show())
            ->assertSessionHas('status', 'Pak Dodi ditambahkan ke Kelompok 1.');
        $this->add(['name' => 'Pak Anwar', 'phone' => ''])->assertSessionHasNoErrors();
        $this->add(['name' => 'Pak Catur'])->assertSessionHasNoErrors();

        $this->get($this->show())->assertInertia(fn (Assert $page) => $page
            ->component('Admin/PatrolGroups/Show')
            ->where('group.display_name', 'Kelompok 1')
            ->where('group.weekday_label', 'Senin')
            ->where('period.status', 'current')
            ->has('members', 3)
            ->where('members.0.name', 'Pak Anwar')
            ->where('members.0.phone', null)
            ->where('members.2.name', 'Pak Dodi')
            ->where('members.2.phone', '081234567890')
            ->where('members.2.attended_count', 0));

        $dodi = $this->inTenant(fn () => PatrolMember::query()->where('name', 'Pak Dodi')->sole());
        $this->assertSame($this->tenant->id, $dodi->tenant_id);

        $this->edit($dodi, ['name' => 'Pak Dodi Santoso', 'phone' => ''])
            ->assertRedirect($this->show())
            ->assertSessionHas('status', 'Data Pak Dodi Santoso diperbarui.');
        $this->assertNull($dodi->refresh()->phone);

        $catur = $this->inTenant(fn () => PatrolMember::query()->where('name', 'Pak Catur')->sole());
        $this->from($this->show())->delete(self::MEMBERS."/{$catur->id}")
            ->assertRedirect($this->show())
            ->assertSessionHas('status', 'Pak Catur dihapus dari kelompok.');

        $this->assertSame(['Pak Anwar', 'Pak Dodi Santoso'], $this->names());
        // Belum pernah hadir: dihapus sungguhan.
        $this->assertSame(0, DB::table('patrol_members')->where('id', $catur->id)->count());

        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page->where('selected.groups.0.members_count', 2));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidMembers(): array
    {
        return [
            'tanpa nama' => [['name' => ''], 'name'],
            'nama hanya spasi' => [['name' => '   '], 'name'],
            'nama terlalu panjang' => [['name' => str_repeat('a', 101)], 'name'],
            'HP huruf' => [['name' => 'Pak Dodi', 'phone' => 'nol delapan'], 'phone'],
            'HP terlalu pendek' => [['name' => 'Pak Dodi', 'phone' => '0812'], 'phone'],
        ];
    }

    // F03-07
    #[DataProvider('invalidMembers')]
    public function test_invalid_member_is_rejected(array $data, string $field): void
    {
        $this->add($data)->assertRedirect($this->show())->assertSessionHasErrors($field);
        $this->assertSame([], $this->names());

        $member = $this->member('Pak Eko');
        $this->edit($member, $data)->assertSessionHasErrors($field);
        $this->assertSame('Pak Eko', $member->refresh()->name);
    }

    // F03-07
    public function test_empty_name_message_is_in_indonesian(): void
    {
        $this->add(['name' => ''])->assertSessionHasErrors(['name' => 'Nama anggota wajib diisi.']);
    }

    public function test_same_name_twice_in_one_group_is_rejected_but_allowed_in_another_group(): void
    {
        $other = $this->groupIn($this->period, 2, 2);
        $this->member('Pak Dodi');

        $this->add(['name' => 'Pak Dodi'])->assertSessionHasErrors(['name' => 'Nama itu sudah ada di Kelompok 1.']);
        $this->add(['name' => 'Pak Dodi'], $other)->assertSessionHasNoErrors();

        $this->assertSame(['Pak Dodi'], $this->names());
        $this->assertSame(['Pak Dodi'], $this->names($other));
    }

    public function test_member_can_be_moved_to_another_group_of_the_same_period_only(): void
    {
        $other = $this->groupIn($this->period, 2, 2);
        $nextPeriod = $this->inTenant(fn () => PatrolPeriod::factory()->create(['starts_on' => '2027-01-01', 'ends_on' => '2027-03-31']));
        $elsewhere = $this->groupIn($nextPeriod, 1, 1);
        $member = $this->member('Pak Dodi');
        $this->member('Pak Fajar', $other);

        $this->get($this->show())->assertInertia(fn (Assert $page) => $page
            ->has('siblings', 1)
            ->where('siblings.0.id', $other->id));

        $this->edit($member, ['name' => 'Pak Dodi', 'patrol_group_id' => $elsewhere->id])
            ->assertSessionHasErrors(['patrol_group_id' => 'Kelompok tujuan tidak ada di periode jadwal ini.']);
        $this->edit($member, ['name' => 'Pak Fajar', 'patrol_group_id' => $other->id])->assertSessionHasErrors('name');
        $this->assertSame($this->group->id, $member->refresh()->patrol_group_id);

        $this->edit($member, ['name' => 'Pak Dodi', 'patrol_group_id' => $other->id])
            ->assertSessionHas('status', 'Pak Dodi dipindah ke Kelompok 2.');

        $this->assertSame([], $this->names());
        $this->assertSame(['Pak Dodi', 'Pak Fajar'], $this->names($other));
    }

    public function test_removing_a_member_keeps_the_attendance_of_past_sessions(): void
    {
        $member = $this->member('Pak Dodi');
        $session = $this->attend($member, $this->group, '2026-10-05');

        $this->get($this->show())->assertInertia(fn (Assert $page) => $page->where('members.0.attended_count', 1));

        $this->from($this->show())->delete(self::MEMBERS."/{$member->id}")->assertSessionHasNoErrors();

        $this->assertSame([], $this->names());
        $this->get($this->show())->assertInertia(fn (Assert $page) => $page->where('members', []));
        $this->assertSame(['Pak Dodi'], $this->inTenant(fn () => $session->attendees()->pluck('name')->all()));

        // Nama yang sama boleh didaftarkan lagi.
        $this->add(['name' => 'Pak Dodi'])->assertSessionHasNoErrors();
    }

    public function test_group_whose_member_attended_elsewhere_cannot_be_deleted(): void
    {
        $other = $this->groupIn($this->period, 2, 2);
        $member = $this->member('Pak Dodi');
        $this->attend($member, $this->group, '2026-10-05');
        $this->edit($member, ['name' => 'Pak Dodi', 'patrol_group_id' => $other->id])->assertSessionHasNoErrors();

        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page->where('selected.groups.1.can_delete', false));

        $this->from(self::GROUPS)->delete(self::GROUPS."/{$other->id}")->assertSessionHasErrors('group');

        $this->assertSame(1, DB::table('session_attendances')->count());
    }

    // F03-08
    public function test_rotation_creates_a_new_period_and_leaves_the_old_one_intact(): void
    {
        $second = $this->groupIn($this->period, 2, 2);
        $dodi = $this->member('Pak Dodi', phone: '081234567890');
        $this->member('Pak Anwar');
        $this->member('Pak Fajar', $second);
        $session = $this->attend($dodi, $this->group, '2026-10-05');

        $before = [
            'groups' => DB::table('patrol_groups')->orderBy('id')->get()->toArray(),
            'members' => DB::table('patrol_members')->orderBy('id')->get()->toArray(),
            'sessions' => DB::table('patrol_sessions')->orderBy('id')->get()->toArray(),
            'attendances' => DB::table('session_attendances')->get()->toArray(),
        ];

        $this->from(self::GROUPS)->post(self::PERIODS, [
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-03-31',
            'copy_from' => $this->period->id,
            'copy_members' => true,
        ])->assertSessionHasNoErrors();

        $new = $this->inTenant(fn () => PatrolPeriod::query()->whereDate('starts_on', '2027-01-01')->sole());
        $newGroups = $this->inTenant(fn () => $new->groups()->with('members')->orderBy('number')->get());

        // Susunan baru = salinan: kelompok & anggota baru, PIN sama.
        $this->assertSame([1, 2], $newGroups->pluck('number')->all());
        $this->assertSame([1, 2], $newGroups->pluck('weekday')->all());
        $this->assertSame($this->group->pin_hash, $newGroups[0]->pin_hash);
        $this->assertNotSame($this->group->id, $newGroups[0]->id);
        $this->assertEqualsCanonicalizing(['Pak Anwar', 'Pak Dodi'], $newGroups[0]->members->pluck('name')->all());
        $this->assertSame('081234567890', $newGroups[0]->members->firstWhere('name', 'Pak Dodi')->phone);
        $this->assertSame(['Pak Fajar'], $newGroups[1]->members->pluck('name')->all());

        // Komposisi baru: pindah dan hapus anggota di periode baru.
        $copyOfDodi = $newGroups[0]->members->firstWhere('name', 'Pak Dodi');
        $this->put(self::MEMBERS."/{$copyOfDodi->id}", ['name' => 'Pak Dodi', 'patrol_group_id' => $newGroups[1]->id])->assertSessionHasNoErrors();
        $this->delete(self::MEMBERS.'/'.$newGroups[0]->members->firstWhere('name', 'Pak Anwar')->id)->assertSessionHasNoErrors();
        $this->put(self::GROUPS."/{$newGroups[0]->id}/pin", ['pin' => '777888'])->assertSessionHasNoErrors();

        // Periode lama, kelompoknya, anggotanya, sesi, dan kehadirannya tidak berubah sedikit pun.
        $oldGroupIds = [$this->group->id, $second->id];

        $this->assertEquals($before['groups'], DB::table('patrol_groups')->whereIn('id', $oldGroupIds)->orderBy('id')->get()->toArray());
        $this->assertEquals($before['members'], DB::table('patrol_members')->whereIn('patrol_group_id', $oldGroupIds)->orderBy('id')->get()->toArray());
        $this->assertEquals($before['sessions'], DB::table('patrol_sessions')->orderBy('id')->get()->toArray());
        $this->assertEquals($before['attendances'], DB::table('session_attendances')->get()->toArray());
        $this->assertSame($this->group->id, $session->refresh()->patrol_group_id);
        $this->assertSame('2026-12-31', $this->period->refresh()->ends_on->toDateString());

        $this->get(self::GROUPS)->assertInertia(fn (Assert $page) => $page
            ->has('periods', 2)
            ->where('selected.id', $this->period->id)
            ->has('selected.groups', 2));
    }

    // F03-08
    public function test_rotation_can_copy_groups_without_members_or_start_empty(): void
    {
        $this->member('Pak Dodi');

        $this->from(self::GROUPS)->post(self::PERIODS, [
            'starts_on' => '2027-01-01', 'ends_on' => '2027-03-31', 'copy_from' => $this->period->id, 'copy_members' => false,
        ])->assertSessionHasNoErrors();
        $this->from(self::GROUPS)->post(self::PERIODS, [
            'starts_on' => '2027-04-01', 'ends_on' => '2027-06-30', 'copy_from' => '',
        ])->assertSessionHasNoErrors();

        [$second, $third] = $this->inTenant(fn () => PatrolPeriod::query()->whereDate('starts_on', '>', '2026-12-31')->orderBy('starts_on')->get()->all());

        $this->assertSame(1, $this->inTenant(fn () => $second->groups()->count()));
        $this->assertSame(0, $this->inTenant(fn () => PatrolMember::query()->whereIn('patrol_group_id', $second->groups()->select('id'))->count()));
        $this->assertSame(0, $this->inTenant(fn () => $third->groups()->count()));
    }

    public function test_rotation_cannot_copy_from_another_housing_estate_or_a_missing_period(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain']);
        $foreign = $this->context->run($other, function (): PatrolPeriod {
            $period = PatrolPeriod::factory()->create();
            PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();

            return $period;
        });

        foreach ([$foreign->id, 999999] as $copyFrom) {
            $this->from(self::GROUPS)->post(self::PERIODS, [
                'starts_on' => '2027-01-01', 'ends_on' => '2027-03-31', 'copy_from' => $copyFrom,
            ])->assertSessionHasErrors('copy_from');
        }

        $this->assertSame(1, $this->inTenant(fn () => PatrolPeriod::query()->count()));
    }

    // F03-09
    public function test_overlapping_period_is_rejected_and_nothing_is_copied(): void
    {
        $this->member('Pak Dodi');

        foreach ([['2026-12-31', '2027-03-31'], ['2026-09-01', '2026-10-01'], ['2026-11-01', '2026-11-30'], ['2026-01-01', '2027-12-31']] as [$startsOn, $endsOn]) {
            $this->from(self::GROUPS)->post(self::PERIODS, [
                'starts_on' => $startsOn, 'ends_on' => $endsOn, 'copy_from' => $this->period->id, 'copy_members' => true,
            ])->assertRedirect(self::GROUPS)->assertSessionHasErrors('starts_on');
        }

        $this->assertSame(1, $this->inTenant(fn () => PatrolPeriod::query()->count()));
        $this->assertSame(1, $this->inTenant(fn () => PatrolGroup::query()->count()));
        $this->assertSame(1, $this->inTenant(fn () => PatrolMember::query()->count()));
    }

    public function test_members_of_another_housing_estate_cannot_be_seen_or_changed(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain']);
        [$otherGroup, $otherMember] = $this->context->run($other, function (): array {
            $group = PatrolGroup::factory()->create();

            return [$group, PatrolMember::factory()->create(['patrol_group_id' => $group->id, 'name' => 'Pak Lain'])];
        });
        $member = $this->member('Pak Dodi');

        $this->get(self::GROUPS."/{$otherGroup->id}")->assertNotFound();
        $this->post(self::GROUPS."/{$otherGroup->id}/anggota", ['name' => 'Penyusup'])->assertNotFound();
        $this->put(self::MEMBERS."/{$otherMember->id}", ['name' => 'Diubah'])->assertNotFound();
        $this->delete(self::MEMBERS."/{$otherMember->id}")->assertNotFound();
        $this->edit($member, ['name' => 'Pak Dodi', 'patrol_group_id' => $otherGroup->id])->assertSessionHasErrors('patrol_group_id');

        $this->assertSame(['Pak Lain'], $this->context->run($other, fn () => PatrolMember::query()->pluck('name')->all()));
        $this->assertSame($this->group->id, $member->refresh()->patrol_group_id);
    }

    public function test_only_admins_can_manage_members(): void
    {
        $member = $this->member('Pak Dodi');

        $attempts = fn () => [
            $this->get($this->show()),
            $this->add(['name' => 'Pak Baru']),
            $this->edit($member, ['name' => 'Diubah']),
            $this->delete(self::MEMBERS."/{$member->id}"),
        ];

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());

        foreach ($attempts() as $response) {
            $response->assertForbidden();
        }

        auth()->logout();

        foreach ($attempts() as $response) {
            $response->assertRedirect('/griya-demo/login');
        }

        $this->assertSame(['Pak Dodi'], $this->names());
    }
}
