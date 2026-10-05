# PROGRESS — Log Keputusan & Status

## Status saat ini
- Fase: Plan selesai → berikutnya Fase 0 (Setup), mulai dari **T-01**
- Selesai: PRD v1.0, mockup (6 layar) disetujui, FLOWS.md, DESIGN.md, ARCHITECTURE.md, CLAUDE.md (konvensi & perintah), DEPLOY.md, **TASKS.md (59 task), QA.md (283 test case)**
- Task selesai: 0 / 59 · Test case lolos: 0 / 283
- Berikutnya: `/next` → T-01 (inisialisasi Laravel)
- Blocker: — (ada pertanyaan terbuka di bawah; tidak menghalangi Fase 0)

## Asumsi perencanaan (perlu konfirmasi pemilik)
Dipakai saat menyusun TASKS.md & QA.md. Bila ada yang keliru, perbaiki dokumen terkait sebelum task-nya dikerjakan.

| ID | Temuan / ketidakkonsistenan | Asumsi yang dipakai | Berpengaruh ke |
|---|---|---|---|
| A-01 | FLOWS §2 menulis route tanpa slug (`/login`, `/ronda/input`, `/info`); ARCHITECTURE §4 memakai `/{slug}/...` dan endpoint sinkron `/{slug}/patrol/sessions/{id}/sync` (bahasa Inggris). | Semua route di bawah `/{slug}/`; path halaman mengikuti FLOWS (Indonesia: `ronda`, `bendahara`, `laporan`, `admin`, `info`), termasuk endpoint sinkron. | T-05, T-13, T-26 |
| A-02 | ARCHITECTURE §2 menyebut semua tabel domain punya `tenant_id`, tetapi `dues_rates`, `patrol_groups`, `patrol_members` tidak mencantumkannya. | Tambahkan `tenant_id` ke ketiga tabel agar trait `BelongsToTenant` berlaku seragam; ARCHITECTURE diperbarui saat T-06/T-07. | T-06, T-07 |
| A-03 | DESIGN §1 menulis "Tidak ada mode gelap", sedangkan DESIGN §2, PRD F-21, dan ARCHITECTURE §7 menyebut mode gelap opsional. | Mode gelap opsional (P1) berlaku; kalimat di DESIGN §1 dianggap usang. | T-52 |
| A-04 | DESIGN §1 "Hindari gradien" vs kartu angka dashboard admin bergradasi (DESIGN §2). | Gradasi hanya pengecualian untuk kartu angka dashboard admin. | T-42 |
| A-05 | PRD F-17 & F-18: kategori, catatan kebijakan, dan saldo awal bisa diatur admin **dan** bendahara; tabel permission ARCHITECTURE §5 hanya memberi "pengaturan" ke admin. | Mengikuti PRD: kategori, catatan kebijakan, dan saldo awal boleh admin maupun bendahara. | T-23, T-24 |
| A-06 | Mekanisme koreksi (F-10) tidak dirinci: `contributions.source` dan `cash_transactions.kind` punya nilai `correction`, tetapi ada constraint unik (sesi, rumah). | Koreksi mengubah nilai baris asal + mencatat `audit_logs` (nilai lama/baru, alasan); bila uang kas ikut berubah, dibuat transaksi kas `correction`. | T-39 |
| A-07 | F-15a: pesan memuat "status serah terima" dan "saldo kas", padahal petugas mengirim sebelum bendahara konfirmasi (dan bisa saat offline). | Dari petugas: status "Menunggu konfirmasi bendahara" + saldo kas terakhir yang tersimpan saat sesi dibuka. Bendahara bisa mengirim ulang setelah konfirmasi. | T-31 |
| A-08 | PRD §4 punya role Super Admin (kelola tenant) tanpa ID fitur/halaman; DEPLOY memakai command `guyub:setup-tenant`. | M1 tanpa panel Super Admin; perumahan dibuat lewat command. Panel masuk backlog M3. | T-57 |
| A-09 | PRD §4: petugas bisa "lihat riwayat sesi kelompoknya", tetapi tidak ada halamannya di FLOWS. | Tambah halaman sederhana `/{slug}/ronda/riwayat`. | T-32 |
| A-10 | DESIGN memuat "Dashboard admin" (kartu angka, grafik); FLOWS hanya mencantumkan `/admin/*` sebagai Pengaturan. | `/{slug}/admin` = dashboard admin (baca saja). | T-42 |
| A-11 | PRD tidak menyebut apakah catatan 0 dihitung "hari setor". | Catatan 0 = hari tanpa setoran (tergolong kosong tertutup/menunggak). | T-10 |
| A-12 | ARCHITECTURE §1 memberi dua pilihan pustaka Excel. | Pakai `openspout/openspout`. | T-19, T-48 |
| A-13 | F-11 butuh logo perumahan; `tenants` tidak punya kolom logo. | Path logo disimpan di `tenants.settings` (JSON); tanpa perubahan skema. | T-15 |
| A-14 | DEPLOY §4.1 memakai `php artisan octane:frankenphp`; CLAUDE.md & ARCHITECTURE memakai `octane:start --server=frankenphp`. | Pakai `octane:start --server=frankenphp`; DEPLOY diperbarui saat T-04. | T-04 |
| A-15 | Log 2026-10-05 menulis "20 fitur M1"; PRD §5 memuat F-01 s.d. F-21 (22 baris karena F-15a/b). | Acuan = PRD: 21 ID fitur. | — |

## Log
### 2026-10-05
- Kickoff selesai; PRD v1.0 (20 fitur M1). Nama aplikasi: Guyub.
- Keputusan utama: model saldo per penghuni; akun ronda per kelompok; offline-first; laporan WA lewat tombol; pengeluaran per kategori; pinjaman antar kas (sisa Rp1.500.000 ke Kas Bapak-bapak); laporan kas mengikuti format bendahara.
- Mockup disetujui: input petugas urutan bebas (kotak per blok + cari + filter Belum/Sudah).
- Tema: semua layar terang; mode gelap opsional (F-21). Halaman warga (F-12) jadi P0.
- Stack: Laravel + Inertia/Vue + MySQL + FrankenPHP/Octane; multi-tenant `tenant_id`; saldo di `occupancies`.
- Hosting pilot: laptop cadangan + Cloudflare Tunnel (DEPLOY.md).
- Usulan M2: stiker QR per rumah, warga cek saldo, kas bulanan & sampah.
- **Plan selesai:** TASKS.md berisi 59 task (T-01 s.d. T-59) dalam 9 fase: setup → fondasi data → auth → admin → petugas → bendahara → laporan & warga → P1 → polish & rilis. QA.md berisi 283 test case (fitur F-01 s.d. F-21, setup, tenancy, skema, role, edge case, keamanan, performa, operasional).
- Pemeriksaan konsistensi PRD ↔ FLOWS ↔ DESIGN ↔ ARCHITECTURE ↔ DEPLOY: 15 temuan, dicatat sebagai asumsi A-01 s.d. A-15 di atas. Belum ada dokumen sumber yang diubah.
- Usulan (di luar PRD, masuk backlog TASKS.md): import arsip kas lama, panel Super Admin.
