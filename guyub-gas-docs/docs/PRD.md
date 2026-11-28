# PRD — Guyub (Apps Script): Aplikasi Jimpitan Perumahan

> Status: Draf untuk disetujui | Versi: 2.0-gas | Dasar: PRD Laravel v1.0 (2026-10-05, pembaruan sampai 2026-11-12)
> Pemilik: Mirza | Nama aplikasi: **Guyub**
> Perbedaan dari v1.0: **satu aplikasi untuk satu perumahan** (tanpa multi-tenant), backend Google Apps Script + Google Sheets, frontend Vue di Vercel, dan cakupan dipecah menjadi **M1-Inti** dan **M1-Lanjutan**.

## 1. Ringkasan
Aplikasi web (dibuka di HP) untuk mencatat iuran warga satu perumahan. Modul pertama adalah **jimpitan harian**: petugas ronda mencatat nominal yang diambil dari setiap rumah saat keliling, lalu sistem menghitung **saldo setiap rumah** (lebih bayar atau menunggak) dan menyusun laporan untuk bendahara.

Versi sebelumnya dibangun dengan Laravel di home server. Server itu mati dan perangkatnya bermasalah, sehingga aplikasi dibangun ulang di platform yang tidak membutuhkan server sendiri. Fungsi bisnis tidak berubah; yang berubah adalah cara membangunnya dan cakupan awalnya.

## 2. Masalah & tujuan
**Masalah (dari proyek awal)**
- Nominal jimpitan per rumah tidak menentu. Minimal Rp500/hari, tetapi ada yang setor lebih dan ada yang kosong.
- Uang tidak tercatat per rumah, sehingga tidak diketahui siapa yang sudah bayar, siapa yang lebih bayar, dan siapa yang menunggak.
- "Kosong" tidak bisa dinilai. Rumah yang sudah setor Rp15.000 sekaligus terlihat sama dengan rumah yang memang tidak membayar.
- Tidak ada pencocokan antara uang yang dikumpulkan petugas dan uang yang diterima bendahara.

**Masalah baru (platform)**
- Server sendiri tidak andal (perangkat mati). Aplikasi harus tetap bisa dibuka tanpa merawat server.

**Tujuan**
- Setiap setoran tercatat per rumah per hari.
- Bendahara langsung tahu saldo setiap rumah dan daftar rumah yang menunggak.
- Laporan bulanan per rumah tersedia tanpa rekap manual.
- Aplikasi berjalan tanpa server milik sendiri dan biayanya mendekati nol.

**Ukuran sukses (pilot 1 perumahan, 1 bulan)**
- 100% sesi ronda tercatat, dan setiap rumah aktif berstatus tercatat setiap malam.
- Input satu sesi (±100 rumah) selesai ≤ 15 menit tambahan dari waktu keliling.
- Total catatan petugas cocok dengan uang yang diterima bendahara; jika ada selisih, terdeteksi di hari yang sama.
- Laporan bulanan bisa dibuat dalam < 1 menit.
- **Tidak ada catatan hilang atau ganda** meski sinyal putus atau dua HP mengisi bersamaan.

## 3. Konsep inti: model saldo
(Tidak berubah dari v1.0.) Setiap rumah diperlakukan seperti memiliki **rekening iuran**.
- Setiap **hari aktif**, kewajiban rumah bertambah sebesar tarif harian (default Rp500).
- Setiap **setoran** (lewat petugas ronda atau langsung ke bendahara) menambah saldo.
- **Saldo = saldo awal + total setoran − total kewajiban**
  - Saldo positif berarti lebih bayar (deposit). Saldo negatif berarti tunggakan.
- Setiap hari tanpa setoran digolongkan menjadi:
  - **Kosong tertutup saldo**: saldo setelah kewajiban hari itu masih ≥ 0. Wajar, tidak perlu ditagih.
  - **Kosong menunggak**: saldo setelah kewajiban hari itu < 0. Perlu ditagih.
