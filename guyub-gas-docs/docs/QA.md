# QA — Test Case, Edge Case & Bug Log (Guyub Apps Script)

> Status: ⬜ belum dites · ✅ lolos · ❌ gagal
> Test case ditulis SEBELUM fitur dikoding. Setiap bug yang diperbaiki → tambah test case regresi.
> Kecuali disebut lain: tarif Rp500/hari, tanggal mulai pakai (go-live) 01/11/2026.
> Jenis: **U** = unit test (Vitest), **A** = test handler backend (Vitest + Sheets tiruan), **M** = manual di HP/browser/Apps Script sungguhan.
> Bertanda **[L]** = M1-Lanjutan (belum diwajibkan untuk Inti).

## 0. Fase 0 — Pembuktian (go/no-go)
Dijalankan di Apps Script + Vercel sungguhan, dari HP dengan data seluler. Hasil dicatat di PROGRESS.md.
**Keputusan LANJUT** hanya bila POC-01 s.d. POC-06 ✅ dan POC-07 s.d. POC-09 memenuhi target. Bila POC-01/03/05 gagal → berhenti, kembali ke opsi VPS/Supabase.

| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| POC-01 | M | CORS dari Vercel | Halaman di domain Vercel `fetch` POST `text/plain` JSON ke `/exec` | Respons JSON terbaca; tidak ada galat CORS (Chrome Android + Safari iOS) | ⬜ |
| POC-02 | M | Redirect Apps Script | Panggil `/exec` dari `fetch` dengan `redirect: follow` | Berhasil tanpa header kustom; token ikut di body | ⬜ |
| POC-03 | M | Service worker di Vercel | Buka halaman petugas dengan sinyal, lalu mode pesawat, muat ulang | Halaman tetap terbuka (https, SW aktif) | ⬜ |
| POC-04 | M | Batch 100 entri | Kirim 100 entri `patrol.sync` ke spreadsheet uji | Semua tersimpan < 5 detik (di dalam kunci) | ⬜ |
| POC-05 | M | Idempoten | Kirim batch yang sama tiga kali | Tidak ada baris ganda | ⬜ |
| POC-06 | M | Latensi seluler | Ukur 30 panggilan ringan dari HP (data seluler) | Median ≤ 3 detik; P95 ≤ 8 detik | ⬜ |
| POC-07 | M | Beban baca | Spreadsheet uji: 100 rumah × 365 hari setoran (36.500 baris); panggil rekap bulanan | < 5 detik | ⬜ |
| POC-08 | M | Penulis bersamaan | Dua HP mengirim batch bersamaan 20 kali | Tidak ada baris hilang/ganda; tidak ada galat tak tertangani | ⬜ |
| POC-09 | M | Token HMAC | Token valid, kedaluwarsa, dimodifikasi, `pin_fp` salah | Hanya yang valid diterima | ⬜ |
| POC-10 | M | PIN hash | Ukur waktu hash PIN (N iterasi) | < 1 detik per verifikasi | ⬜ |
| POC-11 | M | Kuota | Catat kuota eksekusi/hari akun yang dipakai dan perkiraan penggunaan 1 malam (±150 panggilan) | Pemakaian < 10% kuota | ⬜ |
| POC-12 | M | Waktu sibuk | Panggil saat 10 permintaan serentak | Tidak ada kegagalan permanen; `BUSY` dicoba ulang oleh klien | ⬜ |

## 1. Setup & fondasi
### Setup
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| SETUP-01 | M | Install bersih | `npm install` di clone baru | Selesai tanpa error | ⬜ |
| SETUP-02 | U | Test suite awal | `npm test` | Lolos; zona waktu pengujian `Asia/Jakarta` | ⬜ |
| SETUP-03 | M | Build frontend | `npm run build -w web` | Sukses; halaman Vue + Tailwind tampil | ⬜ |
| SETUP-04 | M | Deploy backend | build + `clasp push` + deploy | `GET /exec?action=ping` → `{ok:true}` | ⬜ |
| SETUP-05 | M | Provision | Jalankan `provision()` pada spreadsheet kosong | Semua tab + header + `_meta` + Script Properties terbentuk; aman dijalankan ulang | ⬜ |
| SETUP-06 | M | `.env.example` lengkap | Bandingkan variabel yang dipakai dengan `.env.example` | Semua ada, tanpa nilai rahasia | ⬜ |
| SETUP-07 | M | Deploy Vercel | Push ke repo; Vercel build | Situs terbuka; path dalam (`/ronda/input`) tidak 404 | ⬜ |

