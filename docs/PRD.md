# PRD — Guyub: Aplikasi Iuran Perumahan (Modul 1: Jimpitan)

> Status: Final M1 (menunggu review) | Versi: 1.0 | Update terakhir: 2026-10-05
> Pemilik: Mirza | Nama aplikasi: **Guyub** (cek domain & merek)

## 1. Ringkasan
Aplikasi web (dibuka di HP) untuk mencatat iuran warga perumahan. Modul pertama adalah **jimpitan harian**: petugas ronda mencatat nominal yang diambil dari setiap rumah saat keliling, lalu sistem menghitung **saldo setiap rumah** (lebih bayar atau menunggak) dan menyusun laporan untuk bendahara. Sejak awal aplikasi dirancang agar bisa dijual ke perumahan lain dan menampung iuran lain (kas bulanan, sampah) sebagai modul yang bisa diaktifkan.

## 2. Masalah & tujuan
**Masalah saat ini**
- Nominal jimpitan per rumah tidak menentu. Minimal Rp500/hari, tetapi ada yang setor lebih dan ada yang kosong.
- Uang tidak tercatat per rumah, sehingga tidak diketahui siapa yang sudah bayar, siapa yang lebih bayar, dan siapa yang menunggak.
- "Kosong" tidak bisa dinilai. Rumah yang sudah setor Rp15.000 sekaligus terlihat sama dengan rumah yang memang tidak membayar.
- Tidak ada pencocokan antara uang yang dikumpulkan petugas dan uang yang diterima bendahara.

**Tujuan**
- Setiap setoran tercatat per rumah per hari.
- Bendahara langsung tahu saldo setiap rumah dan daftar rumah yang menunggak.
- Laporan bulanan per rumah tersedia tanpa rekap manual.

**Ukuran sukses (pilot 1 perumahan, 1 bulan)**
- 100% sesi ronda tercatat, dan setiap rumah aktif berstatus tercatat setiap malam.
- Input satu sesi (±100 rumah) selesai ≤ 15 menit tambahan dari waktu keliling.
- Total catatan petugas cocok dengan uang yang diterima bendahara; jika ada selisih, terdeteksi di hari yang sama.
- Laporan bulanan bisa dibuat dalam < 1 menit.

## 3. Konsep inti: model saldo
Setiap rumah diperlakukan seperti memiliki **rekening iuran**.
- Setiap **hari aktif**, kewajiban rumah bertambah sebesar tarif harian (default Rp500).
- Setiap **setoran** (lewat petugas ronda atau langsung ke bendahara) menambah saldo.
- **Saldo = saldo awal + total setoran − total kewajiban**
  - Saldo positif berarti lebih bayar (deposit). Saldo negatif berarti tunggakan.
- Setiap hari tanpa setoran digolongkan menjadi:
  - **Kosong tertutup saldo**: saldo setelah kewajiban hari itu masih ≥ 0. Wajar, tidak perlu ditagih.
  - **Kosong menunggak**: saldo setelah kewajiban hari itu < 0. Perlu ditagih.
- Bayar sekaligus (misal Rp15.000 sebelum mudik) dan bayar rapel (melunasi tunggakan) otomatis tertangani tanpa aturan khusus.
- **Hari tidak aktif** (rumah kosong, misal kontrakan sedang tidak berpenghuni) tidak menimbulkan kewajiban.
- **Saldo melekat pada penghuni, bukan rumah.** Setiap rumah memiliki riwayat *periode penghunian*. Saat penghuni pindah, periodenya ditutup beserta saldo/tunggakan akhirnya (tetap tercatat atas nama penghuni lama), dan penghuni baru mulai dari saldo 0.
- Tarif bisa berubah dan memiliki tanggal berlaku. Perhitungan kewajiban memakai tarif sesuai tanggalnya.

