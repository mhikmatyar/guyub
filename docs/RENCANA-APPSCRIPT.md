# RENCANA — Guyub di Google Apps Script + Frontend Vercel

> **Status: USULAN, belum disetujui.** Dokumen ini hanya untuk dilihat dan diputuskan. Belum ada kode yang diubah. Laravel tetap berjalan sampai ada keputusan.
> Menurut CLAUDE.md, mengganti stack utama butuh izin pemilik. Bila disetujui, PRD/ARCHITECTURE/TASKS/QA harus diperbarui lebih dulu.
> Dasar: PRD v1.0 (F-01 s.d. F-21) dan ARCHITECTURE.md (skema, `BalanceService`, mode offline).

## 1. Gambaran

```
HP petugas / bendahara / warga
        │  PWA: Vue 3 + Vite + Tailwind, IndexedDB, service worker, scan QR
        ▼
Vercel (hosting statis, gratis)         ← halaman, ikon, sw.js
        │  fetch() POST JSON (Content-Type: text/plain), token sesi
        ▼
Google Apps Script Web App (/exec)      ← API + BalanceService + audit
        ▼
Google Sheets (database) + Google Drive (foto nota, PDF, backup)
```

Prinsip:
- **Frontend dan backend terpisah total.** Frontend hanya memanggil satu URL API. Backend bisa diganti nanti (mis. ke Supabase) tanpa menulis ulang layar.
- **Frontend tidak disajikan oleh Apps Script**, karena service worker (mode offline F-13) tidak bisa didaftarkan di dalam iframe Apps Script.
- **Stack Vue dipertahankan** supaya komponen dan desain (DESIGN.md) bisa dipakai ulang. Yang dibuang: Inertia (ketergantungan ke Laravel). Diganti Vue Router + modul API.
- **Satu spreadsheet per perumahan** (tenant). Isolasi data lebih kuat daripada kolom `tenant_id`. Untuk pilot cukup satu.

## 2. Keputusan teknis (dan alasannya)

| Topik | Keputusan |
|---|---|
| Format API | `POST` ke `/exec`, body JSON `{action, token, payload}` dikirim sebagai `text/plain` agar tidak memicu preflight CORS. Respons JSON `{ok, data, error}` |
| Akses web app | "Execute as: me", "Who has access: Anyone". Spreadsheet hanya dimiliki satu akun pemilik dan **tidak dibagikan** ke pengguna aplikasi |
| Login | PIN di-hash (SHA-256 + salt per pengguna) dan disimpan di tab `users`. Pembatasan percobaan (kunci sementara setelah N salah) lewat `CacheService`. Token sesi **bertanda tangan HMAC dengan masa berlaku**, tanpa disimpan di server (batas `CacheService` hanya 6 jam) |
| Konkurensi | `LockService.getScriptLock()` pada setiap penulisan; tulis batch dalam satu kunci |
| Idempoten offline | Kolom `client_uuid` pada `contributions`, `cash_transactions`, `loans`. Kiriman ulang tidak menggandakan data |
| Uang | Bilangan bulat rupiah di sel bertipe angka polos. Dilarang float. Validasi di server |
| Tanggal | Disimpan sebagai teks `YYYY-MM-DD`. `appsscript.json` berzona waktu `Asia/Jakarta`. Tampilan DD/MM/YYYY di frontend |
| Performa | Baca tab dengan `getValues()` sekali, olah di memori, cache hasil berat (`CacheService`). Tulis baris dengan `appendRow`/`setValues` batch. Tidak ada baca/tulis per sel |
| Logika saldo | Modul JS murni (tanpa API Google) agar bisa diuji dengan Node dan dipakai ulang di frontend untuk ringkasan offline |
| Audit | Semua penulisan lewat satu fungsi `commit()` yang menulis `audit_logs` (nilai lama/baru, alasan). Data terkunci (sesi dikonfirmasi, bulan ditutup) hanya lewat koreksi |
| Deploy backend | `clasp` + Git (folder `apps-script/`), tiap rilis = versi deployment baru |
| Deploy frontend | Folder `web/`, Vercel terhubung ke repo. `VITE_API_URL` di environment Vercel (bukan di kode) |
| Backup | Trigger harian menyalin spreadsheet ke folder Drive terpisah (simpan 30 salinan terakhir) + ekspor bulanan |
| Rahasia | Salt dan kunci HMAC di **Script Properties**, bukan di kode atau repo. Perbarui `.env.example` untuk `VITE_API_URL` |

## 3. Pemetaan skema (MySQL → tab Sheets)