### Design system
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UI-01 | U | Format uang | 1250000, 0, 500 | `Rp 1.250.000`, `Rp 0`, `Rp 500` | ⬜ |
| UI-02 | U | Saldo bertanda | 3000, −1500, 0 | `+3.000`, `−1.500` (minus asli), `0` | ⬜ |
| UI-03 | U | Format tanggal | 2026-10-05 | UI: `Senin, 5 Okt 2026`; tabel: `05 Okt`; input: `05/10/2026` | ⬜ |
| UI-04 | M | Token & komponen | Buka halaman contoh komponen | Warna, radius, font sesuai DESIGN §2–5; tanpa shadow | ⬜ |
| UI-05 | M | Empty state | Halaman data tanpa data | Kalimat sederhana ("Belum ada pengeluaran bulan ini") | ⬜ |
| UI-06 | M | Loading & error | Lambatkan jaringan / API gagal | Indikator muat; pesan non-teknis; tombol nonaktif saat menunggu | ⬜ |
| UI-07 | M | Layar 360px | Layar petugas & bendahara | Tidak ada scroll horizontal; tombol tidak terpotong | ⬜ |
| UI-08 | M | Target sentuh | Ukur tombol layar petugas | Min. 44px; aksi utama 64px; nominal 70px; kotak rumah 96px | ⬜ |
| UI-09 | M | Desktop & tabel lebar | Admin & laporan di desktop dan HP | Konten maks 1100px; tabel bisa digeser di HP | ⬜ |
| UI-10 | M | Font offline | Muat halaman dalam mode pesawat (setelah dimuat sekali) | Font tetap tampil (paket lokal, bukan CDN) | ⬜ |

### Skema Sheets & `commit()`
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| DB-01 | A | Provision membuat semua tab | Jalankan provision pada Sheets tiruan | Tab + header sesuai ARCHITECTURE §2.2 | ⬜ |
| DB-02 | A | Kode rumah unik | Buat `A-07` dua kali | Yang kedua ditolak | ⬜ |
| DB-03 | A | Occupancy tumpang tindih | Tambah periode beririsan | Ditolak | ⬜ |
| DB-04 | A | Uang bilangan bulat | Kirim 500.5, "500", −1, 1e12, NaN, null | Hanya bilangan bulat dalam rentang yang diterima | ⬜ |
| DB-05 | A | Sesi unik per tanggal | Dua sesi tanggal sama | Yang kedua ditolak | ⬜ |
| DB-06 | A | Setoran ronda unik per (sesi, rumah) | Dua baris sumber `patrol` sama | Yang kedua ditolak | ⬜ |
| DB-07 | A | `client_uuid` unik | Simpan dua kali dengan uuid sama | Satu baris; panggilan kedua mengembalikan hasil yang sama | ⬜ |
| DB-08 | A | Hari tugas unik per periode | Dua kelompok hari sama | Ditolak | ⬜ |
| DB-09 | A | Nominal kas > 0 | Kas 0 / negatif | Ditolak | ⬜ |
| DB-10 | A | Audit lengkap | Lakukan satu penulisan | `audit_logs`: pelaku, aksi, subjek, lama, baru, alasan, waktu, requestId | ⬜ |
| DB-11 | A | `data_version` naik | Dua penulisan | `data_version` naik dan cache terhapus | ⬜ |
| DB-12 | A | Kunci dilepas saat error | Paksa galat di tengah `commit()` | Kunci tetap dilepas; tidak ada tulis separuh yang merusak | ⬜ |
| DB-13 | A | Tanggal ISO | Simpan 2026-11-01 dengan zona skrip berbeda | Teks tidak bergeser sehari | ⬜ |
| DB-14 | M | Seeder demo | `seedDemo()` di spreadsheet uji | 100 rumah, 7 kelompok, tarif 500, kategori default; aman dijalankan ulang | ⬜ |
| DB-15 | A | Tab hanya ditulis lewat `commit()` | Cari pemanggilan `setValue(s)`/`appendRow` di luar `commit.js` | Tidak ada (cek statis lulus) | ⬜ |

