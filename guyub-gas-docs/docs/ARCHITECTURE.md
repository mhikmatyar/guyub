# ARCHITECTURE — Guyub (Apps Script)

> Dasar: PRD 2.0-gas, FLOWS.md, DESIGN.md. Satu aplikasi = satu perumahan = satu spreadsheet.
> Bertanda **[L]** = M1-Lanjutan.

## 1. Tech stack
| Lapisan | Pilihan | Alasan |
|---|---|---|
| Frontend | **Vue 3 + Vite + Vue Router + Tailwind CSS** (SPA statis) | Komponen & desain dari versi Laravel bisa dipakai ulang; tanpa Inertia |
| Hosting frontend | **Vercel** (statis, `vercel.json` rewrite ke `index.html`) | Gratis, https otomatis (syarat service worker), tidak bergantung server sendiri |
| Offline (layar petugas) | **PWA**: service worker tulis tangan (`web/public/sw.js`, tanpa Workbox) + **IndexedDB** (Dexie) sebagai antrean sinkron | Input tetap tersimpan saat sinyal putus |
| Backend | **Google Apps Script** Web App (satu `doPost`/`doGet`), dibundel dengan **esbuild** dan di-deploy dengan **clasp** | Tanpa server; satu bahasa (JS) di seluruh proyek |
| Database | **Google Sheets** (satu tab per tabel) | Gratis, bisa dilihat bendahara, ekspor mudah |
| File | **Google Drive** (foto nota [L], PDF [L], backup) | Satu akun |
| Logika bersama | Paket `shared/` (JS murni): `balance`, `money`, `dates`, validasi | Diuji dengan Node, dipakai backend **dan** frontend (ringkasan offline) |
| Test | **Vitest** | Cepat, tanpa konfigurasi berat |
| PDF [L] | HTML → PDF lewat `Utilities`/`DriveApp` atau cetak browser | Tanpa library berat |
| Excel/CSV | Dibuat di browser (`xlsx` atau CSV manual) dari data laporan | Tidak membebani kuota Apps Script |
| QR [L] | `qrcode` (generate, frontend) + `qr-scanner` (kamera, frontend) | Seluruhnya di HP |
| Backup | Trigger harian Apps Script menyalin spreadsheet ke folder Drive terpisah + riwayat versi Sheets | Lihat §8 |

Tidak dipakai: Docker, MySQL, PHP, Octane, Cloudflare Tunnel.

## 2. Skema database (Sheets)
Satu spreadsheet = satu perumahan. **Tidak ada `tenant_id`.** Baris 1 = header kolom; baris berikutnya = data; tidak ada sel gabung, tidak ada rumus di tab data.
Semua tab (kecuali `_meta`) memiliki kolom `id` (UUID teks), `created_at`, `updated_at` (ISO 8601 WIB, teks). Kolom uang = bilangan bulat (format sel "angka polos"). Tanggal = teks `YYYY-MM-DD`. Boolean = `TRUE`/`FALSE`. JSON = teks.

### 2.1 Glosarium
| Indonesia | Inggris (kode, tab, kolom) |
|---|---|
| Rumah | house |
| Penghuni / periode penghunian | occupancy |
| Kelompok ronda | patrol_group |
| Anggota | patrol_member |
| Periode jadwal | patrol_period |
| Sesi ronda | patrol_session |
| Setoran per rumah | contribution |
| Buku kas | cash_transaction |
| Kategori pengeluaran | expense_category |
| Tarif | dues_rate |
| Pinjaman [L] | loan |
| Tutup buku [L] | book_closing |
| Catatan kebijakan [L] | policy_note |
| Jejak audit | audit_log |

### 2.2 Tab
**_meta** (pasangan `key`, `value`): `schema_version`, `data_version` (bilangan yang naik setiap `commit()`; dasar invalidasi cache), `go_live_date`, `house_code_format` (`block_number`|`number_only`), `last_backup_at`.

**settings** (satu baris): `id, name, timezone ('Asia/Jakarta'), quick_amounts (JSON, mis. [500,1000,2000,5000]), wa_template, public_access_code_hash (nullable) [L], loan_note (teks catatan pinjaman berjalan, sampai F-20) , updated_at`

