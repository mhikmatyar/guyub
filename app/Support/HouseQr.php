<?php

namespace App\Support;

use App\Models\House;
use App\Models\Tenant;
use App\Support\Tenancy\TenantUrl;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Isi stiker QR rumah (T-69): tautan ke layar input petugas + kode rumah + id perumahan.
 *
 * Contoh: https://guyub.omiza.my.id/neikarta-2/ronda/input?rumah=165&p=1
 * - Scanner di aplikasi hanya membaca `rumah` (dan mencocokkan `p` dengan perumahan yang sedang login),
 *   jadi stiker tetap berlaku bila alamat perumahan atau domainnya berganti.
 * - Dibuka dengan kamera HP biasa: tautan membuka layar input rumah itu (tetap wajib login kelompok);
 *   alamat perumahan lama dialihkan otomatis (T-64).
 * Tidak memuat nama penghuni atau data uang.
 */
class HouseQr
{
    public static function url(Tenant $tenant, House $house): string
    {
        return TenantUrl::route('patrol.input', ['rumah' => $house->code, 'p' => $tenant->getKey()]);
    }

    /**
     * Gambar QR sebagai data URI PNG (dompdf tidak mengambil gambar lewat jaringan).
     */
    public static function png(string $content): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => true,
            // M: masih terbaca bila stiker sedikit kotor/tergores.
            'eccLevel' => EccLevel::M,
            'scale' => 8,
            'quietzoneSize' => 2,
        ])))->render($content);
    }
}
