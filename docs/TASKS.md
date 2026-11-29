# TASKS — Checklist Kerja Guyub M1

> Kerjakan berurutan. **Satu task = satu sesi = satu commit.**
> Format: `- [ ] T-XX: deskripsi (fitur terkait) → QA: ID test case terkait`
> Sumber: PRD v1.0, FLOWS.md, DESIGN.md, ARCHITECTURE.md. Asumsi perencanaan (A-xx) ada di PROGRESS.md.
> Task baru boleh ditandai selesai hanya jika semua test case QA terkait ✅.

## Fase 0 — Setup
- [x] T-01: Inisialisasi Laravel (PHP 8.4+, versi stabil terbaru) di root repo tanpa menimpa `docs/` & `CLAUDE.md`; koneksi MySQL, timezone `Asia/Jakarta`, locale `id`, Laravel Pint, struktur folder `app/Services`, `app/Support/Tenancy`, `.env.example` → QA: SETUP-01, SETUP-02, SEC-04
- [x] T-02: Pasang Inertia.js + Vue 3 + Vite + Tailwind CSS; layout dasar & satu halaman contoh; `npm run build` sukses → QA: SETUP-03
- [x] T-03: Design system: token warna/radius/spacing di Tailwind, font Plus Jakarta Sans, komponen dasar (Button, Card, Badge, Input, BottomSheet, EmptyState), formatter `Rp 1.250.000`, saldo bertanda, tanggal (DESIGN.md) → QA: UI-01, UI-02, UI-03, UI-04
- [x] T-04: Laravel Octane + FrankenPHP; `Dockerfile`, `docker-compose.yml` (app, worker, scheduler, mysql, cloudflared), `docker-compose.dev.yml`, endpoint `/up`; lengkapi `.env.example` → QA: SETUP-04, SETUP-05, SETUP-06

## Fase 1 — Fondasi data
- [x] T-05: Tenancy: migrasi `tenants` & `users`; `TenantContext` (scoped, di-reset tiap request), trait `BelongsToTenant` + global scope, middleware `ResolveTenant` (`/{slug}/...`) → QA: TEN-01, TEN-02, TEN-03, TEN-04, TEN-05
- [x] T-06: Migrasi + model + factory `houses`, `occupancies` (validasi tidak tumpang tindih), `dues_types`, `dues_rates` + index → QA: DB-01, DB-02, DB-03, DB-04
- [x] T-07: Migrasi + model + factory `patrol_periods`, `patrol_groups`, `patrol_members`, `patrol_sessions`, `session_attendances`, `contributions` + constraint unik & index → QA: DB-05, DB-06, DB-07, DB-08
- [x] T-08: Migrasi + model + factory `expense_categories`, `loans`, `cash_transactions`, `book_closings`, `policy_notes`, `audit_logs` + helper pencatat audit → QA: DB-09, DB-10, DB-11
- [x] T-09: `BalanceService` inti: tarif berlaku per tanggal, hari aktif, kewajiban, saldo, status (Lebih bayar/Lunas/Menunggak) + unit test (F-07) → QA: F07-01 s.d. F07-11
- [x] T-10: `BalanceService` lanjutan: klasifikasi harian (kosong tertutup/menunggak), ringkasan bulanan per occupancy, saldo awal bulan = saldo akhir bulan sebelumnya + unit test (F-07, F-09) → QA: F07-12 s.d. F07-17
- [x] T-11: `CashService`: saldo kas, buku kas dengan saldo berjalan, pemisahan jenis transaksi (jimpitan vs pinjaman) + unit test (F-16, F-20) → QA: F16-01, F16-02, F20-01
- [x] T-12: `DemoTenantSeeder`: 1 perumahan, 100 rumah, 7 kelompok + anggota, tarif Rp500, kategori default, data Sep 2026, pinjaman Rp1.500.000 ke Kas Bapak-bapak, akun admin & bendahara demo → QA: DB-12, DB-13

