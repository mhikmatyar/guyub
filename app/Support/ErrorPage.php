<?php

namespace App\Support;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Halaman galat berbahasa Indonesia tanpa istilah teknis (DESIGN.md §7), menggantikan halaman
 * bawaan Laravel ("404 Not Found", "Server Error"). Dirender lewat Inertia supaya tampil sebagai
 * halaman biasa, bukan jendela mengambang berisi HTML mentah.
 */
class ErrorPage
{
    /**
     * Judul dan penjelasan per kode status.
     *
     * @var array<int, array{title: string, message: string}>
     */
    public const MESSAGES = [
        403 => ['title' => 'Halaman ini bukan untuk akun Anda', 'message' => 'Akun yang sedang dipakai tidak punya izin membuka halaman ini.'],
        404 => ['title' => 'Halaman tidak ditemukan', 'message' => 'Alamatnya mungkin salah ketik, atau datanya sudah tidak ada.'],
        419 => ['title' => 'Halaman terlalu lama dibuka', 'message' => 'Demi keamanan, halaman perlu dimuat ulang sebelum dipakai lagi. Data yang sudah tersimpan tidak hilang.'],
        429 => ['title' => 'Terlalu banyak percobaan', 'message' => 'Tunggu sebentar, lalu coba lagi.'],
        500 => ['title' => 'Ada gangguan di aplikasi', 'message' => 'Bukan salah Anda. Coba lagi sebentar lagi; bila masih terjadi, kabari pengurus.'],
        503 => ['title' => 'Aplikasi sedang dirapikan', 'message' => 'Guyub sedang diperbarui dan akan segera bisa dipakai lagi. Coba lagi beberapa menit lagi.'],
    ];

    /**
     * Ganti respons galat dengan halaman ramah, kecuali untuk permintaan JSON (fetch dari layar
     * petugas punya penanganan sendiri) dan galat 500 saat mode debug (pengembang perlu jejaknya).
     */
    public static function respond(Response $response, Throwable $exception, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! isset(self::MESSAGES[$status]) || $request->expectsJson() || ($status === 500 && config('app.debug'))) {
            return $response;
        }

        $copy = self::MESSAGES[$status];
        $detail = $exception instanceof HttpExceptionInterface ? trim($exception->getMessage()) : '';

        return Inertia::render('Error', [
            'status' => $status,
            'title' => $copy['title'],
            // Pesan khusus dari aplikasi (mis. "Laporan bulan itu tidak tersedia.") lebih jelas daripada pesan umum.
            'message' => self::isOwnMessage($detail) ? $detail : $copy['message'],
        ])->toResponse($request)->setStatusCode($status);
    }

    /**
     * Pesan buatan aplikasi (bahasa Indonesia), bukan pesan bawaan framework yang teknis dan berbahasa Inggris.
     */
    private static function isOwnMessage(string $message): bool
    {
        if ($message === '' || mb_strlen($message) > 200) {
            return false;
        }

        return ! preg_match('/\b(not found|forbidden|unauthorized|unauthenticated|server error|csrf|token mismatch|too many|no query results|route|method|exception|model|sqlstate)\b/i', $message);
    }
}