**users** (pengurus): `id, name, phone (unik), pin_hash, pin_salt, pin_fp, roles (JSON: admin, treasurer), is_active, preferred_theme, last_login_at, created_at, updated_at`
- `pin_fp` = sidik singkat PIN (hash dari `pin_hash` terpotong); masuk token sehingga reset PIN membatalkan token lama.

**houses**: `id, block, number, code (unik), notes, created_at, updated_at`

**occupancies**: `id, house_id, resident_name, phone, starts_on, ends_on (kosong = masih berlaku), opening_balance (integer), opening_note, created_at, updated_at`
- Aturan: periode satu rumah tidak boleh beririsan; `ends_on ≥ starts_on`.

**dues_rates**: `id, amount (integer), effective_from` — tarif berlaku = baris dengan `effective_from` terbesar ≤ tanggal. (Jenis iuran tunggal "jimpitan"; tab `dues_types` baru ada di M2.)

**patrol_periods**: `id, starts_on, ends_on, is_active`
**patrol_groups**: `id, patrol_period_id, number, weekday (0=Minggu..6), pin_hash, pin_salt, pin_fp, display_name`
**patrol_members**: `id, patrol_group_id, name, phone, deleted_at`

**patrol_sessions** (satu malam): `id, date (unik), patrol_group_id (boleh kosong bila sesi pengganti), status (open|submitted|confirmed|no_session), recorded_total, received_amount, difference, difference_note, no_session_reason, submitted_at, confirmed_by, confirmed_at, cash_transaction_id`
**session_attendances**: `id, patrol_session_id, patrol_member_id`

**contributions** (setoran per penghuni): `id, occupancy_id, house_id, date, amount (≥0), source (patrol|direct|correction), patrol_session_id, client_uuid (unik), note, recorded_by, created_at, updated_at`
- Unik: (`patrol_session_id`, `house_id`) untuk sumber `patrol`; `client_uuid` unik di seluruh tab.
- Koreksi = baris baru `source=correction` dengan `amount` selisih (boleh negatif) dan `note` rujukan ke baris asal; **baris asal tidak ditimpa** setelah sesi terkunci.

**expense_categories**: `id, name, is_active, sort` (default: Pembangunan fasum, Pengembalian pinjaman, Konsumsi ronda, Lainnya)

**cash_transactions** (buku kas): `id, date, direction (in|out), amount (>0), kind (opening_balance|patrol_deposit|direct_deposit|expense|correction [|loan_disbursement|loan_repayment L]), expense_category_id, patrol_session_id, contribution_id, description, client_uuid (unik, nullable), recorded_by, created_at`

**audit_logs**: `id, at, actor_type (user|patrol_group|system), actor_id, action, subject_type, subject_id, old_values (JSON), new_values (JSON), reason, request_id`

**[L] loans**, **book_closings** (`month` unik, `snapshot` JSON), **policy_notes**.

### 2.3 Aturan integritas (ditegakkan di `commit()`, bukan oleh Sheets)
- Kode rumah unik; `number` unik bila format `number_only`.
- Periode penghunian tidak beririsan; hari tugas unik per periode; periode jadwal tidak beririsan.
- Satu sesi per tanggal; satu setoran ronda per (sesi, rumah).
- Uang: bilangan bulat, `0 ≤ amount ≤ 10.000.000` untuk setoran per rumah, `amount > 0` untuk kas.
- `client_uuid` unik (kiriman ulang mengembalikan hasil yang sama, bukan baris baru).
- Tab hanya boleh ditulis lewat `commit()`; kolom `id` tidak pernah berubah.
- Sesi `submitted`/`confirmed`/`no_session` menolak perubahan catatan (kecuali lewat koreksi).