- Bayar sekaligus (misal Rp15.000 sebelum mudik) dan bayar rapel (melunasi tunggakan) otomatis tertangani tanpa aturan khusus.
- **Hari tidak aktif** (rumah kosong) tidak menimbulkan kewajiban.
- **Saldo melekat pada penghuni, bukan rumah.** Setiap rumah memiliki riwayat *periode penghunian*. Saat penghuni pindah, periodenya ditutup beserta saldo/tunggakan akhirnya (tetap tercatat atas nama penghuni lama), dan penghuni baru mulai dari saldo 0.
- Tarif bisa berubah dan memiliki tanggal berlaku. Perhitungan kewajiban memakai tarif sesuai tanggalnya.
- Aturan batas (`BalanceService` v1.0, dipindahkan ke `shared/balance`): kedua tanggal ujung ikut dihitung; kewajiban tidak bergantung ada/tidaknya sesi ronda; sebelum tanggal mulai pakai belum ada kewajiban; hari sebelum tarif pertama = tarif 0; setelah tanggal keluar saldo penghuni lama membeku; setoran bernilai 0 bukan hari setor.

## 4. Pengguna & role
| Role | Deskripsi | Hak akses utama |
|---|---|---|
| Admin | Pengurus/ketua RT. Juga pemegang akun pemilik spreadsheet (lihat PROGRESS) | Pengaturan perumahan, data rumah, kelompok ronda, akun pengguna |
| Bendahara | Pengelola uang jimpitan | Terima & konfirmasi setoran petugas, input setoran langsung, pengeluaran, koreksi data, semua laporan |
| Petugas Ronda | **Satu akun per kelompok** (dipakai bersama anggota yang bertugas) | Input jimpitan saat bertugas, lihat riwayat sesi kelompoknya |
| Warga (Viewer) | Warga umum | Lihat data umum saja (rekap total, tanpa data per rumah) — M1-Lanjutan |

Satu orang bisa memiliki lebih dari satu role (misal Admin sekaligus Bendahara). Role **Super Admin dihapus** (tidak ada platform multi-perumahan).

## 5. Cakupan: M1-Inti dan M1-Lanjutan

| ID | Fitur | Role | Cakupan |
|---|---|---|---|
| F-01 | Login: pengurus HP + PIN, petugas akun kelompok + PIN | Semua | **Inti** |
| F-02 | Master data rumah & periode penghunian (import CSV) | Admin | **Inti** |
| F-03 | Kelompok ronda, anggota, hari tugas, periode jadwal | Admin | **Inti** |
| F-04 | Input jimpitan oleh petugas (kotak rumah per blok, cari, filter, panel nominal) | Petugas | **Inti** |
| F-05 | Serah terima sesi ke bendahara + deteksi selisih | Petugas, Bendahara | **Inti** |
| F-06 | Setoran langsung ke bendahara | Bendahara | **Inti** |
| F-07 | Perhitungan saldo & status per rumah | Sistem | **Inti** |
| F-08 | Dashboard bendahara | Bendahara | **Inti** |
| F-09a | Laporan bulanan: per penghuni, rekap perumahan, laporan kas (tampil di layar + ekspor Excel/CSV) | Bendahara, Admin | **Inti** |
| F-10 | Koreksi data dengan jejak audit | Bendahara | **Inti** |
| F-11 | Pengaturan: nama perumahan, tarif + tanggal berlaku, tombol nominal cepat, format kode rumah | Admin | **Inti** |
| F-13 | Mode offline + status kirim yang jelas | Petugas | **Inti** |
| F-15a | Tombol "Kirim ke Grup WA" (pesan siap kirim) | Petugas, Bendahara | **Inti** |
| F-16a | Pengeluaran kas (kategori, nominal, keterangan) — **tanpa foto nota**, agar saldo kas akurat sejak awal | Bendahara | **Inti** |
| F-18 | Saldo awal: tanggal mulai pakai, saldo kas awal, saldo awal per penghuni opsional | Admin, Bendahara | **Inti** |
| F-09b | Laporan PDF, laporan tahunan | Bendahara, Admin | Lanjutan |
| F-12 | Halaman info kas untuk warga | Warga | Lanjutan |
| F-14 | Rekap aktivitas per kelompok | Bendahara, Admin | Lanjutan |
| F-16b | Foto nota pengeluaran (Drive) | Bendahara | Lanjutan |
| F-17 | Rekap penggunaan dana per kategori + catatan kebijakan | Bendahara, Admin | Lanjutan |
| F-19 | Tutup buku bulanan | Bendahara | Lanjutan |
| F-20 | Pinjaman antar kas | Bendahara | Lanjutan |
| T-69 | Scan stiker QR rumah + cetak stiker | Petugas, Admin | Lanjutan |
| F-21 | Mode gelap | Semua | Lanjutan |
| F-15b | WA otomatis lewat gateway | Sistem | Lanjutan (P1) |