Nama tab = nama tabel sekarang (snake_case, Inggris), kolom sama dengan ARCHITECTURE.md §2.3.
`tenants`, `users`, `houses`, `occupancies`, `dues_types`, `dues_rates`, `patrol_periods`, `patrol_groups`, `patrol_members`, `patrol_sessions`, `session_attendances`, `contributions`, `expense_categories`, `loans`, `cash_transactions`, `book_closings`, `policy_notes`, `audit_logs`.

Perubahan:
- `id` = UUID teks (bukan auto-increment).
- Kolom JSON (`roles`, `settings`, `snapshot`, `old_values`, `new_values`) = teks JSON.
- Tab `_meta`: versi skema, tanggal mulai pakai, urutan migrasi skema (pengganti migrasi Laravel; setiap perubahan skema dicatat di ARCHITECTURE.md).
- Foto nota: Drive; kolom `receipt_path` diisi ID file Drive.

## 4. Fitur: yang aman, berubah, dan berisiko

| Fitur | Status di Apps Script |
|---|---|
| F-01 login HP+PIN / akun kelompok | Bisa. PIN lebih lemah dari bcrypt, dikurangi dengan pembatasan percobaan |
| F-02, F-03, F-11, F-18 data master & pengaturan | Bisa |
| F-04 input jimpitan, F-13 offline | Bisa. Inti pekerjaan ada di frontend (IndexedDB + antrian) |
| F-05 serah terima, F-06 setoran langsung | Bisa |
| F-07, F-08 saldo & dashboard | Bisa. Hitung di server dengan cache |
| F-09 laporan + PDF/Excel | **Berubah.** Excel via ekspor Sheets. PDF via HTML → PDF. Tampilan PDF perlu dibuat ulang (dompdf tidak ikut) |
| F-10 koreksi + audit | Bisa, tetapi **kunci data hanya selama tidak ada yang mengedit Sheets manual** (lihat risiko) |
| F-12 info kas warga | Bisa. Halaman statis di Vercel yang memanggil aksi publik (opsional kode akses) |
| F-15a tombol WA | Bisa (`wa.me`, tanpa backend) |
| F-15b WA gateway otomatis | Tunda (P1) |
| F-16, F-17, F-20 kas, kategori, pinjaman | Bisa |
| F-19 tutup buku | Bisa. Snapshot disimpan di `book_closings` |
| F-21 mode gelap | Bisa (frontend saja) |
| Stiker QR (T-69) | Bisa. QR dibuat di frontend (library JS) lalu cetak/PDF dari browser |
| Scan QR | Tidak berubah (library `qr-scanner`, sudah di frontend) |
| Multi-tenant jual ke perumahan lain | Lemah. Perlu salin template per perumahan |

## 5. Risiko dan batasan (harus diterima sebelum mulai)

1. **Spreadsheet bisa diedit manual** oleh pemilik. Audit dan kunci data tidak tegak terhadap pemilik akun. Mitigasi: batasi pemilik hanya satu orang tepercaya, aktifkan riwayat versi, bandingkan hash ringkasan harian.
2. **Latensi 1–3 detik per panggilan** dan batas eksekusi 6 menit. Cukup untuk ±100 rumah per malam. Operasi berat (laporan tahunan, ekspor) dipecah per bulan.
3. **Kuota harian Apps Script** (jumlah eksekusi, waktu total). Cukup untuk 1 perumahan. Perlu dipantau saat pilot.
4. **CORS Apps Script punya perilaku khusus** (redirect ke `script.googleusercontent.com`, header kustom tidak terbaca). Harus dibuktikan dulu di Fase 0.
5. **Ketergantungan akun Google.** Bila akun pemilik bermasalah, seluruh sistem ikut. Mitigasi: backup Drive di akun kedua + dokumentasi pemulihan.
6. **Penulisan ulang besar.** Kode PHP tidak terpakai. Seluruh QA.md harus dijalankan ulang.
7. **PIN kelompok bersama** tetap sama seperti sekarang (bukan risiko baru).

## 6. Rencana kerja

Tiap fase selesai hanya bila test case terkait di QA.md lulus.

### Fase 0 — Pembuktian (go / no-go)
Tujuan: pastikan bagian paling berisiko benar-benar jalan sebelum investasi besar.
- [ ] 0.1 Apps Script web app minimal + `doPost` JSON + akses "Anyone".
- [ ] 0.2 Halaman statis di Vercel memanggil API itu dari HP (CORS, redirect).
- [ ] 0.3 Service worker + IndexedDB aktif di domain Vercel (https), jalan tanpa sinyal.
- [ ] 0.4 Antrian offline mengirim batch 100 entri ke Sheets dalam satu kunci; kirim ulang tidak menggandakan.
- [ ] 0.5 Ukur latensi (HP, jaringan seluler) dan waktu `getValues` pada 100 rumah × 365 hari.
- **Keputusan:** lanjut / ganti ke Supabase / tetap pindah ke VPS.

