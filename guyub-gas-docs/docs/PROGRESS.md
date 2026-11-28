# PROGRESS — Guyub (Apps Script)

> Catatan keputusan, asumsi, hasil ukur, dan status terakhir. Tambahkan entri baru **di atas** bagian Log.

## Status saat ini
- **Fase:** belum dimulai (paket dokumen draf).
- **Berikutnya:** pemilik meninjau dokumen → mulai **Fase 0 (G-01 s.d. G-07)**.
- **Gerbang:** hasil Fase 0 harus dicatat di §Hasil Fase 0 sebelum Fase 1.

## Asal proyek
- Versi sebelumnya: aplikasi Laravel (`mhikmatyar/guyub`) dengan PRD v1.0 (multi-tenant, FrankenPHP, MySQL) yang berjalan di home server. Perangkat server mati, sehingga aplikasi dibangun ulang tanpa server sendiri.
- Paket dokumen ini menyalin konsep bisnis, nomor fitur (F-xx), dan test case yang relevan; **tidak** menyalin kode.
- Opsi yang sudah dibahas dan tidak dipilih untuk paket ini: VPS (Tencent/IDCloudHost), shared hosting, Next.js + Supabase, Laravel + Supabase. Jalur cadangan bila Fase 0 gagal: **VPS Jakarta dengan kode Laravel lama**, atau Next.js + Supabase.

## Keputusan
| Tanggal | Keputusan | Alasan |
|---|---|---|
| (isi saat disetujui) | Satu aplikasi untuk satu perumahan | Menyederhanakan; tidak perlu `tenant_id`, super admin, slug |
| (isi saat disetujui) | Backend Apps Script + Sheets; frontend Vue di Vercel | Tanpa server sendiri, biaya mendekati nol |
| (isi saat disetujui) | Frontend Vue 3 + Vite (bukan Next.js) | Komponen dan desain lama bisa dipakai ulang; SPA statis cukup |
| (isi saat disetujui) | Cakupan: M1-Inti dulu, M1-Lanjutan menyusul | Jalan tercepat ke pilot |
| (isi saat disetujui) | F-16a (pengeluaran tanpa foto) masuk Inti | Saldo kas akan salah bila pengeluaran tidak tercatat (±80% jimpitan untuk fasum) |
| (isi saat disetujui) | Fase 0 = gerbang go/no-go | Risiko terbesar (CORS, offline, kuota) dibuktikan sebelum investasi besar |
| 2026-11-28 | Akun Google = **akun milik perumahan** | Keputusan pemilik; tidak bergantung pada akun pribadi satu orang |
| 2026-11-28 | **Tidak ada migrasi data lama** dari Laravel; mulai dari data kosong | Keputusan pemilik; G-76 dibatalkan |
| 2026-11-28 | **Tidak ada tunggakan awal**: semua penghuni mulai saldo 0 di tanggal mulai pakai | Keputusan pemilik; pengecualian per penghuni tetap lewat F-18 |

## Asumsi (perlu diverifikasi)
- A-01: `fetch` POST `text/plain` ke web app Apps Script dari domain Vercel berjalan tanpa galat CORS (POC-01/02).
- A-02: Service worker berfungsi penuh di domain Vercel (https) dan layar petugas bisa dibuka tanpa sinyal (POC-03).
- A-03: Kuota Apps Script akun pribadi cukup untuk ±150 panggilan per malam + penggunaan harian pengurus (POC-11).
- A-04: Satu `commit()` untuk 100 entri selesai < 5 detik di dalam kunci (POC-04).
- A-05: Hash PIN berulang tidak melewati batas waktu dan masih nyaman di HP (POC-10).
- A-06: Akun Google milik perumahan memakai verifikasi 2 langkah, ada pemegang kata sandi yang jelas dan akun cadangan (editor script + penerima folder backup). Prosedur serah terima saat pengurus berganti dicatat di dokumen operasional (G-72).
- A-07: Skala 100 rumah × 365 hari tetap nyaman di Sheets selama minimal 2 tahun sebelum perlu arsip.
- A-08: ~~Data lama dari Laravel~~ — terjawab: tidak dimigrasi.

## Usulan (belum di PRD)
- U-01: Halaman admin "Kesehatan sistem" (versi skema, `last_backup_at`, status `integrity`, jumlah baris per tab).
- U-02: Arsip tahunan otomatis bila baris > 100.000.
- U-03: Opsi login petugas dengan QR kelompok (hindari mengetik PIN malam hari).

## Hasil Fase 0
(isi setelah G-01 s.d. G-06: tabel POC-01..POC-12 dengan angka ukur dan keputusan LANJUT / GANTI RENCANA)

## Log
- (tanggal) Paket dokumen dibuat dari PRD Laravel v1.0 dan ditinjau pemilik.