Catatan cakupan:
- **Inti** harus cukup untuk menjalankan pilot: ronda → serah terima → konfirmasi → saldo → laporan bulanan → kas.
- Sebelum F-19 (tutup buku) tersedia, bulan **belum bisa dikunci**; koreksi tetap lewat F-10 dan tercatat di audit.
- Sebelum F-20 tersedia, pinjaman berjalan (utang Rp1.500.000 ke Kas Bapak-bapak) dicatat sebagai **catatan teks** di Pengaturan dan tidak mengubah saldo kas.
- Token warna mode gelap tetap ditulis di DESIGN.md sejak awal agar F-21 nanti hanya menambah tombol.

## 6. User story & kriteria selesai

### F-01: Login
**Story:** Sebagai pengurus atau petugas, saya ingin masuk dengan cara sederhana.
- [ ] Pengurus: nomor HP + PIN 6 digit. Petugas: pilih nama kelompok + PIN 6 digit.
- [ ] Pesan gagal login umum, tidak membocorkan mana yang salah.
- [ ] Pembatasan percobaan: setelah 5 gagal dalam 5 menit (per akun), login ditolak sementara.
- [ ] Sesi pengurus 30 hari; sesi petugas berlaku sampai pukul 12.00 berikutnya (WIB). Ganti/reset PIN membatalkan sesi lama.
- [ ] Akun nonaktif tidak bisa masuk.
- [ ] Hanya kelompok dari periode jadwal aktif yang tampil di halaman login.
- [ ] Admin menambah/menonaktifkan akun pengurus dan mereset PIN.

### F-02: Master data rumah
**Story:** Sebagai admin, saya ingin mendata rumah beserta statusnya supaya hanya rumah berpenghuni yang dikenai kewajiban.
- [ ] Tambah/ubah rumah: blok, nomor, nama penghuni, no. HP (opsional).
- [ ] Status **aktif/kosong** dengan tanggal mulai dan selesai. Selama kosong, kewajiban tidak dihitung.
- [ ] Riwayat status tersimpan; perubahan status tidak mengubah hari-hari sebelumnya.
- [ ] **Ganti penghuni:** tutup periode lama (tanggal keluar), buka periode baru. Saldo akhir penghuni lama tetap atas namanya; penghuni baru mulai dari 0. Periode tidak boleh tumpang tindih.
- [ ] Jeda kosong di antara dua periode penghunian diperbolehkan.
- [ ] Import awal dari CSV (diurai di HP/browser, dikirim ke server sebagai baris; baris gagal dilaporkan dengan nomor baris; import ulang tidak menggandakan).
- [ ] **Format kode rumah** (keputusan pemilik 2026-11-12): *blok + nomor* (`A-07`) atau *nomor saja* (`165`). Pada nomor saja, nomor tidak boleh kembar dan blok hanya untuk pengelompokan. Perubahan format dicatat di audit log.

### F-03: Kelompok ronda
**Story:** Sebagai admin, saya ingin mengatur kelompok beserta hari tugasnya supaya sistem tahu kelompok mana bertugas setiap malam.
- [ ] Setiap kelompok punya anggota dan hari tugas (satu hari satu kelompok dalam satu periode).
- [ ] Jadwal punya periode (misal Okt–Des). Rotasi = buat periode baru tanpa menghapus riwayat. Periode tidak boleh beririsan.
- [ ] Satu akun bersama per kelompok (nama + PIN). Admin bisa mengganti PIN.
- [ ] Akun kelompok hanya bisa membuka sesi pada hari tugasnya. Bendahara/admin bisa membuka sesi pengganti untuk tukar jadwal.

