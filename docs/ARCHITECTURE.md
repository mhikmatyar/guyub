# ARCHITECTURE — Guyub M1

> Dasar: PRD v1.0, FLOWS.md, DESIGN.md. Update terakhir: 2026-10-05.

## 1. Tech stack
| Lapisan | Pilihan | Alasan |
|---|---|---|
| Bahasa & framework | PHP 8.4+, **Laravel** (versi stabil terbaru saat setup) | Familiar, ekosistem matang, mudah dioptimasi |
| App server | **FrankenPHP** via **Laravel Octane** (worker mode) | Satu binary, HTTPS otomatis (Caddy), cepat & hemat RAM |
| Frontend | **Inertia.js + Vue 3** + **Tailwind CSS** | SPA ringan tanpa API terpisah; state di client dibutuhkan untuk mode offline |
| Offline (layar petugas) | **PWA**: Service Worker tulis tangan (`public/sw.js`, tanpa Workbox) + **IndexedDB** (Dexie) sebagai antrian sinkron | Input tetap tersimpan saat sinyal putus |
| Database | **MySQL 8** (atau MariaDB 10.11+) | Mudah, umum di hosting, cukup untuk skala ini |
| Queue & scheduler | Laravel queue (driver `database`) + scheduler | Tanpa Redis di awal; ganti Redis bila perlu |
| PDF | `barryvdh/laravel-dompdf` | Laporan kas & rekap, ringan tanpa Chrome |
| Excel | `openspout/openspout` (atau `maatwebsite/excel`) | Import rumah/saldo awal, ekspor laporan |
| QR (T-69, disetujui pemilik 2026-11-12) | `chillerlan/php-qrcode` ^5 (server, PNG lewat GD) + `qr-scanner` 1.4.2 (HP, MIT) | Stiker QR rumah (PDF dompdf) dan pemindai di layar input petugas; pemindai memakai `BarcodeDetector` bawaan bila ada, selain itu worker sendiri; ikut tersimpan service worker sehingga jalan tanpa sinyal |
| Audit | Tabel `audit_logs` sendiri (lihat §2) | Kontrol penuh atas format nilai lama/baru |
| Backup | `spatie/laravel-backup` → storage eksternal | Backup harian DB + file nota |
| Hosting (pilot) | **Laptop cadangan sebagai homeserver** (Ubuntu Server + Docker) dibuka lewat **Cloudflare Tunnel** | Tanpa biaya server & tanpa IP publik; bisa pindah ke VPS dengan compose & token tunnel yang sama |

Catatan Octane: aplikasi berjalan sebagai worker yang hidup lama, jadi **jangan menyimpan state per request di static/singleton** (terutama tenant aktif). Lihat aturan di CLAUDE.md.

## 2. Skema database
Konvensi: nama tabel & kolom **bahasa Inggris** (snake_case, plural), istilah UI tetap bahasa Indonesia (glosarium §2.1). **Uang = BIGINT rupiah, tanpa desimal.** Semua tabel domain punya `tenant_id` (perumahan).

### 2.1 Glosarium
| UI (Indonesia) | Kode |
|---|---|
| Perumahan | `tenants` |
| Rumah | `houses` |
| Penghuni / periode penghunian | `occupancies` |
| Jenis iuran (jimpitan, kas bulanan, sampah) | `dues_types` |
| Tarif | `dues_rates` |
| Periode jadwal ronda (rotasi 3 bulan) | `patrol_periods` |
| Kelompok ronda | `patrol_groups` |
| Anggota ronda | `patrol_members` |
| Sesi ronda / malam | `patrol_sessions` |
| Setoran per rumah | `contributions` |
| Transaksi kas (masuk/keluar) | `cash_transactions` |
| Kategori pengeluaran | `expense_categories` |
| Pinjaman antar kas | `loans` |
| Tutup buku | `book_closings` |

### 2.2 Diagram
```mermaid
erDiagram
  TENANTS ||--o{ USERS : has
  TENANTS ||--o{ HOUSES : has
  HOUSES ||--o{ OCCUPANCIES : "periode penghunian"
  TENANTS ||--o{ DUES_TYPES : has
  DUES_TYPES ||--o{ DUES_RATES : "tarif berlaku"
  TENANTS ||--o{ PATROL_PERIODS : has
  PATROL_PERIODS ||--o{ PATROL_GROUPS : has
  PATROL_GROUPS ||--o{ PATROL_MEMBERS : has
  PATROL_GROUPS ||--o{ PATROL_SESSIONS : bertugas
  PATROL_SESSIONS ||--o{ SESSION_ATTENDANCES : hadir
  PATROL_SESSIONS ||--o{ CONTRIBUTIONS : "setoran ronda"
  OCCUPANCIES ||--o{ CONTRIBUTIONS : "saldo milik penghuni"
  TENANTS ||--o{ CASH_TRANSACTIONS : has
  EXPENSE_CATEGORIES ||--o{ CASH_TRANSACTIONS : kategori
  LOANS ||--o{ CASH_TRANSACTIONS : "pencairan / cicilan"
  TENANTS ||--o{ BOOK_CLOSINGS : has
```

### 2.3 Tabel
**tenants**: `id, name, slug (unik, untuk URL), public_access_code (nullable, hash), go_live_date (nullable sampai diatur admin), timezone ('Asia/Jakarta'), settings JSON (template WA, tombol nominal, tema, logo), created_at, updated_at`

- Kunci `settings` yang dipakai: `wa_template` (format pesan laporan WA; null/tidak ada = format bawaan `WhatsAppMessageBuilder::DEFAULT_TEMPLATE`), `quick_amounts` (daftar 1–6 nominal tombol cepat, bawaan 500/1.000/2.000/5.000), `house_code_format` (`block_number` bawaan / `number`, T-68) dan `logo_path` (path logo di disk penyimpanan bawaan, folder `tenants/{id}/logo/`). Logo disajikan lewat `GET /{slug}/logo` (publik), bukan lewat symlink `storage`; hanya JPG/PNG/WebP ≤ 1 MB.

**tenant_slug_redirects** (T-64, migrasi `2026_10_09_000012`): `id, tenant_id, slug (unik), created_at, updated_at` = alamat lama perumahan setelah admin mengganti slug. Tidak punya model (dibaca lewat `App\Support\Tenancy\TenantSlug` sebelum perumahan aktif diketahui).

**users** (pengurus): `id, tenant_id (null untuk super admin), name, phone (unik per tenant), pin_hash, roles JSON (admin, treasurer, super_admin), is_active, preferred_theme ENUM(light, dark) default light, last_login_at, remember_token, created_at, updated_at`
- Tanpa kolom email/password; guard memakai `pin_hash` sebagai kata sandi. Tabel `password_reset_tokens` bawaan Laravel tidak dipakai (reset PIN dilakukan admin).

**houses**: `id, tenant_id, block ('A'), number ('07'), code ('A-07' atau '165', unik per tenant), notes, info_pin_hash (nullable, hash PIN cek rumah untuk warga), info_pin_set_at (nullable)` — migrasi `2026_11_29_000001` (F-12, PIN cek rumah). PIN asli tidak pernah disimpan; penghuni baru menghapus PIN lama.
- `code` diturunkan otomatis saat disimpan sesuai **format kode rumah** perumahan (T-68, `tenants.settings.house_code_format`, `App\Support\HouseCode`):
  - `block_number` (bawaan): `block` (huruf besar) + `-` + `number`, mis. `A-07`. Di form admin dan impor, `number` yang murni angka dinormalkan jadi dua digit (`7` → `07`).
  - `number`: `code` = `number` saja, mis. `165`; nomor angka tanpa nol di depan (`007` → `7`). Nomor wajib unik se-perumahan walau bloknya beda; `block` hanya untuk pengelompokan dan boleh diganti tanpa mengubah `code` (kode dipakai stiker QR, T-69).
  - Mengganti format (Pengaturan admin, `HouseCodeFormatService`) menghitung ulang `number` + `code` semua rumah dalam satu transaksi, ditolak bila ke `number` ada nomor kembar, dan dicatat di `audit_logs` (`tenant.house_code_format_changed`). Data lain merujuk rumah lewat `house_id`, jadi riwayat tidak berubah. Pengecualian: potret tutup buku (`book_closings.snapshot`) menyimpan kode lama; baris yang kodenya tidak lagi dikenal tampil tanpa tautan ke rumah.
- `block` dan `number` hanya huruf/angka, maks 10 karakter. Rumah yang sudah punya `occupancies` tidak bisa dihapus.

