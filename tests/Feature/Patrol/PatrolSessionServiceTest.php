<?php

namespace Tests\Feature\Patrol;

use App\Enums\PatrolSessionStatus;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Services\PatrolSessionService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PatrolSessionServiceTest extends TestCase
{
    use RefreshDatabase;

    private PatrolSessionService $service;

    private PatrolPeriod $period;

    /** Kelompok 1 = Senin (weekday 1). 05/10/2026 adalah hari Senin. */
    private PatrolGroup $monday;

    private PatrolGroup $tuesday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(TenantContext::class)->set(Tenant::factory()->create(['timezone' => 'Asia/Jakarta']));
        $this->service = $this->app->make(PatrolSessionService::class);

        $this->period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
        $this->monday = PatrolGroup::factory()->for($this->period, 'period')->numbered(1, 1)->create();
        $this->tuesday = PatrolGroup::factory()->for($this->period, 'period')->numbered(2, 2)->create();
    }

    private function night(string $localTime): string
    {
        return $this->service->nightDate(now()->parse($localTime, 'Asia/Jakarta'))->toDateString();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function nightDates(): array
    {
        return [
            'sore sebelum ronda' => ['2026-10-05 17:00:00', '2026-10-05'],
            'malam' => ['2026-10-05 21:30:00', '2026-10-05'],
            'tepat tengah malam' => ['2026-10-06 00:00:00', '2026-10-05'],
            // F04-04
            'pukul 00.30' => ['2026-10-06 00:30:00', '2026-10-05'],
            'subuh' => ['2026-10-06 04:45:00', '2026-10-05'],
            // F04-05
            'pukul 11.59' => ['2026-10-06 11:59:59', '2026-10-05'],
            'pukul 12.00' => ['2026-10-06 12:00:00', '2026-10-06'],
            'lewat ganti bulan' => ['2026-11-01 01:00:00', '2026-10-31'],
            'lewat ganti tahun' => ['2027-01-01 02:00:00', '2026-12-31'],
        ];
    }

    // F04-04, F04-05
    #[DataProvider('nightDates')]
    public function test_night_date_follows_the_night_the_patrol_started(string $localTime, string $expected): void
    {
        $this->assertSame($expected, $this->night($localTime));
    }

    public function test_night_date_uses_the_housing_estate_timezone_not_the_server_clock(): void
    {
        // 05/10 22.00 UTC = 06/10 05.00 WIB → masih malam 05/10.
        $this->assertSame('2026-10-05', $this->service->nightDate(now()->parse('2026-10-05 22:00:00', 'UTC'))->toDateString());
        // 06/10 05.00 UTC = 06/10 12.00 WIB → sudah malam 06/10.
        $this->assertSame('2026-10-06', $this->service->nightDate(now()->parse('2026-10-06 05:00:00', 'UTC'))->toDateString());
    }

    // F04-01
    public function test_group_opens_a_session_on_its_duty_night(): void
    {
        $this->travelTo(now()->parse('2026-10-05 20:00:00', 'Asia/Jakarta'));

        $session = $this->service->openFor($this->monday);

        $this->assertSame('2026-10-05', $session->date->toDateString());
        $this->assertSame($this->monday->id, $session->patrol_group_id);
        $this->assertSame(PatrolSessionStatus::Open, $session->status);
        $this->assertSame(0, $session->fresh()->recorded_total);
        $this->assertSame(1, PatrolSession::query()->count());
    }

    // F04-04
    public function test_opening_after_midnight_still_belongs_to_the_previous_night(): void
    {
        $this->travelTo(now()->parse('2026-10-06 00:30:00', 'Asia/Jakarta'));

        // Selasa dini hari masih malam Senin: kelompok Senin yang boleh, kelompok Selasa belum.
        $session = $this->service->openFor($this->monday);
        $this->assertSame('2026-10-05', $session->date->toDateString());

        $this->expectException(ValidationException::class);
        $this->service->openFor($this->tuesday);
    }

    // F04-02
    public function test_group_cannot_open_a_session_on_another_groups_night(): void
    {
        $this->travelTo(now()->parse('2026-10-06 20:00:00', 'Asia/Jakarta'));

        $this->assertSame(
            'Malam ini (Selasa) bukan jadwal Kelompok 1. Jadwalnya setiap Senin malam.',
            $this->service->blockedReason($this->monday, $this->service->nightDate()),
        );
        $this->assertNull($this->service->blockedReason($this->tuesday, $this->service->nightDate()));

        try {
            $this->service->openFor($this->monday);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('session', $exception->errors());
        }

        $this->assertSame(0, PatrolSession::query()->count());
    }

    // F04-03
    public function test_opening_twice_on_the_same_night_returns_the_same_session(): void
    {
        $this->travelTo(now()->parse('2026-10-05 20:00:00', 'Asia/Jakarta'));
        $first = $this->service->openFor($this->monday);

        $this->travelTo(now()->parse('2026-10-06 01:15:00', 'Asia/Jakarta'));
        $second = $this->service->openFor($this->monday);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, PatrolSession::query()->count());
    }

    public function test_a_night_already_taken_by_someone_else_cannot_be_opened(): void
    {
        $this->travelTo(now()->parse('2026-10-05 20:00:00', 'Asia/Jakarta'));
        $night = $this->service->nightDate();

        // Sesi pengganti dipegang kelompok lain (tukar jadwal).
        $swap = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->tuesday->id]);
        $this->assertSame('Sesi ronda malam ini dipegang kelompok lain.', $this->service->blockedReason($this->monday, $night));
        // Kelompok pengganti boleh melanjutkan walau bukan hari tugasnya.
        $this->assertNull($this->service->blockedReason($this->tuesday, $night));
        $this->assertTrue($swap->is($this->service->openFor($this->tuesday)));

        $swap->delete();
        PatrolSession::factory()->noSession()->create(['date' => '2026-10-05']);
        $this->assertSame('Malam ini sudah dicatat tidak ada ronda oleh pengurus.', $this->service->blockedReason($this->monday, $night));
    }

    public function test_group_of_a_period_that_does_not_cover_the_night_cannot_open(): void
    {
        $next = PatrolPeriod::factory()->create(['starts_on' => '2027-01-01', 'ends_on' => '2027-03-31']);
        $future = PatrolGroup::factory()->for($next, 'period')->numbered(1, 1)->create();

        $this->travelTo(now()->parse('2026-10-05 20:00:00', 'Asia/Jakarta'));

        $this->assertSame('Jadwal kelompok ini tidak berlaku untuk malam ini.', $this->service->blockedReason($future, $this->service->nightDate()));
    }

    // F04-06, F04-07
    public function test_attendance_must_name_at_least_one_member_of_the_sessions_group(): void
    {
        $this->travelTo(now()->parse('2026-10-05 20:00:00', 'Asia/Jakarta'));
        $session = $this->service->openFor($this->monday);
        [$a, $b] = PatrolMember::factory()->count(2)->create(['patrol_group_id' => $this->monday->id])->all();
        $outsider = PatrolMember::factory()->create(['patrol_group_id' => $this->tuesday->id]);
        $removed = PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id]);
        $removed->delete();

        $this->service->setAttendance($session, [$a->id, $b->id, $a->id]);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $session->attendees()->pluck('patrol_members.id')->all());

        foreach ([[], [$a->id, $outsider->id], [$removed->id], [999999]] as $ids) {
            try {
                $this->service->setAttendance($session, $ids);
                $this->fail('Seharusnya ditolak.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('members', $exception->errors());
            }
        }

        // Daftar yang ditolak tidak mengubah yang sudah tersimpan.
        $this->assertSame(2, $session->attendees()->count());

        // Mengganti daftar = menimpa.
        $this->service->setAttendance($session, [$b->id]);
        $this->assertSame([$b->id], $session->attendees()->pluck('patrol_members.id')->all());
    }

    public function test_attendance_is_frozen_once_the_session_is_handed_over(): void
    {
        $this->travelTo(now()->parse('2026-10-05 20:00:00', 'Asia/Jakarta'));
        $session = $this->service->openFor($this->monday);
        $member = PatrolMember::factory()->create(['patrol_group_id' => $this->monday->id]);
        $session->update(['status' => PatrolSessionStatus::Submitted]);

        $this->expectException(ValidationException::class);
        $this->service->setAttendance($session, [$member->id]);
    }
}