### F-04: Input jimpitan (sesi pengambilan)
**Story:** Sebagai petugas ronda, saya ingin mencatat nominal per rumah dengan cepat sambil keliling.
- [ ] Petugas membuka sesi malam itu; tanggal dan kelompok terisi otomatis. **Satu sesi per malam**; anggota lain melanjutkan sesi yang sama.
- [ ] **Urutan pengambilan bebas.**
- [ ] Rumah tampil sebagai **kotak nomor per blok** dengan nama penghuni (maks. 2 baris). Belum dicek = garis kuning; sudah = nominalnya. Rumah kosong redup dan tidak bisa diisi.
- [ ] **Pencarian** nomor rumah atau nama penghuni langsung memfilter kotak.
- [ ] Filter **Semua / Belum / Sudah**; tombol "Masih N rumah belum dicek" membuka filter Belum.
- [ ] Ketuk kotak → panel nominal: **Kosong (0) / nominal cepat (default 500 / 1.000 / 2.000 / 5.000) / Lainnya** (keypad). Satu ketuk langsung tersimpan.
- [ ] Progres tampil (misal 63/98).
- [ ] Nominal bisa diubah selama sesi belum diserahkan.
- [ ] Saat membuka sesi, petugas mencentang **nama anggota yang hadir**.
- [ ] Tanggal sesi mengikuti tanggal malam dimulainya ronda, meski input lewat tengah malam (pergantian tanggal pukul 12.00 WIB).
- [ ] Malam tanpa ronda: bendahara/admin mencatat **"Tidak ada sesi"** + alasan. Kewajiban tetap berjalan.
- [ ] Dashboard menandai malam yang terlewat tanpa sesi maupun keterangan.
- [ ] Sesi malam sebelumnya yang belum diserahkan tetap bisa dilanjutkan oleh kelompok pemiliknya (dari Riwayat Ronda) selama belum dikonfirmasi bendahara.

### F-05: Serah terima ke bendahara
**Story:** Sebagai bendahara, saya ingin memastikan uang yang saya terima sama dengan catatan petugas.
- [ ] Sesi bisa diserahkan setelah semua rumah aktif tercatat dan daftar hadir terisi. Rumah yang wadahnya kosong dicatat 0.
- [ ] Sistem menampilkan total catatan; bendahara memasukkan jumlah uang fisik yang diterima.
- [ ] Jika berbeda, selisih tercatat beserta keterangan (wajib) dan tampil di dashboard.
- [ ] Setelah dikonfirmasi, sesi terkunci. Perubahan hanya lewat koreksi (F-10).
- [ ] Uang yang diterima masuk buku kas sebesar **jumlah diterima** (bukan catatan petugas). Saldo penghuni tetap mengikuti catatan per rumah.
- [ ] Bendahara dapat menyerahkan atas nama kelompok (syarat sama), tercatat di audit log.

### F-06: Setoran langsung
- [ ] Bendahara memilih rumah, nominal, tanggal, keterangan. Menambah saldo rumah dan buku kas.

### F-07: Saldo & status per rumah
- [ ] Saldo sesuai rumus §3. Status: **Lebih bayar**, **Lunas**, **Menunggak** beserta jumlahnya.
- [ ] Setiap hari tanpa setoran tergolong kosong tertutup saldo atau kosong menunggak.

### F-08: Dashboard bendahara
- [ ] Pemasukan hari ini, bulan ini, saldo kas.
- [ ] Daftar rumah menunggak, diurutkan dari tunggakan terbesar.
- [ ] Status sesi malam ini (belum mulai / berjalan / menunggu serah terima / selesai) dan selisih yang belum diselesaikan.
- [ ] Malam terlewat tanpa keterangan.

### F-09a: Laporan bulanan
- [ ] **Per penghuni:** saldo awal bulan, total setor, total kewajiban, saldo akhir, hari setor, kosong tertutup, kosong menunggak, rincian harian.
- [ ] **Rekap semua rumah:** satu baris per rumah + total; filter bulan dan blok.
- [ ] **Laporan kas:** format bendahara (Tanggal · Keterangan · Masuk · Keluar · Saldo berjalan; ringkasan saldo awal / total masuk / total keluar / saldo akhir). Istilah Masuk/Keluar.
- [ ] Malam tanpa sesi tampil "Tidak ada setoran" beserta alasannya.
- [ ] **Saldo awal bulan = saldo akhir bulan sebelumnya**, untuk penghuni maupun kas.
- [ ] Ekspor **Excel (.xlsx) atau CSV** dari layar (dibuat di browser). PDF = F-09b.