## Fase 2 — Autentikasi & role
- [x] T-13: Login pengurus (no. HP + PIN 6 digit), logout, sesi 30 hari, rate limit, middleware `EnsureRole`, pengalihan per role, grup route per role (F-01) → QA: F01-01 s.d. F01-07, ROLE-01, ROLE-02
- [x] T-14: Login petugas (pilih kelompok + PIN), guard akun kelompok, sesi berlaku sampai pagi, middleware `EnsurePatrolSession` (F-01) → QA: F01-08 s.d. F01-12, SEC-03, SEC-06

## Fase 3 — Admin perumahan
- [x] T-15: Layout admin (sidebar, top bar) + pengaturan perumahan: nama, logo, daftar tombol nominal cepat (F-11) → QA: F11-05, F11-06, F11-07
- [x] T-16: Tarif harian + tanggal berlaku, riwayat tarif (F-11) → QA: F11-01, F11-02, F11-03, F11-04
- [x] T-17: CRUD rumah: blok, nomor, kode unik, catatan; daftar + filter blok (F-02) → QA: F02-01, F02-02, F02-03, F02-04
- [x] T-18: Periode penghunian: tambah penghuni, tutup periode (tanggal keluar), ganti penghuni, jeda kosong, riwayat + saldo akhir penghuni lama (F-02) → QA: F02-05 s.d. F02-11
- [x] T-19: Import rumah & penghuni dari Excel/CSV dengan pratinjau & laporan baris gagal (F-02) → QA: F02-12 s.d. F02-15
- [x] T-20: Periode jadwal ronda + kelompok: nomor, hari tugas, nama tampil, PIN kelompok, ganti PIN (F-03) → QA: F03-01 s.d. F03-05
- [x] T-21: Anggota kelompok (tambah/ubah/hapus) + rotasi: buat periode baru tanpa menghapus riwayat (F-03) → QA: F03-06 s.d. F03-09
- [x] T-22: Akun pengurus: tambah/ubah/nonaktifkan admin & bendahara, multi-role, reset PIN (F-01) → QA: F01-13, F01-14, F01-15
- [x] T-23: Saldo awal: tanggal mulai pakai, saldo kas awal, saldo awal per penghuni (opsional + keterangan), pinjaman berjalan; perubahan setelah tersimpan lewat audit (F-18, F-20) → QA: F18-01 s.d. F18-08
- [x] T-24: Kategori pengeluaran (tambah, ubah nama, nonaktifkan, urutan) + catatan kebijakan dengan riwayat (F-17) → QA: F17-01 s.d. F17-04

## Fase 4 — Petugas ronda
- [x] T-25: `PatrolSessionService`: buka sesi (tanggal malam, batas pukul 12.00, hanya hari tugas, satu sesi per malam) + halaman absensi `/ronda/hadir` (F-04, F-03) → QA: F04-01 s.d. F04-07
- [x] T-26: Endpoint sinkron batch: upsert per (sesi, rumah), idempoten `client_uuid`, last-write-wins, tolak bila sesi terkunci (F-13, F-04) → QA: F13-01 s.d. F13-05
- [x] T-27: Layar input `/ronda/input`: kotak rumah per blok, progres, bottom sheet nominal + keypad "Lainnya", rumah kosong redup, ubah nominal (F-04) → QA: F04-08 s.d. F04-15, F11-07b
- [x] T-28: Pencarian + filter Semua/Belum/Sudah + tombol "Masih N rumah belum dicek" (F-04) → QA: F04-16, F04-17, F04-18
- [x] T-29: Mode offline: PWA (service worker, manifest), Dexie, antrian sinkron, chip status, cegah logout bila antrian belum kosong (F-13) → QA: F13-06 s.d. F13-12
- [x] T-30: Serah terima `/ronda/serah` + layar konfirmasi `/ronda/selesai` (F-05, F-13) → QA: F05-01, F05-02, F05-03, F13-13
- [x] T-31: Laporan harian WA: `WhatsAppMessageBuilder`, tombol "Kirim ke Grup WA", template bisa diatur admin (F-15a) → QA: F15-01 s.d. F15-06
- [x] T-32: Riwayat sesi kelompok untuk petugas (hanya sesi kelompoknya, tanpa data saldo) (F-04, PRD §4) → QA: F04-19, ROLE-05