## 4. Pengguna & role
| Role | Deskripsi | Hak akses utama |
|---|---|---|
| Super Admin | Pemilik platform (Mirza) | Kelola perumahan (tenant), aktifkan modul, akses bantuan |
| Admin Perumahan | Pengurus/ketua RT | Pengaturan perumahan, data rumah, kelompok ronda, akun pengguna, aktifkan fitur |
| Bendahara | Pengelola uang jimpitan | Terima & konfirmasi setoran petugas, input setoran langsung, koreksi data, semua laporan |
| Petugas Ronda | **Satu akun per kelompok** (dipakai bersama anggota yang bertugas) | Input jimpitan saat bertugas, lihat riwayat sesi kelompoknya |
| Warga (Viewer) | Warga umum | Lihat data umum saja (rekap total, tanpa data per rumah) |

Satu orang bisa memiliki lebih dari satu role (misal Admin sekaligus Bendahara).

## 5. Fitur MVP (Milestone 1: jimpitan, 1 perumahan pilot)
| ID | Fitur | Role | Prioritas |
|---|---|---|---|
| F-01 | Login sederhana: pengurus pakai nomor HP + PIN, petugas pakai akun kelompok + PIN | Semua | P0 |
| F-02 | Master data rumah & periode penghunian: blok, nomor, penghuni, status aktif/kosong | Admin | P0 |
| F-03 | Kelompok ronda: 7 kelompok, anggota, hari tugas, periode jadwal (rotasi 3 bulanan) | Admin | P0 |
| F-04 | Input jimpitan oleh petugas (sesi pengambilan) | Petugas | P0 |
| F-05 | Serah terima sesi ke bendahara + deteksi selisih | Petugas, Bendahara | P0 |
| F-06 | Setoran langsung ke bendahara | Bendahara | P0 |
| F-07 | Perhitungan saldo & status per rumah | Sistem | P0 |
| F-08 | Dashboard bendahara | Bendahara | P0 |
| F-09 | Laporan bulanan & tahunan per penghuni + rekap perumahan, ekspor PDF/Excel | Bendahara, Admin | P0 |
| F-10 | Koreksi data dengan jejak audit | Bendahara | P0 |
| F-11 | Pengaturan: tarif harian + tanggal berlaku, saldo awal per rumah | Admin | P0 |
| F-12 | Halaman info kas untuk warga (link khusus perumahan) | Warga | P0 |
| F-13 | Mode offline + status kirim yang jelas (tersimpan di HP / terkirim ke server) | Petugas | P0 |
| F-14 | Rekap aktivitas per kelompok ronda | Bendahara, Admin | P1 |
| F-15a | Laporan harian ke grup WA: tombol "Kirim ke Grup WA" berisi ringkasan siap kirim | Petugas, Bendahara | P0 |
| F-15b | Laporan harian ke grup WA terkirim otomatis lewat WA gateway | Sistem | P1 |
| F-16 | Pencatatan pengeluaran kas jimpitan (kategori, nominal, keterangan, foto bukti) | Bendahara | P0 |
| F-17 | Rekap penggunaan dana per kategori pengeluaran (nominal & persentase) + catatan kebijakan alokasi | Bendahara, Admin | P0 |
| F-18 | Saldo awal (tanggal mulai pakai): saldo kas global + saldo per penghuni opsional | Admin, Bendahara | P0 |
| F-19 | Tutup buku bulanan (kunci data bulan yang sudah diverifikasi) | Bendahara | P0 |
| F-20 | Pinjaman antar kas: catat pinjaman, cicilan pengembalian, dan sisa utang | Bendahara | P0 |
| F-21 | Mode gelap opsional (default terang), bisa diubah per pengguna/HP | Semua | P1 |

## 6. User story & kriteria selesai