### F-10: Koreksi & audit
- [ ] Bendahara mengoreksi nominal yang sudah dikunci dengan alasan wajib.
- [ ] Setiap perubahan tercatat: siapa, kapan, nilai lama, nilai baru, alasan.
- [ ] Koreksi tidak menimpa catatan asli; dibuat catatan koreksi (selisih) yang terhubung.

### F-11: Pengaturan
- [ ] Nama perumahan, daftar nominal tombol cepat, format kode rumah.
- [ ] Tarif harian + tanggal berlaku (riwayat tarif tersimpan).
- [ ] Tanggal mulai pakai & saldo awal (F-18).
- [ ] Format pesan WA (hanya placeholder yang diizinkan; tanpa data per rumah).

### F-13: Mode offline & status kirim
**Story:** Sebagai petugas (termasuk yang kurang terbiasa), saya ingin yakin catatan saya sudah masuk.
- [ ] Setiap input langsung tersimpan di HP (IndexedDB) sehingga tidak hilang meski sinyal putus, aplikasi tertutup, atau HP terkunci.
- [ ] Data terkirim otomatis saat ada sinyal. Pengiriman ulang **idempoten** (`client_uuid`): tidak pernah ada catatan ganda.
- [ ] Status selalu terlihat: 🟡 "Tersimpan di HP, menunggu sinyal" / 🟢 "Terkirim ke server".
- [ ] Setelah sesi diserahkan dan terkirim, tampil layar konfirmasi besar.
- [ ] Jika masih ada data belum terkirim, aplikasi mencegah logout dan memberi peringatan.
- [ ] Layar petugas dapat dibuka tanpa sinyal setelah pernah dibuka dengan sinyal (service worker; hanya di https).
- [ ] Bila server menolak karena batas kuota/kunci sibuk, klien mencoba lagi otomatis dan tidak menandai "terkirim" sebelum dikonfirmasi server.

### F-15a: Laporan harian ke grup WA
- [ ] Setelah sesi diserahkan, tombol "Kirim ke Grup WA" membuka WhatsApp dengan pesan terisi.
- [ ] Isi: tanggal, kelompok, petugas hadir, total terkumpul, jumlah rumah setor, status serah terima, saldo kas. **Tidak memuat data per rumah.**
- [ ] Tombol aktif hanya setelah laporan sampai ke server.

### F-16a: Pengeluaran kas (inti)
- [ ] Input: tanggal, kategori (Pembangunan fasum / Pengembalian pinjaman / Konsumsi ronda / Lainnya; bisa diatur), nominal, keterangan.
- [ ] **Saldo kas = total pemasukan − total pengeluaran.** Tampil di dashboard dan laporan kas.
- [ ] Koreksi hanya lewat F-10.

### F-18: Saldo awal
- [ ] Admin menetapkan **tanggal mulai pakai**; kewajiban dihitung mulai tanggal ini.
- [ ] **Saldo kas awal** dari catatan bendahara (satu baris pembuka di buku kas).
- [ ] Saldo per penghuni default 0; bendahara bisa mengisi pengecualian dengan keterangan.
- [ ] Saldo awal per penghuni **tidak** mengubah saldo kas.
- [ ] Perubahan setelah tersimpan hanya dengan jejak audit.

### Fitur Lanjutan (ringkas; detail dipindahkan dari PRD v1.0 saat dikerjakan)
- **F-12 Info kas warga:** halaman tanpa login (opsional kode akses) berisi saldo kas, pemasukan, pengeluaran, jumlah malam setor, laporan terakhir. Tanpa data per rumah.
- **F-17 Penggunaan dana:** persentase per kategori + catatan kebijakan dengan riwayat.
- **F-19 Tutup buku:** kunci data bulan terverifikasi; perubahan lewat koreksi + label "direvisi"; snapshot disimpan.
- **F-20 Pinjaman antar kas:** pinjaman, cicilan, sisa utang; pinjaman/cicilan tidak dihitung sebagai pemasukan jimpitan.
- **T-69 Stiker QR:** scan di layar input (kamera dalam aplikasi, senter, jalan tanpa sinyal) + cetak stiker A4 12 per halaman.
- **F-09b:** PDF dan matriks tahunan.

## 7. Di luar scope
- Multi-perumahan / multi-tenant, billing langganan, pendaftaran mandiri.
- Warga login dan cek saldo sendiri; iuran kas bulanan dan sampah; pembayaran online; pengingat WA per rumah.
- Kas ibu-ibu (dikelola terpisah).
- Aplikasi native.

