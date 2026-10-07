<?php

namespace Tests\Feature;

use App\Enums\PatrolSessionStatus;
use App\Enums\Role;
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
use App\Services\WhatsAppMessageBuilder;
use App\Support\Tenancy\TenantContext;
use Database\Factories\PatrolGroupFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WhatsAppMessageTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = '/griya-demo/admin/pengaturan';

    private Tenant $tenant;

    private TenantContext $context;

    private PatrolGroup $group;

    private PatrolSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(now()->parse('2026-10-05 22:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $type = DuesType::jimpitan();
            $period = PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']);
            // 05/10/2026 adalah hari Senin.
            $this->group = PatrolGroup::factory()->for($period, 'period')->numbered(1, 1)->create();
            $this->session = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $this->group->id, 'status' => PatrolSessionStatus::Submitted]);

            foreach (['Pak Budi', 'Pak Anwar'] as $name) {
                $this->session->attendees()->attach(PatrolMember::factory()->create(['patrol_group_id' => $this->group->id, 'name' => $name]));
            }

            // 3 rumah setor (total 48.500), 2 wadah kosong.
            foreach ([40000, 8000, 500, 0, 0] as $index => $amount) {
                $house = House::factory()->create(['block' => 'A', 'number' => sprintf('%02d', $index + 1)]);
                $occupancy = Occupancy::factory()->for($house)->between('2026-10-01')->create([
                    'resident_name' => 'Penghuni Rahasia '.($index + 1),
                    'opening_balance' => -77000,
                    'opening_note' => 'Tunggakan lama',
                ]);
                Contribution::factory()->forOccupancy($occupancy)->for($type, 'duesType')->forSession($this->session)->create(['amount' => $amount]);
            }

            CashTransaction::factory()->openingBalance(2350000)->create(['date' => '2026-10-01']);
        });
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant->fresh(), $callback);
    }

    private function message(): string
    {
        return $this->inTenant(fn () => app(WhatsAppMessageBuilder::class)->forSession($this->session->fresh()));
    }

    private function asAdmin(): static
    {
        return $this->actingAs(User::factory()->forTenant($this->tenant)->create(['roles' => [Role::Admin->value]]));
    }

    private function saveTemplate(mixed $template)
    {
        return $this->from(self::SETTINGS)->post(self::SETTINGS.'/pesan-wa', ['template' => $template]);
    }

    // F15-01
    public function test_message_carries_the_summary_of_the_night(): void
    {
        $expected = <<<'TEXT'
            *Laporan Jimpitan Griya Demo*
            Senin, 5 Okt 2026

            Kelompok ronda: Kelompok 1
            Petugas hadir: Pak Anwar, Pak Budi

            Total terkumpul: *Rp 48.500*
            Rumah setor: 3
            Wadah kosong: 2
            Status: Sudah diserahkan, menunggu konfirmasi bendahara

            Saldo kas jimpitan saat ini: *Rp 2.350.000*
            TEXT;

        $this->assertSame($expected, $this->message());
    }

    // F15-01
    public function test_status_line_follows_the_session_status(): void
    {
        $this->inTenant(fn () => $this->session->update(['status' => PatrolSessionStatus::Confirmed]));
        $this->assertStringContainsString('Status: Sudah diterima dan dikonfirmasi bendahara', $this->message());

        $this->inTenant(fn () => $this->session->update(['status' => PatrolSessionStatus::Open]));
        $this->assertStringContainsString('Status: Belum diserahkan ke bendahara', $this->message());
    }

    // F15-02
    public function test_message_never_contains_per_house_data(): void
    {
        $message = $this->message();
        $values = $this->inTenant(fn () => app(WhatsAppMessageBuilder::class)->values($this->session->fresh()));

        foreach (['A-01', 'A-0', 'Penghuni Rahasia', 'Tunggakan', '77000', '77.000', '40.000', '8.000', 'menunggak'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $message);
            $this->assertStringNotContainsStringIgnoringCase($private, implode('|', $values));
        }

        // Tidak ada placeholder yang bisa memunculkan data per rumah.
        $this->assertSame(
            ['perumahan', 'tanggal', 'kelompok', 'petugas', 'total', 'rumah_setor', 'rumah_kosong', 'status', 'saldo_kas'],
            array_keys(WhatsAppMessageBuilder::PLACEHOLDERS),
        );
        $this->assertSame(array_keys(WhatsAppMessageBuilder::PLACEHOLDERS), array_keys($values));
    }

    // F15-06
    public function test_share_url_encodes_special_characters(): void
    {
        $this->inTenant(function (): void {
            $this->group->update(['display_name' => 'Regu Budi & Ani #1']);
            $this->tenant->fresh()->mergeSettings(['wa_template' => "{kelompok}\n100% + {total}?"])->save();
        });

        $builder = $this->app->make(WhatsAppMessageBuilder::class);
        $message = $this->message();
        $url = $builder->shareUrl($message);

        $this->assertSame("Regu Budi & Ani #1\n100% + Rp 48.500?", $message);
        $this->assertSame('https://wa.me/?text=Regu%20Budi%20%26%20Ani%20%231%0A100%25%20%2B%20Rp%2048.500%3F', $url);
        $this->assertSame($message, rawurldecode(substr($url, strlen('https://wa.me/?text='))));
    }

    public function test_values_that_look_like_placeholders_are_not_replaced_again(): void
    {
        $builder = $this->app->make(WhatsAppMessageBuilder::class);

        $this->assertSame('{total} | Rp 1', $builder->render('{petugas} | {total}', ['petugas' => '{total}', 'total' => 'Rp 1']));
    }

    // F15-04
    public function test_admin_changes_the_template_and_messages_follow_it(): void
    {
        $this->asAdmin();

        $this->saveTemplate("Jimpitan {tanggal}\r\nDapat {total} dari {rumah_setor} rumah.")
            ->assertRedirect(self::SETTINGS)
            ->assertSessionHas('status', 'Format pesan laporan WA tersimpan.');

        $this->assertSame("Jimpitan {tanggal}\nDapat {total} dari {rumah_setor} rumah.", $this->tenant->fresh()->settings['wa_template']);
        $this->assertSame("Jimpitan Senin, 5 Okt 2026\nDapat Rp 48.500 dari 3 rumah.", $this->message());

        // Pengaturan lain di perumahan ini tidak ikut berubah.
        $this->assertSame([500, 1000, 2000, 5000], $this->tenant->fresh()->quickAmounts());

        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page
            ->where('whatsapp.template', "Jimpitan {tanggal}\nDapat {total} dari {rumah_setor} rumah.")
            ->where('whatsapp.is_default', false)
            ->where('whatsapp.max_length', 1000)
            ->has('whatsapp.placeholders', 9)
            ->where('whatsapp.placeholders.0.name', 'perumahan')
            ->where('whatsapp.sample.perumahan', 'Griya Demo'));
    }

    // F15-05
    public function test_empty_template_falls_back_to_the_default(): void
    {
        $this->asAdmin();
        $this->saveTemplate('Format sendiri {total}')->assertSessionHasNoErrors();

        foreach (['', '   ', null, WhatsAppMessageBuilder::DEFAULT_TEMPLATE] as $template) {
            $this->saveTemplate($template)
                ->assertRedirect(self::SETTINGS)
                ->assertSessionHas('status', 'Pesan laporan WA memakai format bawaan.');

            $this->assertNull($this->tenant->fresh()->settings['wa_template']);
        }

        $this->assertStringStartsWith('*Laporan Jimpitan Griya Demo*', $this->message());
        $this->get(self::SETTINGS)->assertInertia(fn (Assert $page) => $page
            ->where('whatsapp.is_default', true)
            ->where('whatsapp.template', WhatsAppMessageBuilder::DEFAULT_TEMPLATE));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidTemplates(): array
    {
        return [
            'placeholder tidak dikenal' => ['Total {jumlah}', '{jumlah}'],
            'data per rumah' => ['{rumah} {penghuni} {tunggakan}', '{rumah}, {penghuni}, {tunggakan}'],
            'salah ketik' => ['{Total} {saldo kas} {total}', '{Total}'],
            'kurung kosong' => ['Halo {} {total}', '{}'],
        ];
    }

    // F15-05
    #[DataProvider('invalidTemplates')]
    public function test_template_with_unknown_placeholders_is_rejected(string $template, string $named): void
    {
        $this->asAdmin();

        $response = $this->saveTemplate($template)->assertRedirect(self::SETTINGS)->assertSessionHasErrors('template');

        $this->assertStringContainsString($named, session('errors')->first('template'));
        $this->assertArrayNotHasKey('wa_template', $this->tenant->fresh()->settings ?? []);
        $response->assertSessionMissing('status');
    }

    // F15-05
    public function test_too_long_template_is_rejected_and_a_broken_stored_one_is_ignored(): void
    {
        $this->asAdmin();
        $this->saveTemplate(str_repeat('a', 1001))->assertSessionHasErrors('template');

        // Template rusak yang entah bagaimana tersimpan tidak pernah dipakai.
        foreach (['Total {bukan_kode}', '', 123] as $broken) {
            $this->tenant->fresh()->mergeSettings(['wa_template' => $broken])->save();
            $this->assertStringStartsWith('*Laporan Jimpitan Griya Demo*', $this->message());
        }
    }

    public function test_only_admins_can_change_the_template(): void
    {
        $this->saveTemplate('Halo {total}')->assertRedirect('/griya-demo/login');

        $this->actingAs(User::factory()->forTenant($this->tenant)->treasurer()->create());
        $this->saveTemplate('Halo {total}')->assertForbidden();

        $this->assertArrayNotHasKey('wa_template', $this->tenant->fresh()->settings ?? []);
    }

    // F15-03
    public function test_confirmation_screen_gets_the_message_parts_for_the_whatsapp_button(): void
    {
        $this->post('/griya-demo/login/kelompok', ['group_id' => $this->group->id, 'group_pin' => PatrolGroupFactory::DEFAULT_PIN]);
        $this->app['auth']->forgetGuards();

        $response = $this->get('/griya-demo/ronda/selesai')->assertInertia(fn (Assert $page) => $page
            ->component('Patrol/Done')
            ->where('whatsapp.template', WhatsAppMessageBuilder::DEFAULT_TEMPLATE)
            ->where('whatsapp.values.perumahan', 'Griya Demo')
            ->where('whatsapp.values.tanggal', 'Senin, 5 Okt 2026')
            ->where('whatsapp.values.kelompok', 'Kelompok 1')
            ->where('whatsapp.values.petugas', 'Pak Anwar, Pak Budi')
            ->where('whatsapp.values.total', 'Rp 48.500')
            ->where('whatsapp.values.rumah_setor', '3')
            ->where('whatsapp.values.rumah_kosong', '2')
            ->where('whatsapp.values.saldo_kas', 'Rp 2.350.000')
            ->where('whatsapp.statusLabels.submitted', 'Sudah diserahkan, menunggu konfirmasi bendahara')
            ->where('whatsapp.statusLabels.confirmed', 'Sudah diterima dan dikonfirmasi bendahara'));

        $this->assertStringNotContainsString('77000', $response->getContent());
        $this->assertStringNotContainsString('Tunggakan lama', $response->getContent());
    }

    public function test_message_of_one_housing_estate_never_uses_another_estates_cash_or_template(): void
    {
        $other = Tenant::factory()->create(['slug' => 'lain', 'settings' => ['wa_template' => 'Punya tetangga {total}']]);
        $this->context->run($other, fn () => CashTransaction::factory()->openingBalance(9000000)->create(['date' => '2026-10-01']));

        $message = $this->message();

        $this->assertStringContainsString('Rp 2.350.000', $message);
        $this->assertStringNotContainsString('Punya tetangga', $message);
        $this->assertStringNotContainsString('9.000.000', $message);
    }
}
