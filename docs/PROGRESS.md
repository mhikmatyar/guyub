# PROGRESS — Log Keputusan & Status

## Status saat ini
- Fase: Fase 1 (Fondasi data) berjalan → berikutnya **T-06**
- Selesai: PRD v1.0, mockup (6 layar) disetujui, FLOWS.md, DESIGN.md, ARCHITECTURE.md, CLAUDE.md (konvensi & perintah), DEPLOY.md, **TASKS.md (59 task), QA.md (283 test case)**
- Task selesai: 5 / 59 · Test case lolos: 16 / 283
- Berikutnya: `/next` → T-06 (rumah, penghunian, jenis iuran, tarif)
- Blocker: —

## Asumsi perencanaan (perlu konfirmasi pemilik)
Dipakai saat menyusun TASKS.md & QA.md. Bila ada yang keliru, perbaiki dokumen terkait sebelum task-nya dikerjakan.

| ID | Temuan / ketidakkonsistenan | Asumsi yang dipakai | Berpengaruh ke |
|---|---|---|---|
| A-01 ✔ disetujui 2026-10-06 | FLOWS §2 menulis route tanpa slug (`/login`, `/ronda/input`, `/info`); ARCHITECTURE §4 memakai `/{slug}/...` dan endpoint sinkron `/{slug}/patrol/sessions/{id}/sync` (bahasa Inggris). | Semua route di bawah `/{slug}/`; path halaman mengikuti FLOWS (Indonesia: `ronda`, `bendahara`, `laporan`, `admin`, `info`), termasuk endpoint sinkron. | T-05, T-13, T-26 |
| A-02 ✔ disetujui 2026-10-06 | ARCHITECTURE §2 menyebut semua tabel domain punya `tenant_id`, tetapi `dues_rates`, `patrol_groups`, `patrol_members` tidak mencantumkannya. | Tambahkan `tenant_id` ke ketiga tabel agar trait `BelongsToTenant` berlaku seragam; ARCHITECTURE diperbarui saat T-06/T-07. | T-06, T-07 |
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
| A-16 | ARCHITECTURE tidak menyebut database untuk test otomatis. | Test memakai SQLite in-memory (bawaan Laravel, cepat); aplikasi tetap MySQL. Ditinjau lagi di T-05 bila migrasi butuh fitur khusus MySQL. | T-05 s.d. T-08 |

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
- **T-01 selesai:** Laravel 13.34 (PHP ^8.4) di root repo; file template (`docs/`, `CLAUDE.md`, `README.md`, `AGENTS.md`, `.github/`, `.claude/`) tidak tertimpa. Timezone `Asia/Jakarta`, locale `id` (fallback `en`), faker `id_ID`, koneksi default MySQL (`DB_DATABASE=guyub`), `pint.json` preset laravel, folder `app/Services` & `app/Support/Tenancy`, test `AppConfigTest`.
- Verifikasi T-01: `php artisan test` 4 lolos; `pint --test` bersih; `migrate` ke MySQL 8.4.11 sukses; halaman awal 200 dengan sesi tersimpan di MySQL; `npm install` & `npm run build` sukses. QA: SETUP-01 ✅, SETUP-02 ✅, SEC-04 ✅ (dicek ulang di T-55).
- **Catatan lingkungan dev:** laptop kerja hanya punya PHP 8.2.12 & MariaDB 10.4 (XAMPP) tanpa Composer, di bawah syarat ARCHITECTURE. T-01 dikerjakan lewat image Docker sementara `guyub-dev-php:8.4` (PHP 8.4 + Composer, tidak masuk repo) dan container `mysql:8.4` sementara. Perintah di CLAUDE.md (`php artisan ...`) belum bisa dijalankan langsung di host sampai PHP 8.4 dipasang (mis. Laravel Herd) atau `docker-compose.dev.yml` tersedia di T-04.
- Urutan diubah atas permintaan pemilik: **T-04 dikerjakan sebelum T-02/T-03** agar lingkungan dev Docker tersedia lebih dulu.
- **T-04 (percobaan pertama, tertahan disk penuh):** `laravel/octane` v2.20 terpasang (`config/octane.php`, default server `frankenphp`); `Dockerfile` (target `dev` & `production`), `.dockerignore`, `docker-compose.yml`, `docker-compose.dev.yml`, `.env.example` (DB_ROOT_PASSWORD, OCTANE_SERVER, APP_PORT, FORWARD_DB_PORT, CLOUDFLARE_TUNNEL_TOKEN) sudah ditulis. `docker compose config` valid. Build image gagal di langkah `install-php-extensions` dengan "input/output error" karena drive C: penuh; engine Docker lalu tidak merespons. SETUP-04/05/06 masih ⬜. Sisa pekerjaan: build & jalankan stack dev, cek `/up` dan halaman awal, build target `production`, perbarui DEPLOY.md (A-14) dan perintah Docker di CLAUDE.md.
- **T-04 selesai** (setelah ruang C: dikosongkan dan cache build yang korup dibersihkan). Verifikasi: stack dev (`app`, `worker`, `scheduler`, `mysql`) berjalan & sehat; `/up` 200 dan halaman awal 200 lewat FrankenPHP; ekstensi `pdo_mysql, gd, intl, zip, opcache, pcntl` termuat; `php artisan test` 4 lolos; Pint bersih; image `production` ter-build dan lolos smoke test (healthy, tanpa paket dev, tanpa `.env`/`docs`/`tests`). QA: SETUP-04 ✅, SETUP-05 ✅, SETUP-06 ✅. A-14 diterapkan di DEPLOY.md.
- **Keputusan T-04 — reload di dev:** dengan FrankenPHP, `octane:start --watch` memakai watcher bawaan (inotify) dan mengabaikan `--poll`/chokidar; notifikasi file tidak sampai lewat bind mount drive Windows, jadi reload tidak pernah terjadi. Mode tanpa worker / `--max-requests=1` terlalu lambat (2–15 dtk per halaman). Dipakai: worker tetap (±60 ms) + `docker/dev-octane.sh` yang mem-polling file PHP tiap 2 dtk dan memanggil admin API FrankenPHP untuk restart worker. Perintah `--watch` di CLAUDE.md tetap berlaku untuk host Linux/Herd.
- Belum ada file bahasa Indonesia untuk pesan validasi Laravel (locale `id` jatuh ke `en`). Perlu diputuskan di T-13: tulis `lang/id` sendiri atau tambah paket terjemahan.