**occupancies** (periode penghunian; **saldo melekat di sini**): `id, tenant_id, house_id, resident_name, phone, starts_on, ends_on (nullable), opening_balance BIGINT default 0, opening_note`
- Rumah **aktif** pada tanggal X ⇔ ada occupancy dengan `starts_on ≤ X` dan (`ends_on` null atau `ends_on ≥ X`). Rumah tanpa occupancy aktif = **kosong**, tidak ada kewajiban. Tidak perlu tabel status kosong terpisah.
- Validasi: occupancy dalam satu rumah tidak boleh tumpang tindih. Tanggal **inklusif** di kedua ujung, jadi penghuni baru paling cepat mulai sehari setelah `ends_on` penghuni lama. Ditegakkan di model (`OccupancyOverlapException`, `InvalidOccupancyPeriodException`), bukan hanya di form.

**dues_types**: `id, tenant_id, code ('jimpitan', unik per tenant), name, period ENUM(daily, monthly), is_active` (M1: hanya jimpitan aktif; kas bulanan & sampah disiapkan untuk M2)

**dues_rates**: `id, tenant_id, dues_type_id, amount BIGINT, effective_from DATE` (tarif berlaku = baris dengan `effective_from` terbesar ≤ tanggal)
- Unik (`dues_type_id`, `effective_from`): tidak boleh ada dua tarif dengan tanggal berlaku sama.
- `tenant_id` ditambahkan (keputusan 2026-10-06) agar `BelongsToTenant` berlaku seragam; hal yang sama berlaku untuk `patrol_groups` dan `patrol_members`.

Semua tabel domain juga punya `created_at` dan `updated_at`.

**patrol_periods**: `id, tenant_id, starts_on, ends_on, is_active`

**patrol_groups**: `id, tenant_id, patrol_period_id, number (1–7), weekday (0=Minggu..6), pin_hash, display_name ('Kelompok 2')`
- Login petugas = pilih kelompok + PIN. Unik (`patrol_period_id`, `weekday`) dan unik (`patrol_period_id`, `number`).
- Dikelola admin di `/{slug}/admin/kelompok` (T-20). Periode jadwal tidak boleh beririsan satu sama lain, dan tanggalnya tidak boleh diubah sampai sesi yang sudah tercatat berada di luar periode. PIN 6 angka disimpan ter-hash; penggantiannya dicatat di `audit_logs` (`patrol_group.pin_changed`, tanpa nilai PIN). Kelompok yang sudah punya sesi tidak bisa dihapus.

**patrol_members**: `id, tenant_id, patrol_group_id, name, phone, deleted_at`
- `deleted_at` (soft delete, ditambahkan T-21, migrasi `2026_10_06_000009`): anggota yang pernah tercatat hadir tidak dihapus sungguhan supaya `session_attendances` tetap utuh; yang belum pernah hadir dihapus permanen. Relasi kehadiran sesi memuat juga anggota yang sudah dihapus.
- Rotasi = membuat `patrol_periods` baru; kelompok (termasuk `pin_hash`) dan anggota bisa disalin sebagai baris baru dari periode lain. Baris periode lama tidak pernah diubah.

**patrol_sessions** (satu malam): `id, tenant_id, date (UNIK per tenant), patrol_group_id (nullable bila tukar jadwal), status ENUM(open, submitted, confirmed, no_session), recorded_total BIGINT, received_amount BIGINT null, difference BIGINT null, difference_note, no_session_reason, submitted_at, confirmed_by, confirmed_at, cash_transaction_id`
- `date` = tanggal malam dimulainya ronda. Input sebelum pukul 12.00 dianggap milik malam sebelumnya.
- Aturan sesi ada di `PatrolSessionService` (T-25): `nightDate()` (jam perumahan; sebelum `guyub.patrol.cutoff_hour` = malam sebelumnya), `blockedReason()`, `openFor()`, `setAttendance()`. Sesi dibuat saat petugas menyimpan daftar hadir di `/{slug}/ronda/hadir` ("Mulai keliling"), bukan saat login; anggota lain di kelompok yang sama melanjutkan sesi itu. Kelompok hanya bisa membuka sesi bila hari tugasnya = hari malam itu dan periodenya mencakup tanggal itu; kelompok yang memegang sesi yang sudah ada (mis. sesi pengganti) boleh melanjutkan walau bukan hari tugasnya. Daftar hadir minimal satu anggota kelompok itu dan terkunci begitu sesi diserahkan.
- Setelah `confirmed`: terkunci; perubahan hanya lewat koreksi + audit.

**session_attendances**: `patrol_session_id, patrol_member_id` (PK gabungan)

