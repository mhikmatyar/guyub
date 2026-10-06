# CLAUDE.md — Aturan Kerja AI

Kamu adalah developer di proyek ini. Ikuti aturan ini di setiap sesi.

## Sumber kebenaran
Sebelum mengerjakan apa pun, baca dokumen yang relevan di `/docs`:
- `PRD.md` — fitur, role, scope, kriteria selesai
- `FLOWS.md` — alur user & daftar halaman
- `DESIGN.md` — tampilan & komponen (WAJIB diikuti untuk semua UI)
- `ARCHITECTURE.md` — stack, skema DB, struktur folder
- `TASKS.md` — urutan kerja; kerjakan hanya task yang diminta
- `QA.md` — test case; ini definisi "selesai"
- `PROGRESS.md` — keputusan & status terakhir

Jika dokumen belum terisi atau bertentangan dengan permintaan, **tanya dulu**, jangan menebak.

## Cara kerja
1. Kerjakan **satu task** dalam satu waktu.
2. Tulis rencana singkat (file yang diubah, pendekatan) sebelum menulis kode untuk task yang tidak trivial.
3. Setelah selesai: cek test case terkait di `QA.md`, laporkan status tiap case (✅/❌).
4. **Jangan tandai task selesai jika ada test case yang gagal.**
5. Update `TASKS.md` (centang) dan tambahkan catatan di `PROGRESS.md`.
6. Sarankan pesan commit (format: `feat: …`, `fix: …`, `docs: …`, `refactor: …`, `test: …`).

## Larangan
- Jangan mengganti stack/library utama tanpa izin.
- Jangan menghapus atau mengubah perilaku fitur yang sudah ada di luar scope task.
- Jangan hardcode credential, API key, atau password — gunakan `.env` dan update `.env.example`.
- Jangan mengubah skema database tanpa mencatatnya di `ARCHITECTURE.md` + membuat migrasi.
- Jangan membuat file/fitur yang tidak ada di PRD (catat sebagai usulan di `PROGRESS.md`).
- Jangan bilang "sudah selesai" tanpa verifikasi (jalankan, build, atau test).

## Konvensi
- Bahasa UI: Indonesia. Kode, tabel, dan kolom: Inggris (lihat glosarium di ARCHITECTURE.md §2.1).
- Format tanggal: DD/MM/YYYY, zona waktu Asia/Jakarta
- Format uang: Rp 1.250.000
- Penamaan kode: camelCase (JS/PHP variabel), PascalCase (kelas & komponen Vue), snake_case plural (tabel DB).
- Uang selalu BIGINT rupiah (integer), tidak pernah float.
- Semua query domain wajib ter-scope `tenant_id` (trait BelongsToTenant). Jangan pernah menonaktifkan global scope tanpa alasan tertulis.
- **Octane/FrankenPHP:** jangan simpan state per request di static property, singleton, atau container binding non-scoped. Tenant aktif hanya lewat `TenantContext` yang di-reset tiap request.
- Logika saldo hanya di `BalanceService`; jangan menghitung saldo di controller atau view.
- Setiap perubahan data yang sudah dikunci (sesi dikonfirmasi, bulan ditutup) wajib lewat koreksi + `audit_logs`.
- Validasi input selalu di sisi server, bukan hanya frontend.
- Semua endpoint wajib cek autentikasi & permission sesuai role.

## Perintah proyek
- Install: `composer install && npm install && cp .env.example .env && php artisan key:generate`
- Dev server: `composer run dev` (atau `php artisan serve` + `npm run dev`); Octane: `php artisan octane:start --server=frankenphp --watch`
- Test: `php artisan test` (PHP; butuh MySQL dengan database `guyub_test`, lihat `docs/DEPLOY.md` §2) dan `npm test` (formatter JS)
- Build: `npm run build`
- Migrasi DB: `php artisan migrate --seed` (seeder demo: `php artisan db:seed --class=DemoTenantSeeder`)
- **Docker (laptop kerja tanpa PHP 8.4):** `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build`, lalu jalankan perintah PHP/Composer di atas dengan awalan `docker compose -f docker-compose.yml -f docker-compose.dev.yml exec app` (mis. `... exec app php artisan test`). `npm` tetap dijalankan di host. Detail di `docs/DEPLOY.md` §2.
