# TASKS — Checklist Kerja Guyub (Apps Script)

> Kerjakan berurutan. **Satu task = satu sesi = satu commit.**
> Format: `- [ ] G-XX: deskripsi (fitur terkait) → QA: ID test case terkait`
> Sumber: PRD, FLOWS, DESIGN, ARCHITECTURE. Task baru boleh ditandai selesai hanya jika semua test case QA terkait ✅.
> **Fase 0 adalah gerbang:** Fase 1 dan seterusnya tidak dimulai sebelum hasil Fase 0 dicatat di PROGRESS.md dan pemilik menyatakan "lanjut".
> Bertanda **[L]** = M1-Lanjutan (dikerjakan setelah Inti stabil di pilot).

## Fase 0 — Pembuktian (go/no-go)
Kode Fase 0 boleh kasar dan ditulis di folder `poc/` (dibuang atau diperbarui nanti), tetapi **hasil ukur wajib dicatat**.
- [ ] G-01: Apps Script web app minimal (`doPost`/`doGet`, `ping`), spreadsheet uji, deploy "Anyone" → QA: SETUP-04 (sebagian)
- [ ] G-02: Halaman statis di Vercel yang memanggil `/exec` dari HP (POST `text/plain`, ikuti redirect) → QA: POC-01, POC-02
- [ ] G-03: Service worker + IndexedDB di domain Vercel; halaman terbuka tanpa sinyal → QA: POC-03
- [ ] G-04: Batch `patrol.sync` 100 entri dalam satu kunci; kirim ulang idempoten; dua HP bersamaan → QA: POC-04, POC-05, POC-08, POC-12
- [ ] G-05: Token HMAC + hash PIN (ukur iterasi) → QA: POC-09, POC-10
- [ ] G-06: Ukur latensi seluler dan beban baca 36.500 baris; catat kuota akun → QA: POC-06, POC-07, POC-11
- [ ] G-07: Tulis ringkasan hasil di PROGRESS.md dengan keputusan **LANJUT / GANTI RENCANA** (kriteria di QA §0)

## Fase 1 — Fondasi
- [ ] G-10: Struktur repo (workspaces `shared`, `apps-script`, `web`), esbuild, clasp, Vitest, `.env.example`, `.gitignore` (`.clasp.json`, `.env`) → QA: SETUP-01, SETUP-02, SETUP-06
- [ ] G-11: `provision()` + `_meta` + Script Properties; template tab sesuai ARCHITECTURE §2.2; `schema_version` → QA: SETUP-05, DB-01
- [ ] G-12: `commit()` (kunci, validasi, idempotensi, audit, `data_version`) + repo baca per tab dengan cache → QA: DB-04, DB-07, DB-10, DB-11, DB-12, DB-13, DB-15
- [ ] G-13: Router API + format respons + error terstandar + validasi payload + rate limit umum → QA: GAS-01, GAS-04, GAS-05, GAS-06, GAS-07, GAS-08, GAS-09, SEC-05, SEC-09
- [ ] G-14: Auth: hash PIN, token HMAC, pembatasan percobaan, `pin_fp`, login pengurus & kelompok, `auth.me` → QA: F01-01 s.d. F01-12, F01-16, GAS-02, GAS-03, SEC-02, SEC-04
- [ ] G-15: Kerangka frontend: Vite + Vue Router + Tailwind, token DESIGN, font lokal, komponen dasar, klien API (token, retry, `requestId`), layar login → QA: SETUP-03, SETUP-07, UI-01 s.d. UI-06, UI-10
- [ ] G-16: Deploy: Vercel + `vercel.json`; deployment Apps Script bertahan (URL tetap) → QA: SETUP-04, SETUP-07, OPS-03
- [ ] G-17: `seedDemo()` (100 rumah, 7 kelompok, tarif 500, kategori default) untuk spreadsheet uji → QA: DB-14

## Fase 2 — Logika inti (`shared/balance`)
- [ ] G-20: `rateSchedule`, `occupancyBalance`, `dayStatus` + unit test (F-07) → QA: F07-01 s.d. F07-11
- [ ] G-21: `monthlySummary`, `balancesFor` (banyak penghuni), koreksi negatif + unit test → QA: F07-12 s.d. F07-16, F02-11, PERF-05
- [ ] G-22: Backend memakai `shared/balance` (`balances.list`, `balances.detail`) → QA: F07-17

## Fase 3 — Data master & pengaturan (Admin)
- [ ] G-30: Pengaturan perumahan, tombol nominal, format kode rumah, template WA (F-11) → QA: F11-04, F11-05, F11-06, F02-16, F02-17, F02-18
- [ ] G-31: Tarif + tanggal berlaku (F-11) → QA: F11-01, F11-02, F11-03
- [ ] G-32: CRUD rumah + filter blok (F-02) → QA: F02-01 s.d. F02-04
- [ ] G-33: Periode penghunian: tambah, tutup, ganti, jeda, riwayat (F-02) → QA: F02-05 s.d. F02-10
- [ ] G-34: Import CSV rumah & penghuni, pratinjau, laporan baris gagal (F-02) → QA: F02-12, F02-13, F02-14, F02-15
- [ ] G-35: Periode jadwal + kelompok + PIN (F-03) → QA: F03-01 s.d. F03-05, F03-09
- [ ] G-36: Anggota kelompok + rotasi (F-03) → QA: F03-06, F03-07, F03-08
- [ ] G-37: Akun pengurus: tambah, ubah, nonaktifkan, reset PIN (F-01) → QA: F01-13, F01-14, F01-15
- [ ] G-38: Saldo awal: go-live, saldo kas awal, saldo per penghuni opsional, catatan pinjaman teks (F-18) → QA: F18-01 s.d. F18-06
- [ ] G-39: Layout admin (sidebar, top bar) mengikuti DESIGN/mockup A1 → QA: UI-07, UI-09, ROLE-09

