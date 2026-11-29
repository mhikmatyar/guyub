# QA — Test Case, Edge Case & Bug Log (Guyub M1)

> Status: ⬜ belum dites · ✅ lolos · ❌ gagal
> Test case ditulis SEBELUM fitur dikoding. Setiap bug yang diperbaiki → tambah test case regresi.
> Kecuali disebut lain: tarif Rp500/hari, tanggal mulai pakai (go-live) 01/11/2026, perumahan demo `griya-demo`.
> Jenis: **U** = unit test, **F** = feature test (otomatis), **M** = manual di browser/HP.

## 0. Setup & fondasi

### Setup
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| SETUP-01 | M | Install bersih | Jalankan perintah Install di CLAUDE.md pada clone baru | Selesai tanpa error; halaman awal terbuka | ✅ |
| SETUP-02 | F | Test suite awal | `php artisan test` | Semua test lolos; zona waktu aplikasi `Asia/Jakarta` | ✅ |
| SETUP-03 | M | Build frontend | `npm run build` | Sukses; halaman Inertia + Vue + Tailwind tampil | ✅ |
| SETUP-04 | M | Octane FrankenPHP | `php artisan octane:start --server=frankenphp` | Server jalan; `/up` merespons 200 | ✅ |
| SETUP-05 | M | Docker compose | `docker compose ... up -d --build` (dev) | Container app, mysql, worker, scheduler sehat; app terbuka | ✅ |
| SETUP-06 | M | `.env.example` lengkap | Bandingkan variabel yang dipakai kode dengan `.env.example` | Semua variabel ada, tanpa nilai rahasia | ✅ |

### Design system
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UI-01 | U | Format uang | Format 1250000, 0, 500 | `Rp 1.250.000`, `Rp 0`, `Rp 500` | ✅ |
| UI-02 | U | Saldo bertanda | Format 3000, −1500, 0 | `+3.000`, `−1.500` (minus asli), `0` | ✅ |
| UI-03 | U | Format tanggal | Format 2026-10-05 | UI: `Senin, 5 Okt 2026`; tabel: `05 Okt`; input: `05/10/2026` | ✅ |
| UI-04 | M | Token & komponen dasar | Buka halaman contoh komponen | Warna, radius, font Plus Jakarta Sans sesuai DESIGN §2–5; tanpa shadow | ✅ |
| UI-05 | M | Empty state | Buka tiap halaman data tanpa data | Kalimat sederhana, mis. "Belum ada pengeluaran bulan ini" | ✅ |
| UI-06 | M | Loading & error state | Lambatkan jaringan / matikan server | Indikator muat; pesan error non-teknis (tanpa "server error") | ✅ |
| UI-07 | M | Layar 360px | Buka layar petugas & bendahara di 360px | Tidak ada scroll horizontal; tombol tidak terpotong | ✅ |
| UI-08 | M | Target sentuh | Ukur tombol di layar petugas | Min. 44px; aksi utama 64px; tombol nominal 70px; kotak rumah 68px | ✅ |
| UI-09 | M | Desktop & tabel lebar | Buka admin & laporan di desktop dan HP | Konten maks 1100px; tabel lebar bisa digeser di HP | ✅ |

### Tenancy
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| TEN-01 | F | Resolusi tenant | Buka `/{slug}/...` dengan slug valid | `TenantContext` berisi perumahan itu | ✅ |
| TEN-02 | F | Slug tidak dikenal | Buka `/slug-ngawur/login` | 404 | ✅ |
| TEN-03 | F | Global scope | Buat rumah di tenant A & B; query dalam konteks A | Hanya data A yang kembali | ✅ |
| TEN-04 | F | `tenant_id` otomatis | Simpan model domain dalam konteks A tanpa mengisi `tenant_id` | Tersimpan dengan `tenant_id` A | ✅ |
| TEN-05 | F | Reset antar request (Octane) | Request tenant A lalu tenant B pada worker yang sama | Request kedua tidak membawa tenant A | ✅ |

### Skema database
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| DB-01 | F | Migrasi bersih | `php artisan migrate:fresh` | Sukses; rollback juga sukses | ✅ |
| DB-02 | F | Kode rumah unik per tenant | Buat `A-07` dua kali di tenant sama; sekali di tenant lain | Duplikat ditolak; tenant lain boleh | ✅ |
| DB-03 | F | Occupancy tumpang tindih | Tambah periode yang beririsan di rumah yang sama | Ditolak | ✅ |
| DB-04 | U | Kolom uang integer | Periksa tipe kolom uang | Semua BIGINT, tanpa desimal/float | ✅ |
| DB-05 | F | Sesi unik per malam | Buat dua `patrol_sessions` tanggal sama dalam satu tenant | Yang kedua ditolak | ✅ |
| DB-06 | F | Setoran ronda unik per rumah | Dua `contributions` sumber `patrol` untuk (sesi, rumah) sama | Yang kedua ditolak | ✅ |
| DB-07 | F | `client_uuid` unik | Simpan dua setoran dengan `client_uuid` sama | Yang kedua ditolak | ✅ |
| DB-08 | F | Hari tugas unik per periode | Dua kelompok dengan `weekday` sama dalam satu periode | Ditolak | ✅ |
| DB-09 | F | Bulan tutup buku unik | Dua `book_closings` untuk bulan sama per tenant | Ditolak | ✅ |
| DB-10 | F | Nominal kas > 0 | Simpan `cash_transactions` nominal 0 / negatif | Ditolak | ✅ |
| DB-11 | F | Pencatat audit | Catat audit dengan nilai lama/baru & alasan | Baris `audit_logs` lengkap (pelaku, aksi, subjek, lama, baru, alasan, waktu) | ✅ |
| DB-12 | F | Seeder demo | `php artisan db:seed --class=DemoTenantSeeder` | 100 rumah, 7 kelompok, tarif 500, 4 kategori default, 1 pinjaman aktif Rp1.500.000 | ✅ |
| DB-13 | F | Seeder idempoten | Jalankan seeder demo dua kali | Tidak ada data dobel / error | ✅ |

## 1. Test case per fitur

### F-01 — Login
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F01-01 | F | Login pengurus normal | No. HP + PIN benar | Masuk; diarahkan ke beranda sesuai role | ✅ |
| F01-02 | F | PIN salah | No. HP benar, PIN salah | Ditolak dengan pesan umum (tidak membocorkan mana yang salah) | ✅ |
| F01-03 | F | Field kosong / format salah | Kosongkan HP atau PIN; PIN 5 digit / huruf | Pesan validasi; tidak login | ✅ |
| F01-04 | F | Akun nonaktif | Login dengan akun `is_active=false` | Ditolak | ✅ |
| F01-05 | F | Rate limit | 6 kali PIN salah dalam 5 menit | Percobaan ke-6 diblokir sementara | ✅ |
| F01-06 | F | Logout | Tekan keluar | Sesi berakhir; halaman privat kembali ke login | ✅ |
| F01-07 | F | Multi-role | Akun admin + bendahara login | Bisa membuka area admin dan bendahara | ✅ |
| F01-08 | F | Login kelompok normal | Pilih kelompok + PIN benar | Masuk ke alur ronda | ✅ |
| F01-09 | F | PIN kelompok salah | PIN salah | Ditolak; terkena rate limit seperti F01-05 | ✅ |
| F01-10 | F | Daftar kelompok | Buka halaman login | Hanya kelompok periode aktif perumahan itu yang tampil | ✅ |
| F01-11 | F | Sesi petugas habis pagi | Login malam, akses setelah batas pagi | Diminta login ulang | ✅ |
| F01-12 | F | PIN kelompok diganti | Admin ganti PIN; pakai PIN lama | PIN lama ditolak | ✅ |
| F01-13 | F | Tambah akun pengurus | Admin tambah bendahara (nama, HP, PIN) | Tersimpan; bisa login | ✅ |
| F01-14 | F | No. HP duplikat | Tambah akun dengan HP yang sudah ada di perumahan sama | Ditolak | ✅ |
| F01-15 | F | Reset PIN & nonaktifkan | Admin reset PIN lalu nonaktifkan akun | PIN lama tidak berlaku; akun nonaktif tidak bisa login | ✅ |