### 2.4 Perhitungan saldo (`shared/balance`)
Untuk satu occupancy, sampai tanggal T:
```
hari_aktif   = tanggal dari max(starts_on, go_live_date) s.d. min(ends_on, T)
kewajiban    = Σ tarif_berlaku(tanggal) untuk setiap hari_aktif
total_setor  = Σ contributions.amount (occupancy ini, tanggal ≤ T)   // koreksi ikut
saldo        = opening_balance + total_setor − kewajiban
```
Aturan batas (dipindahkan dari `BalanceService` v1.0):
- Kedua tanggal ujung ikut dihitung; kewajiban tidak bergantung ada/tidaknya sesi.
- `go_live_date` belum diisi → belum ada kewajiban.
- Hari sebelum tarif pertama berlaku → tarif 0.
- Setelah `ends_on`, kewajiban berhenti; saldo penghuni lama membeku (setoran susulan masih dihitung).
- Sebelum `starts_on`, saldo = `opening_balance` + setoran yang tercatat.
- Klasifikasi harian, dievaluasi berurutan: (1) ada setoran > 0 → `paid`; (2) hari tanpa kewajiban → `inactive`; (3) saldo setelah kewajiban hari itu ≥ 0 → `covered`; (4) selain itu `arrears`. Catatan ronda bernilai 0 bukan hari setor.
- Ringkasan bulanan: saldo awal bulan = saldo akhir bulan sebelumnya; saldo akhir = saldo awal + setor − kewajiban.
- Fungsi murni: `rateSchedule`, `occupancyBalance`, `dayStatus`, `monthlySummary`, `balancesFor(occupancies, contributions, rates, asOf)`. Tanpa akses Sheets/DOM; masukan berupa array biasa. Backend membaca tab sekali lalu memanggilnya.
- Hitung on-the-fly (100 rumah × 31 hari = ringan); hasil di-cache per `data_version`.
- Wajib unit test: bayar sekaligus, rapel, ganti tarif di tengah bulan, ganti penghuni, rumah kosong, malam tanpa sesi, batas tanggal, koreksi negatif.

## 3. Struktur repo
```
guyub-app/
├── CLAUDE.md  README.md  .env.example  package.json (workspaces)
├── docs/                       ← dokumen proyek
├── shared/                     ← JS murni, diuji Vitest
│   └── src/ balance/ money.js dates.js validation.js
├── apps-script/
│   ├── appsscript.json         ← timeZone Asia/Jakarta, webapp access ANYONE_ANONYMOUS, executeAs USER_DEPLOYING
│   ├── .clasp.json             ← (tidak di-commit; berisi scriptId)
│   ├── src/
│   │   ├── main.js             ← doPost/doGet, router, ping
│   │   ├── router.js           ← tabel aksi → handler + role + validasi
│   │   ├── auth.js             ← PIN, token HMAC, rate limit
│   │   ├── sheets/             ← repo per tab (readAll, index, cache) — hanya BACA
│   │   ├── commit.js           ← satu-satunya jalur TULIS (kunci, validasi, audit, data_version)
│   │   ├── handlers/           ← auth, houses, groups, sessions, contributions, cash, reports, settings
│   │   ├── provision.js        ← membuat tab dari template
│   │   ├── seedDemo.js
│   │   └── backup.js
│   ├── test/                   ← Vitest dengan Sheets tiruan (in-memory)
│   └── dist/                   ← hasil esbuild (di-push clasp)
└── web/
    ├── public/ sw.js manifest.webmanifest icons/
    ├── vercel.json
    └── src/
        ├── api/ client.js      ← fetch, token, retry, idempotensi
        ├── offline/ db.js sync.js
        ├── pages/ components/ router.js styles/
        └── lib/ (memakai shared/)
```

## 4. API (Apps Script Web App)
- Satu endpoint `/exec`. Permintaan: `POST` dengan `Content-Type: text/plain;charset=utf-8` (agar tidak ada preflight CORS), body JSON:
  ```json
  { "action": "sessions.sync", "token": "…", "requestId": "uuid", "payload": { } }
  ```
- Respons: `{ "ok": true, "data": … }` atau `{ "ok": false, "error": { "code": "LOCKED|VALIDATION|UNAUTHORIZED|FORBIDDEN|NOT_FOUND|BUSY|INTERNAL", "message": "…", "fields": {…} } }`. Pesan berbahasa Indonesia sederhana; tanpa stack trace.
- `GET /exec?action=ping` → `{ok:true, version}` (cek hidup, tanpa data).
- Klien mengikuti redirect Apps Script (`script.googleusercontent.com`); header kustom tidak dipakai. Seluruh keberhasilan dibuktikan di Fase 0 (POC-01, POC-02).
- Setiap aksi didaftarkan di `router.js` dengan: `roles` (atau `public: true`), skema validasi, dan apakah `write` (memicu kunci + audit).