### Platform (API)
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| GAS-01 | A | Aksi non-publik tanpa token | `UNAUTHORIZED` | ⬜ |
| GAS-02 | A | Token kedaluwarsa | `UNAUTHORIZED`; klien diarahkan ke login | ⬜ |
| GAS-03 | A | Token dipalsukan / payload diubah | `UNAUTHORIZED` | ⬜ |
| GAS-04 | A | Aksi tidak dikenal / body bukan JSON | `VALIDATION`, tanpa stack trace | ⬜ |
| GAS-05 | A | Payload melebihi batas | Ditolak dengan pesan jelas | ⬜ |
| GAS-06 | A | Role tidak cukup | `FORBIDDEN` (lihat §2 matriks) | ⬜ |
| GAS-07 | A | Respons error | Tidak memuat stack trace, nama tab, atau ID spreadsheet | ⬜ |
| GAS-08 | A | Setiap aksi di `router.js` punya role atau `public: true` | Tidak ada aksi tanpa deklarasi (uji daftar aksi) | ⬜ |
| GAS-09 | A | Kunci sibuk | `BUSY` setelah waktu tunggu; klien mencoba ulang | ⬜ |
| GAS-10 | M | Backup harian | Trigger berjalan | Salinan di folder backup; `last_backup_at` terisi; salinan > 30 dihapus | ⬜ |
| GAS-11 | M | Pemulihan | Pulihkan dari salinan ke akun lain mengikuti panduan | Aplikasi berjalan dengan data yang sama | ⬜ |
| GAS-12 | M | Deteksi edit manual | Ubah sel nominal langsung di Sheets lalu tunggu pemeriksaan | `integrity.mismatch` tercatat dan tampil di dashboard admin | ⬜ |

## 2. Test case per fitur

### F-01 — Login
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F01-01 | A | Login pengurus normal | HP + PIN benar | Token diterbitkan; diarahkan sesuai role | ⬜ |
| F01-02 | A | PIN salah | HP benar, PIN salah | Ditolak dengan pesan umum | ⬜ |
| F01-03 | A | Field kosong / format salah | Kosongkan; PIN 5 digit / huruf | Pesan validasi | ⬜ |
| F01-04 | A | Akun nonaktif | `is_active=false` | Ditolak | ⬜ |
| F01-05 | A | Pembatasan percobaan | 6 kali PIN salah dalam 5 menit | Percobaan ke-6 ditolak sementara | ⬜ |
| F01-06 | M | Logout | Tekan keluar (antrean kosong) | Token dihapus; halaman privat kembali ke login | ⬜ |
| F01-07 | A | Multi-role | Admin + bendahara | Bisa membuka area keduanya | ⬜ |
| F01-08 | A | Login kelompok normal | Kelompok + PIN benar | Masuk ke alur ronda | ⬜ |
| F01-09 | A | PIN kelompok salah | PIN salah | Ditolak; kena pembatasan seperti F01-05 | ⬜ |
| F01-10 | A | Daftar kelompok | `auth.groups` | Hanya kelompok periode aktif | ⬜ |
| F01-11 | A | Sesi petugas habis siang | Login malam, panggil setelah 12.00 hari berikutnya | `UNAUTHORIZED` | ⬜ |
| F01-12 | A | PIN diganti | Admin ganti PIN kelompok; pakai token lama | Token lama ditolak (`pin_fp`) | ⬜ |
| F01-13 | A | Tambah akun pengurus | Admin tambah bendahara | Tersimpan; bisa login | ⬜ |
| F01-14 | A | HP duplikat | Tambah dengan HP yang sudah ada | Ditolak | ⬜ |
| F01-15 | A | Reset PIN & nonaktifkan | Reset lalu nonaktifkan | PIN/token lama tidak berlaku; akun nonaktif tidak bisa masuk | ⬜ |
| F01-16 | U | PIN tidak pernah muncul | Periksa semua respons API | Tidak ada `pin_hash`, `pin_salt`, `pin_fp` di respons | ⬜ |