### F-02: Master data rumah
**Story:** Sebagai admin, saya ingin mendata 100 rumah beserta statusnya supaya hanya rumah berpenghuni yang dikenai kewajiban.
- [ ] Tambah/ubah rumah: blok, nomor, nama penghuni, no. HP (opsional).
- [ ] Status **aktif/kosong** dengan tanggal mulai dan selesai. Selama status kosong, kewajiban tidak dihitung.
- [ ] Riwayat status tersimpan; perubahan status tidak mengubah perhitungan hari-hari sebelumnya.
- [ ] **Ganti penghuni:** admin menutup periode penghunian lama (tanggal keluar) dan membuka periode baru. Saldo/tunggakan akhir penghuni lama tetap tercatat atas namanya dan bisa dilihat di riwayat. Penghuni baru mulai dari 0.
- [ ] Rumah bisa berstatus kosong di antara dua periode penghunian (jeda kontrakan).
- [ ] Import awal dari Excel/CSV.
- [ ] **Format kode rumah** dipilih admin di Pengaturan (T-68, permintaan pemilik 2026-11-12): *blok + nomor* (`A-07`, bawaan) atau *nomor saja* (`165`). Pada nomor saja, nomor tidak boleh kembar se-perumahan dan blok hanya untuk pengelompokan, sehingga blok bisa diganti tanpa mengubah kode rumah (dan stiker QR).

### F-03: Kelompok ronda
**Story:** Sebagai admin, saya ingin mengatur 7 kelompok beserta hari tugasnya supaya sistem tahu kelompok mana yang bertugas setiap malam.
- [ ] Setiap kelompok punya anggota dan hari tugas.
- [ ] Jadwal punya periode (misal Okt–Des). Saat rotasi, admin cukup membuat periode baru tanpa menghapus riwayat.
- [ ] Setiap kelompok punya **satu akun bersama** (nama kelompok + PIN). Admin bisa mengganti PIN, misalnya saat rotasi.
- [ ] Akun kelompok hanya bisa membuka sesi pada hari tugasnya. Admin/bendahara bisa membuka sesi pengganti jika ada tukar jadwal.

### F-04: Input jimpitan (sesi pengambilan)
**Story:** Sebagai petugas ronda, saya ingin mencatat nominal per rumah dengan cepat sambil keliling.
- [ ] Petugas membuka sesi untuk malam itu; sistem otomatis mengisi tanggal dan kelompok yang bertugas.
- [ ] Satu sesi per malam. Petugas lain di kelompok yang sama melanjutkan sesi yang sama, tidak membuat sesi baru.
- [ ] **Urutan pengambilan bebas.** Petugas bisa mulai dari rumah mana saja; tidak ada urutan rute wajib.
- [ ] Rumah tampil sebagai **kotak nomor yang dikelompokkan per blok**. Kotak yang belum dicek ditandai mencolok (garis kuning); yang sudah berisi nominalnya.
- [ ] **Pencarian** nomor rumah atau nama penghuni (misal ketik "7" atau "A7"), langsung memfilter kotak.
- [ ] **Scan stiker QR** (T-69, ditarik dari M2 atas permintaan pemilik 2026-11-12): tombol **Scan** di layar input membuka kamera di dalam aplikasi (jalan tanpa sinyal, ada tombol senter). Scan stiker di tabung jimpitan → panel nominal rumah itu terbuka → pilih nominal → kamera siap untuk rumah berikutnya. Scan dan ketuk mengisi catatan yang sama dan bisa dicampur; kotak rumah tetap ada sebagai cadangan. Stiker perumahan lain dan QR lain ditolak dengan pesan jelas.
- [ ] Admin mencetak **stiker QR** semua rumah atau per blok (PDF A4, 12 stiker per halaman). Isi QR = tautan + kode rumah + id perumahan (tanpa data pribadi); tetap berlaku bila alamat perumahan/domain berganti. Dibuka dengan kamera HP biasa, tautan membuka rumah itu di layar input (tetap wajib login kelompok).
- [ ] Filter **Semua / Belum / Sudah**. Tombol "Masih N rumah belum dicek" langsung membuka filter Belum, untuk menemukan rumah yang terlewat.
- [ ] Ketuk kotak → panel nominal: **Kosong (0) / 500 / 1.000 / 2.000 / 5.000 / Lainnya** (keypad). Satu ketuk langsung tersimpan dan panel tertutup.
- [ ] Rumah berstatus kosong (tidak berpenghuni) tampil redup dan tidak bisa diisi.
- [ ] Tampil progres (misal 63/98).
- [ ] Nominal bisa diubah selama sesi belum diserahkan.
- [ ] Saat membuka sesi, petugas mencentang **nama anggota yang hadir** malam itu. Karena akunnya dipakai bersama, inilah catatan siapa yang bertugas.
- [ ] Tanggal sesi mengikuti tanggal malam dimulainya ronda, meski input lewat tengah malam.
- [ ] Jika malam itu tidak ada ronda, bendahara/admin mencatat **"Tidak ada sesi"** beserta alasan (hujan, petugas berhalangan, dll.). Kewajiban rumah tetap berjalan; uang yang menumpuk di wadah akan terambil di sesi berikutnya dan otomatis menutup saldo.
- [ ] Dashboard menandai malam yang terlewat tanpa sesi maupun keterangan.
- [ ] **Sesi malam sebelumnya yang belum diserahkan** tetap bisa dilanjutkan dan diserahkan oleh kelompok pemiliknya (dari Riwayat Ronda). Layar "ronda malam ini" tetap hanya menampilkan malam ini. Sesi ini hanya bisa dilanjutkan selama belum dikonfirmasi bendahara.