Daftar aksi (inti):
| Grup | Aksi |
|---|---|
| auth | `auth.loginStaff`, `auth.loginGroup`, `auth.groups` (publik: daftar kelompok aktif), `auth.me`, `auth.logout` |
| settings | `settings.get`, `settings.update`, `rates.list`, `rates.add`, `houseCodeFormat.set` |
| users | `users.list`, `users.create`, `users.update`, `users.resetPin`, `users.deactivate` |
| houses | `houses.list`, `houses.create`, `houses.update`, `houses.import`, `occupancies.add`, `occupancies.close`, `occupancies.history` |
| groups | `periods.list/create`, `groups.list/create/update/setPin`, `members.add/update/remove` |
| patrol | `patrol.today`, `patrol.open`, `patrol.attendance`, `patrol.sync`, `patrol.submit`, `patrol.history`, `patrol.markNoSession` |
| treasurer | `treasurer.dashboard`, `sessions.confirm`, `sessions.submitFor`, `deposits.addDirect`, `expenses.add`, `categories.*`, `cash.list`, `corrections.add` |
| balances | `balances.list`, `balances.detail` |
| reports | `reports.monthlyHouses`, `reports.cashMonthly`, `reports.dailySummary` |
| opening | `opening.set`, `opening.setHouseBalance`, `opening.cash` |

## 5. Auth & permission
- Pengurus: nomor HP + PIN 6 digit. Petugas: kelompok + PIN 6 digit.
- **PIN di-hash** dengan SHA-256 + salt per akun (`Utilities.computeDigest`), diulang N kali (mis. 10.000; ukur di Fase 0 agar tidak melewati batas waktu). PIN 6 digit lemah terhadap tebakan luring, jadi: (a) hash tidak pernah dikirim ke klien; (b) spreadsheet tidak dibagikan; (c) percobaan dibatasi.
- **Pembatasan percobaan:** `CacheService` menyimpan hitungan gagal per akun (5 gagal / 5 menit → tolak sementara dengan pesan sopan). Semua login gagal masuk `audit_logs`.
- **Token:** string `base64url(payload).base64url(HMAC-SHA256)`; `payload = {sub, kind: staff|group, roles, exp, pin_fp}`. Kunci HMAC di Script Properties. Pengurus `exp` = 30 hari; petugas `exp` = pukul 12.00 WIB berikutnya. Setiap permintaan memverifikasi tanda tangan, `exp`, dan `pin_fp` terhadap tab `users`/`patrol_groups` (hasil baca di-cache per `data_version`), sehingga reset/ubah PIN dan menonaktifkan akun membatalkan token lama.
- Aksi `public` hanya: `ping`, `auth.groups`, `auth.loginStaff`, `auth.loginGroup`, dan [L] `info.public`.

| Aksi | Publik | Petugas | Bendahara | Admin |
|---|---|---|---|---|
| Info kas total [L] | ✔ | ✔ | ✔ | ✔ |
| Buka/isi sesi malam ini | ✗ | ✔ hanya hari tugasnya | ✔ (sesi pengganti) | ✔ |
| Ubah catatan sesi | ✗ | ✔ selama belum diserahkan | ✔ via koreksi | ✗ |
| Konfirmasi sesi, setoran langsung, pengeluaran, koreksi, tutup buku [L] | ✗ | ✗ | ✔ | ✗ |
| Data saldo per penghuni | ✗ | ✗ | ✔ | ✔ (baca) |
| Rumah, penghunian, kelompok, tarif, pengaturan, pengguna | ✗ | ✗ | ✗ | ✔ |
| Laporan | ✗ | ✗ | ✔ | ✔ (baca) |

- Petugas **tidak pernah menerima** saldo/tunggakan (respons `patrol.*` tidak memuat field itu).
- Satu orang boleh punya dua role.