### F-02 — Master data rumah & penghunian
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F02-01 | A | Tambah rumah | Blok A, nomor 07 | Kode `A-07` | ⬜ |
| F02-02 | A | Wajib kosong | Blok/nomor kosong | Error | ⬜ |
| F02-03 | A | Rumah duplikat | `A-07` lagi | Ditolak | ⬜ |
| F02-04 | A | Ubah rumah & filter blok | Ubah catatan; filter B | Tersimpan; daftar terfilter | ⬜ |
| F02-05 | A | Tambah penghuni | Nama, mulai | Periode aktif | ⬜ |
| F02-06 | A | Tutup periode | Keluar 15/11 | Kosong mulai 16/11; kewajiban berhenti | ⬜ |
| F02-07 | A | Ganti penghuni | Tutup A (15/11), buka B (20/11) | A menyimpan saldo akhir; B mulai 0; 16–19/11 tanpa kewajiban | ⬜ |
| F02-08 | A | Tumpang tindih | B mulai 10/11 saat A berakhir 15/11 | Ditolak | ⬜ |
| F02-09 | A | Keluar < mulai | Tanggal keluar lebih awal | Ditolak | ⬜ |
| F02-10 | A | Riwayat penghunian | Buka riwayat | Semua periode + saldo akhir tampil | ⬜ |
| F02-11 | U | Perhitungan lama tidak berubah | Ubah status hari ini | Saldo hari-hari sebelumnya tetap | ⬜ |
| F02-12 | A | Import CSV normal | 100 baris | 100 rumah + penghuni; ringkasan tampil | ⬜ |
| F02-13 | A | Import baris tidak valid | Baris tanpa nomor + duplikat | Baris valid masuk; gagal dilaporkan dengan nomor baris | ⬜ |
| F02-14 | A | Import ulang | File sama dua kali | Tidak ada rumah ganda | ⬜ |
| F02-15 | M | File salah / terlalu besar | `.pdf` / > batas | Ditolak jelas (di klien dan server) | ⬜ |
| F02-16 | A | Format kode nomor saja | Pengaturan → nomor saja | Kode jadi nomor, blok tetap; tercatat di audit; bisa kembali | ⬜ |
| F02-17 | A | Nomor kembar ditolak | Ganti ke nomor saja saat nomor 12 ada di dua blok | Ditolak dengan daftar kembar; tidak ada perubahan | ⬜ |
| F02-18 | A | Nomor saja: tambah/ubah blok | Tambah 0165 & 165; pindah blok | Kembar ditolak; ganti blok tidak mengubah kode | ⬜ |

### F-03 — Kelompok ronda
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F03-01 | A | Buat periode | Okt–Des 2026 | Tersimpan & aktif | ⬜ |
| F03-02 | A | Buat 7 kelompok | Nomor 1–7, hari berbeda | Tersimpan | ⬜ |
| F03-03 | A | Hari tugas duplikat | Dua kelompok Senin | Ditolak | ⬜ |
| F03-04 | A | Atur & ganti PIN | PIN 6 digit lalu ganti | Tersimpan sebagai hash; PIN baru berlaku | ⬜ |
| F03-05 | A | PIN tidak valid | 3 digit / huruf | Ditolak | ⬜ |
| F03-06 | A | Kelola anggota | Tambah, ubah, hapus | Daftar sesuai | ⬜ |
| F03-07 | A | Nama anggota kosong | Simpan tanpa nama | Ditolak | ⬜ |
| F03-08 | A | Rotasi periode | Periode Jan–Mar komposisi baru | Periode & sesi lama utuh | ⬜ |
| F03-09 | A | Periode beririsan | Tanggal tumpang tindih | Ditolak | ⬜ |

### F-04 — Input jimpitan (sesi)
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F04-01 | A | Buka sesi hari tugas | Kelompok Senin login Senin malam | Sesi `open`; tanggal & kelompok otomatis | ⬜ |
| F04-02 | A | Bukan hari tugas | Kelompok Senin login Selasa | Tidak bisa membuka sesi; pesan jelas | ⬜ |
| F04-03 | A | Satu sesi per malam | Anggota kedua membuka sesi | Melanjutkan sesi yang sama | ⬜ |
| F04-04 | A | Tanggal lewat tengah malam | Input pukul 01.00 | Tanggal sesi = tanggal mulai ronda | ⬜ |
| F04-05 | M | Daftar rumah per blok | Buka layar input | Kotak per blok; nama penghuni tampil; rumah kosong redup & tidak bisa diketuk | ⬜ |
| F04-06 | M | Pencarian | Ketik "7" / "A7" / nama | Kotak terfilter | ⬜ |
| F04-07 | M | Filter Semua/Belum/Sudah | Ganti filter | Daftar sesuai; tombol "Masih N rumah belum dicek" membuka Belum | ⬜ |
| F04-08 | M | Panel nominal | Ketuk kotak → Kosong/500/1.000/2.000/5.000 | Satu ketuk tersimpan, panel tertutup | ⬜ |
| F04-09 | M | Lainnya (keypad) | Pilih Lainnya, isi 7500 | Tersimpan; nilai bukan bilangan bulat tak bisa diketik | ⬜ |
| F04-10 | A | Ubah nominal | Ubah sebelum diserahkan | Nilai terbaru berlaku | ⬜ |
| F04-11 | A | Ubah setelah diserahkan | Sinkron setelah `submitted` | `LOCKED` | ⬜ |
| F04-12 | A | Daftar hadir | Centang anggota | Tercatat per sesi | ⬜ |
| F04-13 | A | Tidak ada sesi | Bendahara tandai + alasan | Status `no_session`; kewajiban tetap berjalan | ⬜ |
| F04-14 | M | Malam terlewat | Tidak ada sesi/keterangan sampai pagi | Ditandai di dashboard | ⬜ |
| F04-15 | A | Sesi kemarin belum diserahkan | Buka dari Riwayat Ronda | Bisa dilanjutkan selama belum dikonfirmasi | ⬜ |
| F04-16 | A | Respons petugas tanpa saldo | Periksa `patrol.*` | Tidak ada saldo/tunggakan | ⬜ |
| F04-17 | M | Progres | Isi 63 dari 98 rumah | Tampil 63/98 | ⬜ |