### F-05: Serah terima ke bendahara
**Story:** Sebagai bendahara, saya ingin memastikan uang yang saya terima sama dengan catatan petugas.
- [ ] Sesi bisa diserahkan setelah semua rumah aktif tercatat. Rumah yang wadahnya kosong dicatat 0.
- [ ] Sistem menampilkan total catatan; bendahara memasukkan jumlah uang fisik yang diterima.
- [ ] Jika berbeda, selisih tercatat beserta keterangannya dan tampil di dashboard.
- [ ] Setelah dikonfirmasi bendahara, sesi terkunci. Perubahan hanya bisa lewat koreksi (F-10).
- [ ] **Penyerahan oleh bendahara** atas nama kelompok, bila petugas lupa atau tidak bisa menyerahkan. Syarat sama dengan petugas: daftar hadir terisi dan **semua rumah aktif sudah dicek**. Penyerahan ini tercatat di audit log dengan nama bendahara dan waktunya.
- [ ] **Penutupan paksa oleh admin** bila ronda tidak selesai: admin menutup sesi yang masih terbuka dengan alasan tertulis. Rumah yang belum dicek dihitung tidak bayar (nol). Sesi terkunci dan penutupan tercatat di audit log dengan nama admin, alasan, dan waktunya.

### F-06: Setoran langsung ke bendahara
**Story:** Sebagai bendahara, saya ingin mencatat warga yang setor langsung (misal titip sebelum mudik atau bayar rapel).
- [ ] Pilih rumah, isi nominal, tanggal, dan keterangan.
- [ ] Setoran langsung menambah saldo rumah, sama seperti setoran lewat petugas.

### F-07: Saldo & status per rumah
- [ ] Saldo dihitung sesuai rumus di bagian 3, memakai tarif yang berlaku per tanggal dan hanya hari aktif.
- [ ] Status rumah: **Lebih bayar** (saldo > 0), **Lunas** (= 0), **Menunggak** (< 0) beserta jumlahnya.
- [ ] Setiap hari tanpa setoran tergolong kosong tertutup saldo atau kosong menunggak.

### F-08: Dashboard bendahara
- [ ] Pemasukan hari ini, bulan ini, dan total kas jimpitan.
- [ ] Daftar rumah menunggak, diurutkan dari tunggakan terbesar.
- [ ] Status sesi malam ini (belum mulai / berjalan / menunggu serah terima / selesai) dan selisih yang belum diselesaikan.

### F-13: Mode offline & status kirim
**Story:** Sebagai petugas (termasuk yang kurang terbiasa dengan aplikasi), saya ingin yakin catatan saya sudah masuk.
- [ ] Setiap input langsung tersimpan di HP, sehingga tidak hilang meski sinyal putus, aplikasi tertutup, atau HP terkunci.
- [ ] Data terkirim ke server otomatis saat ada sinyal.
- [ ] Status selalu terlihat dengan bahasa sederhana dan warna:
  - 🟡 "Tersimpan di HP, menunggu sinyal"
  - 🟢 "Terkirim ke server"
