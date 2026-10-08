<?php

namespace App\Services\WhatsApp;

use App\Models\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Pengirim pesan lewat WA gateway pihak ketiga (PRD F-15b; mis. Fonnte).
 *
 * Alamat dan token gateway dari `.env` (`WA_GATEWAY_URL`, `WA_GATEWAY_TOKEN`). Grup tujuan dari
 * pengaturan perumahan (`settings.wa_group_id`); bila kosong memakai `WA_GROUP_ID`.
 * Tanpa ketiganya, gateway dianggap tidak aktif dan tidak ada yang dikirim.
 */
class WhatsAppGateway
{
    public const SETTINGS_KEY = 'wa_group_id';

    /**
     * Grup WA tujuan perumahan ini, atau null bila belum diatur.
     */
    public function target(Tenant $tenant): ?string
    {
        $target = $tenant->settings[self::SETTINGS_KEY] ?? config('guyub.whatsapp_gateway.group_id');

        return is_string($target) && trim($target) !== '' ? trim($target) : null;
    }

    public function isConfigured(Tenant $tenant): bool
    {
        return filled(config('guyub.whatsapp_gateway.url'))
            && filled(config('guyub.whatsapp_gateway.token'))
            && $this->target($tenant) !== null;
    }

    /**
     * Kirim satu pesan. Gagal (tidak tersambung, HTTP bukan 2xx, atau gateway menjawab status=false)
     * melempar WhatsAppGatewayException; pesannya tidak pernah memuat token.
     *
     * @throws WhatsAppGatewayException
     */
    public function send(string $target, string $message): void
    {
        try {
            $response = Http::timeout((int) config('guyub.whatsapp_gateway.timeout', 15))
                ->withHeaders(['Authorization' => (string) config('guyub.whatsapp_gateway.token')])
                ->asForm()
                ->post((string) config('guyub.whatsapp_gateway.url'), ['target' => $target, 'message' => $message]);
        } catch (ConnectionException) {
            throw new WhatsAppGatewayException('Gateway WA tidak bisa dihubungi.');
        }

        if ($response->failed()) {
            throw new WhatsAppGatewayException("Gateway WA menjawab HTTP {$response->status()}.");
        }

        // Fonnte menjawab HTTP 200 dengan {"status": false, "reason": "..."} bila pesan ditolak.
        $body = $response->json();

        if (is_array($body) && array_key_exists('status', $body) && in_array($body['status'], [false, 'false', 0, '0'], true)) {
            $reason = is_string($body['reason'] ?? null) ? Str::limit($body['reason'], 150) : 'tanpa keterangan';

            throw new WhatsAppGatewayException("Gateway WA menolak pesan: {$reason}");
        }
    }
}