## 8. Batasan & asumsi
- **Skala:** 100 rumah, 7 kelompok, ±10 anggota per kelompok (hadir 2–3).
- **Platform:** Apps Script punya kuota (eksekusi harian, waktu per eksekusi 6 menit, ±1–3 detik per panggilan). Sepadan dengan skala di atas; dibuktikan di Fase 0.
- **Integritas data:** spreadsheet dapat diedit manual oleh pemilik akun. Audit dan kunci data berlaku untuk jalur aplikasi, bukan untuk pemilik akun yang membuka Sheets langsung. Mitigasi: akses dibatasi, riwayat versi aktif, ringkasan harian (hash) dibandingkan otomatis.
- **Satu malam = satu hari kewajiban.**
- Petugas menghitung uang **per rumah saat mengambil**.
- Akun petugas dipakai bersama per kelompok; kehadiran dicatat lewat centang nama.
- Sinyal di area perumahan umumnya aman; mode offline dibuat terutama demi kepastian bagi pengguna.
- Data hidup di Google Drive **akun milik perumahan**. Perlu akun cadangan dan backup berkala (ARCHITECTURE.md §8). Karena akun dipegang pengurus, kata sandi dan 2 langkah harus diserahterimakan bila pengurus berganti.

## 9. Keputusan (dari proyek asal, masih berlaku)
- Saldo/tunggakan melekat pada **penghuni**; penghuni baru mulai dari 0.
- Wadah kosong dicatat 0 tanpa status khusus.
- Pengeluaran dicatat sejak awal (±80% jimpitan untuk fasum) tanpa pemotongan otomatis.
- Mode offline + status kirim = P0.
- Laporan harian ke grup WA via tombol (gratis); otomatis menyusul.
- Satu akun per kelompok ronda.
- Pengambilan tidak berurutan: kotak per blok + cari + filter.
- Laporan kas mengikuti format bendahara (Masuk/Keluar).
- Format kode rumah dapat dipilih (blok+nomor atau nomor saja).
- Kas ibu-ibu di luar scope.

## 10. Keputusan baru (dokumen ini)
- Satu aplikasi untuk satu perumahan; role Super Admin dan konsep tenant dihapus.
- Stack: Vue 3 + Vite + Tailwind di Vercel; Google Apps Script web app sebagai API; Google Sheets + Drive sebagai penyimpanan.
- Cakupan dipecah: M1-Inti dulu (§5), sisanya M1-Lanjutan.
- Fase 0 (pembuktian teknis) wajib lulus sebelum pembangunan penuh.

## 11. Pertanyaan terbuka
- [x] **Akun Google:** memakai akun Google milik perumahan (keputusan pemilik). Masih perlu: siapa pemegang kata sandi + 2 langkah, dan akun cadangan (editor script + penerima folder backup) — lihat PROGRESS A-06.
- [ ] **Hasil Fase 0** (CORS, offline, kuota, latensi) — menentukan lanjut/tidak.
- [ ] **Domain** (opsional) untuk frontend di Vercel; cek merek "Guyub".
- [x] **Tunggakan sebelum tanggal mulai pakai:** tidak dicatat; semua penghuni **mulai bersih (saldo 0)** pada tanggal mulai pakai. Pengecualian per penghuni tetap bisa lewat F-18.
- [ ] **Arsip kas lama:** import sebagai arsip atau cukup saldo awal?
- [ ] **Target tanggal pilot** dan rencana jalan paralel dengan catatan manual.
- [x] **Data lama dari Laravel:** tidak dimigrasi. Aplikasi baru mulai dari data kosong; rumah dan penghuni diisi lewat import CSV (F-02).

## 12. Roadmap
| Milestone | Isi |
|---|---|
| **Fase 0** | Pembuktian teknis (go/no-go) |
| **M1-Inti** | Fitur bertanda "Inti" di §5, pilot 1 perumahan |
| **M1-Lanjutan** | F-09b, F-12, F-14, F-16b, F-17, F-19, F-20, QR, F-21 |
| **M2** | Iuran bulanan (kas, sampah), warga cek saldo sendiri, pengingat WA (di luar paket ini) |