- [ ] Setelah sesi diserahkan dan terkirim, tampil **layar konfirmasi besar** (centang hijau, total, jumlah rumah) yang tidak membingungkan.
- [ ] Jika masih ada data yang belum terkirim, aplikasi mencegah logout dan memberi peringatan jelas.

### F-15: Laporan harian ke grup WA
**Story:** Sebagai warga, saya ingin menerima laporan harian di grup perumahan, sekaligus sebagai bukti bahwa laporan petugas sudah masuk.
- [ ] Setelah sesi diserahkan, muncul tombol **"Kirim ke Grup WA"**. Tombol ini membuka WhatsApp dengan pesan yang sudah terisi; petugas tinggal memilih grup dan menekan kirim (F-15a).
- [ ] Isi pesan: tanggal, kelompok bertugas, nama petugas hadir, total terkumpul, jumlah rumah yang setor, status serah terima, dan saldo kas jimpitan.
- [ ] Pesan **tidak** memuat data per rumah (tunggakan bersifat pribadi).
- [ ] Format pesan bisa diatur admin.
- [ ] (F-15b, P1) Pesan terkirim otomatis ke grup lewat WA gateway pihak ketiga, tanpa perlu ditekan petugas.

### F-16: Pengeluaran kas jimpitan
**Story:** Sebagai bendahara, saya ingin mencatat penggunaan uang jimpitan (terutama pembangunan fasum) supaya saldo kas akurat dan transparan.
- [ ] Input pengeluaran: tanggal, kategori (Pembangunan fasum / Pengembalian pinjaman / Konsumsi ronda / Lainnya, bisa diatur), nominal, keterangan, dan foto nota (opsional).
- [ ] **Saldo kas = total pemasukan − total pengeluaran.** Ditampilkan di dashboard dan laporan.
- [ ] Laporan bulanan memuat pemasukan, pengeluaran per kategori, dan saldo kas.
- [ ] Pengeluaran yang sudah dicatat hanya bisa dikoreksi dengan jejak audit (F-10).

### F-17: Penggunaan dana per kategori
**Story:** Sebagai bendahara, saya ingin menunjukkan ke warga ke mana uang jimpitan dipakai (saat ini ±80% untuk fasum), tanpa mengunci aturan yang mungkin berubah.
- [ ] Alokasi **tidak** dipotong otomatis dari pemasukan. Penggunaan dana dibaca dari kategori pengeluaran.
- [ ] Laporan menampilkan total dan **persentase per kategori** per bulan dan per periode (misal: Pembangunan fasum 80%, Konsumsi ronda 15%, Lainnya 5%).
- [ ] Kategori bisa ditambah, diubah nama, atau dinonaktifkan oleh admin/bendahara.
- [ ] Ada kolom **catatan kebijakan** (misal "Mulai Okt 2026, ±80% jimpitan untuk pembangunan fasum sesuai rapat warga") yang ikut tampil di laporan, dengan riwayat perubahannya.

### F-18: Saldo awal
**Story:** Sebagai bendahara, saya ingin memulai aplikasi dari kondisi kas yang benar, meski catatan lama saya hanya global per perumahan.

Konteks: catatan bendahara saat ini **global per perumahan** (total kas), belum per rumah. Maka:
- [ ] Admin menetapkan **tanggal mulai pakai** (misal 1 Nov 2026). Kewajiban harian dihitung mulai tanggal ini.
- [ ] **Saldo kas awal** = saldo kas global dari catatan bendahara per tanggal tersebut. Riwayat kas lama bisa diringkas sebagai satu baris pembuka (opsional: import rekap pemasukan/pengeluaran bulanan lama untuk arsip).
- [ ] **Saldo per penghuni default 0** untuk semua rumah (mulai bersih), karena tidak ada data per rumah sebelumnya.
- [ ] Pengecualian opsional: bendahara bisa mengisi saldo awal untuk penghuni tertentu yang diketahui sudah titip/deposit (positif) atau disepakati menunggak (negatif), dengan keterangan.
- [ ] Saldo awal per penghuni **tidak** mengubah saldo kas (uangnya sudah termasuk di saldo kas global).
- [ ] Saldo awal hanya bisa diubah dengan jejak audit setelah tersimpan.