### 2026-10-06
- **T-02 selesai:** Inertia v3 (`inertiajs/inertia-laravel` 3.5, `@inertiajs/vue3` 3.8) + Vue 3.5 + `@vitejs/plugin-vue`; Tailwind 4 bawaan skeleton dipakai apa adanya. Middleware `HandleInertiaRequests` terdaftar di grup `web`; root view `resources/views/app.blade.php`; entry `resources/js/app.js` (halaman di `resources/js/Pages`, alias `@` → `resources/js`); `Layouts/AppLayout.vue` + `Pages/Welcome.vue` sebagai contoh. `welcome.blade.php` bawaan dihapus.
- Verifikasi T-02: `npm run build` sukses; `php artisan test` 4 lolos (termasuk assert komponen Inertia `Welcome`); Pint bersih; di browser `http://localhost:8000` Vue ter-mount, judul "Beranda · Guyub", kelas Tailwind terpakai, tanpa error console. QA: SETUP-03 ✅.
- Catatan T-02: kode frontend memakai JavaScript (`<script setup>` tanpa TypeScript). ARCHITECTURE §3 menulis `offline/db.ts`; Vite bisa memuat `.ts` tanpa konfigurasi tambahan, jadi keputusan JS/TS untuk modul offline ditunda ke T-29. Font masih Instrument Sans bawaan skeleton; diganti Plus Jakarta Sans di T-03. `npm run dev` (HMR) bersama container belum diuji.
- **T-03 selesai:** token design system di `resources/css/app.css` (Tailwind 4 `@theme`: warna, radius, font Plus Jakarta Sans 400–800 yang di-host sendiri lewat build, `tabular-nums` global). Penamaan kelas: token "text" → `ink`, "border" → `line` (mis. `text-ink`, `border-line`). Komponen dasar di `resources/js/Components`: `AppButton`, `AppCard`, `AppBadge`, `BalanceBadge`, `AppInput`, `BottomSheet`, `EmptyState`. Formatter di `resources/js/lib/format.js`. Halaman contoh `/_ui` (hanya `local`/`testing`).
- Verifikasi T-03: `npm test` (Vitest) 9 lolos; `php artisan test` 5 lolos; Pint bersih; `npm run build` sukses; di browser lebar 375px nilai warna/radius/tinggi sesuai DESIGN §2–5, tanpa shadow, tanpa scroll horizontal, bottom sheet buka/tutup (Esc). QA: UI-01 ✅, UI-02 ✅, UI-03 ✅, UI-04 ✅.
- Keputusan T-03: (1) `vitest` ditambahkan sebagai dev dependency karena UI-01 s.d. UI-03 adalah unit test formatter JS (`npm test`). (2) Formatter baru ada di sisi JS; padanan PHP (untuk PDF, Excel, pesan WA) dibuat saat dibutuhkan (T-31/T-43). (3) Ikon masih SVG inline; pustaka Lucide dipasang saat ikon mulai banyak (bottom nav, T-33). (4) Teks badge 13px mengikuti batas minimum DESIGN §3, bukan 12px seperti di mockup. (5) Mockup dibaca sebagai referensi, tidak diubah.
- **Keputusan pemilik (2026-10-06):** A-01 (semua route di bawah `/{slug}/`, path bahasa Indonesia mengikuti FLOWS) dan A-02 (`tenant_id` di `dues_rates`, `patrol_groups`, `patrol_members`) **disetujui**. A-01 sudah dicatat di ARCHITECTURE §4; A-02 dicatat saat T-06/T-07.
- **T-05 selesai:** migrasi `tenants` + `users` (sesuai ARCHITECTURE §2.3; migrasi bawaan skeleton diubah langsung karena belum pernah dirilis), model `Tenant` & `User`, enum `Role`, `TenantContext` (scoped), `TenantScope`, trait `BelongsToTenant`, middleware `ResolveTenant` (alias `tenant`, prioritas sebelum auth), factory `Tenant` & `User`.
- Verifikasi T-05: `php artisan test` 17 lolos (12 test tenancy); Pint bersih; `migrate:fresh` di MySQL 8.4 sukses; uji langsung di worker Octane yang sama (satu PID): tenant A → tanpa tenant → tenant B bergantian tanpa kebocoran, slug tak dikenal 404. QA: TEN-01 s.d. TEN-05 ✅.
- Keputusan T-05: (1) query model domain tanpa tenant aktif **melempar exception** (gagal keras). (2) `users` memakai `BelongsToTenant`, sehingga sesi pengguna perumahan A tidak berlaku di URL perumahan B. Konsekuensi: super admin (`tenant_id` null) belum punya jalur login — sejalan dengan A-08. (3) Slug tenant dibuang dari parameter route; controller mengambil tenant dari `TenantContext`. (4) `phone` unik per tenant lewat index `(tenant_id, phone)`; MySQL tidak menegakkan keunikan untuk `tenant_id` null (super admin). (5) Belum ada grup route tenant di `routes/web.php`; ditambahkan bersama halaman login di T-13.