## Fase 5 — Bendahara
- [x] T-33: Layout bendahara (bottom nav 4 tab) + halaman Setoran: cocokkan uang fisik, selisih + keterangan wajib, konfirmasi & kunci, transaksi kas masuk sekali per sesi (F-05) → QA: F05-04 s.d. F05-10
- [x] T-34: Sesi pengganti (tukar jadwal) + catat "Tidak ada sesi" dengan alasan (F-03, F-04) → QA: F04-20 s.d. F04-23
- [x] T-35: Setoran langsung: pilih rumah, nominal, tanggal, keterangan; menambah saldo penghuni & kas (F-06) → QA: F06-01 s.d. F06-06
- [x] T-36: Kas: daftar transaksi bulan berjalan + catat pengeluaran (kategori, nominal, keterangan, foto nota) (F-16) → QA: F16-03 s.d. F16-09, SEC-05
- [x] T-37: Pinjaman antar kas: catat pinjaman (masuk kas / hanya utang), cicilan pengembalian, sisa utang, status lunas (F-20) → QA: F20-02 s.d. F20-09
- [x] T-38: Saldo penghuni: daftar + filter status/blok, detail penghuni (saldo, statistik bulan, rincian harian, riwayat penghunian) (F-07) → QA: F07-18, F07-19, F07-20
- [x] T-39: Koreksi data terkunci (setoran sesi, setoran langsung, pengeluaran) dengan alasan wajib + `audit_logs` + tampilan riwayat (F-10) → QA: F10-01 s.d. F10-07
- [x] T-40: Tutup buku bulanan: syarat, snapshot, kunci bulan, label "direvisi" setelah koreksi (F-19) → QA: F19-01 s.d. F19-07
- [x] T-41: Beranda bendahara: pemasukan hari/bulan, saldo kas, daftar menunggak, status sesi malam ini, selisih terbuka, malam terlewat, sisa pinjaman (F-08) → QA: F08-01 s.d. F08-07
- [x] T-42: Dashboard admin (kartu angka + satu grafik + "Perlu perhatian") sesuai DESIGN §2 (F-08) → QA: F08-08, F08-09

## Fase 6 — Laporan & halaman warga
- [x] T-43: `ReportService` + laporan kas bulanan format bendahara (Tanggal · Keterangan · Masuk · Keluar · Saldo) + ringkasan + sisa pinjaman (F-09, F-16, F-20) → QA: F09-01 s.d. F09-05, ROLE-03, F11-05b, F20-09b, F10-06b, F19-07b
- [x] T-44: Rekap penghuni bulanan + rincian per rumah + rekap harian, filter bulan & blok (F-09) → QA: F09-06 s.d. F09-10, F07-20b
- [x] T-45: Laporan tahunan: matriks 12 bulan per penghuni + laporan kas tahunan (F-09) → QA: F09-11, F09-12
- [x] T-46: Rekap penggunaan dana per kategori (nominal & persentase, per bulan & periode) + catatan kebijakan di laporan (F-17, F-20) → QA: F17-03b, F17-05 s.d. F17-08
- [x] T-47: Ekspor PDF (laporan kas, rekap penghuni, tahunan) + print stylesheet A4 (F-09) → QA: F09-13, F09-14
- [x] T-48: Ekspor Excel (laporan kas, rekap penghuni, tahunan) (F-09) → QA: F09-15, F09-16
- [x] T-49: Halaman info kas warga `/{slug}/info`: pilihan bulan, ringkasan kas, pemakaian dana, sisa pinjaman, laporan harian terakhir, unduh PDF, kode akses opsional (F-12) → QA: F12-01 s.d. F12-08, SEC-07

## Fase 7 — Fitur pendukung (P1)
- [x] T-50: Rekap aktivitas per kelompok ronda: jumlah sesi, total terkumpul, kehadiran, selisih (F-14) → QA: F14-01, F14-02
- [x] T-51: Laporan harian WA otomatis lewat gateway (queue + retry, env `WA_GATEWAY_*`) (F-15b) → QA: F15-07, F15-08, F15-09
- [x] T-52: Mode gelap opsional: toggle, `users.preferred_theme`, `localStorage` untuk akun kelompok (F-21) → QA: F21-01, F21-02, F21-03

