<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use App\Support\Format;
use App\Support\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pembuat berkas PDF laporan dari templat Blade `reports/pdf/*` (dompdf).
 * Dipakai ekspor laporan pengurus dan unduhan laporan kas di halaman info warga.
 */
class ReportPdfService
{
    private const MEMORY_LIMIT = '512M';

    public function __construct(private readonly TenantContext $context) {}

    /**
     * Data bersama semua templat PDF (dipakai juga test untuk memeriksa isi HTML-nya).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function viewData(array $data): array
    {
        $tenant = $this->context->require();
        $logo = $tenant->logoPath();

        return [
            ...$data,
            'tenantName' => $tenant->name,
            // Logo ditanam sebagai data URI: dompdf tidak mengambil gambar lewat jaringan.
            'logo' => $logo !== null && Storage::exists($logo)
                ? 'data:'.(Storage::mimeType($logo) ?: 'image/png').';base64,'.base64_encode(Storage::get($logo))
                : null,
            'printedAt' => Format::dateLong(now($tenant->timezone)),
        ];
    }

    /**
     * Nama bendahara aktif untuk kolom tanda tangan laporan kas.
     */
    public function treasurerName(): ?string
    {
        return User::query()->where('is_active', true)->get()->first(fn (User $user) => $user->hasRole(Role::Treasurer))?->name;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function download(string $view, array $data, string $name, string $orientation = 'portrait'): Response
    {
        $slug = $this->context->require()->slug;

        // dompdf boros memori untuk tabel besar (matriks tahunan 100 rumah ± 150 MB), di atas batas
        // bawaan PHP 128 MB. Batas dinaikkan hanya selama PDF dibuat, lalu dikembalikan (worker Octane tetap).
        $previousLimit = ini_set('memory_limit', self::MEMORY_LIMIT);

        try {
            return Pdf::loadView($view, $this->viewData($data))
                ->setPaper('a4', $orientation)
                // Hanya huruf yang dipakai yang ditanam: berkas ±50 KB, bukan ±1 MB.
                ->setOption('enable_font_subsetting', true)
                ->download("{$name}-{$slug}.pdf");
        } finally {
            // Batas lama hanya bisa dipasang lagi bila pemakaian sudah turun di bawahnya; kalau belum,
            // PHP menolaknya dengan peringatan yang menggagalkan unduhan. Sisa objek dompdf dibuang dulu.
            gc_collect_cycles();
            $previousBytes = $previousLimit === false ? null : ini_parse_quantity($previousLimit);

            if ($previousBytes !== null && ($previousBytes <= 0 || memory_get_usage(true) < $previousBytes)) {
                ini_set('memory_limit', $previousLimit);
            }
        }
    }
}
