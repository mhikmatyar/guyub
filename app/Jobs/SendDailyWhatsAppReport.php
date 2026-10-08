<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Services\AuditLogger;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGatewayException;
use App\Services\WhatsAppMessageBuilder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Kirim laporan harian jimpitan ke grup WA lewat gateway (PRD F-15b), setelah sesi diserahkan.
 *
 * Dicoba sampai 3 kali (jeda 1 lalu 5 menit). Berhasil maupun gagal total dicatat di `audit_logs`
 * (`whatsapp.sent` / `whatsapp.failed`), dan satu sesi tidak pernah terkirim dua kali.
 * Job hanya membawa id: worker antrean tidak punya perumahan aktif, jadi konteksnya dipasang di sini.
 */
class SendDailyWhatsAppReport implements ShouldQueue
{
    use Queueable;

    public const SENT = 'whatsapp.sent';

    public const FAILED = 'whatsapp.failed';

    public int $tries = 3;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $sessionId,
    ) {}

    /**
     * Jeda sebelum percobaan berikutnya (detik).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @throws WhatsAppGatewayException
     */
    public function handle(TenantContext $context, WhatsAppGateway $gateway, WhatsAppMessageBuilder $messages, AuditLogger $audit): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        $context->run($tenant, function () use ($tenant, $gateway, $messages, $audit): void {
            $session = PatrolSession::query()->find($this->sessionId);

            // Gateway dimatikan setelah job masuk antrean, sesi terhapus, atau sudah pernah terkirim.
            if ($session === null || ! $gateway->isConfigured($tenant) || $this->alreadySent($session)) {
                return;
            }

            try {
                $gateway->send($gateway->target($tenant), $messages->forSession($session));
            } catch (WhatsAppGatewayException $exception) {
                Log::warning('Laporan WA otomatis gagal dikirim.', [
                    'tenant' => $tenant->slug,
                    'session' => $session->getKey(),
                    'attempt' => $this->attempts(),
                    'error' => $exception->getMessage(),
                ]);

                throw $exception;
            }

            $audit->record(self::SENT, $session, newValues: ['attempt' => max(1, $this->attempts())]);
        });
    }

    /**
     * Semua percobaan gagal: catat supaya pengurus tahu laporan malam itu perlu dikirim manual.
     */
    public function failed(?Throwable $exception): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        app(TenantContext::class)->run($tenant, function () use ($exception): void {
            $session = PatrolSession::query()->find($this->sessionId);

            if ($session !== null) {
                app(AuditLogger::class)->record(
                    self::FAILED,
                    $session,
                    newValues: ['attempts' => $this->tries],
                    reason: $exception instanceof WhatsAppGatewayException ? $exception->getMessage() : 'Kesalahan tak terduga saat mengirim laporan WA.',
                );
            }
        });
    }

    private function alreadySent(PatrolSession $session): bool
    {
        return AuditLog::query()
            ->where('action', self::SENT)
            ->where('subject_type', $session->getMorphClass())
            ->where('subject_id', $session->getKey())
            ->exists();
    }
}