## Fase 8 — Polish & rilis
- [x] T-53: Empty / loading / error state di semua halaman data + copy sesuai DESIGN §7 → QA: UI-05, UI-06, EDGE-01 s.d. EDGE-05
- [x] T-54: Responsif & aksesibilitas: 360px, 430px, desktop; target sentuh; kontras; tabel `overflow-x` → QA: UI-07, UI-08, UI-09, EDGE-06
- [x] T-55: Audit keamanan: permission tiap endpoint, isolasi tenant, upload, rate limit, header, secret → QA: ROLE-04, ROLE-06 s.d. ROLE-12, SEC-01, SEC-02, SEC-08, SEC-09
- [x] T-56: Performa: index, N+1, waktu muat laporan & layar input dengan data 100 rumah × 12 bulan → QA: PERF-01 s.d. PERF-05
- [x] T-57: Operasional: `spatie/laravel-backup` + jadwal harian, command `guyub:setup-tenant` (perumahan + admin pertama) → QA: OPS-01, OPS-02, OPS-03
- [x] T-58: Jalankan seluruh QA.md, perbaiki sisa bug, catat di bug log → QA: semua
- [ ] T-59: Deploy pilot ke homeserver + Cloudflare Tunnel sesuai DEPLOY.md, smoke test di HP → QA: OPS-04, OPS-05

