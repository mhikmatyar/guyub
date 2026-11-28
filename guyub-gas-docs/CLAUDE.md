# CLAUDE.md — Aturan Kerja AI

Kamu adalah developer di proyek ini. Ikuti aturan ini di setiap sesi.

## Sumber kebenaran
Sebelum mengerjakan apa pun, baca dokumen yang relevan di `/docs`:
- `PRD.md` — fitur, role, scope, kriteria selesai
- `FLOWS.md` — alur user & daftar halaman
- `DESIGN.md` — tampilan & komponen (WAJIB diikuti untuk semua UI; sumber visual: `docs/mockup-v2/`)
- `ARCHITECTURE.md` — stack, skema Sheets, API, struktur folder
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
7. **Fase 0 adalah gerbang.** Jangan mengerjakan Fase 1 dan seterusnya sebelum hasil Fase 0 dicatat di `PROGRESS.md` dan pemilik menyatakan "lanjut".

## Larangan
- Jangan mengganti stack/library utama tanpa izin.
- Jangan menghapus atau mengubah perilaku fitur yang sudah ada di luar scope task.
- Jangan hardcode credential, kunci HMAC, salt, ID spreadsheet, atau URL deployment rahasia. Simpan di **Script Properties** (backend) atau env Vercel (frontend), dan update `.env.example`.
- Jangan mengubah skema Sheets (tab/kolom) tanpa mencatatnya di `ARCHITECTURE.md` + menulis skrip migrasi skema + menaikkan `schema_version` di tab `_meta`.
- Jangan membuat file/fitur yang tidak ada di PRD (catat sebagai usulan di `PROGRESS.md`).
- Jangan bilang "sudah selesai" tanpa verifikasi (jalankan, build, atau test).
- Jangan membagikan spreadsheet database ke pengguna aplikasi. Hanya akun pemilik (dan akun cadangan) yang punya akses.

## Konvensi
- Bahasa UI: Indonesia. Kode, tab, dan kolom: Inggris (glosarium di ARCHITECTURE.md §2.1).
- Format tanggal UI: DD/MM/YYYY, zona waktu Asia/Jakarta. Di Sheets & API: teks `YYYY-MM-DD`.
- Format uang: Rp 1.250.000
- Penamaan kode: camelCase (variabel & fungsi), PascalCase (komponen Vue), snake_case (tab & kolom).
- Uang selalu **bilangan bulat rupiah**, tidak pernah float/desimal.
- **Satu pintu tulis:** semua penulisan ke Sheets lewat `commit()` (kunci `LockService` + validasi + `audit_logs`). Dilarang memanggil `setValue`/`appendRow` langsung dari handler.
- **Baca/tulis Sheets per tab, bukan per sel.** Gunakan `getValues()` sekali lalu olah di memori; tulis batch dengan `setValues()`.
- Logika saldo hanya di `shared/balance` (modul JS murni tanpa API Google/DOM); jangan menghitung saldo di handler API atau komponen Vue.
- Setiap perubahan data yang sudah dikunci (sesi dikonfirmasi) wajib lewat koreksi + `audit_logs`.
- Validasi input selalu di sisi server (Apps Script), bukan hanya frontend.
- Setiap aksi API wajib cek token & role (tabel di ARCHITECTURE.md §5). Aksi publik didaftarkan eksplisit.
- Respons error ke klien tidak boleh memuat stack trace atau detail internal.

## Perintah proyek
> Struktur repo dan skrip ada di `docs/ARCHITECTURE.md` §3. Perintah di bawah berlaku setelah Fase 1.
- Install: `npm install` (root, memasang workspace `shared`, `apps-script`, `web`) lalu `cp .env.example .env`
- Test: `npm test` (Vitest: `shared/balance`, handler backend dengan Sheets tiruan, util frontend)
- Dev frontend: `npm run dev -w web`
- Build frontend: `npm run build -w web`
- Backend: `npm run build -w apps-script` (bundel ke `apps-script/dist`), `npm run push -w apps-script` (clasp push), `npm run deploy -w apps-script` (versi deployment baru)
- Buat spreadsheet dari template: `npm run provision -w apps-script` (jalankan lewat fungsi `provision()` di editor Apps Script, lihat DEPLOY di ARCHITECTURE.md §9)
- Data demo: fungsi `seedDemo()` di editor Apps Script (hanya di spreadsheet uji, bukan produksi)