### F-02 — Master data rumah & penghunian
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F02-01 | F | Tambah rumah | Blok A, nomor 07 | Tersimpan dengan kode `A-07` | ✅ |
| F02-02 | F | Field wajib kosong | Blok / nomor kosong | Pesan error; tidak tersimpan | ✅ |
| F02-03 | F | Rumah duplikat | Tambah `A-07` lagi | Ditolak | ✅ |
| F02-04 | F | Ubah rumah & filter blok | Ubah catatan; filter blok B | Perubahan tersimpan; daftar terfilter | ✅ |
| F02-05 | F | Tambah penghuni | Nama, HP opsional, tanggal mulai | Periode penghunian aktif; rumah berstatus aktif | ✅ |
| F02-06 | F | Tutup periode | Isi tanggal keluar 15/11 | Rumah kosong mulai 16/11; kewajiban berhenti | ✅ |
| F02-07 | F | Ganti penghuni | Tutup A (15/11), buka B (20/11) | A menyimpan saldo akhirnya; B mulai 0; 16–19/11 tanpa kewajiban | ✅ |
| F02-08 | F | Periode tumpang tindih | Buka B mulai 10/11 saat A berakhir 15/11 | Ditolak dengan pesan jelas | ✅ |
| F02-09 | F | Tanggal keluar < tanggal mulai | Isi tanggal keluar lebih awal | Ditolak | ✅ |
| F02-10 | F | Riwayat penghunian | Buka riwayat rumah | Semua periode + saldo akhir penghuni lama tampil | ✅ |
| F02-11 | F | Perhitungan lama tidak berubah | Ubah status hari ini | Saldo & rincian hari-hari sebelumnya tetap | ✅ |
| F02-12 | F | Import normal | Unggah file contoh 100 baris | 100 rumah + penghuni dibuat; ringkasan hasil tampil | ✅ |
| F02-13 | F | Import baris tidak valid | File berisi baris tanpa nomor & baris duplikat | Baris valid masuk; baris gagal dilaporkan dengan nomor baris | ✅ |
| F02-14 | F | Import ulang | Unggah file yang sama dua kali | Tidak ada rumah dobel | ✅ |
| F02-15 | F | File salah format / terlalu besar | Unggah `.pdf` / file > batas | Ditolak dengan pesan jelas | ✅ |
| F02-16 | F | Format kode nomor saja (T-68) | Pengaturan → Kode rumah → Nomor saja | Kode semua rumah jadi nomor (`1-07` → `7`), blok tetap; tercatat di audit log; bisa kembali ke blok + nomor | ✅ |
| F02-17 | F | Nomor kembar ditolak (T-68) | Ganti ke nomor saja saat 12 ada di Blok 1 dan Blok 2 | Ditolak dengan daftar nomor kembar; tidak ada yang berubah | ✅ |
| F02-18 | F | Nomor saja: tambah, ubah blok, impor (T-68) | Tambah 0165 di Blok 1, 165 di Blok 2, pindah ke Blok 3; impor file | `165` tersimpan; kembar ditolak; ganti blok tidak mengubah kode; impor memakai nomor saja | ✅ |
| F02-19 | M | Pengaturan kode rumah di browser (T-68) | Buka Pengaturan di HP & desktop, pilih format, simpan | Kartu dua pilihan dengan contoh; konfirmasi; pesan berhasil/ditolak terbaca; layar petugas & pencarian memakai kode baru | ✅ |

### F-03 — Kelompok ronda
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F03-01 | F | Buat periode jadwal | Okt–Des 2026 | Periode tersimpan & aktif | ✅ |
| F03-02 | F | Buat 7 kelompok | Nomor 1–7, tiap hari tugas berbeda | Tersimpan | ✅ |
| F03-03 | F | Hari tugas duplikat | Dua kelompok di hari Senin | Ditolak | ✅ |
| F03-04 | F | Atur & ganti PIN kelompok | Isi PIN 6 digit, lalu ganti | PIN tersimpan ter-hash; PIN baru berlaku | ✅ |
| F03-05 | F | PIN tidak valid | PIN 3 digit / huruf | Ditolak | ✅ |
| F03-06 | F | Kelola anggota | Tambah, ubah, hapus anggota | Daftar anggota sesuai | ✅ |
| F03-07 | F | Nama anggota kosong | Simpan tanpa nama | Ditolak | ✅ |
| F03-08 | F | Rotasi periode | Buat periode Jan–Mar dengan komposisi baru | Periode lama & sesi lamanya tetap utuh | ✅ |
| F03-09 | F | Periode beririsan | Buat periode yang tanggalnya tumpang tindih | Ditolak | ✅ |