### F-05 — Serah terima
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F05-01 | A | Serah terima lengkap | Semua rumah tercatat + hadir terisi | Status `submitted`; `recorded_total` terhitung | ⬜ |
| F05-02 | A | Belum lengkap | Masih ada rumah belum dicek | Ditolak; menyebut jumlah | ⬜ |
| F05-03 | A | Daftar hadir kosong | Serah tanpa hadir | Ditolak | ⬜ |
| F05-04 | A | Konfirmasi cocok | Diterima = catatan | `confirmed`; selisih 0; kas bertambah sebesar diterima | ⬜ |
| F05-05 | A | Konfirmasi selisih | Diterima ≠ catatan, keterangan terisi | Selisih tercatat; kas = uang diterima | ⬜ |
| F05-06 | A | Selisih tanpa keterangan | Kosong | Ditolak | ⬜ |
| F05-07 | A | Konfirmasi ganda | Klik dua kali | Tidak ada baris kas ganda | ⬜ |
| F05-08 | A | Sesi terkunci | Ubah setelah `confirmed` | Hanya lewat koreksi (F-10) | ⬜ |
| F05-09 | A | Diterima 0 | Diterima 0 | Tidak ada baris kas (nominal > 0); sesi tetap terkonfirmasi | ⬜ |
| F05-10 | A | Penyerahan oleh bendahara | `sessions.submitFor` | Syarat sama; audit mencatat bendahara | ⬜ |
| F05-11 | A | Saldo penghuni tidak berubah | Selisih ≠ 0 | Saldo mengikuti catatan per rumah | ⬜ |
| F05-12 | M | Serah terima tanpa sinyal | Mode pesawat → serah → online | Terkirim setelah semua catatan terkirim | ⬜ |

### F-06 — Setoran langsung
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F06-01 | A | Setoran normal | Rumah, nominal, tanggal | Saldo rumah naik; kas naik | ⬜ |
| F06-02 | A | Nominal tidak valid | 0 / negatif / desimal | Ditolak | ⬜ |
| F06-03 | A | Tanggal sebelum go-live | Tanggal lampau | Diterima, tetap memengaruhi saldo sesuai aturan | ⬜ |
| F06-04 | A | Klik ganda | Dua permintaan `requestId` sama | Satu baris | ⬜ |

### F-07 — Saldo & status
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F07-01 | U | Tanpa setoran 3 hari | Tarif 500, mulai 01/11 | Saldo −1.500 pada 03/11 (Menunggak) | ⬜ |
| F07-02 | U | Bayar sekaligus | 15.000 pada 01/11 | Saldo +14.500 → Lebih bayar; hari berikutnya kosong tertutup | ⬜ |
| F07-03 | U | Rapel | Menunggak 5 hari lalu setor 2.500 | Saldo 0 → Lunas | ⬜ |
| F07-04 | U | Saldo tepat 0 | Setoran = kewajiban | Status Lunas; hari kosong berikutnya `arrears` | ⬜ |
| F07-05 | U | Ganti tarif tengah bulan | 500 → 1.000 mulai 16/11 | Kewajiban per segmen tarif benar | ⬜ |
| F07-06 | U | Ganti penghuni | A keluar, B masuk | Saldo A beku; B mulai opening | ⬜ |
| F07-07 | U | Rumah kosong | Jeda tanpa penghuni | Tidak ada kewajiban | ⬜ |
| F07-08 | U | Malam tanpa sesi | Tak ada sesi | Kewajiban tetap; saldo menutup di sesi berikutnya | ⬜ |
| F07-09 | U | Go-live belum diisi | `go_live_date` kosong | Tidak ada kewajiban | ⬜ |
| F07-10 | U | Sebelum tarif pertama | Tarif mulai 05/11 | 01–04/11 tarif 0 | ⬜ |
| F07-11 | U | Setoran susulan setelah keluar | Setor setelah `ends_on` | Dihitung ke saldo; kewajiban tidak bertambah | ⬜ |
| F07-12 | U | Klasifikasi harian | Skenario campuran | `paid` / `inactive` / `covered` / `arrears` sesuai urutan aturan | ⬜ |
| F07-13 | U | Setoran 0 bukan hari setor | Catatan 0 | Bukan `paid` | ⬜ |
| F07-14 | U | Ringkasan bulanan | Dua bulan | Saldo awal bulan 2 = saldo akhir bulan 1 | ⬜ |
| F07-15 | U | Koreksi negatif | Koreksi −500 | Saldo ikut berubah | ⬜ |
| F07-16 | U | Banyak penghuni | 100 occupancy × 31 hari | Hasil sama dengan hitungan satu per satu; waktu < 1 detik di Node | ⬜ |
| F07-17 | A | Backend = shared | Bandingkan hasil `balances.list` dengan `shared/balance` pada data sama | Identik | ⬜ |