## 6. Penulisan data: `commit()`
Satu fungsi untuk semua penulisan:
1. Ambil `LockService.getScriptLock()` (`waitLock(15000)`); gagal → `BUSY` (klien mencoba lagi).
2. Baca ulang tab terkait (data segar di dalam kunci).
3. Validasi aturan integritas §2.3 → `VALIDATION` bila gagal.
4. Cek idempotensi (`client_uuid` / `requestId` yang sudah pernah sukses → kembalikan hasil sebelumnya).
5. Tulis batch (`setValues`) per tab; tulis baris `audit_logs` (nilai lama/baru, alasan, pelaku).
6. Naikkan `_meta.data_version`, hapus cache terkait.
7. Lepaskan kunci (selalu, di `finally`).
Operasi multi-tab (konfirmasi sesi: ubah sesi + tambah kas + audit) terjadi dalam **satu kunci**; bila gagal di tengah, urutan penulisan dirancang agar bisa diulang aman (idempoten), dan `audit_logs` dibuat paling akhir bersama `data_version`.

## 7. Mode offline & sinkronisasi (layar petugas)
1. Saat sesi dibuka, klien mengunduh daftar rumah aktif malam itu dan menyimpannya di IndexedDB.
2. Setiap ketukan nominal disimpan lokal `{client_uuid, house_id, amount, updated_at}` lalu masuk antrean.
3. Worker sinkron mengirim batch `patrol.sync` (1–500 entri) saat ada sinyal, saat event `online`, saat halaman terlihat lagi, dan tiap 15 detik di layar input.
4. Server (di dalam satu kunci): upsert per (sesi, rumah), idempoten berdasar `client_uuid`, last-write-wins berdasar `updated_at` (dipotong ke waktu server bila jam HP terlalu maju; waktu sama persis diputuskan dengan perbandingan `client_uuid`). Respons per entri: `saved` | `stale` (berisi nilai server) | `rejected` (nominal bukan bilangan bulat 0–10.000.000, rumah tidak berpenghuni malam itu). Entri ditolak tidak menahan yang lain.
5. Sesi `submitted`/`confirmed`/`no_session` → seluruh batch ditolak `LOCKED`.
6. Serah terima (`patrol.submit`) disimpan di antrean `submissions` dan baru dikirim **setelah** semua catatan sesi terkirim. Server menolak bila ada rumah berpenghuni yang belum tercatat atau daftar hadir kosong.
7. Chip status: antrean kosong = "Terkirim ke server"; antrean > 0 = "Tersimpan di HP". Logout dicegah selama antrean belum kosong.
8. Kegagalan sementara (`BUSY`, jaringan, kuota) → coba lagi dengan jeda bertahap; tidak pernah menghapus catatan lokal sebelum server menjawab `saved`/`stale`/`rejected`.
9. **Service worker** (`web/public/sw.js`): halaman `/ronda*` jaringan-dulu lalu salinan; aset build salinan-dulu; **tidak pernah** menyimpan respons API. Naikkan `VERSION` bila aturan berubah. Hanya berjalan di https/localhost.
10. Catatan terkirim dibuang dari IndexedDB setelah 3 hari; yang belum terkirim tidak pernah dibuang otomatis.

## 8. Performa, kuota, dan keandalan
- **Baca:** satu `getDataRange().getValues()` per tab per permintaan, diubah menjadi objek di memori. Tab besar (`contributions`, `audit_logs`) dibaca penuh hanya bila perlu; laporan bulanan memfilter tanggal setelah baca. Hasil laporan di-cache (`CacheService`, kunci memuat `data_version`).
- **Tulis:** `setValues` batch; `appendRow` hanya untuk satu baris langka.
- **Target:** `patrol.sync` 100 entri < 5 detik (di dalam kunci); layar input terbuka < 3 detik di HP kelas menengah; rekap bulanan 100 rumah < 5 detik.
- **Batas yang diketahui** (diukur di Fase 0, bukan diasumsikan): waktu eksekusi 6 menit per panggilan; jumlah eksekusi simultan; kuota harian eksekusi/trigger akun; batas sel Sheets (10 juta). Perkiraan beban pilot: ±100 rumah × 365 hari ≈ 36.500 baris `contributions` per tahun — jauh di bawah batas.
- **Pertumbuhan:** arsip tahunan (tab `contributions` lama dipindahkan ke spreadsheet arsip) dibuat sebagai task bila baris > 100.000 atau waktu baca > 3 detik.
- **Backup:** trigger harian 02.00 menyalin spreadsheet ke folder Drive `Guyub-Backup` (simpan 30 salinan terakhir; yang lebih tua dihapus) dan menulis `_meta.last_backup_at`. Salinan bulanan dipertahankan 12 bulan. Folder dibagikan ke akun cadangan (hanya baca). Pemulihan: salin file backup → jalankan `rebindScript()` (ARCHITECTURE §9).
- **Integritas:** trigger harian menghitung hash ringkasan (jumlah baris + total uang per tab kunci) dan membandingkannya dengan nilai kemarin ditambah perubahan terkirim lewat `commit()`; selisih = tanda ada edit manual → tulis ke `audit_logs` (`action=integrity.mismatch`) dan tampil di dashboard admin.