### F-04 — Input jimpitan (sesi)
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F04-01 | F | Buka sesi di hari tugas | Kelompok Senin login Senin malam | Sesi `open` dibuat; tanggal & kelompok terisi otomatis | ✅ |
| F04-02 | F | Bukan hari tugas | Kelompok Senin login Selasa malam | Tidak bisa membuka sesi; pesan jelas | ✅ |
| F04-03 | F | Satu sesi per malam | Anggota lain login di kelompok sama | Melanjutkan sesi yang sama, bukan sesi baru | ✅ |
| F04-04 | U | Lewat tengah malam | Buka/isi pukul 00.30 tanggal 06/10 | Tanggal sesi 05/10 | ✅ |
| F04-05 | U | Batas pukul 12.00 | 11.59 vs 12.00 tanggal 06/10 | 11.59 → 05/10; 12.00 → 06/10 | ✅ |
| F04-06 | F | Absensi | Centang 2 anggota, mulai keliling | Kehadiran tersimpan di sesi | ✅ |
| F04-07 | F | Absensi kosong | Mulai tanpa mencentang siapa pun | Ditolak: minimal satu petugas hadir | ✅ |
| F04-08 | M | Kotak rumah per blok | Buka layar input | Grid 3 kolom per blok (T-65; sebelumnya 4); belum = garis kuning + "belum" | ✅ |
| F04-24 | M | Nama penghuni di kotak (T-65) | Buka layar input di HP 360 dan 430 px | Tiap kotak berisi nomor, nama penghuni (maks. 2 baris, sisanya dipotong "…", tidak meluber), dan status; kotak tak dihuni tanpa nama; tidak ada gulir mendatar; label pembaca layar memuat nama | ✅ |
| F04-09 | M | Pilih nominal cepat | Ketuk rumah → 1.000 | Tersimpan sekali ketuk; panel tertutup; kotak hijau + nominal | ✅ |
| F04-10 | M | Kosong (0) | Ketuk rumah → Kosong | Tercatat 0; rumah terhitung sudah dicek | ✅ |
| F04-11 | M | Nominal lainnya | Lainnya → keypad 15.000 | Tercatat 15.000 | ✅ |
| F04-12 | F | Nominal tidak valid | Kirim negatif, desimal, teks, angka sangat besar | Ditolak server | ✅ |
| F04-13 | M | Rumah tidak berpenghuni | Lihat rumah tanpa penghuni aktif | Redup, garis putus-putus, tidak bisa diketuk; tidak dihitung di progres | ✅ |
| F04-14 | M | Progres | Isi 63 dari 98 rumah aktif | Tampil `63/98` | ✅ |
| F04-15 | F | Ubah nominal | Ubah 500 → 2.000 sebelum diserahkan | Nilai terbaru tersimpan; tetap satu catatan per rumah | ✅ |
| F04-16 | M | Pencarian | Ketik "7", "A7", nama penghuni | Kotak terfilter langsung | ✅ |
| F04-17 | M | Filter | Pilih Semua / Belum / Sudah | Daftar sesuai filter | ✅ |
| F04-18 | M | Tombol rumah terlewat | Ketuk "Masih N rumah belum dicek" | Filter Belum terbuka; N sesuai | ✅ |
| F04-19 | F | Riwayat sesi kelompok | Petugas buka riwayat | Hanya sesi kelompoknya; tanpa saldo/tunggakan rumah | ✅ |
| F04-20 | F | Sesi pengganti | Bendahara/admin buka sesi untuk kelompok lain (tukar jadwal) | Sesi dibuat untuk malam itu; kelompok pengganti bisa mengisi | ✅ |
| F04-21 | F | Tidak ada sesi | Bendahara catat "Tidak ada sesi" + alasan | Status `no_session`; kewajiban rumah tetap berjalan | ✅ |
| F04-22 | F | Alasan kosong | Simpan "Tidak ada sesi" tanpa alasan | Ditolak | ✅ |
| F04-23 | F | Tidak ada sesi saat sesi sudah ada | Catat "Tidak ada sesi" pada malam yang sudah punya sesi | Ditolak | ✅ |
| F04-25 | F | Catatan jam pergantian malam (T-67) | Kelompok malam berikutnya login sebelum pukul 12.00 | Di bawah pesan kuning: "Sebelum pukul 12.00 masih dihitung ronda malam …. Kelompok N bisa mulai … setelah pukul 12.00."; tanpa catatan untuk kelompok yang bertugas, setelah pukul 12.00, dan malam hari; tidak menyebut kelompok lain | ✅ |
| F04-26 | U | Isi stiker QR (T-69) | Baca teks QR | Kode rumah + id perumahan dibaca dari `…/ronda/input?rumah=&p=`; alamat/domain lain tetap diterima; `p` beda → "perumahan lain"; QR lain → "bukan stiker Guyub" | ✅ |
| F04-27 | F | Cetak stiker QR (T-69) | Admin → Rumah → Cetak stiker QR (semua / per blok) | PDF unduhan; QR terbaca kembali menjadi tautan yang sama; tanpa nama penghuni; hanya admin | ✅ |
| F04-28 | M | Scan di HP sungguhan (T-69) | Tombol Scan → arahkan ke stiker → pilih nominal → stiker berikutnya; juga mode pesawat, malam hari dengan senter, stiker perumahan lain, izin kamera ditolak | Panel nominal rumah yang benar terbuka; setelah simpan kamera terbuka lagi dengan pesan "Rumah N tercatat …"; jalan tanpa sinyal; senter menyala; pesan jelas untuk stiker salah dan kamera ditolak; kotak tetap bisa diketuk | ⬜ sebagian: scan kedua kamera terbuka lagi dengan gambar ✅ (uji pemilik di iPhone/Android di pilot, 2026-11-13, setelah `0a934b9`); sisanya belum diuji. Uji pemilik 2026-11-14: ✅ scan kedua; ✅ mode pesawat jika aplikasi sudah dibuka online lebih dulu (scan tetap jalan); ❌ mode pesawat sebelum membuka aplikasi: tidak bisa dibuka (perilaku desain, lihat catatan 2026-11-14 di PROGRESS; perlu keputusan pemilik); ✅ malam hari/senter normal; ✅ kotak bisa diketuk; ✅ stiker perumahan lain: pesan muncul, kamera tidak berkedip dan tombol tidak bergeser (uji pemilik 2026-11-14 setelah `b2d5016` dipasang ke pilot); ✅ izin kamera ditolak di Chrome iPhone (uji pemilik 2026-11-23, izin kamera Chrome dimatikan di Pengaturan iOS): pesan merah "Kamera tidak bisa dibuka…" muncul, kotak bisa diketuk. ✅ izin kamera ditolak di Safari iPhone (uji pemilik 2026-11-23, setelah izin Safari untuk situs ini benar-benar ditolak): pesan "Kamera tidak bisa dibuka…" muncul dan tombol Ketuk kotak saja tersedia (screenshot 13.18 menangkap pesan saat memudar; uji ulang tanpa transisi belum dilakukan). Kegagalan sebelumnya (layar hitam tanpa pesan, tombol Senter) diduga karena izin Safari belum benar-benar ditolak; belum dibuktikan. Sesi habis (dev, browser laptop, 2026-11-16, bukan HP): panel "Sesi masuk sudah berakhir…" muncul; catatan A-02 Rp 500 tetap di HP ("1 catatan tersimpan di HP, menunggu sinyal"); login ulang → terkirim; di DB dev hanya satu catatan. Uji sesi habis di HP sungguhan (pilot, 2026-11-23, sesi iPhone dihapus manual di DB): ✅ catatan offline tetap ada dan tampil "menunggu sinyal" setelah login ulang; ✅ setelah perbaikan (pilot, 2026-11-24, commit `bc4ff70`): sesi dihapus tanpa Keluar, lalu halaman ronda dibuka di HP yang pernah masuk → halaman login menampilkan "Sesi ronda sudah berakhir. Silakan masuk lagi." Catatan: tombol Keluar sengaja menghapus penanda, jadi tanpa pesan setelah Keluar itu benar. |
| F04-29 | M | Stiker dibuka kamera HP biasa (T-69) | Scan stiker dengan aplikasi kamera bawaan HP | Tautan membuka layar input dengan panel nominal rumah itu (bila sudah login kelompok dan sesi terbuka) | ✅ Android (Chrome) ✅ uji pemilik 2026-11-14. iPhone: setelah `16707f7` (pilihan B) dipasang ke pilot dan diuji ulang pemilik 2026-11-16, scan → login → langsung ke rumah di stiker ✅. Catatan: uji awal 2026-11-14 gagal karena kode lama; tabel `sessions` pilot 2026-11-16 mencatat sesi login dari iPhone. Tanpa login → login ✅ (sesuai batasan) |
| F04-30 | F | Lanjutkan sesi malam sebelumnya (T-70) | Login kelompok Senin di hari berikutnya, buka sesi 5 Okt yang belum diserahkan dari Riwayat | Layar input terbuka untuk sesi 5 Okt, bukan malam ini | ✅ tes otomatis `PreviousNightTest` |
| F04-31 | F | Kelompok lain tidak bisa buka sesi orang lain (T-70) | Login kelompok Selasa, coba buka sesi Senin lewat `?sesi=` dan lewat serah | Diarahkan ke daftar hadir; serah ditolak 403; sesi tetap `open` | ✅ tes otomatis `PreviousNightTest` |
| F04-32 | F | Tanpa parameter tetap malam ini saja (T-70) | Login kelompok Senin di hari Selasa, buka layar input | Diarahkan ke daftar hadir (tidak ada sesi malam ini) | ✅ tes otomatis `PreviousNightTest` |
| F04-33 | F | Rumah diubah petugas lain (T-72) | HP A mengisi rumah 5, HP B mengubah rumah 5 lalu A memuat ulang | Kotak rumah 5 di HP A menampilkan nilai server dan tulisan "diubah petugas lain"; hilang setelah A mengisi rumah itu lagi | ✅ tes otomatis `syncQueue.test.js`; ✅ uji dua browser (sesi #40, Kelompok 5) |

### F-05 — Serah terima ke bendahara
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F05-01 | F | Serahkan sesi lengkap | Semua rumah aktif tercatat → Kirim Laporan & Serahkan | Status `submitted`; total catatan tersimpan | ✅ |
| F05-02 | F | Masih ada rumah belum dicek | Coba serahkan dengan 3 rumah belum | Ditolak server; tombol nonaktif bertuliskan "Masih 3 rumah belum dicek" | ✅ |
| F05-03 | F | Ubah setelah diserahkan | Petugas ubah nominal setelah `submitted` | Ditolak | ✅ |
| F05-04 | F | Uang cocok | Catatan 48.500, diterima 48.500 → konfirmasi | `confirmed`; selisih 0; kas masuk 48.500 (satu transaksi) | ✅ |
| F05-05 | F | Selisih kurang | Catatan 48.500, diterima 48.000 + keterangan | Selisih −500 tersimpan; kas masuk 48.000 | ✅ |
| F05-06 | F | Selisih lebih | Diterima 49.000 + keterangan | Selisih +500 tersimpan; kas masuk 49.000 | ✅ |
| F05-07 | F | Selisih tanpa keterangan | Jumlah berbeda, keterangan kosong | Ditolak | ✅ |
| F05-08 | F | Konfirmasi ganda | Kirim konfirmasi dua kali / klik ganda | Hanya satu transaksi kas | ✅ |
| F05-09 | F | Terkunci setelah konfirmasi | Ubah setoran lewat endpoint biasa | Ditolak; hanya lewat koreksi | ✅ |
| F05-10 | F | Konfirmasi sesi belum diserahkan | Konfirmasi sesi berstatus `open` | Ditolak | ✅ |
| F05-11 | F | Petugas serahkan sesi malam sebelumnya (T-70) | Dari Riwayat, buka sesi Senin yang belum diserahkan, lalu serahkan | Tampil di layar serah dengan `?sesi=`; status `submitted`; total sesuai | ✅ tes otomatis `PreviousNightTest` |
| F05-12 | F | Bendahara serahkan atas nama kelompok (T-71) | Sesi `open` lengkap dengan daftar hadir → "Serahkan atas nama kelompok" | Status `submitted`; total sesuai; jejak audit dengan nama bendahara | ✅ tes otomatis `SubmitOnBehalfTest` |
| F05-13 | F | Bendahara serahkan dengan rumah belum dicek | Sesi `open` dengan 1 rumah belum dicek | Ditolak: "Masih 1 rumah belum dicek."; tetap `open`; tanpa jejak audit | ✅ tes otomatis `SubmitOnBehalfTest` |
| F05-14 | F | Bendahara serahkan tanpa daftar hadir | Sesi `open` tanpa petugas hadir | Ditolak: "Daftar petugas hadir belum diisi." | ✅ tes otomatis `SubmitOnBehalfTest` |
| F05-15 | F | Serah dua kali oleh bendahara | Serahkan sesi yang sudah `submitted` | Tidak mengubah apa pun; jejak audit hanya satu | ✅ tes otomatis `SubmitOnBehalfTest` |
| F05-16 | F | Konfirmasi setelah diserahkan bendahara | Serahkan atas nama kelompok, lalu konfirmasi uang diterima | Status `confirmed`, kas masuk seperti biasa | ✅ tes otomatis `SubmitOnBehalfTest` |

### F-06 — Setoran langsung
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F06-01 | F | Jalur normal | Rumah A-07, Rp15.000, tanggal, keterangan | Saldo penghuni +15.000; kas masuk 15.000 (`direct_deposit`) | ✅ |
| F06-02 | F | Field wajib / nominal tidak valid | Rumah kosong, nominal 0 / negatif / desimal | Ditolak | ✅ |
| F06-03 | F | Rumah tanpa penghuni aktif | Setor untuk rumah kosong pada tanggal itu | Ditolak | ✅ |
| F06-04 | F | Klik ganda | Submit dua kali cepat | Hanya satu setoran | ✅ |
| F06-05 | F | Tanggal di bulan tertutup | Setoran bertanggal di bulan yang sudah tutup buku | Ditolak; diarahkan ke koreksi | ✅ |
| F06-06 | F | Tanggal tidak valid | Tanggal masa depan / sebelum tanggal mulai pakai | Ditolak | ✅ |

### F-07 — Saldo & status
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F07-01 | U | Tanpa setoran | Mulai 01/11, hitung s.d. 10/11 | Kewajiban 5.000; saldo −5.000; Menunggak | ✅ |
| F07-02 | U | Bayar sekaligus | Setor 15.000 pada 01/11, hitung s.d. 30/11 | Saldo 0; Lunas | ✅ |
| F07-03 | U | Lebih bayar | Setor 15.000 pada 01/11, hitung s.d. 10/11 | Saldo +10.000; Lebih bayar | ✅ |
| F07-04 | U | Rapel | Kosong 01–09/11, setor 5.000 pada 10/11 | Saldo 0 per 10/11 | ✅ |
| F07-05 | U | Ganti tarif tengah bulan | 500 s.d. 15/11, 1.000 mulai 16/11, hitung s.d. 30/11 | Kewajiban 22.500 | ✅ |
| F07-06 | U | Ganti penghuni | A keluar 15/11 (saldo −2.000), B masuk 20/11 | A tetap −2.000; B mulai 0; 16–19/11 tanpa kewajiban | ✅ |
| F07-07 | U | Rumah kosong | Rumah tanpa occupancy sepanjang bulan | Tidak ada kewajiban | ✅ |
| F07-08 | U | Malam tanpa sesi | 05/11 berstatus `no_session` | Kewajiban 05/11 tetap dihitung | ✅ |
| F07-09 | U | Sebelum tanggal mulai pakai | Occupancy mulai 01/09, go-live 01/11 | Kewajiban dihitung mulai 01/11 | ✅ |
| F07-10 | U | Saldo awal penghuni | Saldo awal +10.000 / −3.000, tanpa setoran s.d. 10/11 | +5.000 / −8.000 | ✅ |
| F07-11 | U | Setoran langsung & ronda | 2.000 via ronda + 3.000 langsung | Keduanya menambah saldo sama | ✅ |
| F07-12 | U | Kosong tertutup saldo | Setor 15.000 pada 01/11; hari 02–30/11 | Semua hari kosong = tertutup saldo | ✅ |
| F07-13 | U | Kosong menunggak | Tanpa setoran 01–09/11 | 9 hari kosong menunggak | ✅ |
| F07-14 | U | Batas saldo nol | Saldo setelah kewajiban hari itu tepat 0 | Tertutup saldo (bukan menunggak) | ✅ |
| F07-15 | U | Setoran 0 | Catatan ronda bernilai 0 | Diperlakukan sebagai hari tanpa setoran | ✅ |
| F07-16 | U | Ringkasan bulanan | Hitung November untuk satu penghuni | Saldo awal, total setor, kewajiban, saldo akhir, jumlah hari setor/tertutup/menunggak benar | ✅ |
| F07-17 | U | Sambungan antar bulan | Hitung Nov lalu Des | Saldo awal Des = saldo akhir Nov | ✅ |
| F07-18 | F | Daftar saldo penghuni | Buka `/bendahara/warga`, filter Menunggak & blok | Badge status benar; filter bekerja | ✅ |
| F07-19 | F | Detail penghuni | Buka detail A-07 | Saldo, statistik bulan, rincian harian, riwayat penghunian tampil | ✅ |
| F07-20 | F | Saldo tidak dihitung di luar service | Bandingkan angka halaman dengan `BalanceService` | Identik di daftar dan detail penghuni | ✅ |
| F07-20b | F | Saldo di laporan sama dengan service | Bandingkan rekap penghuni bulanan dengan `BalanceService` | Identik | ✅ |

### F-08 — Dashboard
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F08-01 | F | Angka pemasukan | Bandingkan dengan data seed | Pemasukan hari ini, bulan ini, dan saldo kas benar | ✅ |
| F08-02 | F | Daftar menunggak | Buka beranda | Urut dari tunggakan terbesar; hanya penghuni aktif menunggak | ✅ |
| F08-03 | F | Status sesi malam ini | Uji 4 keadaan | Belum mulai / berjalan / menunggu serah terima / selesai tampil benar | ✅ |
| F08-04 | F | Selisih terbuka | Ada sesi dengan selisih | Tampil di "perlu perhatian" | ✅ |
| F08-05 | F | Malam terlewat | Ada tanggal lampau tanpa sesi & tanpa keterangan | Ditandai di dashboard | ✅ |
| F08-06 | F | Sisa pinjaman | Pinjaman aktif 1.500.000, cicilan 500.000 | Tampil sisa Rp 1.000.000 | ✅ |
| F08-07 | M | Data kosong | Perumahan baru tanpa transaksi | Empty state, bukan error | ✅ |
| F08-08 | M | Dashboard admin | Buka `/admin` | Kartu angka + satu grafik + "Perlu perhatian" sesuai DESIGN | ✅ |
| F08-09 | F | Angka dashboard admin | Bandingkan dengan beranda bendahara | Angka konsisten | ✅ |

### F-09 — Laporan
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F09-01 | F | Laporan kas bulanan | Buka `/laporan/kas/2026-11` | Kolom Tanggal · Keterangan · Masuk · Keluar · Saldo; saldo berjalan benar | ✅ |
| F09-02 | F | Ringkasan kas | Lihat kotak ringkasan | Saldo awal + total masuk − total keluar = saldo akhir | ✅ |
| F09-03 | F | Sambungan kas antar bulan | Bandingkan Okt & Nov | Saldo awal Nov = saldo akhir Okt | ✅ |
| F09-04 | F | Malam tanpa sesi | Bulan memuat malam `no_session` | Baris "Tidak ada setoran" + alasan | ✅ |
| F09-05 | F | Sisa pinjaman & istilah | Lihat ringkasan | "Sisa pinjaman ke Kas Bapak-bapak: Rp …"; istilah Masuk/Keluar, bukan Kredit/Debet | ✅ |
| F09-06 | F | Rekap penghuni | Buka `/laporan/penghuni/2026-11` | Satu baris per penghuni dengan 7 kolom PRD + baris total | ✅ |
| F09-07 | F | Total rekap | Jumlahkan kolom manual | Sama dengan baris total | ✅ |
| F09-08 | F | Rincian per rumah | Buka rincian A-07 | Rincian harian + klasifikasi kosong benar | ✅ |
| F09-09 | F | Rekap harian | Lihat rekap per malam | Total, kelompok bertugas, selisih per malam | ✅ |
| F09-10 | F | Filter | Ganti bulan/tahun & blok; bulan tanpa data | Data terfilter; bulan kosong menampilkan empty state | ✅ |
| F09-11 | F | Tahunan per penghuni | Buka `/laporan/tahunan/2026` | Matriks 12 bulan (setor & saldo akhir) + total tahun | ✅ |
| F09-12 | F | Kas tahunan | Lihat laporan kas tahunan | Saldo awal, pemasukan (ronda & langsung), pengeluaran per kategori, saldo akhir | ✅ |
| F09-13 | M | Ekspor PDF | Unduh PDF kas & rekap penghuni | Rapi di A4; angka sama dengan layar | ✅ |
| F09-14 | M | Cetak | Cetak dari browser | Header tabel hijau, ringkasan, catatan, tanda tangan muncul | ✅ |
| F09-15 | F | Ekspor Excel | Unduh Excel | Terbuka; angka bertipe numerik; total sama dengan layar | ✅ |
| F09-16 | F | Bulan tertutup | Buka laporan bulan yang sudah tutup buku | Membaca snapshot; label "direvisi" bila ada koreksi | ✅ |

### F-10 — Koreksi & audit
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F10-01 | F | Koreksi setoran sesi terkunci | Ubah 500 → 1.000 + alasan | Nilai berubah; saldo penghuni ikut berubah | ✅ |
| F10-02 | F | Alasan kosong | Koreksi tanpa alasan | Ditolak | ✅ |
| F10-03 | F | Jejak audit | Lihat `audit_logs` setelah koreksi | Siapa, kapan, nilai lama, nilai baru, alasan tercatat | ✅ |
| F10-04 | F | Koreksi pengeluaran | Ubah nominal pengeluaran + alasan | Saldo kas menyesuaikan; audit tercatat | ✅ |
| F10-05 | F | Koreksi setoran langsung | Ubah nominal setoran langsung | Saldo penghuni & kas konsisten | ✅ |
| F10-06 | F | Koreksi di bulan tertutup | Koreksi data bulan yang sudah tutup buku | Berhasil; `revised_at` terisi; tab Kas bulan itu berlabel "direvisi" | ✅ |
| F10-06b | F | Label direvisi di laporan | Buka laporan kas bulan yang dikoreksi setelah tutup buku | Laporan berlabel "direvisi" | ✅ |
| F10-07 | F | Riwayat koreksi | Buka riwayat di detail penghuni | Daftar koreksi tampil; audit tidak bisa diubah/dihapus | ✅ |

### F-11 — Pengaturan
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F11-01 | F | Tambah tarif | Rp1.000 berlaku 01/01/2027 | Tersimpan; riwayat tarif tampil | ✅ |
| F11-02 | F | Tarif tidak valid | Nominal 0 / negatif / desimal; tanggal kosong | Ditolak | ✅ |
| F11-03 | F | Tanggal berlaku duplikat | Dua tarif dengan tanggal sama | Ditolak | ✅ |
| F11-04 | F | Tarif mundur di bulan tertutup | Tanggal berlaku jatuh di bulan yang sudah tutup buku | Ditolak | ✅ |
| F11-05 | F | Nama perumahan & logo | Ubah nama, unggah logo | Tersimpan; tampil di header admin dan halaman login | ✅ |
| F11-05b | F | Nama & logo di laporan | Buka laporan kas setelah nama/logo diubah | Nama dan logo perumahan tampil di kop laporan | ✅ |
| F11-06 | F | Logo tidak valid | Unggah non-gambar / terlalu besar | Ditolak | ✅ |
| F11-07 | F | Tombol nominal cepat | Ubah daftar menjadi 500/1.000/2.000/3.000/5.000 | Tersimpan urut naik; nilai tidak valid ditolak | ✅ |
| F11-07b | M | Tombol nominal di layar petugas | Buka panel nominal setelah daftar diubah | Layar petugas memakai daftar baru | ✅ |
| F11-08 | F | Ganti alamat perumahan | Admin mengganti `griya-demo` menjadi `griya-asri` | Tersimpan; admin tetap login di alamat baru; tercatat di `audit_logs` | ✅ |
| F11-09 | F | Alamat lama dibuka | Buka halaman, laporan berparameter, login, dan info warga di alamat lama | Dialihkan ke alamat baru, sisa alamat dan parameter tetap; alamat yang tak pernah dipakai tetap 404 | ✅ |
| F11-10 | F | Kiriman ke alamat lama | POST (mis. login) ke alamat lama | Tetap diterima sebagai milik perumahan itu | ✅ |
| F11-11 | F | Kembali ke alamat lama | Ganti lagi ke alamat sebelumnya | Berhasil; alamat yang ditinggalkan menjadi pengalihan | ✅ |
| F11-12 | F | Alamat tidak sah | Kosong, huruf besar, spasi, terlalu panjang, kata milik aplikasi, alamat (atau alamat lama) perumahan lain | Ditolak; tidak ada yang berubah; perumahan baru tidak bisa memakai alamat lama perumahan lain | ✅ |
| F11-13 | F | Ganti alamat saat sesi ronda terbuka | Masih ada sesi yang belum diserahkan | Ditolak dengan pesan jelas; bisa setelah diserahkan | ✅ |
| F11-14 | F | Ganti alamat oleh selain admin | Bendahara / tamu | Ditolak | ✅ |
| F11-15 | M | Kartu "Alamat perumahan" di Pengaturan | Buka di desktop dan HP; ganti alamat | Alamat sekarang tampil; ada peringatan dan konfirmasi; setelah diganti halaman pindah ke alamat baru | ✅ |

### F-12 — Info kas warga
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F12-01 | F | Buka tanpa login | Buka `/{slug}/info` | Tampil saldo kas, pemasukan, pengeluaran, jumlah malam ada setoran | ✅ |
| F12-02 | F | Pemakaian dana & pinjaman | Lihat halaman | Persentase per kategori + catatan kebijakan + sisa pinjaman | ✅ |
| F12-03 | F | Pilihan bulan | Buka daftar bulan | Hanya bulan berjalan & bulan yang sudah tutup buku | ✅ |
| F12-04 | F | Tanpa data per rumah | Periksa HTML & props Inertia | Tidak ada nama penghuni, saldo, atau tunggakan per rumah | ✅ |
| F12-05 | F | Kode akses aktif | Buka tanpa kode; kode salah; kode benar | Diminta kode; salah ditolak; benar tersimpan di cookie | ✅ |
| F12-06 | F | Laporan harian terakhir | Lihat bagian laporan harian | Ringkasan sesi terakhir tanpa data per rumah | ✅ |
| F12-07 | F | Unduh PDF bulanan | Tekan unduh | PDF laporan kas bulan itu, tanpa data per rumah | ✅ |
| F12-08 | F | Slug perumahan lain | Buka `/{slug-lain}/info` | Hanya data perumahan itu | ✅ |
| F12-09 | F | Cek rumah tanpa PIN benar | Buka `/{slug}/info/rumah`, pilih rumah | Form PIN tampil; tidak ada saldo | ✅ `HouseInfoTest` |
| F12-10 | F | PIN benar | Masukkan PIN rumah yang benar | Saldo, status, dan riwayat 6 bulan rumah itu; rumah lain tidak tampil | ✅ `HouseInfoTest` |
| F12-11 | F | PIN salah | Masukkan PIN salah | Ditolak; tidak ada saldo | ✅ `HouseInfoTest` |
| F12-12 | F | Rumah tanpa PIN | Masukkan PIN ke rumah yang belum punya PIN | Pesan "PIN belum dibuat, hubungi bendahara" | ✅ `HouseInfoTest` |
| F12-13 | F | Batas percobaan PIN | 5 kali salah lalu percobaan ke-6 | Ditunda dengan pesan waktu tunggu | ✅ `HouseInfoTest` |
| F12-14 | F | Ganti PIN | Buka cookie lama setelah PIN diganti | Cookie lama tidak berlaku | ✅ `HouseInfoTest` |
| F12-15 | F | Penghuni baru | Penghuni baru masuk ke rumah yang punya PIN | PIN lama dihapus | ✅ `HouseInfoTest` (pemanggilan layanan; alur `start()` belum diuji langsung) |
| F12-16 | F | PIN dibuat pengurus | Admin menekan "Buat PIN" | PIN 6 angka ditampilkan sekali; hanya hash yang tersimpan | ✅ `HouseInfoTest` |

### F-13 — Mode offline & status kirim
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F13-01 | F | Sinkron batch | Kirim 5 catatan | 5 setoran tersimpan | ✅ |
| F13-02 | F | Idempoten | Kirim batch yang sama dua kali | Tidak ada data dobel | ✅ |
| F13-03 | F | Last-write-wins | Dua nilai untuk rumah sama, `updated_at` berbeda | Nilai dengan `updated_at` terbaru yang menang, apa pun urutan tiba | ✅ |
| F13-04 | F | Sesi sudah dikonfirmasi | Sinkron ke sesi terkunci | Ditolak; client diberi tahu | ✅ |
| F13-05 | F | Rumah di luar sesi / tenant | Kirim `house_id` milik tenant lain atau rumah kosong | Ditolak | ✅ |
| F13-06 | M | Input saat offline | Mode pesawat → isi 2 rumah | Tersimpan; chip kuning "Tersimpan di HP, menunggu sinyal" | ✅ |
| F13-07 | M | Kembali online | Matikan mode pesawat | Terkirim otomatis; chip hijau "Terkirim ke server" | ✅ |
| F13-08 | M | Aplikasi ditutup saat offline | Isi offline → tutup browser → buka lagi | Catatan masih ada & tetap dalam antrian | ✅ |
| F13-09 | M | HP terkunci | Kunci layar di tengah input | Data tidak hilang | ✅ |
| F13-10 | M | Logout saat antrian ada | Tekan keluar dengan antrian > 0 | Dicegah + peringatan jelas | ✅ |
| F13-11 | M | Layar terbuka offline | Muat ulang layar input tanpa sinyal | Layar tetap terbuka (service worker) dengan daftar rumah tersimpan | ✅ |
| F13-12 | M | PWA | Add to Home Screen | Ikon Guyub; terbuka layar penuh | ✅ |
| F13-13 | M | Layar konfirmasi | Serahkan sesi (online & offline) | Centang hijau besar, total, jumlah rumah; offline menampilkan "tersimpan di HP" | ✅ |

### F-14 — Rekap aktivitas kelompok (P1)
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F14-01 | F | Rekap per kelompok | Buka rekap periode Okt–Des | Jumlah sesi, total terkumpul, kehadiran anggota, jumlah selisih per kelompok | ✅ |
| F14-02 | F | Kelompok tanpa sesi | Kelompok belum pernah bertugas | Tampil dengan nilai 0 | ✅ |

### F-15 — Laporan harian ke grup WA
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F15-01 | U | Isi pesan | Bangun pesan dari sesi contoh | Tanggal, kelompok, petugas hadir, total, jumlah rumah setor, status serah terima, saldo kas | ✅ |
| F15-02 | U | Tanpa data per rumah | Periksa pesan | Tidak ada nomor rumah, nama penghuni, atau tunggakan | ✅ |
| F15-03 | M | Tombol kirim | Tekan "Kirim ke Grup WA" | WhatsApp terbuka dengan pesan terisi (`wa.me/?text=`) | ✅ |
| F15-04 | F | Template diatur admin | Ubah template, bangun pesan lagi | Pesan mengikuti template baru | ✅ |
| F15-05 | F | Template tidak valid | Template kosong / placeholder tidak dikenal | Ditolak atau kembali ke template bawaan | ✅ |
| F15-06 | U | Karakter khusus | Nama mengandung `&`, `#`, baris baru | Ter-encode benar di URL | ✅ |
| F15-07 | F | Kirim otomatis (P1) | Sesi diserahkan, gateway aktif | Job antrian mengirim ke grup | ✅ |
| F15-08 | F | Gateway gagal (P1) | Gateway mengembalikan error | Dicoba ulang; kegagalan tercatat; tombol manual tetap tersedia | ✅ |
| F15-09 | F | Tanpa konfigurasi (P1) | `WA_GATEWAY_*` kosong | Tidak mengirim; tidak error | ✅ |
| F15-10 | M | Rincian per rumah di halaman terkirim (T-66) | Serahkan sesi, buka "Laporan sudah terkirim", ketuk "Lihat" | Daftar per blok: nomor, nama penghuni, nominal / "Kosong", hanya rumah berpenghuni, tertutup secara bawaan; pesan WA tetap tanpa data per rumah; tanpa gulir mendatar di HP | ✅ |

### F-16 — Pengeluaran kas
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F16-01 | U | Saldo kas | Saldo awal 2.000.000, masuk 500.000, keluar 300.000 | Saldo 2.200.000 | ✅ |
| F16-02 | U | Saldo berjalan | Susun buku kas beberapa transaksi | Saldo per baris benar; urut tanggal lalu waktu catat | ✅ |
| F16-03 | F | Catat pengeluaran | Tanggal, kategori, 250.000, keterangan | Tersimpan; saldo kas berkurang | ✅ |
| F16-04 | F | Field wajib / nominal tidak valid | Kategori kosong; nominal 0 / negatif / desimal | Ditolak | ✅ |
| F16-05 | F | Foto nota | Unggah JPG/PNG | Tersimpan; bisa dilihat bendahara | ✅ |
| F16-06 | F | Foto tidak valid | Unggah `.exe` / file terlalu besar | Ditolak | ✅ |
| F16-07 | F | Klik ganda | Submit dua kali cepat | Hanya satu pengeluaran | ✅ |
| F16-08 | F | Kategori nonaktif | Pilih kategori yang dinonaktifkan | Tidak tersedia / ditolak | ✅ |
| F16-09 | F | Ubah langsung | Ubah pengeluaran lewat endpoint biasa | Ditolak; hanya lewat koreksi | ✅ |

### F-17 — Penggunaan dana per kategori
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F17-01 | F | Kelola kategori | Tambah, ubah nama, nonaktifkan | Tersimpan; transaksi lama tetap berkategori | ✅ |
| F17-02 | F | Nama kategori kosong / duplikat | Simpan nama kosong / sama | Ditolak | ✅ |
| F17-03 | F | Catatan kebijakan | Tambah catatan berlaku Okt 2026 | Tersimpan; tampil sebagai catatan yang berlaku | ✅ |
| F17-03b | F | Catatan kebijakan di laporan | Buka rekap penggunaan dana Okt 2026 | Catatan yang berlaku ikut tampil di laporan | ✅ |
| F17-04 | F | Riwayat kebijakan | Tambah catatan baru | Catatan lama tetap ada di riwayat | ✅ |
| F17-05 | U | Persentase | Fasum 800.000, konsumsi 150.000, lainnya 50.000 | 80% / 15% / 5%; total 100% | ✅ |
| F17-06 | U | Tanpa pengeluaran | Bulan tanpa pengeluaran | Tidak ada pembagian nol; empty state | ✅ |
| F17-07 | U | Pinjaman dalam rekap | Pengembalian pinjaman gapura 500.000 | Masuk ke kategori keperluan (fasum), bukan "Pengembalian pinjaman" | ✅ |
| F17-08 | U | Tanpa potongan otomatis | Catat pemasukan | Tidak ada alokasi otomatis yang dipotong | ✅ |

### F-18 — Saldo awal
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F18-01 | F | Tanggal mulai pakai | Set 01/11/2026 | Kewajiban dihitung mulai tanggal itu | ✅ |
| F18-02 | F | Saldo kas awal | Isi 2.000.000 | Satu baris pembuka `opening_balance`; saldo kas 2.000.000 | ✅ |
| F18-03 | F | Saldo kas awal dobel | Simpan saldo awal kedua kali | Tidak membuat baris pembuka kedua | ✅ |
| F18-04 | F | Default penghuni | Lihat saldo semua penghuni di tanggal mulai | Semua 0 | ✅ |
| F18-05 | F | Saldo awal penghuni tertentu | +10.000 dan −5.000 dengan keterangan | Saldo penghuni berubah; saldo kas tidak berubah | ✅ |
| F18-06 | F | Keterangan kosong | Isi saldo awal penghuni ≠ 0 tanpa keterangan | Ditolak | ✅ |
| F18-07 | F | Ubah setelah tersimpan | Ubah saldo awal | Wajib alasan; tercatat di `audit_logs` | ✅ |
| F18-08 | F | Pinjaman berjalan | Catat 1.500.000 ke Kas Bapak-bapak sebagai saldo awal | Sisa utang 1.500.000; saldo kas tidak berubah | ✅ |

### F-19 — Tutup buku
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F19-01 | F | Tutup buku normal | Semua sesi November terkonfirmasi → Tutup Buku | `book_closings` dibuat + snapshot | ✅ |
| F19-02 | F | Sesi belum beres | Ada sesi `open`/`submitted` atau malam tanpa keterangan | Ditolak dengan daftar tanggal bermasalah | ✅ |
| F19-03 | F | Tutup dua kali | Tutup bulan yang sama lagi | Ditolak | ✅ |
| F19-04 | F | Bulan belum berakhir / melompat | Tutup bulan berjalan; tutup Des saat Nov belum ditutup | Ditolak | ✅ |
| F19-05 | F | Data terkunci | Tambah/ubah transaksi bertanggal di bulan tertutup | Ditolak; hanya lewat koreksi | ✅ |
| F19-06 | F | Label direvisi | Koreksi data bulan tertutup | Tab Kas bulan itu berlabel "direvisi" (label di laporan: F10-06b) | ✅ |
| F19-07 | F | Snapshot dipakai | Buka tab Kas bulan tertutup | Angka dari snapshot; sama dengan hitungan saat ditutup | ✅ |
| F19-07b | F | Snapshot di laporan | Buka laporan kas bulan tertutup | Angka dari snapshot; sama dengan hitungan saat ditutup | ✅ |

### F-20 — Pinjaman antar kas
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F20-01 | U | Pemisahan jenis | Hitung pemasukan jimpitan bulan dengan pinjaman masuk | Pinjaman tidak dihitung sebagai pemasukan jimpitan warga | ✅ |
| F20-02 | F | Pinjaman masuk kas | Catat 1.000.000, uang masuk kas | Kas masuk (`loan_disbursement`); utang 1.000.000 | ✅ |
| F20-03 | F | Pinjaman dibayar langsung kas lain | Catat tanpa masuk kas | Utang tercatat; saldo kas tetap | ✅ |
| F20-04 | F | Field wajib | Pemberi / jumlah / tanggal kosong; jumlah ≤ 0 | Ditolak | ✅ |
| F20-05 | F | Cicilan | Bayar 500.000 dari 1.500.000 | Kas keluar kategori "Pengembalian pinjaman", terhubung ke pinjaman; sisa 1.000.000 | ✅ |
| F20-06 | F | Lunas | Bayar sisa sampai 0 | Status `paid` | ✅ |
| F20-07 | F | Bayar melebihi sisa | Bayar 2.000.000 saat sisa 1.000.000 | Ditolak | ✅ |
| F20-08 | F | Klik ganda cicilan | Submit dua kali cepat | Hanya satu cicilan | ✅ |
| F20-09 | F | Sisa di beranda & tab Kas | Lihat beranda bendahara, tab Kas, dan halaman pinjaman setelah mencicil | Sisa utang tampil dan sama di ketiganya | ✅ |
| F20-09b | F | Sisa di laporan kas | Buka laporan kas bulanan | "Sisa pinjaman ke …" tampil dan sama dengan beranda | ✅ |

### F-21 — Mode gelap (P1)
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| F21-01 | M | Default terang | Login pertama kali | Tema terang | ✅ |
| F21-02 | F | Pilihan tersimpan (pengurus) | Pilih gelap, logout, login lagi | Tetap gelap (`users.preferred_theme`) | ✅ |
| F21-03 | M | Akun kelompok | Pilih gelap di HP A | Tersimpan per HP; HP lain tetap terang; kontras sesuai token | ✅ |

### UI v2 — Tampilan mengikuti mockup v2 (`docs/mockup-v2/`)
| ID | Jenis | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UI2-01 | M | Token & mode gelap | Ganti tema lewat tombol, muat ulang halaman | Warna mengikuti token v2 di kedua tema; pilihan bertahan setelah muat ulang; tidak berkedip terang | ✅ |
| UI2-02 | M | Komponen dasar | Buka layar petugas di 390px | Ukuran sesuai mockup: tombol utama 64px, kotak rumah 68px, tombol nominal 70px, PIN 6 kotak 58px, eyebrow JetBrains Mono | ✅ |
| UI2-03 | M | Layar petugas P1–P6 | Jalankan alur masuk → absen → input → serahkan → terkirim, terang & gelap | Susunan, teks, dan warna sesuai mockup P1, P2, P3 (termasuk sheet & keypad), P5, P6; tanpa galat konsol; tanpa geser mendatar | ✅ |
| UI2-04 | M | Halaman admin v2 | Buka halaman admin | Sidebar, top bar, dan halaman admin mengikuti mockup A1 | ✅ |

## 2. Akses per role
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| ROLE-01 | F | Belum login buka halaman privat | Dialihkan ke login | ✅ |
| ROLE-02 | F | Bendahara (tanpa role admin) buka `/admin/*` | Ditolak (403) | ✅ |
| ROLE-03 | F | Akun kelompok buka `/bendahara/*`, `/admin/*`, `/laporan/*` | Ditolak | ✅ |
| ROLE-04 | F | Admin (tanpa role bendahara) konfirmasi sesi, catat pengeluaran, koreksi, tutup buku | Ditolak | ✅ |
| ROLE-05 | F | Akun kelompok buka sesi kelompok lain lewat ID di URL | Ditolak | ✅ |
| ROLE-06 | F | Pengurus tenant A buka `/{slug-B}/...` | Ditolak | ✅ |
| ROLE-07 | F | Akses data tenant lain lewat ID di URL/body | 404/403; tidak ada data bocor | ✅ |
| ROLE-08 | F | Petugas minta data saldo penghuni | Ditolak; props layar input tidak memuat saldo/tunggakan | ✅ |
| ROLE-09 | F | Publik buka endpoint ekspor laporan per penghuni | Ditolak | ✅ |
| ROLE-10 | F | Admin lihat laporan & saldo penghuni | Diizinkan (baca saja) | ✅ |
| ROLE-11 | F | Setiap route non-publik punya middleware auth + role | Tidak ada route terlewat (uji daftar route) | ✅ |
| ROLE-12 | F | Foto nota dibuka tanpa login / oleh tenant lain | Ditolak | ✅ |

## 3. Edge case umum
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| EDGE-01 | F | Teks sangat panjang, karakter khusus, emoji, tag HTML di nama/keterangan | Tervalidasi; tampil aman (tidak dieksekusi) | ✅ |
| EDGE-02 | F | Angka negatif, nol, desimal, pemisah ribuan di semua input uang | Hanya bilangan bulat rupiah valid yang diterima | ✅ |
| EDGE-03 | M | Klik submit berkali-kali di semua form | Tidak ada data dobel | ✅ |
| EDGE-04 | M | Refresh / tombol back di tengah input sesi & form | Data tidak hilang / tidak dobel | ✅ |
| EDGE-05 | M | Koneksi lambat (3G) | Indikator muat; tidak ada aksi ganda | ✅ |
| EDGE-06 | M | Dua HP mengisi sesi yang sama | Keduanya melihat sesi sama; nilai terakhir yang menang | ✅ |

## 4. Keamanan dasar
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| SEC-01 | F | Validasi server | Semua endpoint tulis menolak input tidak valid walau validasi frontend dilewati | ✅ |
| SEC-02 | F | CSRF | Request tulis tanpa token ditolak | ✅ |
| SEC-03 | F | PIN ter-hash | PIN pengurus & kelompok tersimpan sebagai hash; tidak pernah muncul di respons/props | ✅ |
| SEC-04 | M | Secret | `.env` tidak ter-commit; tidak ada credential di kode / bundle frontend | ✅ |
| SEC-05 | F | Upload | Tipe & ukuran dibatasi; nama file diacak; tidak bisa dieksekusi | ✅ |
| SEC-06 | F | Rate limit login | Login pengurus & kelompok dibatasi per IP + akun | ✅ |
| SEC-07 | F | Kode akses publik | Tersimpan sebagai hash; percobaan dibatasi | ✅ |
| SEC-08 | M | Mode produksi | `APP_DEBUG=false`; error tidak menampilkan stack trace; cookie `Secure` | ✅ |
| SEC-09 | F | Global scope tenant | Tidak ada query domain tanpa scope (kecuali yang beralasan tertulis) | ✅ |

## 5. Performa
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| PERF-01 | M | Layar input 100 rumah di HP kelas menengah | Terbuka < 3 detik; ketukan terasa instan | ✅ |
| PERF-02 | F | Rekap penghuni bulanan (100 rumah × 31 hari) | < 2 detik; jumlah query terbatas (tanpa N+1) | ✅ |
| PERF-03 | F | Laporan tahunan (100 rumah × 12 bulan) | < 5 detik | ✅ |
| PERF-04 | F | Sinkron batch 100 catatan | < 1 detik | ✅ |
| PERF-05 | M | Ekspor PDF/Excel bulanan | < 1 menit (target PRD) | ✅ |

## 6. Operasional & deploy
| ID | Jenis | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| OPS-01 | M | Backup | `backup:run` menghasilkan arsip DB + nota di disk tujuan | ✅ |
| OPS-02 | M | Restore | Arsip backup bisa dipulihkan ke lingkungan lain | ✅ |
| OPS-03 | F | `guyub:setup-tenant` | Membuat perumahan + admin pertama; slug duplikat ditolak | ✅ |
| OPS-04 | M | Smoke test HP (DEPLOY §8) | Login kelompok → 3 rumah → mode pesawat → 2 rumah → online → terkirim → serah terima | ✅ |
| OPS-05 | M | Produksi | HTTPS lewat tunnel dari data seluler; `/up` terpantau; halaman warga terbuka dari link | ✅ |

## 7. Bug log
<!-- Format: - [ ] BUG-XX (YYYY-MM-DD): deskripsi → penyebab → fix → test regresi -->
- [x] BUG-01 (2026-10-08, sedang): laporan tahunan 100 rumah × 12 bulan butuh 5,9 detik (batas PERF-03: 5 detik) → dua query agregat setoran diulang tiap bulan dan filter tanggal memakai `DATE(kolom)` sehingga index tidak terpakai → satu lintasan untuk setahun + filter tanggal langsung (T-56) → `PerformanceTest`, `BalanceLedgerTest::test_summaries_for_several_months_match_month_by_month_ones_with_a_fixed_number_of_queries`
- [x] BUG-02 (2026-10-08, sedang): unduhan PDF bisa berakhir galat 500 walau PDF-nya sudah jadi → setelah PDF dibuat, batas memori lama dipasang lagi saat pemakaian memori masih di atasnya, dan PHP menolak dengan peringatan → batas lama hanya dipasang lagi bila pemakaian sudah turun (T-56) → `PerformanceTest` (PDF rekap penghuni 100 rumah)
- [x] BUG-03 (2026-10-08, rendah): `.env.example` tidak menyebut `SESSION_SECURE_COOKIE` (wajib `true` di produksi, SEC-08) dan dua variabel backup baru (`BACKUP_NAME`, `DB_DUMP_SKIP_SSL`) → variabel ditambahkan di kode/dokumen tanpa memperbarui contoh → ditambahkan sebagai baris komentar (T-58) → `AppConfigTest::test_env_example_mentions_every_project_variable`
- [x] BUG-04 (2026-10-08, tinggi): di belakang Cloudflare Tunnel halaman tidak berfungsi: alamat aset dan pengalihan keluar sebagai `http://` (diblokir browser di halaman https) dan HSTS tidak dikirim → aplikasi tidak mempercayai header `X-Forwarded-Proto` dari cloudflared, padahal DEPLOY §4.1 menyebut sudah → `trustProxies` untuk alamat jaringan privat di `bootstrap/app.php` (ditemukan saat gladi resik T-59) → `TrustedProxyTest`