## Fase 9 — UI v2 (handoff desain 2026-10-07, `docs/mockup-v2/`)
> Desain v2 "simpel" + mode gelap menggantikan tampilan v1. Layar yang belum dibuat (bendahara B1–B5 di T-33 dst., dashboard admin A1 di T-42, laporan L1 di T-43, info warga W1 di T-49) langsung dibangun mengikuti mockup v2 di task masing-masing.
- [x] T-60: Token CSS v2 (terang & gelap) + font JetBrains Mono + `useTheme`/tombol tema, tersimpan per HP (F-21) → QA: UI2-01, F21-01, F21-03
- [x] T-61: Komponen dasar v2: `PhoneScreen`, `Eyebrow`, `MoneyBig`, `SyncChip`, `SegmentedControl`, `PinInput`, `ThemeToggle`; penyesuaian `AppButton`, `AppInput`, `AppBadge`, `BottomSheet` → QA: UI2-02
- [x] T-62: Layar petugas P1–P6 dibangun ulang mengikuti mockup v2 (masuk, buka sesi, input per rumah, serahkan, terkirim) + beranda petugas → QA: UI2-03
- [x] T-63: Halaman admin yang sudah ada (rumah, kelompok, pengguna, saldo awal, kategori, pengaturan) + sidebar/top bar mengikuti mockup A1 → QA: UI2-04
- [x] T-64: Ganti alamat perumahan (slug) dari Pengaturan admin: validasi, alamat lama dialihkan, audit log (F-11, permintaan pemilik 2026-10-09) → QA: F11-08 s.d. F11-15
- [x] T-65: Kotak rumah layar input petugas 3 kolom berisi nomor + nama penghuni + status (F-04, permintaan pemilik 2026-11-12) → QA: F04-08, F04-24
- [x] T-66: Rincian per rumah (nomor, nama, nominal) di halaman "Laporan sudah terkirim" untuk dicek petugas, tidak ikut ke pesan WA (F-15a, permintaan pemilik 2026-11-12) → QA: F15-10
- [x] T-67: Catatan kecil jam pergantian malam ronda (pukul 12.00) di beranda & absen petugas untuk kelompok yang belum bisa mulai (F-04, permintaan pemilik 2026-11-12) → QA: F04-25
- [x] T-68: Format kode rumah per perumahan: blok + nomor (bawaan) atau nomor saja; nomor unik, blok bebas diganti tanpa mengubah kode (F-02, permintaan pemilik 2026-11-12, prasyarat T-69) → QA: F02-16 s.d. F02-19
- [x] T-69: Scan QR + ketuk di layar input petugas (scanner di aplikasi, offline, buka panel nominal) + halaman admin cetak stiker QR (PDF); isi QR = tautan + kode rumah; pustaka `qr-scanner` + `chillerlan/php-qrcode` disetujui pemilik 2026-11-12 (F-04) → QA: F04-26 s.d. F04-29 (F04-28/29 menunggu uji HP sungguhan)
- [x] T-70: Sesi malam sebelumnya yang belum diserahkan bisa dilanjutkan dan diserahkan dari Riwayat Ronda oleh kelompok pemiliknya (F-04, permintaan pemilik 2026-11-25) → QA: F04-30 s.d. F04-32, F05-11 (tes otomatis; uji HP belum)
- [x] T-72: Tanda "diubah petugas lain" di kotak rumah yang pernah diisi dari HP ini lalu berubah di server (tanpa nama petugas; hilang saat rumah itu diisi lagi) (F-04, permintaan pemilik 2026-11-25) → QA: F04-33 (tes otomatis JS; uji dua browser sudah lulus di sesi #40)
- [x] T-71: Bendahara menyerahkan sesi atas nama kelompok bila petugas lupa; syarat semua rumah dicek tetap berlaku; audit log (F-05, permintaan pemilik 2026-11-25) → QA: F05-12 s.d. F05-16 (tes otomatis; uji di browser belum)

## Backlog / usulan (di luar scope saat ini)
- Import arsip kas lama dari Excel bendahara (PRD §11, belum diputuskan).
- Panel Super Admin untuk kelola banyak perumahan (M3); di M1 cukup command `guyub:setup-tenant`.
- Koreksi tanggal masuk/keluar periode penghunian dan pembatalan periode yang salah input, dengan jejak audit (catatan T-18).
- Menghapus tarif yang belum berlaku (perbaikan salah ketik); saat ini tarif tersimpan tidak bisa diubah/dihapus dari aplikasi (catatan T-16). **Prioritas setelah pilot** (pemilik, 2026-11-11): satu-satunya data salah ketik yang belum bisa diperbaiki dari aplikasi.
- Warga cek saldo sendiri, pengingat tunggakan via WA, modul kas bulanan & sampah (M2).
- **Anggota ronda dihubungkan ke rumah/penghuni** (usulan pemilik 2026-11-12, dikerjakan setelah data asli masuk): admin memilih anggota dari daftar penghuni (cari "165"/"Mirza"), layar absen menampilkan "Bp Mirza · 165", tetap bisa isi nama manual untuk anggota bukan penghuni, tanda di admin bila penghuni itu pindah. Mengubah skema (`patrol_members`), perlu masuk PRD + ARCHITECTURE + migrasi.
- Koreksi lebih mudah ditemukan (tombol Koreksi dari baris laporan kas/rekap penghuni) dan halaman "Riwayat koreksi" untuk admin/bendahara (usulan 2026-11-11; tunggu masukan dari pilot).
- Pinjaman tercatat otomatis di dua kas bila kas lain dikelola di Guyub (M2).
- Subdomain per perumahan, pendaftaran mandiri, billing (M3).
- **Cek rumah dengan nomor rumah + PIN** untuk warga (F-12, keputusan pemilik 2026-11-29): halaman info kas menampilkan saldo, status, dan riwayat satu rumah setelah PIN benar; bendahara/admin membuat dan mengganti PIN rumah. Perlu kolom hash PIN di tabel rumah (catat di ARCHITECTURE + migrasi) dan pembatasan percobaan PIN. Dikerjakan di dev: tes otomatis 8 lulus (QA F12-09 s.d. F12-16); uji di browser/HP dan deploy ke pilot belum.
- **Penutupan paksa sesi oleh admin** bila ronda tidak selesai (ide pemilik 2026-11-29; sudah masuk PRD F-05): admin menutup sesi terbuka dengan alasan tertulis; rumah yang belum dicek dihitung tidak bayar (nol); tercatat di audit log. Belum dikerjakan dan belum dijadwalkan; masih ide.