## 9. Deploy
- **Backend:** `npm run build -w apps-script` (esbuild → `dist/Code.js`), `clasp push`, `clasp deploy` (deployment baru; URL `/exec` berubah hanya bila dibuat deployment baru — gunakan **deployment yang sama** dengan memperbarui versi supaya URL tetap). Simpan URL di env Vercel `VITE_API_URL`.
- **Script Properties:** `SPREADSHEET_ID`, `HMAC_KEY`, `BACKUP_FOLDER_ID`. Dibuat oleh `provision()`; tidak pernah di-commit.
- **Frontend:** repo terhubung ke Vercel; framework Vite; `VITE_API_URL` di environment Vercel; `vercel.json` rewrite semua path ke `/index.html` kecuali aset dan `sw.js`.
- **Akun pemilik:** satu akun Google memiliki spreadsheet + script + folder backup. Aktifkan verifikasi 2 langkah. Akun cadangan menjadi editor script dan penerima folder backup.
- **Migrasi skema:** setiap perubahan skema = fungsi `migrate_vN()` idempoten + naikkan `_meta.schema_version` + catatan di dokumen ini.
- **Rilis:** daftar periksa di TASKS.md Fase 7.

## 10. Keamanan
- Web app diset "Anyone" (anonim) karena frontend ada di domain lain; **keamanan ada di token**, bukan di akses Google. Karena itu: semua aksi non-publik wajib verifikasi token; aksi publik dibatasi §5; tidak ada aksi "baca bebas".
- Spreadsheet dan folder tidak dibagikan ke pengguna aplikasi.
- Tidak ada rahasia di frontend/bundel; `VITE_API_URL` bukan rahasia tetapi tidak dipublikasikan.
- Validasi server atas semua input; escape saat menampilkan; batas ukuran payload (mis. 200 KB) dan jumlah entri per batch (500).
- Pesan error umum; detail internal hanya di log eksekusi Apps Script.
- Rate limit login (§5). Rate limit umum per akun (mis. 120 permintaan/menit) di `CacheService`.
- Log: `console.log` terstruktur dengan `requestId`; tidak mencatat PIN/token.
- CORS: respons `ContentService` JSON; klien tidak mengirim header kustom; tidak ada kredensial di URL.

## 11. Tema tampilan
Token di §2 DESIGN.md. Default terang; mode gelap [L] lewat atribut `data-theme` di `<html>` yang dipasang skrip kecil sebelum render; pilihan disimpan di `localStorage` (cadangan bila gagal) dan `users.preferred_theme`.

## 12. Integrasi
| Layanan | Fungsi | Konfigurasi |
|---|---|---|
| WhatsApp share link (`https://wa.me/?text=`) | Kirim laporan harian ke grup (gratis) | — |
| WA gateway [L] | Otomatis ke grup | Script Properties |
| Google Drive | Foto nota [L], backup | Script Properties |

## 13. Keputusan teknis penting
- Frontend dan backend terpisah; backend bisa diganti (mis. Supabase) tanpa menulis ulang layar, karena frontend hanya tahu kontrak API di §4.
- Tidak ada tenant: satu spreadsheet satu perumahan; menjual ke perumahan lain = menyalin template.
- Logika saldo di `shared/` (JS murni) untuk diuji dan dipakai ulang di klien.
- Satu pintu tulis `commit()` menggantikan fungsi constraint database.
- Frontend tidak disajikan oleh Apps Script, karena service worker tidak bisa terdaftar di iframe Apps Script.
- Uang = integer; tanggal = teks ISO (hindari konversi zona waktu Sheets).
