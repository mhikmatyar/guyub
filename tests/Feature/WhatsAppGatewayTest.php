<?php

namespace Tests\Feature;

use App\Enums\PatrolSessionStatus;
use App\Jobs\SendDailyWhatsAppReport;
use App\Models\AuditLog;
use App\Models\Contribution;
use App\Models\DuesType;
use App\Models\House;
use App\Models\Occupancy;
use App\Models\PatrolGroup;
use App\Models\PatrolMember;
use App\Models\PatrolPeriod;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Services\PatrolSessionService;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGatewayException;
use App\Services\WhatsAppMessageBuilder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://gateway.test/send';

    // Nilai palsu khusus test; bukan token sungguhan.
    private const TOKEN = 'token-palsu-untuk-test';

    private const GROUP = '120363000000000000@g.us';

    private Tenant $tenant;

    private TenantContext $context;

    private PatrolSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->parse('2026-10-05 22:00:00', 'Asia/Jakarta'));

        $this->tenant = Tenant::factory()->create(['name' => 'Griya Demo', 'slug' => 'griya-demo', 'timezone' => 'Asia/Jakarta', 'go_live_date' => '2026-10-01']);
        $this->context = $this->app->make(TenantContext::class);

        $this->inTenant(function (): void {
            $jimpitan = DuesType::jimpitan();
            $group = PatrolGroup::factory()->for(PatrolPeriod::factory()->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-31']), 'period')->numbered(1, 1)->create();
            $this->session = PatrolSession::factory()->create(['date' => '2026-10-05', 'patrol_group_id' => $group->id]);
            $this->session->attendees()->attach(PatrolMember::factory()->create(['patrol_group_id' => $group->id, 'name' => 'Pak Anwar']));

            foreach ([1 => 2000, 2 => 0] as $number => $amount) {
                $occupancy = Occupancy::factory()->for(House::factory()->create(['block' => 'A', 'number' => sprintf('%02d', $number)]))->between('2026-10-01')->create(['resident_name' => "Warga {$number}"]);
                Contribution::factory()->forOccupancy($occupancy)->for($jimpitan, 'duesType')->create(['date' => '2026-10-05', 'amount' => $amount, 'patrol_session_id' => $this->session->id]);
            }
        });
    }

    private function inTenant(callable $callback): mixed
    {
        return $this->context->run($this->tenant, $callback);
    }

    private function configureGateway(): void
    {
        config(['guyub.whatsapp_gateway.url' => self::URL, 'guyub.whatsapp_gateway.token' => self::TOKEN, 'guyub.whatsapp_gateway.group_id' => self::GROUP]);
    }

    private function submit(): PatrolSession
    {
        return $this->inTenant(fn () => $this->app->make(PatrolSessionService::class)->submit($this->session));
    }

    /**
     * @return list<string>
     */
    private function auditActions(): array
    {
        return $this->inTenant(fn () => AuditLog::query()->where('action', 'like', 'whatsapp.%')->orderBy('id')->pluck('action')->all());
    }

    // F15-07
    public function test_handover_queues_a_job_that_sends_the_report_to_the_group(): void
    {
        $this->configureGateway();
        Queue::fake();

        $this->assertSame(PatrolSessionStatus::Submitted, $this->submit()->status);

        Queue::assertPushed(SendDailyWhatsAppReport::class, fn (SendDailyWhatsAppReport $job) => $job->tenantId === $this->tenant->id && $job->sessionId === $this->session->id && $job->tries === 3);
        Queue::assertPushed(SendDailyWhatsAppReport::class, 1);

        // Serah terima yang diulang (mis. HP mengirim ulang) tidak mengirim pesan kedua.
        $this->submit();
        Queue::assertPushed(SendDailyWhatsAppReport::class, 1);
    }

    // F15-07
    public function test_job_posts_the_daily_message_to_the_gateway_once(): void
    {
        $this->configureGateway();
        Http::fake([self::URL => Http::response(['status' => true, 'detail' => 'success'])]);

        // Antrean test berjalan langsung (sync): serah terima → job → gateway.
        $this->submit();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $message = $request['message'];

            return $request->url() === self::URL
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', self::TOKEN)
                && $request['target'] === self::GROUP
                && str_contains($message, '*Laporan Jimpitan Griya Demo*')
                && str_contains($message, 'Senin, 5 Okt 2026 · Kelompok 1')
                && str_contains($message, 'Terkumpul: Rp 2.000 (1 rumah setor)')
                && str_contains($message, 'Serah terima: menunggu bendahara')
                && str_contains($message, 'Info kas: '.url('/griya-demo/info'))
                // Tidak ada data per rumah.
                && ! str_contains($message, 'A-01')
                && ! str_contains($message, 'Warga 1');
        });

        $this->assertSame([SendDailyWhatsAppReport::SENT], $this->auditActions());

        // Job yang sama dijalankan lagi (mis. dicoba ulang setelah terkirim) tidak mengirim dua kali.
        SendDailyWhatsAppReport::dispatchSync($this->tenant->id, $this->session->id);
        Http::assertSentCount(1);
    }

    public function test_estate_can_have_its_own_group(): void
    {
        $this->configureGateway();
        $this->tenant->mergeSettings([WhatsAppGateway::SETTINGS_KEY => 'grup-griya@g.us'])->save();
        Http::fake([self::URL => Http::response(['status' => true])]);

        $this->submit();

        Http::assertSent(fn (Request $request) => $request['target'] === 'grup-griya@g.us');
    }

    // F15-08
    public function test_gateway_error_is_retried_recorded_and_does_not_block_the_handover(): void
    {
        $this->configureGateway();
        Log::spy();
        Http::fake([self::URL => Http::response(['status' => false, 'reason' => 'device disconnected'])]);

        // Serah terima tetap berhasil walau gateway menolak (tombol kirim manual tetap ada di HP petugas).
        $this->assertSame(PatrolSessionStatus::Submitted, $this->submit()->status);
        $this->assertSame([SendDailyWhatsAppReport::FAILED], $this->auditActions());

        $failure = $this->inTenant(fn () => AuditLog::query()->where('action', SendDailyWhatsAppReport::FAILED)->sole());
        $this->assertSame('Gateway WA menolak pesan: device disconnected', $failure->reason);
        $this->assertSame($this->session->id, $failure->subject_id);
        $this->assertStringNotContainsString(self::TOKEN, json_encode($failure->toArray()));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'Laporan WA otomatis gagal dikirim.' && ! str_contains(json_encode($context), self::TOKEN));

        // Dicoba ulang: 3 kali dengan jeda 1 lalu 5 menit; tiap kegagalan melempar supaya antrean mengulang.
        $job = new SendDailyWhatsAppReport($this->tenant->id, $this->session->id);
        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 300], $job->backoff());

        foreach ([Http::response('Server Error', 500), Http::response(['status' => false]), fn () => throw new ConnectionException('timeout')] as $response) {
            Http::swap(new Factory);
            Http::fake([self::URL => $response]);

            try {
                $this->app->call([$job, 'handle']);
                $this->fail('Kegagalan gateway harus melempar exception.');
            } catch (WhatsAppGatewayException $exception) {
                $this->assertStringNotContainsString(self::TOKEN, $exception->getMessage());
            }
        }

        // Percobaan berikutnya berhasil: tercatat terkirim.
        Http::swap(new Factory);
        Http::fake([self::URL => Http::response(['status' => true])]);
        $this->app->call([$job, 'handle']);
        $this->assertSame([SendDailyWhatsAppReport::FAILED, SendDailyWhatsAppReport::SENT], $this->auditActions());

        // Layar konfirmasi petugas tetap membawa bahan tombol "Kirim ke Grup WA".
        $this->assertNotSame('', $this->inTenant(fn () => $this->app->make(WhatsAppMessageBuilder::class)->forSession($this->session->refresh())));
    }

    // F15-09
    public function test_without_gateway_configuration_nothing_is_sent_and_nothing_breaks(): void
    {
        Http::fake();
        Queue::fake();

        foreach ([
            [],
            ['guyub.whatsapp_gateway.url' => self::URL],
            ['guyub.whatsapp_gateway.url' => self::URL, 'guyub.whatsapp_gateway.token' => self::TOKEN],
            ['guyub.whatsapp_gateway.url' => self::URL, 'guyub.whatsapp_gateway.token' => '', 'guyub.whatsapp_gateway.group_id' => self::GROUP],
        ] as $partial) {
            config(['guyub.whatsapp_gateway.url' => null, 'guyub.whatsapp_gateway.token' => null, 'guyub.whatsapp_gateway.group_id' => null, ...$partial]);
            $this->assertFalse($this->app->make(WhatsAppGateway::class)->isConfigured($this->tenant));
        }

        config(['guyub.whatsapp_gateway.url' => null, 'guyub.whatsapp_gateway.token' => null, 'guyub.whatsapp_gateway.group_id' => null]);
        $this->assertSame(PatrolSessionStatus::Submitted, $this->submit()->status);

        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame([], $this->auditActions());

        // Job yang sudah terlanjur antre saat gateway dimatikan juga tidak mengirim apa pun.
        $this->app->call([new SendDailyWhatsAppReport($this->tenant->id, $this->session->id), 'handle']);
        Http::assertNothingSent();
        $this->assertSame([], $this->auditActions());
    }

    public function test_job_for_a_missing_estate_or_session_does_nothing(): void
    {
        $this->configureGateway();
        Http::fake();

        $this->app->call([new SendDailyWhatsAppReport(999999, $this->session->id), 'handle']);
        $this->app->call([new SendDailyWhatsAppReport($this->tenant->id, 999999), 'handle']);
        (new SendDailyWhatsAppReport(999999, 1))->failed(null);

        // Sesi perumahan lain tidak bisa dikirim atas nama perumahan ini.
        $other = Tenant::factory()->create(['slug' => 'taman-sari', 'timezone' => 'Asia/Jakarta']);
        $this->app->call([new SendDailyWhatsAppReport($other->id, $this->session->id), 'handle']);

        Http::assertNothingSent();
    }
}