### F-20: Pinjaman antar kas
**Story:** Sebagai bendahara, saya ingin mencatat pinjaman kas jimpitan ke kas lain (misal untuk pembangunan gapura) beserta pengembaliannya, supaya warga tahu sisa utang kas.
- [ ] Catat pinjaman: pemberi pinjaman (misal Kas RT), tanggal, jumlah, keperluan (misal Pembangunan gapura), dan catatan.
- [ ] Jika uang pinjaman masuk ke kas jimpitan, tercatat sebagai **Masuk** (jenis: pinjaman). Jika dibayarkan langsung oleh kas lain, cukup dicatat sebagai utang tanpa mengubah saldo kas.
- [ ] Pengembalian dicatat sebagai **Keluar** dengan kategori "Pengembalian pinjaman" dan terhubung ke pinjamannya. Bisa dicicil.
- [ ] Sisa utang tampil di dashboard dan di ringkasan laporan kas bulanan ("Sisa pinjaman ke Kas RT: Rp ...").
- [ ] Pemasukan dari pinjaman dan pengembalian pinjaman **tidak dihitung** sebagai pemasukan jimpitan warga atau sebagai penggunaan dana di rekap persentase. Rekap penggunaan dana membaca **keperluan** pinjaman (misal gapura = fasum).
- [ ] (M2) Jika kas lain juga dikelola di Guyub, pinjaman dan pengembalian otomatis tercatat di kedua kas.

### F-12: Info kas untuk warga
**Story:** Sebagai warga, saya ingin melihat total kas jimpitan dan pemakaiannya tanpa harus bertanya ke bendahara.
- [ ] Halaman HP lewat **link khusus perumahan** yang dibagikan di grup WA (juga ditautkan di pesan laporan harian). Tanpa login; opsional dilindungi kode akses perumahan.
- [ ] Pilihan bulan (bulan berjalan & bulan-bulan yang sudah tutup buku).
- [ ] Isi: saldo kas, pemasukan, pengeluaran, jumlah malam ada setoran, **pemakaian dana per kategori** + catatan kebijakan, **sisa pinjaman**, laporan harian terakhir, tombol unduh laporan bulanan (PDF).
- [ ] **Tidak menampilkan data per rumah** (saldo, tunggakan, nama penghuni) di halaman umum, kecuali lewat cek rumah di bawah.
- [ ] **Cek rumah sendiri** (keputusan pemilik 2026-11-29): warga memilih nomor rumah lalu memasukkan **PIN rumah** (4–6 angka). Setelah PIN benar, halaman menampilkan saldo rumah itu, status (lebih bayar / lunas / menunggak), dan riwayat setoran rumah itu saja. HP yang sama mengingat PIN di browser (tidak perlu isi ulang). PIN dibuat dan diganti oleh bendahara/admin dari halaman admin, lalu diberikan ke penghuni lewat WA. PIN disimpan dalam bentuk hash; salah memasukkan PIN beberapa kali berturut-turut membuat sistem menunda percobaan sebentar.

### F-09: Laporan bulanan
- [ ] **Per rumah:** saldo awal bulan, total setor, total kewajiban, saldo akhir, jumlah hari setor, jumlah kosong tertutup saldo, jumlah kosong menunggak, dan rincian harian.
- [ ] **Rekap semua rumah:** satu baris per rumah dengan kolom di atas, plus total.
- [ ] **Rekap harian:** total per malam, kelompok yang bertugas, dan selisih.
- [ ] **Laporan tahunan per penghuni:** matriks 12 bulan (setor & saldo akhir tiap bulan) + total tahun.
- [ ] **Laporan kas perumahan (bulanan & tahunan):** saldo kas awal, pemasukan (via ronda & setor langsung), pengeluaran per kategori, saldo kas akhir.
- [ ] Format laporan kas bulanan **mengikuti format bendahara saat ini** (Tanggal · Keterangan · Masuk · Keluar · Saldo berjalan, ditutup ringkasan Saldo awal / Total masuk / Total keluar / Saldo akhir) agar familiar. Istilah memakai **Masuk/Keluar**, bukan Kredit/Debet, untuk menghindari salah tafsir.
- [ ] Malam tanpa sesi ronda tampil di laporan harian sebagai "Tidak ada setoran" beserta alasannya.
- [ ] Rekap dihitung dari transaksi, bukan diketik ulang. **Saldo awal bulan = saldo akhir bulan sebelumnya**, berlaku untuk penghuni maupun kas.
- [ ] Filter bulan/tahun dan blok; ekspor PDF dan Excel.