### F-08 — Dashboard
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| F08-01 | A | Pemasukan hari ini, bulan ini, saldo kas | Angka sesuai buku kas | ⬜ |
| F08-02 | A | Daftar menunggak | Urut tunggakan terbesar | ⬜ |
| F08-03 | A | Status sesi malam ini | Sesuai keadaan sesi | ⬜ |
| F08-04 | A | Selisih belum selesai & malam terlewat | Tampil | ⬜ |

### F-09a — Laporan bulanan
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F09-01 | A | Laporan per penghuni | Satu rumah, satu bulan | Semua kolom + rincian harian benar | ⬜ |
| F09-02 | A | Rekap semua rumah | Satu bulan | Satu baris per rumah + total; filter blok | ⬜ |
| F09-03 | A | Laporan kas | Satu bulan | Format bendahara; saldo berjalan; ringkasan benar | ⬜ |
| F09-04 | A | Saldo awal = saldo akhir sebelumnya | Dua bulan | Cocok untuk penghuni dan kas | ⬜ |
| F09-05 | A | Malam tanpa sesi | Ada | "Tidak ada setoran" + alasan | ⬜ |
| F09-06 | M | Ekspor Excel/CSV | Dari layar | Berkas terbuka; angka sama dengan layar | ⬜ |
| F09-07 | M | Waktu | Rekap bulanan 100 rumah | < 5 detik; ekspor < 1 menit | ⬜ |
| F09-08 | A | Total rekap = kas | Bandingkan total setoran dengan pemasukan kas | Konsisten (selisih hanya dari uang yang diterima ≠ catatan) | ⬜ |
| F09-09 | A | Akses | Petugas / publik minta laporan | Ditolak | ⬜ |

### F-10 — Koreksi & audit
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F10-01 | A | Koreksi nominal | Ubah setoran sesi terkunci, alasan terisi | Baris koreksi dibuat; baris asal tidak diubah | ⬜ |
| F10-02 | A | Alasan kosong | Tanpa alasan | Ditolak | ⬜ |
| F10-03 | A | Audit lengkap | Setelah koreksi | Siapa, kapan, lama, baru, alasan | ⬜ |
| F10-04 | A | Saldo mengikuti koreksi | Hitung ulang | Berubah sebesar koreksi | ⬜ |
| F10-05 | A | Hanya bendahara | Admin/petugas koreksi | Ditolak | ⬜ |
| F10-06 | A | Koreksi pengeluaran | Koreksi kas keluar | Tercatat; saldo kas benar | ⬜ |

### F-11 — Pengaturan
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F11-01 | A | Tarif baru + tanggal berlaku | 1.000 mulai 01/12 | Riwayat tersimpan; hitungan memakai tarif sesuai tanggal | ⬜ |
| F11-02 | A | Tarif tidak valid | 0 / negatif / desimal | Ditolak | ⬜ |
| F11-03 | A | Tarif berlaku mundur | Tanggal berlaku sebelum data | Diterima dengan peringatan; audit | ⬜ |
| F11-04 | A | Tombol nominal cepat | Ubah daftar | Layar petugas memakai daftar baru | ⬜ |
| F11-05 | A | Nama perumahan | Ubah | Tampil di laporan & pesan WA | ⬜ |
| F11-06 | A | Template WA | Placeholder valid / tidak dikenal | Valid diterima; tidak dikenal ditolak | ⬜ |