### Fase 1 — Fondasi
- [ ] 1.1 Struktur repo: `apps-script/` (clasp), `web/` (Vite), `docs/`.
- [ ] 1.2 Skrip pembuat spreadsheet dari template (semua tab + header + validasi).
- [ ] 1.3 Auth: login HP+PIN, login kelompok, token HMAC, pembatasan percobaan, cek role per aksi.
- [ ] 1.4 `commit()` + `audit_logs` + `LockService` + validasi input di server.
- [ ] 1.5 Layar login dan kerangka frontend (Vue Router, modul API, tema, DESIGN.md).

### Fase 2 — Logika inti
- [ ] 2.1 Modul `balance` JS murni: porting `RateSchedule`, `OccupancyBalance`, `DayStatus`, `MonthlySummary` (ARCHITECTURE.md §2.4).
- [ ] 2.2 Unit test Node untuk: bayar sekaligus, rapel, ganti tarif tengah bulan, ganti penghuni, rumah kosong, malam tanpa sesi, batas tanggal.
- [ ] 2.3 Perbandingan hasil dengan Laravel pada data nyata (hasil harus identik).

### Fase 3 — Data master & pengaturan
- [ ] 3.1 Rumah, penghuni/periode, status aktif/kosong, import CSV (F-02).
- [ ] 3.2 Kelompok ronda, anggota, periode jadwal, PIN (F-03).
- [ ] 3.3 Tarif + tanggal berlaku, tanggal mulai pakai, saldo awal (F-11, F-18).
- [ ] 3.4 Pengguna dan role.

### Fase 4 — Ronda (paling kritis)
- [ ] 4.1 Buka sesi + daftar hadir + satu sesi per malam (F-04).
- [ ] 4.2 Layar input kotak per blok, pencarian, filter, panel nominal.
- [ ] 4.3 Mode offline: IndexedDB, antrian, chip status, cegah logout (F-13).
- [ ] 4.4 Endpoint sinkron idempoten + last-write-wins + status per entri.
- [ ] 4.5 Serah terima + layar konfirmasi + sesi tanpa ronda (F-05).
- [ ] 4.6 Scan QR + stiker QR (T-69).
- [ ] 4.7 Tombol "Kirim ke Grup WA" (F-15a).

### Fase 5 — Bendahara
- [ ] 5.1 Konfirmasi setoran + selisih + kas (F-05).
- [ ] 5.2 Setoran langsung (F-06).
- [ ] 5.3 Pengeluaran + kategori + foto nota ke Drive (F-16, F-17).
- [ ] 5.4 Pinjaman antar kas (F-20).
- [ ] 5.5 Koreksi + audit (F-10).
- [ ] 5.6 Dashboard (F-08).

### Fase 6 — Laporan & warga
- [ ] 6.1 Laporan bulanan/tahunan per penghuni + rekap (F-09), Excel dan PDF.
- [ ] 6.2 Tutup buku + snapshot (F-19).
- [ ] 6.3 Info kas warga (F-12), tanpa data per rumah.

### Fase 7 — Migrasi data & rilis
- [ ] 7.1 Skrip ekspor dari MySQL Laravel → CSV → impor ke Sheets.
- [ ] 7.2 Jalan paralel Laravel dan versi baru selama beberapa malam; bandingkan saldo dan total kas harian.
- [ ] 7.3 Backup harian + uji pemulihan.
- [ ] 7.4 Domain (opsional) dan PWA terpasang di HP petugas.
- [ ] 7.5 Dokumentasi: `DEPLOY.md` baru (clasp, Script Properties, Vercel, pemulihan).
- [ ] 7.6 Matikan home server **setelah** satu siklus tutup buku bulanan lulus.

## 7. Yang perlu Anda putuskan

1. Lanjut ke Fase 0 (pembuktian) atau tidak.
2. Frontend: tetap **Vue + Vite** (disarankan, komponen bisa dipakai ulang) atau Next.js (tulis ulang ke React).
3. Satu spreadsheet untuk pilot, atau langsung siapkan alur salin template untuk perumahan lain.
4. Siapa pemilik akun Google (dan akun cadangan) agar tidak bergantung pada satu orang.
5. Jalur cadangan bila Fase 0 gagal: VPS Tencent Jakarta (kode Laravel tidak berubah).