### F-19: Tutup buku bulanan
- [ ] Setelah semua sesi bulan itu diserahkan dan dicek, bendahara menekan **"Tutup Buku [Bulan]"**.
- [ ] Data bulan yang sudah ditutup terkunci. Perubahan hanya lewat koreksi dengan alasan & jejak audit, dan laporan bulan itu ditandai "direvisi".
- [ ] Laporan bulan yang sudah ditutup bisa dibagikan sebagai laporan resmi.

### F-10: Koreksi & audit
- [ ] Bendahara bisa mengoreksi nominal yang sudah dikunci dengan alasan wajib diisi.
- [ ] Setiap perubahan tercatat: siapa, kapan, nilai lama, nilai baru, dan alasan.

### F-11: Pengaturan
- [ ] Tarif harian dengan tanggal berlaku (riwayat tarif tersimpan).
- [ ] Tanggal mulai pakai & saldo awal (lihat F-18).
- [ ] Nama perumahan, logo, dan daftar nominal tombol cepat.
- [ ] Alamat perumahan di URL (slug) bisa diganti admin; alamat lama otomatis dialihkan ke alamat baru (ditambahkan 2026-10-09 atas permintaan pemilik).

## 7. Di luar scope Milestone 1
- Warga login dan cek saldo rumahnya sendiri (Milestone 2)
- Iuran kas bulanan dan iuran sampah (Milestone 2; struktur data disiapkan sejak M1)
- Pembayaran online (QRIS/transfer)
- Notifikasi WA ke warga per rumah (misal pengingat tunggakan)
- Kas ibu-ibu (dikelola terpisah)
- Pendaftaran perumahan mandiri dan billing langganan (Milestone 3)
- Aplikasi native Android/iOS (cukup web yang nyaman di HP, bisa "Add to Home Screen")

## 8. Roadmap
| Milestone | Isi |
|---|---|
| **M1: Pilot jimpitan** | Fitur F-01 s.d. F-21 di 1 perumahan |
| **M2: Iuran lengkap** | Modul iuran bulanan (kas, sampah) yang bisa diaktifkan/nonaktifkan admin, warga cek saldo sendiri, pengingat tunggakan via WA, stiker QR di pagar rumah (scan → langsung buka rumah) |
| **M3: Produk SaaS** | Multi-perumahan self-service, paket langganan, onboarding & import data |

## 9. Batasan & asumsi
- **Skala pilot:** 100 rumah, 7 kelompok ronda, ±10 anggota per kelompok (yang hadir biasanya 2–3 orang).
- **Perangkat:** petugas memakai HP sendiri, jadi tampilan dirancang mobile-first dan bisa dipakai satu tangan di malam hari (kontras tinggi, tombol besar).
- **Jadwal:** setiap kelompok bertugas di hari yang tetap; komposisi kelompok berotasi setiap 3 bulan.
- **Multi-tenant sejak awal:** semua data terikat ke perumahan (tenant), dan jenis iuran dimodelkan secara umum (nama, periode harian/bulanan, tarif) agar modul kas dan sampah tinggal diaktifkan di M2.
- **Satu malam = satu hari kewajiban.**
- Petugas menghitung uang **per rumah saat mengambil**, bukan mencampurnya dulu. Ini perubahan kebiasaan yang perlu disosialisasikan.

- **Akun petugas dipakai bersama per kelompok.** Konsekuensinya, sistem tidak tahu siapa persisnya yang menekan tombol. Ini diatasi dengan centang nama petugas hadir di setiap sesi.
- Sinyal di area perumahan umumnya aman. Mode offline tetap dibuat terutama untuk **kepastian bagi pengguna** (status kirim yang jelas).