### F-13 — Offline & status kirim
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F13-01 | M | Simpan lokal | Ketuk nominal tanpa sinyal | Tersimpan di HP; chip kuning | ⬜ |
| F13-02 | M | Tutup aplikasi | Tutup & buka lagi tanpa sinyal | Catatan tetap ada | ⬜ |
| F13-03 | M | Kirim otomatis | Sinyal kembali | Chip hijau; antrean kosong | ⬜ |
| F13-04 | U | Idempoten | Kirim ulang batch sama | Tidak ada ganda | ⬜ |
| F13-05 | A | Stale | Server punya nilai lebih baru | `stale` + nilai server; klien menyesuaikan | ⬜ |
| F13-06 | A | Rejected | Rumah tidak berpenghuni | `rejected`; yang lain tetap `saved` | ⬜ |
| F13-07 | M | Logout dicegah | Antrean > 0 lalu keluar | Ditolak + peringatan | ⬜ |
| F13-08 | M | Layar konfirmasi | Serah & terkirim | Layar besar centang hijau, total, jumlah rumah | ⬜ |
| F13-09 | M | Buka tanpa sinyal | Setelah pernah dibuka online | Layar petugas terbuka dari salinan | ⬜ |
| F13-10 | M | Server sibuk | Paksa `BUSY` | Dicoba ulang; tidak ditandai terkirim sebelum dikonfirmasi | ⬜ |
| F13-11 | M | Jam HP salah | HP maju 1 hari | `updated_at` dipotong ke waktu server | ⬜ |
| F13-12 | M | Dua HP satu sesi | Isi rumah sama | Nilai terakhir menang; keduanya melihat sesi sama | ⬜ |

### F-15a — Laporan WA
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| F15-01 | U | Pesan dari template | Semua placeholder terisi benar | ⬜ |
| F15-02 | U | Tidak ada data per rumah | Pesan tidak memuat tunggakan/nama penghuni | ⬜ |
| F15-03 | M | Tombol aktif hanya setelah terkirim | Offline → nonaktif; online → aktif | ⬜ |
| F15-04 | M | Buka WhatsApp | Tombol membuka WA dengan pesan terisi | ⬜ |

### F-16a — Pengeluaran
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F16-01 | A | Catat pengeluaran | Kategori, nominal, tanggal | Saldo kas berkurang; muncul di laporan kas | ⬜ |
| F16-02 | A | Nominal tidak valid | 0 / negatif | Ditolak | ⬜ |
| F16-03 | A | Kategori nonaktif | Pilih kategori nonaktif | Ditolak | ⬜ |
| F16-04 | A | Kelola kategori | Tambah/ubah nama/nonaktif | Tersimpan | ⬜ |
| F16-05 | A | Saldo kas | Masuk 1.000.000, keluar 300.000 | Saldo 700.000 | ⬜ |
| F16-06 | A | Hanya bendahara | Admin mencatat | Ditolak | ⬜ |

### F-18 — Saldo awal
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F18-01 | A | Tanggal mulai pakai | Set 01/11/2026 | Kewajiban dihitung mulai tanggal itu | ⬜ |
| F18-02 | A | Saldo kas awal | Isi 5.000.000 | Satu baris `opening_balance` di buku kas | ⬜ |
| F18-03 | A | Saldo penghuni default 0 | Tanpa isian | Semua mulai 0 | ⬜ |
| F18-04 | A | Pengecualian per penghuni | +20.000 dengan keterangan | Saldo penghuni berubah; **saldo kas tidak** | ⬜ |
| F18-05 | A | Ubah setelah tersimpan | Ubah nilai | Hanya dengan alasan; ada audit | ⬜ |
| F18-06 | A | Catatan pinjaman | Isi teks pinjaman berjalan | Tampil di dashboard; tidak mengubah kas | ⬜ |

### Fitur Lanjutan **[L]**
Test case F-09b, F-12, F-14, F-16b, F-17, F-19, F-20, T-69 (QR), F-21, F-15b dipindahkan dari QA Laravel ke sini saat fitur dijadwalkan. Rujukan sumber: repo `mhikmatyar/guyub`, `docs/QA.md` bagian F-12, F-14, F-17, F-19, F-20, F-21.

## 3. Akses per role
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| ROLE-01 | A | Tanpa token memanggil aksi privat | `UNAUTHORIZED` | ⬜ |
| ROLE-02 | A | Bendahara (tanpa admin) memanggil aksi admin | `FORBIDDEN` | ⬜ |
| ROLE-03 | A | Akun kelompok memanggil aksi bendahara/admin/laporan | `FORBIDDEN` | ⬜ |
| ROLE-04 | A | Admin (tanpa bendahara) konfirmasi sesi, catat pengeluaran, koreksi | `FORBIDDEN` | ⬜ |
| ROLE-05 | A | Kelompok A memanggil sesi kelompok B lewat ID | `FORBIDDEN` | ⬜ |
| ROLE-06 | A | Petugas meminta saldo penghuni | Ditolak | ⬜ |
| ROLE-07 | A | Admin melihat laporan & saldo penghuni | Diizinkan (baca) | ⬜ |
| ROLE-08 | A | Semua aksi non-publik punya cek role | Uji daftar aksi (GAS-08) | ⬜ |
| ROLE-09 | M | Tombol/menu mengikuti role | UI tidak menampilkan aksi yang tak boleh | ⬜ |