**contributions** (setoran per penghuni): `id, tenant_id, occupancy_id, house_id, dues_type_id, date, amount BIGINT (≥0), source ENUM(patrol, direct, correction), patrol_session_id (nullable), client_uuid (unik, untuk sinkron offline), note, recorded_by_type/id, created_at, updated_at`
- Unik (`patrol_session_id`, `house_id`) untuk sumber `patrol`: satu catatan per rumah per malam. Nilai 0 = wadah kosong (tetap dicatat). Setoran langsung (`patrol_session_id` null) tidak dibatasi constraint ini.
- `amount` unsigned: nilai negatif ditolak database. `client_uuid` nullable (setoran langsung tidak punya), unik bila terisi.
- `recorded_by_type/id` polimorfik: pengurus (`User`) atau akun kelompok (`PatrolGroup`).
- Sesi `no_session` punya `patrol_group_id` null dan tetap menempati tanggalnya (satu baris per malam per tenant).
- **Malam ronda oleh pengurus (T-34):** bendahara atau admin (`role:treasurer,admin`) lewat `Staff\PatrolNightController`. (1) `POST /{slug}/malam/pengganti` (`group_id`) → `PatrolSessionService::openSubstitute()`: membuat sesi `open` **malam ini** untuk kelompok yang dipilih (harus ada di periode jadwal aktif yang mencakup malam itu). Sesi pengganti tetap mengisi `patrol_group_id` dengan kelompok penggantinya; kelompok itu masuk dengan PIN-nya sendiri, absen, lalu mencatat seperti biasa, sedangkan kelompok yang terjadwal diblokir ("dipegang kelompok lain"). (2) `POST /{slug}/malam/tidak-ada-sesi` (`date`, `reason` wajib, maks 255) → `markNoSession()`: untuk malam ini atau malam yang sudah lewat sejak `go_live_date`; tidak menyentuh saldo maupun kas, jadi kewajiban rumah tetap berjalan. Keduanya ditolak bila malam itu sudah punya baris sesi apa pun, dan dicatat di `audit_logs` (`patrol_session.substitute_opened`, `patrol_session.no_session_recorded`). `missedNights()` = malam sebelum malam ini (30 hari terakhir, sejak mulai pakai) tanpa baris sesi; `PatrolNightOverview` merangkumnya untuk tab Setoran bendahara dan beranda admin.
- `direct` = setoran langsung ke bendahara (otomatis juga membuat `cash_transactions` masuk).
- **Laporan (T-43 dst.):** `ReportService` menyusun laporan dari service perhitungan; tidak ada rumus saldo di dalamnya. Rute `/{slug}/laporan/…` untuk bendahara **dan** admin (`role:treasurer,admin`); akun kelompok ditolak. `GET /laporan/kas/{YYYY-MM}` = laporan kas bulanan (`cashMonthly()`): baris "Saldo awal", lalu satu baris per transaksi kas (pengeluaran diawali nama kategori) dengan saldo berjalan dari `CashService::monthLedger()`, disisipi baris "Tidak ada setoran — <alasan>" untuk malam `no_session` dan "… — belum ada keterangan" untuk malam terlewat; ditutup ringkasan, sisa pinjaman per akhir bulan, penggunaan dana (pengeluaran biasa per kategori), dan "malam ada setoran N/M". Bulan tertutup yang belum dikoreksi memakai `book_closings.snapshot` untuk ringkasan dan sisa pinjaman (`closing.from_snapshot`); setelah dikoreksi dihitung ulang dan berlabel "direvisi". Bulan di luar pembukuan (sebelum mulai pakai / belum tiba) dijawab 404. Tampilan: `Layouts/ReportLayout` (kertas selalu terang, bilah alat disembunyikan saat dicetak).
- **Rekap penghuni & harian (T-44):** `GET /laporan/penghuni/{YYYY-MM}?blok=X` (`residentMonthly()`) = satu baris per **penghuni** yang tinggal di bulan itu (rumah yang berganti penghuni muncul dua kali; rumah tak dihuni tidak muncul) dengan tujuh kolom PRD + baris total; bulan berjalan dihitung sampai hari ini (`BalanceService::monthlySummariesUpTo`), bulan tertutup yang belum dikoreksi membaca `snapshot.occupancies`. `GET /laporan/penghuni/{YYYY-MM}/rumah/{house}` (`residentDetail()`) = ringkasan + klasifikasi tiap hari per penghuni rumah itu. `GET /laporan/harian/{YYYY-MM}` (`daily()`) = satu baris per malam sampai malam ini: kelompok, petugas hadir, jumlah rumah setor, total catatan, uang diterima, selisih; malam `no_session` dan malam terlewat tampil sebagai "Tidak ada setoran". Rekap harian selalu dihitung langsung (tidak ada di potret).
- **Laporan tahunan (T-45):** `GET /laporan/tahunan/{YYYY}?blok=X` (`yearly()`). Rentangnya = bulan-bulan tahun itu yang ada dalam pembukuan (sejak mulai pakai, sampai hari ini); bulan di luar itu dibiarkan kosong. **Kas:** saldo awal tahun, pemasukan per sumber (ronda, setoran langsung, saldo awal mulai pakai, pinjaman masuk, koreksi), pengeluaran per kategori + pengembalian pinjaman, saldo akhir, sisa pinjaman, dan ringkasan tiap bulan (`CashService::summary` / `monthSummary`). **Penghuni:** matriks 12 bulan, tiap sel = total setor + saldo akhir bulan itu (`monthlySummariesUpTo`), kosong bila penghuni belum/tidak lagi tinggal; kolom akhir = total setor setahun dan saldo akhir (saldo bulan terakhir penghuni itu tercatat). Filter blok hanya untuk matriks penghuni; kas selalu satu perumahan. Tahun di luar pembukuan dijawab 404.
- **Pengerasan keamanan (T-55):** (1) `App\Http\Middleware\SecurityHeaders` dipasang **global** (termasuk halaman 404 di luar grup web): `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, dan `Strict-Transport-Security` hanya saat HTTPS. Belum ada Content-Security-Policy (halaman memakai skrip sebaris untuk tema dan data Inertia; perlu nonce). (2) Disk `local` kini `'serve' => false`: rute bawaan `/storage/{path}` tidak ada, berkas pribadi (foto nota, logo) hanya keluar lewat controller yang memeriksa login, role, dan perumahan. (3) `EnsureStaffIsActive` menolak akun yang `tenant_id`-nya bukan perumahan di alamat (lapis kedua setelah scope tenant pada model `User`). (4) `EnsurePatrolSession` dijalankan sebelum `SubstituteBindings`, sehingga tamu selalu dialihkan ke login dan tidak bisa menebak ID yang ada dari beda jawaban. (5) `tests/Feature/SecurityAuditTest.php` menjaga aturannya: setiap rute di bawah `/{tenant}` wajib bernama dan, kecuali 9 rute publik yang terdaftar, wajib `auth` + `staff` + `role:` (atau `patrol` untuk `/ronda/*`); rute baru yang lupa middleware membuat test gagal.
- **Halaman galat & tanpa sinyal (T-53):** `App\Support\ErrorPage` (dipasang lewat `withExceptions()->respond()` di `bootstrap/app.php`) mengganti respons 403, 404, 419, 429, 500, 503 dengan halaman Inertia `Error.vue` berbahasa Indonesia tanpa istilah teknis; pesan khusus dari `abort(…, 'pesan')` buatan aplikasi dipakai bila ada, pesan bawaan framework (Inggris/teknis) tidak pernah tampil. Pengecualian: permintaan JSON (fetch layar petugas) tetap menerima JSON, dan galat 500 saat `APP_DEBUG=true` tetap menampilkan jejak untuk pengembang. Di browser, `lib/connectionNotice.js` menangkap event Inertia `networkError` (pindah halaman atau simpan form saat tidak tersambung) dan menampilkan "Tidak tersambung. Periksa sinyal, lalu coba lagi."; isian form tidak hilang. Indikator muat: bilah progres Inertia + tombol `loading` (nonaktif selama mengirim).
- **Tema di akun pengurus (T-52, F-21):** `POST /{slug}/tema` (`Staff\ThemeController`, middleware auth + staff, isi `theme`: `light`/`dark`) menyimpan `users.preferred_theme`; props bersama `auth.user.theme` membawa nilainya. Di browser, `lib/theme.js`: tombol tema menyimpan ke localStorage dan, bila pengurus sedang login, juga mengirim ke endpoint itu (gagal kirim diabaikan); `syncAccountTheme()` (dipanggil di `app.js` saat halaman pertama dan tiap navigasi Inertia) memasang tema akun **saat pengurus baru masuk**, sesudah itu tombol yang berkuasa. `app.blade.php` langsung menggambar tema akun bila pengurus sudah login (tanpa kedip). Akun kelompok ronda dan warga tetap hanya memakai localStorage per HP. Tanpa perubahan skema (kolom sudah ada sejak T-03).
- **Laporan WA otomatis (T-51, F-15b):** saat sesi **baru** berstatus diserahkan, `PatrolSessionService::submit()` mengantrekan job `App\Jobs\SendDailyWhatsAppReport(tenantId, sessionId)` bila gateway diatur (serah terima yang diulang tidak mengantre lagi). Job memasang `TenantContext` sendiri (worker antrean tidak punya perumahan aktif), menyusun pesan dengan `WhatsAppMessageBuilder::forSession()` (sama dengan tombol manual), lalu `WhatsApp\WhatsAppGateway::send()` mengirim `POST WA_GATEWAY_URL` (form `target`, `message`; header `Authorization: <token>`, format Fonnte). Gagal = tidak tersambung, HTTP bukan 2xx, atau jawaban `{"status": false}`. **Dicoba 3 kali** (jeda 60 lalu 300 detik); tiap kegagalan masuk log aplikasi, kegagalan total dicatat di `audit_logs` (`whatsapp.failed` + alasannya), keberhasilan dicatat `whatsapp.sent` dan dipakai supaya satu sesi tidak terkirim dua kali. Token tidak pernah masuk log/audit. **Konfigurasi:** `.env` `WA_GATEWAY_URL`, `WA_GATEWAY_TOKEN`, `WA_GROUP_ID` (`config/guyub.php` → `whatsapp_gateway`); grup per perumahan bisa ditimpa lewat `tenants.settings.wa_group_id` (belum ada layar pengaturannya). Bila salah satu kosong: tidak ada job, tidak ada error. Kesalahan saat mengantrekan atau mengirim tidak pernah menggagalkan serah terima. Tanpa perubahan skema.
- **Rekap kelompok ronda (T-50, F-14):** `PatrolGroupRecapService::recap(PatrolPeriod)` menghitung per kelompok di satu periode jadwal: jumlah sesi (semua sesi kelompok itu selain "tidak ada ronda", termasuk sesi pengganti), total terkumpul (`recorded_total`), uang diterima (sesi terkonfirmasi), kehadiran (jumlah hadir tiap anggota dari `session_attendances`, rata-rata petugas per sesi ×10 sebagai bilangan bulat, persen dari jumlah anggota), dan selisih (jumlah sesi terkonfirmasi yang selisihnya ≠ 0 + total selisih). Kelompok tanpa sesi tetap tampil dengan 0; anggota yang sudah dihapus tetapi pernah hadir tetap muncul (bertanda `removed`). Tampil di `GET /laporan/kelompok?periode={id}` (`Report\GroupReportController`, role bendahara/admin, bawaan periode aktif) dan sebagai tabel "Rekap kelompok" di beranda admin (prop `groupRecap`). Tanpa perubahan skema.
- **Info kas warga (T-49, F-12):** rute publik di bawah `/{slug}` tanpa middleware auth: `GET /info`, `GET /info/{YYYY-MM}`, `POST /info/kode`, `GET /info/{YYYY-MM}/pdf` (`Public\InfoController`). Datanya dari `PublicInfoService`, yang hanya meneruskan angka total dari `ReportService::cashMonthly()` (bulan tertutup = potret tutup buku) + ringkasan sesi ronda terakhir yang sudah diserahkan; tidak ada nama penghuni, kode rumah, saldo, atau tunggakan. **Bulan yang boleh dilihat:** bulan berjalan dan bulan yang sudah tutup buku; lainnya 404. **PDF warga** memakai templat laporan kas yang sama, tetapi keterangan baris setoran langsung diganti "Setoran langsung warga" (baris laporan kas kini membawa kunci `kind` untuk itu). **Kode akses (opsional):** `tenants.public_access_code` berisi hash (bcrypt); admin mengatur/menghapusnya di Pengaturan (`POST /admin/pengaturan/info-warga`), kode tidak pernah dikirim ke browser. Kode benar → cookie `guyub_info_{tenant_id}` (HttpOnly, 30 hari, path `/{slug}`) berisi SHA-256 dari hash kode, jadi mengganti kode membatalkan cookie lama; pengurus dan kelompok ronda yang sudah login tidak diminta kode. Percobaan dibatasi 5 kali salah per 5 menit per perumahan + IP (`App\Support\PublicInfoAccess`). Pembuatan PDF dipindah ke `ReportPdfService` supaya dipakai bersama ekspor pengurus. Pesan WA: placeholder baru `{tautan_info}` dan format bawaan ditutup baris "Info kas: <tautan>".
- **Ekspor Excel (T-48):** `openspout` (sudah dipakai impor, §1). `Report\ReportExcelController`: `GET /laporan/kas/{YYYY-MM}/excel`, `/laporan/penghuni/{YYYY-MM}/excel?blok=X`, `/laporan/tahunan/{YYYY}/excel?blok=X` (aturan akses dan bulan sama dengan halaman layar dan PDF). `ReportExcelService` menyusun lembar dari hasil `ReportService` yang sama, lalu menulis `.xlsx` ke berkas sementara yang dihapus setelah terkirim. **Uang dan jumlah hari ditulis sebagai sel angka** (format tampilan `#,##0`; saldo penghuni `+#,##0;-#,##0;0`), **tanggal sebagai sel tanggal** (`dd/mm/yyyy`), sehingga bisa dijumlah/disaring di Excel. Lembar: kas = "Buku kas" + "Ringkasan"; rekap penghuni = "Rekap penghuni"; tahunan = "Kas tahunan" + "Setor per penghuni" + "Saldo per penghuni" (matriks dipisah dua lembar supaya satu sel = satu angka). Baris ke-4 tiap lembar bulanan memuat status tutup buku ("Belum tutup buku" / "Tutup buku · tgl" / "… · direvisi"). Nama berkas sama polanya dengan PDF, berakhiran `.xlsx`.
- **Ekspor PDF & cetak (T-47):** `barryvdh/laravel-dompdf` (sesuai §1). `Report\ReportPdfController`: `GET /laporan/kas/{YYYY-MM}/pdf`, `/laporan/penghuni/{YYYY-MM}/pdf?blok=X`, `/laporan/tahunan/{YYYY}/pdf?blok=X` (aturan akses dan bulan sama dengan halaman layarnya). Datanya dari method `ReportService` yang sama dengan halaman layar, dirender lewat templat Blade `resources/views/reports/pdf/*` (tata letak tabel, karena dompdf tidak mendukung flex/grid; huruf DejaVu Sans bawaan dompdf; logo ditanam sebagai data URI). Kas dan rekap penghuni A4 tegak, tahunan A4 mendatar. Nama berkas `<jenis>-<periode>[-blok-x]-<slug>.pdf`. Format angka/tanggal sisi server ada di `App\Support\Format` (padanan `lib/format.js`). **Memori:** dompdf membutuhkan ±150 MB untuk matriks tahunan 100 rumah, di atas `memory_limit` bawaan 128 MB; controller menaikkan batas ke 512 MB hanya selama PDF dibuat lalu mengembalikannya. `enable_font_subsetting` diaktifkan (berkas ±40–60 KB, bukan ±1 MB). **Cetak browser:** aturan `@page` dan `@media print` di `resources/css/app.css` (A4, `print-color-adjust: exact` supaya kepala tabel hijau ikut tercetak, baris tidak terpotong, tabel lebar tidak digulir, halaman bernama `wide` = A4 mendatar untuk kelas `.report-landscape`).
- **Beranda & dashboard (T-41, T-42):** `DashboardService` adalah satu-satunya sumber angka ringkasan. `overview()` (saldo kas, pemasukan jimpitan hari ini / bulan ini, keluar bulan ini, sesi malam ini, sesi menunggu, selisih terbuka, malam terlewat, tunggakan, jumlah rumah, sisa pinjaman) dipakai beranda bendahara **dan** dashboard admin, jadi keduanya selalu sama. Dashboard admin menambah `monthDetails()` (catatan kaki kartu) dan `nightlyIncome()` (satu batang per hari bulan berjalan: `paid` / `none` / `no_session` / `future`). Service ini hanya mengumpulkan hasil `CashService`, `BalanceService`, `PatrolSessionService`, dan `LoanService`.
- **Saldo penghuni untuk bendahara (T-38):** `Treasurer\ResidentController`. `GET /{slug}/bendahara/warga?status=arrears|overpaid|settled&blok=X` = semua rumah dengan penghuni dan saldo per hari ini (`BalanceService::balances`), filter status dan blok di server, pencarian di HP. `GET /{slug}/bendahara/warga/{house}?bulan=YYYY-MM&penghuni=id` = detail: saldo, ringkasan bulan (`monthlySummaryUpTo`: bulan berjalan dipotong sampai hari ini, jadi saldo akhirnya = saldo hari ini), rincian harian, dan riwayat penghunian rumah itu. Penghuni yang sudah keluar dilihat per hari terakhirnya tinggal. Controller tidak menghitung saldo; tambahan di `BalanceService`: `monthlySummaryUpTo()` dan `arrearsNights()` (tunggakan ÷ tarif hari itu, dibulatkan ke atas).
- **Setoran langsung (T-35):** `POST /{slug}/bendahara/setoran/langsung` (`house_id`, `amount` bulat 1–10.000.000, `date`, `note` opsional maks 150, `client_uuid`) lewat `DirectDepositService::record()`. Penghuni dicari dari rumah + **tanggal setoran** (`Occupancy::activeOn`), jadi setoran bertanggal lampau masuk ke penghuni yang tinggal saat itu; rumah tanpa penghuni pada tanggal itu ditolak. Tanggal harus ≤ hari ini (jam perumahan), ≥ `go_live_date`, dan bulannya belum ada di `book_closings` (bulan tertutup → pesan mengarahkan ke koreksi). Dalam satu transaksi DB dibuat `contributions` (`source = direct`, `recorded_by` = bendahara) dan `cash_transactions` (`direct_deposit`, `contribution_id` terisi, tanggal sama, keterangan "Setoran langsung <kode rumah> · <keterangan>"). `client_uuid` dibuat sekali per form di browser; kiriman ulang dengan UUID yang sama (klik ganda) mengembalikan setoran yang sudah ada.

**expense_categories**: `id, tenant_id, name, is_active, sort` (default: Pembangunan fasum, Pengembalian pinjaman, Konsumsi ronda, Lainnya)
- Dikelola admin di `/{slug}/admin/kategori` (T-24): tambah, ubah nama, nonaktifkan/aktifkan, dan urutan (`sort`). Tidak ada hapus. Kategori "Pengembalian pinjaman" (`ExpenseCategory::LOAN_REPAYMENT`) dipakai sistem untuk cicilan pinjaman, jadi tidak bisa diganti namanya atau dinonaktifkan.

**loans**: `id, tenant_id, lender_name ('Kas Bapak-bapak'), purpose ('Pembangunan gapura'), purpose_category_id (untuk rekap penggunaan dana), principal BIGINT, borrowed_on, disbursed_to_cash BOOL, status ENUM(active, paid), note, client_uuid null (unik; T-37)`
- **Pinjaman antar kas (T-37)** lewat `LoanService`, halaman bendahara `/{slug}/bendahara/kas/pinjaman`. Sisa utang = `principal − Σ cash_transactions(kind = loan_repayment, loan_id)`, tidak disimpan di kolom. `record()`: bila `disbursed_to_cash`, dibuat kas masuk `loan_disbursement` (tanggal pinjam, `loan_id`) dan tanggalnya mengikuti `CashDateGuard`; bila tidak, hanya baris `loans` (tanggal boleh lampau, asal tidak di masa depan). `repay()`: mengunci baris pinjaman, menolak nominal > sisa dan tanggal sebelum tanggal pinjam, membuat kas keluar `loan_repayment` berkategori "Pengembalian pinjaman" (`loan_id` terisi, tanggal mengikuti `CashDateGuard`), dan mengubah status menjadi `paid` saat sisa 0. Klik ganda: `loans.client_uuid` (kolom baru, migrasi `2026_10_07_000011`) untuk pinjaman, `cash_transactions.client_uuid` untuk cicilan. `activeSummary()` adalah satu-satunya sumber "sisa pinjaman" untuk beranda, tab Kas, dan (nanti) laporan.
- Saldo awal M1: 1 pinjaman aktif Rp1.500.000 ke Kas Bapak-bapak.
- Saldo awal (F-18) dikelola admin di `/{slug}/admin/saldo-awal` lewat `OpeningBalanceService` (T-23): (1) `tenants.go_live_date`; (2) saldo kas awal = **paling banyak satu** baris `cash_transactions` jenis `opening_balance`, bertanggal sama dengan tanggal mulai pakai (ikut pindah bila tanggalnya diubah; saldo 0 = tanpa baris); (3) `occupancies.opening_balance` + `opening_note` (keterangan wajib bila ≠ 0; tidak menyentuh kas); (4) pinjaman berjalan = baris `loans` dengan `disbursed_to_cash = false`, tanpa transaksi kas.
- Isian pertama cukup disimpan; setiap perubahan sesudahnya wajib alasan dan dicatat di `audit_logs` (`tenant.go_live_date_changed`, `opening_balance.cash_set`, `opening_balance.cash_changed`, `opening_balance.occupancy_changed`, `loan.recorded`). Mengubah saldo kas awal atau saldo awal penghuni menandai `book_closings.revised_at` untuk bulan yang terpengaruh. Tanggal mulai pakai tidak bisa diubah lagi setelah ada tutup buku, dan tidak boleh sesudah catatan setoran/kas paling awal.
- Sisa = `principal − SUM(cicilan)`.

**cash_transactions** (buku kas): `id, tenant_id, date, direction ENUM(in, out), amount BIGINT (>0), kind ENUM(opening_balance, patrol_deposit, direct_deposit, expense, loan_disbursement, loan_repayment, correction), expense_category_id null, loan_id null, patrol_session_id null, contribution_id null, description, receipt_path null, client_uuid null (unik; T-36), recorded_by, created_at`
- **Pengeluaran (T-36):** `POST /{slug}/bendahara/kas/pengeluaran` (multipart: `expense_category_id`, `amount` bulat 1–1.000.000.000, `date`, `description` wajib maks 150, `receipt` opsional, `client_uuid`) lewat `ExpenseService::record()` → satu baris `expense` arah keluar. Kategori harus aktif dan bukan "Pengembalian pinjaman" (cicilan dicatat lewat menu pinjaman, T-37). Tanggal mengikuti `Cash\CashDateGuard` (dipakai juga setoran langsung): ≤ hari ini, ≥ `go_live_date`, bulannya belum tutup buku. `client_uuid` (kolom baru, migrasi `2026_10_07_000010`) dibuat sekali per form; kiriman ulang dengan UUID yang sama mengembalikan transaksi yang sudah ada dan tidak menyimpan file kedua. Tidak ada rute ubah/hapus: perubahan hanya lewat koreksi (T-39).
- **Foto nota (SEC-05):** hanya JPG/PNG, isi file diperiksa (`image` + `mimes`), maks 2 MB (batas unggah PHP bawaan; di HP foto dikecilkan dulu ke sisi terpanjang 1600px lewat `resources/js/lib/image.js`). Disimpan di disk privat `storage/app/private/tenants/{id}/receipts/<40 karakter acak>.<ext>`, jadi tidak punya URL publik dan tidak bisa dijalankan; dibuka hanya lewat `GET /{slug}/bendahara/kas/{id}/nota` (login bendahara, ter-scope tenant, header `nosniff`).
- **Saldo kas** = Σ in − Σ out (termasuk `opening_balance`).
- Setoran ronda masuk kas **sekali per sesi** (sebesar uang fisik yang diterima), bukan per rumah.
- Rekap penggunaan dana: `expense` per kategori; `loan_repayment` dihitung ke kategori keperluan pinjamannya; `loan_disbursement` & `loan_repayment` tidak dihitung sebagai pemasukan/pemakaian warga.
- **Penggunaan dana (T-46):** rumusnya hanya di `FundUsageService`. `between(dari, sampai)` menjumlah kas keluar berjenis `expense` (ke kategorinya) dan `loan_repayment` (ke `loans.purpose_category_id`; bila kosong, ke "Pengembalian pinjaman"); `loan_disbursement` tidak dihitung. Persentase dibulatkan dengan **sisa terbesar** sehingga jumlahnya tepat 100; tanpa pengeluaran hasilnya daftar kosong (tidak ada pembagian nol). Urutan: nominal terbesar, lalu urutan kategori. Semua tampilan memakai service ini: tab Kas, dashboard admin, kotak di laporan kas bulanan dan tahunan, potret tutup buku (`snapshot.usage` kini memuat `percent`), dan laporan `GET /laporan/penggunaan-dana?dari=YYYY-MM&sampai=YYYY-MM` (`ReportService::fundUsage()`: rekap periode + rincian per bulan + pemasukan jimpitan pembanding). `policyNotes(dari, sampai)` = catatan yang berlaku di awal rentang + yang mulai berlaku di dalamnya; tampil di laporan penggunaan dana dan laporan kas bulanan.

**book_closings**: `id, tenant_id, month (YYYY-MM, unik per tenant), closed_by, closed_at, revised_at null, snapshot JSON (ringkasan kas & per penghuni)`
- Transaksi bertanggal di bulan yang sudah ditutup hanya bisa lewat koreksi (alasan wajib), lalu `revised_at` diisi.
- **Tutup buku (T-40)** lewat `BookClosingService`, `POST /{slug}/bendahara/kas/tutup-buku` (`month`), hanya bendahara. Syarat: bulan sudah berakhir (menurut jam perumahan), belum ditutup, **berurutan** sejak bulan mulai pakai (`nextMonthToClose()` = bulan tertua yang belum ditutup), dan tidak ada malam yang belum beres (`blockers()`: sesi `open`, sesi `submitted`, atau malam tanpa baris sesi; malam `no_session` dianggap beres). Tenant dikunci selama proses. Dicatat di `audit_logs` (`book.closed`).
- **Isi `snapshot`:** `cash` (`CashSummary::toArray()`: saldo awal, masuk, keluar, saldo akhir, rincian per jenis), `usage` (pengeluaran per kategori), `loans` (pinjaman yang masih bersisa per akhir bulan: `LoanService::outstandingOf($loans, $akhirBulan)`), dan `occupancies` (rumah, nama, serta `MonthlySummary::toArray(withDays: false)` tiap penghuni yang tinggal di bulan itu). Tab Kas memakai `snapshot.cash` untuk bulan tertutup yang **belum direvisi**; setelah ada koreksi, angka dihitung ulang dari transaksi dan bulan itu berlabel "direvisi" (potret lama tetap tersimpan). Membuka kembali buku yang sudah ditutup tidak ada.

**policy_notes**: `id, tenant_id, body, effective_from` (catatan kebijakan alokasi, mis. ±80% fasum)
- Catatan kebijakan tidak diubah di tempat: perubahan = baris baru. Yang berlaku pada suatu tanggal = baris dengan `effective_from` ≤ tanggal itu yang paling baru (`effective_from` terbesar, lalu `id` terbesar); baris lain menjadi riwayat.

**audit_logs**: `id, tenant_id, actor_type, actor_id, action, subject_type, subject_id, old_values JSON, new_values JSON, reason, created_at`
- **Koreksi (T-39)** lewat `CorrectionService`, hanya bendahara, alasan wajib (maks 255). Nilai diubah **di tempatnya** (bukan baris pembalik) dan dicatat di `audit_logs`; kolom `source/kind = correction` belum dipakai. Tiga rute `POST /{slug}/bendahara/koreksi/…` dengan isian `amount` + `reason`:
  - `setoran/{contribution}` → `correctContribution()`. Catatan ronda (`contribution.corrected`): sesi harus `submitted`/`confirmed`, boleh 0; `recorded_total` dan `difference` sesi dihitung ulang; **kas tidak berubah** (uang yang diterima tetap). Setoran langsung (`direct_deposit.corrected`): minimal Rp 1, baris kas `direct_deposit`-nya ikut diubah.
  - `pengeluaran/{transaction}` → `correctExpense()` (`expense.corrected`): hanya `kind = expense`, minimal Rp 1.
  - `sesi/{session}` → `correctReceived()` (`patrol_session.received_corrected`): hanya sesi `confirmed`; baris kas sesi diubah, dibuat (0 → >0), atau dihapus (→ 0); `difference` dihitung ulang.
  - Tiap koreksi menandai `book_closings.revised_at` untuk bulan data itu **dan bulan-bulan sesudahnya** (saldo awalnya ikut bergeser). `old_values` ikut menyimpan tanggal dan kode rumah supaya riwayat terbaca tanpa membuka data asli. `CorrectionService::history()` memasok riwayat ke halaman sesi dan detail penghuni.
- Hanya ditambah lewat `App\Services\AuditLogger`; tanpa `updated_at`, dan model menolak ubah/hapus. Pelaku polimorfik: `User`, `PatrolGroup`, atau null (sistem).

Catatan implementasi tabel kas (T-08):
- `cash_transactions.amount > 0` ditegakkan CHECK constraint `cash_transactions_amount_positive` (MySQL ≥ 8.0.16 / MariaDB ≥ 10.2).
- `expense_categories.name` unik per tenant; kategori yang sudah dipakai transaksi tidak bisa dihapus, hanya dinonaktifkan.
- `book_closings.month` unik per tenant; `closed_by` dan `cash_transactions.recorded_by` merujuk `users`.
- `patrol_sessions.cash_transaction_id` ber-foreign key ke `cash_transactions`.

### 2.4 Perhitungan saldo (inti bisnis, di `BalanceService`)
Untuk satu occupancy, sampai tanggal T:
```
hari_aktif   = tanggal dari max(starts_on, go_live_date) s.d. min(ends_on, T)
kewajiban    = Σ tarif_berlaku(tanggal) untuk setiap hari_aktif
total_setor  = Σ contributions.amount (occupancy ini, tanggal ≤ T)
saldo        = opening_balance + total_setor − kewajiban
```
Klasifikasi harian (untuk laporan): hari tanpa setoran dengan `saldo_akhir_hari ≥ 0` = **kosong tertutup**, `< 0` = **kosong menunggak**.
- Aturan batas yang ditegakkan `BalanceService` (T-09):
  - Kedua tanggal ujung ikut dihitung; kewajiban tidak bergantung pada ada/tidaknya sesi ronda.
  - `go_live_date` belum diisi → belum ada kewajiban sama sekali.
  - Hari sebelum tarif pertama berlaku → tarif 0.
  - Setelah `ends_on`, kewajiban berhenti; saldo penghuni lama membeku.
  - Sebelum `starts_on`, saldo = `opening_balance` + setoran yang sudah tercatat.
  - Hanya setoran dengan `dues_type_id` yang sama yang dihitung (jimpitan tidak tercampur iuran lain).
- Kelas: `App\Services\BalanceService` (query), `App\Services\Balance\RateSchedule` (hitung kewajiban per segmen tarif, tanpa database), `App\Services\Balance\OccupancyBalance` (hasil, immutable). `balances()` menghitung banyak penghuni dengan jumlah query tetap (≤ 3).
- Klasifikasi harian (`DayStatus`, T-10), dievaluasi berurutan:
  1. ada setoran > 0 pada hari itu → **setor** (`paid`), berapa pun saldonya, termasuk setoran susulan setelah penghuni keluar;
  2. hari tanpa kewajiban (belum masuk, sudah keluar, sebelum mulai pakai) → **tidak aktif** (`inactive`);
  3. saldo setelah kewajiban hari itu ≥ 0 → **kosong tertutup saldo** (`covered`); saldo tepat 0 termasuk di sini;
  4. selain itu → **kosong menunggak** (`arrears`).
  Catatan ronda bernilai 0 bukan hari setor.
- Ringkasan bulanan (`MonthlySummary`): saldo awal bulan = saldo akhir bulan sebelumnya; saldo akhir = saldo awal + setor − kewajiban; `monthlySummaries()` untuk banyak penghuni memakai ≤ 4 query.
- Beberapa bulan sekaligus (T-56): `monthlySummariesForMonths($penghuni, $bulan[], $sampai)` menghitung buku harian **satu kali** untuk seluruh rentang lalu memotongnya per bulan (≤ 4 query berapa pun jumlah bulannya); hasilnya sama persis dengan `monthlySummariesUpTo()` bulan demi bulan. Dipakai laporan tahunan.
- Hitung on-the-fly per bulan (100 rumah × 31 hari = ringan). Saat tutup buku, simpan snapshot ke `book_closings.snapshot`; laporan bulan tertutup membaca snapshot.
- Wajib ada **unit test** untuk: bayar sekaligus, rapel, ganti tarif di tengah bulan, ganti penghuni, rumah kosong, malam tanpa sesi.

### 2.5 Index penting
Tambahan dari implementasi: `occupancies(tenant_id, starts_on, ends_on)` untuk mencari semua rumah aktif pada suatu tanggal.

`contributions(tenant_id, occupancy_id, date)`, `contributions(tenant_id, date)`, `contributions(patrol_session_id, house_id)`, `contributions(client_uuid)` unik, `cash_transactions(tenant_id, date)`, `cash_transactions(tenant_id, kind, date)`, `occupancies(house_id, starts_on, ends_on)`, `patrol_sessions(tenant_id, date)` unik.

### 2.6 Performa (T-56)
Diukur dengan data 100 rumah × 12 bulan (±36.000 baris `contributions`), dijaga `tests/Feature/PerformanceTest.php` (waktu + batas jumlah query per permintaan).
- **Filter tanggal pada `contributions` tidak memakai `whereDate()`.** `whereDate()` menghasilkan `DATE(kolom) <= ?`, sehingga index tanggal tidak terpakai dan seluruh baris perumahan dibaca. Kolomnya sudah bertipe DATE, jadi `BalanceService` membandingkannya langsung (`where('date', '<=', …)`). Tabel kecil (kas, sesi, penghunian: ratusan baris per tahun) masih memakai `whereDate()`; ganti dengan cara yang sama bila nanti membesar.
- **Tidak ada index baru.** Index gabungan dengan `dues_type_id` dan `amount` (covering) sudah dicoba: query rentang sebulan hanya turun dari ±60 ms ke ±25 ms, dan query "jumlah setoran sampai tanggal X" tidak dipilih optimizer, sehingga tidak sebanding dengan beban tulisnya saat sinkron.
- **Laporan tahunan** memakai `monthlySummariesForMonths()` (§2.4): 2 query agregat setoran untuk setahun, bukan 2 per bulan.
- **Buku harian** (`dailyLedgers()`): kalender rentang (objek tanggal + tarif tiap hari) disusun sekali dan dipakai semua penghuni; status aktif dibandingkan sebagai teks tanggal.
- **Sinkron** (`ContributionSyncService`): pemeriksaan `client_uuid` untuk seluruh batch memakai satu query; yang tersisa satu INSERT/UPDATE per catatan yang berubah. Kiriman ulang batch yang sama tidak menulis apa pun.
- **PDF:** setelah PDF dibuat, batas memori lama hanya dipasang lagi bila pemakaian memori sudah turun di bawahnya (kalau tidak, PHP menolak dan unduhan gagal).

## 3. Struktur folder
```
app/
  Models/                 # Eloquent; semua model domain pakai trait BelongsToTenant
  Support/Tenancy/        # TenantContext (di-reset tiap request Octane), global scope tenant
  Services/               # BalanceService, CashService, PatrolSessionService, LoanService,
                          # BookClosingService, ReportService, WhatsAppMessageBuilder
  Http/Controllers/
    Patrol/               # login kelompok, sesi, sinkron
    Treasurer/            # beranda, setoran, kas, warga
    Admin/                # rumah, penghunian, kelompok, pengaturan, pengguna
    Public/               # halaman info kas warga
  Http/Middleware/        # ResolveTenant, EnsureRole, EnsurePatrolSession
  Policies/
database/migrations, seeders (DemoTenantSeeder: 100 rumah, 7 kelompok, data Sep 2026)
resources/js/
  Pages/Patrol | Treasurer | Admin | Public
  Components/             # sesuai DESIGN.md (HouseTile, NominalSheet, SyncChip, StatCard, ...)
  offline/                # db.js (Dexie), syncQueue.js (antrean di HP), serviceWorker.js (pendaftaran & pesan ke public/sw.js)
tests/Unit (BalanceService dsb.), tests/Feature (alur per role)
```

## 4. Routing & tenant
- URL per perumahan: `https://guyub.id/{tenant_slug}/...` (M3: opsional subdomain).
- Middleware `ResolveTenant` (alias `tenant`) membaca slug, mengisi `TenantContext`, dan global scope `tenant_id` berlaku di semua query. Slug tidak dikenal → 404. **Slug lama (T-64):** bila slug ada di `tenant_slug_redirects`, permintaan GET/HEAD dialihkan (302) ke alamat yang sama dengan slug baru (sisa path dan query tetap), sedangkan permintaan lain (POST dari HP yang masih memakai alamat lama, mis. sinkron) langsung dilayani sebagai perumahan itu karena isinya tidak bisa dialihkan. Middleware ini diprioritaskan **sebelum** middleware auth, karena `users` ikut ter-scope tenant (pengguna perumahan A tidak dikenali di URL perumahan B).
- **Ganti slug (T-64, F-11):** admin, `POST /{slug}/admin/pengaturan/alamat` (`slug`) → `TenantSlug::change()`: slug lama disimpan sebagai pengalihan, `tenants.slug` diganti, dicatat `tenant.slug_changed` di `audit_logs`. Aturan slug ada di `TenantSlug::rules()` (dipakai juga `guyub:setup-tenant`): pola rute `{tenant}`, maks 50, bukan kata milik aplikasi, belum dipakai perumahan lain **termasuk sebagai alamat lamanya**; alamat lama sendiri boleh dipakai lagi. Ditolak selama masih ada sesi ronda `open`, karena catatan yang belum terkirim tersimpan di HP di bawah slug lama (kunci IndexedDB memuat slug). Login pengurus dan kelompok tidak putus (sesi terikat id perumahan). Yang ikut berganti: tautan di pesan WA berikutnya, manifest PWA (`start_url`/`scope`; aplikasi di layar utama perlu dipasang ulang), dan cookie kode akses info warga (path `/{slug}`; warga memasukkan kode lagi).
- Halaman warga: `/{slug}/info` (opsional kode akses, disimpan di cookie).
- **Path memakai bahasa Indonesia mengikuti FLOWS.md** (`/{slug}/ronda/...`, `/{slug}/bendahara/...`, `/{slug}/admin/...`, `/{slug}/laporan/...`); nama kelas, route name, dan kode tetap bahasa Inggris. Endpoint sinkron: `POST /{slug}/ronda/sesi/{id}/sync`.

### 4.1 Aturan tenancy di kode
- `TenantContext` (`app/Support/Tenancy`) di-bind `scoped` dan dikosongkan lagi di `ResolveTenant::terminate()`.
- Model domain memakai trait `BelongsToTenant`: query difilter `tenant_id`, `tenant_id` terisi otomatis saat `create`, dan menulis data tenant lain saat ada tenant aktif ditolak.
- **Tanpa tenant aktif, query model domain melempar `TenantNotSetException`** (gagal keras, bukan mengembalikan data semua perumahan). Seeder, command, dan job membungkus kerjanya dengan `TenantContext::run($tenant, fn () => ...)`.
- `withoutGlobalScope(TenantScope::class)` hanya boleh dipakai dengan komentar alasan di kodenya.

## 5. Auth & permission
| Aksi | Publik (warga) | Petugas (akun kelompok) | Bendahara | Admin | Super admin |
|---|---|---|---|---|---|
| Lihat info kas total | ✔ (kode akses bila aktif) | ✔ | ✔ | ✔ | ✔ |
| Buka/isi sesi malam ini | ✗ | ✔ hanya hari tugasnya | ✔ (sesi pengganti) | ✔ | ✗ |
| Ubah catatan sesi | ✗ | ✔ selama belum diserahkan | ✔ via koreksi | ✗ | ✗ |
| Konfirmasi sesi, setoran langsung, pengeluaran, pinjaman | ✗ | ✗ | ✔ | ✗ | ✗ |
| Tutup buku, koreksi | ✗ | ✗ | ✔ | ✗ | ✗ |
| Data saldo per penghuni | ✗ | ✗ | ✔ | ✔ | ✔ |
| Rumah, penghunian, kelompok, tarif, pengaturan, pengguna | ✗ | ✗ | ✗ | ✔ | ✔ |
| Kelola perumahan (tenant) | ✗ | ✗ | ✗ | ✗ | ✔ |
- Login pengurus: no. HP + PIN (6 digit, di-hash). Login petugas: kelompok + PIN.
- Rate limit login (mis. 5 percobaan / 5 menit per IP + akun).
- Sesi petugas berlaku sampai pagi; sesi pengurus 30 hari (remember) di HP pribadi.

### 5.1 Implementasi auth (T-13, T-14)
- Dua guard sesi: `web` (pengurus, model `User`) dan `patrol` (akun kelompok, model `PatrolGroup`). Keduanya bisa aktif bersamaan di satu HP dan keluar-masuknya tidak saling memengaruhi.
- Satu halaman login `/{slug}/login` dengan dua mode. Pengurus: `POST /{slug}/login`; kelompok: `POST /{slug}/login/kelompok`. Hanya kelompok dari periode jadwal yang `is_active` dan sedang berjalan yang tampil dan bisa login.
- Middleware: `auth` + `role:<role>` untuk pengurus; `patrol` (`EnsurePatrolSession`) untuk akun kelompok.
- "Sampai pagi" = sampai **pukul 12.00 berikutnya** waktu perumahan (`config('guyub.patrol.cutoff_hour')`), jam yang sama dengan batas pergantian tanggal sesi ronda. Login kelompok juga gugur begitu PIN kelompok diganti (sidik PIN disimpan di sesi). Aturannya ada di `App\Support\PatrolAccess`.
- `SESSION_LIFETIME` = 1440 menit (24 jam tanpa aktivitas) supaya login kelompok tidak putus sebelum jam batas; pengurus dipulihkan oleh cookie "ingat saya" 30 hari.
- Rate limit login: 5 gagal / 5 menit per perumahan + akun (nomor HP atau kelompok) + IP (`ThrottlesLogins`).
- Akun pengurus dikelola admin di `/{slug}/admin/pengguna` (T-22): role yang bisa diberikan hanya `admin` dan `treasurer` (boleh keduanya); akun tidak dihapus, hanya dinonaktifkan. Login pengurus gugur begitu akunnya dinonaktifkan atau PIN-nya direset: middleware `staff` (`EnsureStaffIsActive`, dipasang setelah `auth`) membandingkan sidik PIN di sesi, dan `remember_token` diputar supaya cookie "ingat saya" ikut batal. Aturannya ada di `AppSupportStaffAccess`. Yang dikeluarkan hanya guard `web`; login kelompok di HP yang sama tetap berlaku.
- Jejak audit akun: `user.created`, `user.updated`, `user.pin_reset`, `user.deactivated`, `user.activated` (PIN tidak pernah dicatat).
- Pesan gagal login sengaja umum ("Nomor HP atau PIN salah." / "Kelompok atau PIN salah.").

## 6. Mode offline & sinkronisasi (layar petugas)
1. Saat sesi dibuka, client mengunduh daftar rumah aktif malam itu dan menyimpannya di IndexedDB.
2. Setiap ketukan nominal disimpan lokal `{client_uuid, house_id, amount, updated_at}` lalu masuk antrian.
3. Worker sinkron mengirim batch `POST /{slug}/ronda/sesi/{id}/sync` setiap ada sinyal (dan saat event `online`).
4. Server: upsert per (`patrol_session_id`, `house_id`), idempoten berdasar `client_uuid`, last-write-wins berdasar `updated_at` (selama sesi belum dikonfirmasi).
   - Implementasi (T-26, `ContributionSyncService` + `PatrolSyncController`): body `{entries: [{client_uuid, house_id, amount, updated_at}]}` (1–500 entri), jawaban JSON `{session: {id, status, recorded_total}, results: [{client_uuid, house_id, status, amount, updated_at, message?}]}`. Status per entri: `saved` (tersimpan / kiriman ulang), `stale` (server punya nilai lebih baru; `amount` berisi nilai server), `rejected` (nominal bukan bilangan bulat 0–10.000.000, rumah tidak berpenghuni malam itu / bukan milik perumahan, data tidak lengkap). Entri yang ditolak tidak menahan entri lain.
   - `contributions.updated_at` menyimpan **waktu ubah dari HP** (dipotong ke waktu server bila jam HP terlalu maju), bukan waktu tiba; itulah dasar last-write-wins. Waktu yang sama persis diputuskan lewat perbandingan `client_uuid`, supaya hasil tidak bergantung urutan tiba.
   - Sesi `submitted`, `confirmed`, atau `no_session` menjawab **409** `{locked: true, message}` untuk seluruh batch: setelah laporan diserahkan nominal tidak bisa diubah lagi (PRD F-05; diubah di T-30, semula catatan susulan diterima sampai dikonfirmasi). Sesi milik kelompok lain → 403; login kelompok tidak berlaku → 401. `recorded_total` sesi dihitung ulang tiap sinkron.
   - **Konfirmasi bendahara (T-33):** `POST /{slug}/bendahara/setoran/{id}/konfirmasi` (`received_amount` bulat 0–100.000.000, `difference_note`) lewat `PatrolSessionService::confirm()` dalam satu transaksi DB dengan kunci baris sesi. Hanya sesi `submitted`; `open`/`no_session` ditolak. `recorded_total` dihitung ulang dari `contributions`, `difference = received_amount − recorded_total`, dan keterangan wajib bila selisih ≠ 0. Kas bertambah sebesar **uang yang diterima** lewat satu `cash_transactions` (`patrol_deposit`, bertanggal malam sesi, `patrol_session_id` terisi, keterangan "Jimpitan <kelompok>"); uang diterima 0 tidak membuat baris kas (nominal kas wajib > 0) dan `cash_transaction_id` tetap kosong. Kiriman ulang dengan nominal sama (klik ganda) tidak mengubah apa pun; nominal berbeda pada sesi `confirmed` ditolak karena perubahan hanya lewat koreksi (T-39). Selisih tidak mengubah saldo penghuni: saldo tetap mengikuti catatan per rumah.
   - **Serah terima (T-30):** `POST /{slug}/ronda/sesi/{id}/serah` (JSON, aman dikirim ulang) lewat `PatrolSessionService::submit()`: ditolak 422 bila masih ada rumah berpenghuni (pada malam sesi) yang belum punya catatan atau daftar hadir kosong; bila lolos, status `submitted`, `submitted_at`, dan `recorded_total` diisi. Belum ada uang masuk kas; itu terjadi saat bendahara mengonfirmasi. Di HP, permintaan serah terima disimpan di tabel IndexedDB `submissions` dan baru dikirim **setelah** semua catatan rumah sesi itu terkirim, sehingga serah terima bisa dilakukan tanpa sinyal. Layar `/ronda/serah` dan `/ronda/selesai` memakai props yang sama dengan layar input (`PatrolScreenData`) dan menghitung ringkasannya di HP.
5. Chip status: antrian kosong = "Terkirim ke server"; antrian > 0 = "Tersimpan di HP".
6. Logout dicegah selama antrian belum kosong.

Implementasi mode offline (T-29):
- **Penyimpanan di HP:** database IndexedDB `guyub-ronda`, tabel `records`, satu baris per (perumahan, sesi, rumah) dengan tanda `synced` (0 = masih antre). Ketukan ditulis ke sini dulu, baru dikirim; layar menggabungkan data halaman dengan catatan ini (`mergeRecords`), jadi catatan yang belum terkirim selalu tampil. Catatan terkirim dibuang setelah 3 hari; yang belum terkirim tidak pernah dibuang otomatis.
- **Pengiriman:** saat ketukan, saat event `online`, saat halaman kembali terlihat (HP dibuka lagi), dan tiap 15 detik selama layar input terbuka. Beranda petugas juga mencoba mengirim antrean semua sesi.
- **Service worker `public/sw.js`** (ditulis tangan, tanpa Workbox, karena hanya tiga halaman yang perlu dilayani): halaman `/{slug}/ronda`, `/ronda/hadir`, `/ronda/input` memakai jaringan dulu lalu salinan terakhir; `/build/assets/*` dan `/icons/*` memakai salinan dulu. Halaman pengurus, login, dan semua kiriman data tidak pernah disimpan. Saat layar petugas dibuka dengan sinyal, seluruh file di `build/manifest.json` dan halaman itu sendiri disimpan (`prepare-offline`). Salinan halaman dibuang saat petugas keluar (`forget-pages`). Naikkan `VERSION` di file itu bila aturannya berubah.
- **Daftar rumah tanpa sinyal** berasal dari salinan halaman input (props Inertia tertanam di HTML), bukan tabel terpisah di IndexedDB.
- **Syarat:** service worker hanya berjalan di https atau `localhost`. Lewat alamat jaringan lokal `http://192.168.x.x` aplikasi tetap bisa dipakai dan catatan tetap tersimpan di HP, tetapi layar tidak bisa dimuat ulang tanpa sinyal. Produksi memakai https lewat Cloudflare Tunnel.
- **PWA:** manifest per perumahan `GET /{slug}/manifest.webmanifest` (publik; `start_url` = `/{slug}/ronda`, `display: standalone`), ikon di `public/icons/` (192, 512, maskable 512, apple-touch 180).

## 7. Tema tampilan
- Default **terang** untuk semua role. **Mode gelap opsional** per pengguna/perangkat (toggle di menu akun & layar petugas), disimpan di `users.preferred_theme` dan `localStorage` untuk akun kelompok.
- Implementasi (T-60): token warna sebagai CSS custom property di `:root` dan `[data-theme="dark"]` (`resources/css/app.css`), dipetakan ke kelas Tailwind lewat `@theme inline`; tidak memakai varian `dark:` Tailwind, karena cukup tokennya yang berganti. Atribut `data-theme` di `<html>` dipasang skrip kecil di `app.blade.php` sebelum halaman digambar. Pilihan disimpan di `localStorage` kunci `guyub-theme` (`resources/js/lib/theme.js`, komponen `ThemeToggle`). Penyimpanan ke `users.preferred_theme` untuk pengurus belum dibuat (T-52).

## 8. Integrasi pihak ketiga
| Layanan | Fungsi | Env |
|---|---|---|
| WhatsApp share link (`https://wa.me/?text=`) | Kirim laporan harian ke grup (M1, gratis) | — |
| WA gateway (mis. Fonnte) | Kirim otomatis ke grup (P1) | `WA_GATEWAY_URL`, `WA_GATEWAY_TOKEN`, `WA_GROUP_ID` |
| Storage foto nota | Lokal (`storage/app`) atau S3-compatible | `FILESYSTEM_DISK`, `AWS_*` |
| Backup | spatie/laravel-backup (+ `league/flysystem-aws-s3-v3` untuk tujuan S3/R2) | `BACKUP_DISKS`, `BACKUP_ARCHIVE_PASSWORD`, `BACKUP_NOTIFY_EMAIL`, `AWS_*` |

Backup (T-57, `config/backup.php`): arsip zip berisi dump MySQL + `storage/app/private` (foto nota, logo). Tujuan = daftar disk di `BACKUP_DISKS` (bawaan `backups` = `storage/app/backups`, disk lokal baru yang tidak dilayani lewat web dan berada di luar folder yang di-backup; `s3` untuk R2). Jadwal di `routes/console.php` (zona Asia/Jakarta): `backup:clean` 01.30, `backup:run` 02.00, `backup:monitor` 08.00. `mysqldump` berasal dari paket `default-mysql-client` (klien MariaDB) di image; ia menolak sertifikat buatan sendiri container MySQL, jadi `database.connections.mysql.dump` menambahkan `--skip-ssl` (bisa dimatikan dengan `DB_DUMP_SKIP_SSL=false`) dan `--single-transaction`. Pemberitahuan email hanya untuk kegagalan dan hanya bila `BACKUP_NOTIFY_EMAIL` diisi.

Perumahan baru (T-57): `php artisan guyub:setup-tenant` (`App\Console\Commands\SetupTenant`) membuat `tenants` + akun admin pertama + jenis iuran jimpitan + kategori pengeluaran bawaan dalam satu transaksi, dan mencatat `tenant.created` di `audit_logs` (pelaku kosong = sistem, tanpa PIN). Slug harus cocok dengan pola rute `{tenant}`, belum dipakai, dan bukan kata yang dipakai aplikasi (`SetupTenant::RESERVED_SLUGS`). Tanpa perubahan skema.

Pesan laporan harian (T-31, `WhatsAppMessageBuilder`): disusun dari template dengan placeholder `{perumahan}`, `{tanggal}`, `{kelompok}`, `{petugas}`, `{total}`, `{rumah_setor}`, `{rumah_kosong}`, `{status}`, `{saldo_kas}`. Tidak ada placeholder untuk data per rumah, dan template dengan placeholder lain ditolak saat disimpan (template tersimpan yang rusak diabaikan dan diganti bawaan). Admin mengaturnya di Pengaturan → "Pesan laporan WA" (`POST /{slug}/admin/pengaturan/pesan-wa`). Di layar konfirmasi petugas, server mengirim template + nilainya, dan HP mengisi ulang total, jumlah rumah, dan status dari keadaan setempat (`lib/whatsapp.js`), karena halaman itu bisa berupa salinan lama saat laporan diserahkan tanpa sinyal. Tombol "Kirim ke Grup WA" baru aktif setelah laporan sampai ke server.

## 9. Deploy (ringkas, detail di DEPLOY.md)
- Docker Compose: `app` (image FrankenPHP + ekstensi pdo_mysql, gd, intl, zip, opcache), `mysql`, `worker` (queue), `scheduler`, `cloudflared` (tunnel).
- `php artisan octane:start --server=frankenphp`, dengan Caddy untuk HTTPS otomatis.
- Fallback: bisa jalan di hosting PHP-FPM biasa (tanpa Octane) untuk pilot murah.

## 10. Keputusan teknis penting
- 2026-10-05: Laravel + Inertia/Vue + MySQL + FrankenPHP/Octane, karena familiar, mudah dioptimasi, dan bisa di-host sendiri.
- 2026-10-05: Multi-tenant satu database dengan `tenant_id` + global scope, karena produk akan dijual ke perumahan lain.
- 2026-10-05: Saldo melekat pada `occupancies` (bukan rumah); rumah kosong = tidak ada occupancy aktif.
- 2026-10-05: Kewajiban dihitung, tidak disimpan per hari; snapshot saat tutup buku.
- 2026-10-05: Uang disimpan sebagai BIGINT rupiah.
- 2026-10-05: Kode berbahasa Inggris dengan glosarium; UI berbahasa Indonesia.
- 2026-10-05: Tema terang default, mode gelap opsional.
- 2026-10-05: Pilot di-host di laptop cadangan (homeserver) via Cloudflare Tunnel; backup harian ke luar (R2/Drive) + monitor uptime wajib.