## 10. Keputusan (dari kickoff)
- 2026-10-05: Saldo/tunggakan melekat pada **penghuni**. Saat pindah, saldo ditutup atas nama penghuni lama dan penghuni baru mulai dari 0.
- 2026-10-05: Kondisi "tidak bisa diambil" hampir tidak terjadi, jadi wadah kosong dicatat 0 tanpa status khusus.
- 2026-10-05: Pengeluaran jimpitan dicatat sejak M1, karena saat ini ±80% jimpitan dipakai untuk pembangunan fasum.
- 2026-10-05: Mode offline + status kirim jadi P0 demi kepastian bagi petugas lansia.
- 2026-10-05: Laporan harian dikirim ke grup WA perumahan. M1 lewat tombol kirim (tanpa biaya), otomatis via gateway di P1.
- 2026-10-05: Satu akun per kelompok ronda.
- 2026-10-05: Pengambilan jimpitan tidak berurutan. Input lewat kotak nomor per blok + pencarian + filter Belum/Sudah, bukan urutan rute.
- 2026-10-05: Stiker QR per rumah masuk Milestone 2.
- 2026-10-05: Mockup halaman Info Kas untuk Warga (F-12) ditambahkan: link khusus perumahan, hanya data total.
- 2026-10-05: Mockup design (petugas, bendahara, warga, admin, laporan kas, rekap penghuni) disetujui. Semua layar memakai tema terang; mode gelap opsional (F-21).
- 2026-10-05: Halaman info kas warga (F-12) naik ke P0.
- 2026-10-05: Stack: Laravel + Inertia/Vue + MySQL, dijalankan dengan FrankenPHP (Laravel Octane). Detail di ARCHITECTURE.md.
- 2026-10-05: Alokasi 80% fasum bukan aturan tetap. Penggunaan dana dibaca dari **kategori pengeluaran** + catatan kebijakan, tanpa pemotongan otomatis.
- 2026-10-05: Catatan bendahara saat ini global per perumahan. Saldo kas awal diambil dari catatan itu; saldo per penghuni mulai 0 di tanggal mulai pakai, kecuali kasus khusus yang diisi manual.
- 2026-10-05: Nama aplikasi: **Guyub**.
- 2026-10-05: Laporan kas Guyub mengikuti format laporan bendahara (contoh: Laporan Kas Jimpitan September 2026), dengan istilah Masuk/Keluar.
- 2026-10-05: "Pengembalian dana gapura" = pengembalian pinjaman kas jimpitan ke kas lain. Dicatat lewat fitur Pinjaman antar kas (F-20).
- 2026-10-05: Pinjaman gapura ke **kas ibu-ibu** sudah dikembalikan (Rp1.100.000, 25 Sep 2026); kas ibu-ibu dikelola terpisah dan **di luar scope** Guyub. Masih ada **utang Rp1.500.000 ke Kas Bapak-bapak** (keperluan: gapura) → menjadi saldo awal pinjaman F-20.
- 2026-10-05: Scope Guyub fokus ke kas yang dikelola bapak-bapak (jimpitan, lalu kas bapak-bapak/kas bulanan & sampah di M2).
- 2026-10-05: Data umum untuk warga = total pemasukan, pengeluaran per kategori, dan saldo kas. Data per rumah tidak ditampilkan.

## 11. Pertanyaan terbuka
- [ ] **Domain & merek Guyub:** cek ketersediaan sebelum branding final.
- [ ] **Tunggakan sebelum tanggal mulai pakai:** dianggap selesai (mulai bersih) atau ada yang perlu dicatat? Sebaiknya disepakati di rapat warga.
- [ ] **Arsip kas lama:** format bendahara sudah diterima (Excel, global per perumahan, kolom Tanggal/Keterangan/Kredit=masuk/Debet=keluar/Saldo). Perlu diimport sebagai arsip, atau cukup saldo akhir per tanggal mulai pakai?
- [ ] **WA otomatis (F-15b):** apakah bersedia memakai nomor WA khusus dan biaya gateway bulanan?
- [ ] **Target tanggal pilot.**