## 4. Edge case umum
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| EDGE-01 | A | Teks panjang, karakter khusus, emoji, tag HTML di nama/keterangan | Tervalidasi; tampil aman | ⬜ |
| EDGE-02 | A | Angka negatif, nol, desimal, pemisah ribuan di input uang | Hanya bilangan bulat valid | ⬜ |
| EDGE-03 | M | Klik submit berkali-kali di semua form | Tidak ada data ganda (tombol nonaktif + `requestId`) | ⬜ |
| EDGE-04 | M | Refresh/back di tengah input | Data tidak hilang/ganda | ⬜ |
| EDGE-05 | M | Koneksi lambat (3G) | Indikator muat; tidak ada aksi ganda | ⬜ |
| EDGE-06 | M | Dua HP mengisi sesi sama | Nilai terakhir menang | ⬜ |
| EDGE-07 | A | Formula injection di sel (`=cmd()`, `+1`, `@`) | Nilai disimpan sebagai teks aman (diawali `'`) dan tidak dieksekusi Sheets | ⬜ |
| EDGE-08 | M | Penghapusan baris manual di Sheets | Terdeteksi (GAS-12) | ⬜ |
| EDGE-09 | M | Pergantian tahun | Laporan & saldo tetap benar lintas 31/12 → 01/01 | ⬜ |
| EDGE-10 | M | Zona waktu HP berbeda | Tanggal sesi tetap WIB | ⬜ |

## 5. Keamanan dasar
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| SEC-01 | A | Validasi server | Semua aksi tulis menolak input tidak valid walau frontend dilewati | ⬜ |
| SEC-02 | A | PIN ter-hash | Hash + salt; tidak muncul di respons | ⬜ |
| SEC-03 | M | Rahasia | Tidak ada kunci HMAC/ID spreadsheet di repo atau bundel | ⬜ |
| SEC-04 | A | Pembatasan login | Per akun (+ log) | ⬜ |
| SEC-05 | A | Rate limit umum | Lebih dari batas per menit → ditolak sementara | ⬜ |
| SEC-06 | M | Spreadsheet tidak dibagikan | Pengaturan berbagi hanya pemilik + akun cadangan | ⬜ |
| SEC-07 | M | Verifikasi 2 langkah | Aktif di akun pemilik & cadangan | ⬜ |
| SEC-08 | A | Respons error | Tanpa stack/detail internal (GAS-07) | ⬜ |
| SEC-09 | A | Payload besar | Ditolak sebelum diproses | ⬜ |
| SEC-10 | M | Pemindaian dependensi | `npm audit` tanpa kerentanan tinggi/kritis yang belum dinilai | ⬜ |

## 6. Performa
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| PERF-01 | M | Layar input 100 rumah di HP menengah | Terbuka < 3 detik; ketukan instan (offline-first) | ⬜ |
| PERF-02 | A/M | Rekap penghuni bulanan (100 × 31) | < 5 detik di Apps Script | ⬜ |
| PERF-03 | M | `patrol.sync` 100 catatan | < 5 detik | ⬜ |
| PERF-04 | M | Setahun data (36.500 baris) | Dashboard < 5 detik | ⬜ |
| PERF-05 | U | `shared/balance` 100 × 365 hari | < 1 detik di Node | ⬜ |

## 7. Operasional
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| OPS-01 | M | Backup harian | Salinan terbentuk; retensi 30 harian + 12 bulanan | ⬜ |
| OPS-02 | M | Pemulihan | Panduan bisa diikuti orang lain di akun cadangan | ⬜ |
| OPS-03 | M | Deploy tanpa mengubah URL API | Versi baru di deployment yang sama; frontend tetap jalan | ⬜ |
| OPS-04 | M | Smoke test HP | Login kelompok → 3 rumah → mode pesawat → 2 rumah → online → terkirim → serah terima | ⬜ |
| OPS-05 | M | Produksi | Frontend https dari data seluler; halaman terbuka dari tautan | ⬜ |
| OPS-06 | M | Pemantauan | Cek `ping` terjadwal (mis. layanan uptime gratis) memberi tahu bila API mati | ⬜ |
| OPS-07 | M | Akun cadangan | Akun cadangan bisa membuka script & folder backup | ⬜ |
| OPS-08 | M | Jalan paralel | Beberapa malam bersama catatan manual: total harian cocok | ⬜ |

## 8. Bug log
<!-- Format: - [ ] BUG-XX (YYYY-MM-DD): deskripsi → penyebab → fix → test regresi -->
(kosong)