## Fase 4 — Ronda (paling kritis)
- [ ] G-40: Buka sesi malam ini, aturan hari tugas, satu sesi per malam, tanggal lewat tengah malam (F-04) → QA: F04-01 s.d. F04-04
- [ ] G-41: Absensi petugas (F-04) → QA: F04-12
- [ ] G-42: Layar input: kotak per blok, nama penghuni, cari, filter, progres (F-04) → QA: F04-05, F04-06, F04-07, F04-17, UI-08
- [ ] G-43: Panel nominal + keypad; simpan ke IndexedDB lebih dulu (F-04, F-13) → QA: F04-08, F04-09, F13-01, F13-02
- [ ] G-44: `patrol.sync` idempoten + last-write-wins + status per entri + chip status (F-13) → QA: F13-03 s.d. F13-06, F13-10, F13-11, F13-12, F04-10, F04-11, PERF-03
- [ ] G-45: Service worker produksi, manifest PWA, ikon, cegah logout saat antrean (F-13) → QA: F13-07, F13-09, UI-10
- [ ] G-46: Serah terima (validasi lengkap + hadir) + antrean `submissions` + layar konfirmasi (F-05, F-13) → QA: F05-01, F05-02, F05-03, F05-12, F13-08
- [ ] G-47: Beranda petugas + riwayat sesi + sesi kemarin belum diserahkan (F-04) → QA: F04-15, F04-16
- [ ] G-48: Tombol "Kirim ke Grup WA" + pembangun pesan (F-15a) → QA: F15-01 s.d. F15-04

## Fase 5 — Bendahara
- [ ] G-50: Konfirmasi setoran + selisih + kas (F-05) → QA: F05-04 s.d. F05-09, F05-11
- [ ] G-51: Penyerahan oleh bendahara + sesi pengganti + "Tidak ada sesi" (F-05, F-04) → QA: F05-10, F04-13
- [ ] G-52: Setoran langsung (F-06) → QA: F06-01 s.d. F06-04
- [ ] G-53: Pengeluaran + kategori (F-16a) → QA: F16-01 s.d. F16-06
- [ ] G-54: Koreksi + audit (F-10) → QA: F10-01 s.d. F10-06
- [ ] G-55: Dashboard bendahara + malam terlewat (F-08) → QA: F08-01 s.d. F08-04, F04-14
- [ ] G-56: Saldo penghuni + detail penghuni (F-07) → QA: F07-17, ROLE-06, ROLE-07

## Fase 6 — Laporan (Inti)
- [ ] G-60: Laporan per penghuni + rekap semua rumah (F-09a) → QA: F09-01, F09-02, F09-04, F09-05
- [ ] G-61: Laporan kas format bendahara (F-09a) → QA: F09-03, F09-08
- [ ] G-62: Ekspor Excel/CSV dari layar; hak akses laporan → QA: F09-06, F09-09, F09-07, PERF-02

## Fase 7 — Rilis pilot
- [ ] G-70: Backup harian + retensi + panduan pemulihan + akun cadangan → QA: GAS-10, GAS-11, OPS-01, OPS-02, OPS-07
- [ ] G-71: Pemeriksaan integritas harian (deteksi edit manual) → QA: GAS-12, EDGE-08
- [ ] G-72: Pemantauan `ping` + dokumen operasional (cara deploy, rotasi kunci, pulihkan) → QA: OPS-03, OPS-06
- [ ] G-73: Audit keamanan: berbagi, 2FA, rahasia, `npm audit`, uji role menyeluruh → QA: SEC-01, SEC-03, SEC-06, SEC-07, SEC-10, ROLE-01 s.d. ROLE-09
- [ ] G-74: Edge case & performa menyeluruh → QA: EDGE-01 s.d. EDGE-10, PERF-01 s.d. PERF-04
- [ ] G-75: Smoke test HP + produksi → QA: OPS-04, OPS-05
- [~] G-76: ~~Migrasi data dari Laravel~~ — **dibatalkan** (keputusan pemilik: data lama tidak perlu). Gantinya: siapkan **templat CSV import rumah** dan isi data rumah awal lewat F-02 → QA: F02-12, F02-13
- [ ] G-77: Jalan paralel beberapa malam dengan catatan manual → QA: OPS-08
- [ ] G-78: Rilis pilot; **pantau 1 siklus bulanan** sebelum menyatakan Inti selesai

## M1-Lanjutan [L]
Urutan usulan; tiap task diberi test case saat dijadwalkan (rujukan: QA Laravel).
- [ ] G-80 [L]: Tutup buku bulanan + snapshot + label "direvisi" (F-19)
- [ ] G-81 [L]: Pinjaman antar kas (F-20) — menggantikan catatan teks pinjaman
- [ ] G-82 [L]: Rekap penggunaan dana per kategori + catatan kebijakan (F-17)
- [ ] G-83 [L]: Info kas untuk warga, tanpa login (F-12)
- [ ] G-84 [L]: Laporan PDF + matriks tahunan (F-09b)
- [ ] G-85 [L]: Foto nota ke Drive (F-16b)
- [ ] G-86 [L]: Scan stiker QR + cetak stiker (T-69)
- [ ] G-87 [L]: Rekap aktivitas kelompok (F-14)
- [ ] G-88 [L]: Mode gelap (F-21)
- [ ] G-89 [L]: WA otomatis via gateway (F-15b)

## Backlog usulan (belum di PRD)
(kosong — catat usulan di PROGRESS.md)
