<?php

namespace App\Services;

use App\Enums\PatrolSessionStatus;
use App\Models\Contribution;
use App\Models\PatrolSession;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantUrl;
use App\Support\Weekday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Pesan laporan harian jimpitan untuk grup WA (PRD F-15).
 *
 * Pesan disusun dari template yang bisa diatur admin (`tenants.settings.wa_template`).
 * Isinya hanya ringkasan satu malam; tidak pernah memuat nomor rumah, nama penghuni,
 * atau tunggakan, karena itu bersifat pribadi.
 */
class WhatsAppMessageBuilder
{
    public const SETTINGS_KEY = 'wa_template';

    public const MAX_LENGTH = 1000;

    /**
     * Placeholder yang dikenali → keterangan untuk admin.
     *
     * @var array<string, string>
     */
    public const PLACEHOLDERS = [
        'perumahan' => 'Nama perumahan',
        'tanggal' => 'Tanggal malam ronda, mis. Senin, 5 Okt 2026',
        'kelompok' => 'Kelompok yang bertugas',
        'petugas' => 'Nama petugas yang hadir',
        'total' => 'Total uang terkumpul',
        'rumah_setor' => 'Jumlah rumah yang setor',
        'rumah_kosong' => 'Jumlah rumah yang wadahnya kosong',
        'status' => 'Status serah terima ke bendahara',
        'saldo_kas' => 'Saldo kas jimpitan saat ini',
        'tautan_info' => 'Alamat halaman info kas untuk warga',
    ];

    /**
     * Format bawaan mengikuti mockup P6 (docs/mockup-v2), ditutup tautan halaman info kas warga (F-12).
     */
    public const DEFAULT_TEMPLATE = <<<'TEXT'
        *Laporan Jimpitan {perumahan}*
        {tanggal} · {kelompok}
        Petugas: {petugas}
        Terkumpul: {total} ({rumah_setor} rumah setor)
        Serah terima: {status}
        Saldo kas jimpitan: {saldo_kas}
        Info kas: {tautan_info}
        TEXT;

    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly CashService $cash,
    ) {}

    /**
     * Template yang berlaku: milik perumahan bila ada dan sah, selain itu template bawaan.
     */
    public function template(?Tenant $tenant = null): string
    {
        $stored = ($tenant ?? $this->context->require())->settings[self::SETTINGS_KEY] ?? null;

        return is_string($stored) && trim($stored) !== '' && $this->unknownPlaceholders($stored) === []
            ? $stored
            : self::DEFAULT_TEMPLATE;
    }

    /**
     * Placeholder di dalam template yang tidak dikenali (tanpa kurung kurawal).
     *
     * @return list<string>
     */
    public function unknownPlaceholders(string $template): array
    {
        preg_match_all('/\{([^{}\s]*)\}/', $template, $matches);

        return array_values(array_unique(array_filter(
            $matches[1],
            fn (string $name) => ! array_key_exists($name, self::PLACEHOLDERS),
        )));
    }

    /**
     * Nilai tiap placeholder untuk satu sesi ronda.
     *
     * @return array<string, string>
     */
    public function values(PatrolSession $session): array
    {
        $tenant = $this->context->require();
        $amounts = Contribution::query()->where('patrol_session_id', $session->getKey())->pluck('amount');
        $attendees = $session->attendees()->orderBy('name')->pluck('name')->all();

        return [
            'perumahan' => $tenant->name,
            'tanggal' => $this->date($session->date),
            'kelompok' => $session->group?->display_name ?? '-',
            'petugas' => $attendees === [] ? '-' : implode(', ', $attendees),
            'total' => $this->rupiah((int) $amounts->sum()),
            'rumah_setor' => (string) $amounts->filter(fn (int $amount) => $amount > 0)->count(),
            'rumah_kosong' => (string) $amounts->filter(fn (int $amount) => $amount === 0)->count(),
            'status' => $this->statusLabels()[$session->status->value] ?? '-',
            'saldo_kas' => $this->rupiah($this->cash->balanceAsOf(CarbonImmutable::now($tenant->timezone))),
            'tautan_info' => TenantUrl::route('public.info'),
        ];
    }

    /**
     * Kalimat status serah terima per status sesi.
     *
     * @return array<string, string>
     */
    public function statusLabels(): array
    {
        return [
            PatrolSessionStatus::Open->value => 'belum diserahkan',
            PatrolSessionStatus::Submitted->value => 'menunggu bendahara',
            PatrolSessionStatus::Confirmed->value => 'sudah diterima bendahara',
            PatrolSessionStatus::NoSession->value => 'tidak ada ronda',
        ];
    }

    /**
     * Isi template dengan nilai. Placeholder diganti sekali jalan, jadi nilai yang kebetulan
     * berisi teks seperti "{total}" tidak ikut diganti lagi.
     *
     * @param  array<string, string>  $values
     */
    public function render(string $template, array $values): string
    {
        $replacements = [];

        foreach ($values as $name => $value) {
            $replacements['{'.$name.'}'] = $value;
        }

        return strtr($template, $replacements);
    }

    public function forSession(PatrolSession $session): string
    {
        return $this->render($this->template(), $this->values($session));
    }

    /**
     * Tautan yang membuka WhatsApp dengan pesan terisi; petugas tinggal memilih grup.
     */
    public function shareUrl(string $message): string
    {
        return 'https://wa.me/?text='.rawurlencode($message);
    }

    private function date(CarbonInterface $date): string
    {
        return sprintf('%s, %d %s %d', Weekday::label($date->dayOfWeek), $date->day, self::MONTHS[$date->month - 1], $date->year);
    }

    private function rupiah(int $amount): string
    {
        return ($amount < 0 ? '-' : '').'Rp '.number_format(abs($amount), 0, ',', '.');
    }
}
