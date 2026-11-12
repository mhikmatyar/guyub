# FLOWS — Guyub M1 (Jimpitan)

> Sumber: PRD v1.0 + mockup yang disetujui (canvas "Guyub — Mockup Jimpitan").

## 1. Alur per role

### Petugas Ronda (akun kelompok, HP, malam hari)
```mermaid
flowchart TD
  A[Login: akun kelompok + PIN] --> B[Centang petugas hadir]
  B --> C[Input: kotak nomor rumah per blok]
  C -->|ketuk kotak / cari nomor| D[Panel nominal: Kosong/500/1.000/2.000/5.000/Lainnya]
  D -->|tersimpan, panel tertutup| C
  C -->|semua rumah aktif tercatat| E[Serah terima: ringkasan]
  E --> F[Kirim laporan]
  F -->|online| G1[Terkirim ✓]
  F -->|offline| G2[Tersimpan di HP, sinkron nanti]
  G1 --> H[Kirim ke Grup WA]
  G2 --> H
```
Aturan:
- Akun kelompok hanya bisa membuka sesi pada hari tugasnya. Satu sesi per malam; anggota lain melanjutkan sesi yang sama.
- Urutan pengambilan bebas. Rumah yang terlewat ditemukan lewat filter **Belum**.
- Setiap input langsung tersimpan di HP (offline-first) dan disinkron otomatis. Status sinkron selalu terlihat di kanan atas.
- Logout diblokir selama masih ada data yang belum terkirim.

### Bendahara (HP)
```mermaid
flowchart TD
  A[Beranda] --> B[Setoran: cocokkan uang fisik]
  B -->|cocok| C[Konfirmasi & kunci sesi]
  B -->|selisih| B2[Isi keterangan wajib] --> C
  A --> D[Kas: daftar transaksi]
  D --> D2[Catat pengeluaran: kategori, nominal, ket, foto]
  D2 -->|kategori Pengembalian pinjaman| D3[Sisa pinjaman berkurang]
  A --> E[Warga: saldo per penghuni]
  E --> E2[Detail penghuni: rincian harian]
  D --> F[Tutup buku bulanan]
  F --> G[Laporan kas & rekap penghuni: PDF/Excel]
```

### Admin perumahan (web, desktop atau HP)
1. Pengaturan awal: nama perumahan, tarif harian + tanggal berlaku, tanggal mulai pakai.
2. Data rumah (import Excel) → periode penghunian → status aktif/kosong.
3. Kelompok ronda: 7 kelompok, hari tugas, anggota, PIN, periode jadwal (rotasi 3 bulan).
4. Saldo awal: saldo kas, saldo per penghuni (opsional), pinjaman berjalan (Rp1.500.000 ke Kas Bapak-bapak).
5. Akun pengurus (bendahara, admin) & format pesan WA.

### Warga (viewer)
Halaman publik/terbatas: total pemasukan, pengeluaran per kategori, saldo kas, sisa pinjaman. Tanpa data per rumah.

## 2. Daftar halaman
| Route | Halaman | Role | Isi utama | Aksi |
|---|---|---|---|---|
| `/login` | Login | Semua | Pilih akun kelompok / no. HP, PIN | Masuk |
| `/ronda/hadir` | Absensi petugas | Petugas | Daftar anggota kelompok | Centang, mulai keliling |
| `/ronda/input` | Input jimpitan | Petugas | Progres, cari, tombol Scan, filter, kotak rumah per blok, status sinkron | Ketuk rumah atau scan stiker QR → nominal → (scan) kamera siap untuk rumah berikutnya; `?rumah=` dari stiker langsung membuka rumah itu |
| `/ronda/serah` | Serah terima | Petugas | Total, rumah setor/kosong, petugas | Kirim laporan |
| `/ronda/selesai` | Konfirmasi | Petugas | Status terkirim/tersimpan, pratinjau pesan WA | Kirim ke Grup WA, selesai |
| `/bendahara` | Beranda | Bendahara | Saldo kas, sesi malam ini, sisa pinjaman, perlu perhatian | Ke setoran / warga |
| `/bendahara/setoran` | Setoran | Bendahara | Catatan petugas, input uang fisik, selisih, setoran langsung | Konfirmasi & kunci, catat setoran langsung |
| `/bendahara/kas` | Kas | Bendahara | Transaksi bulan berjalan, form pengeluaran, tutup buku | Catat pengeluaran, tutup buku |
| `/bendahara/warga` | Saldo penghuni | Bendahara | Filter, daftar rumah + status saldo | Buka detail |
| `/bendahara/warga/:id` | Detail penghuni | Bendahara | Saldo, statistik bulan, rincian harian, riwayat penghunian | Koreksi (audit) |
| `/laporan/kas/:bulan` | Laporan kas | Bendahara, Admin | Format buku kas bendahara | Ekspor PDF/Excel, salin ringkasan |
| `/laporan/penghuni/:bulan` | Rekap penghuni | Bendahara, Admin | Tabel per penghuni + total | Ekspor PDF/Excel |
| `/laporan/tahunan/:tahun` | Rekap tahunan | Bendahara, Admin | Matriks 12 bulan | Ekspor |
| `/admin/*` | Pengaturan | Admin | Rumah, penghunian, kelompok, tarif, saldo awal, pengguna, pesan WA, format kode rumah | CRUD, import, cetak stiker QR (`/admin/rumah/stiker-qr`, PDF, ikut filter blok) |
| `/info` | Data umum | Warga | Ringkasan kas | — |

## 3. Status & notifikasi
| Objek | Status | Pemicu | Notifikasi |
|---|---|---|---|
| Sesi ronda | belum mulai → berjalan → diserahkan → dikonfirmasi (terkunci) | Petugas buka sesi / kirim; bendahara konfirmasi | Pesan WA ke grup saat diserahkan (tombol) |
| Malam tanpa sesi | tanpa keterangan → ada keterangan | Tidak ada sesi sampai pagi; bendahara isi alasan | Tanda di dashboard bendahara |
| Catatan input | tersimpan di HP → terkirim ke server | Sinkronisasi | Indikator di layar petugas |
| Bulan | berjalan → ditutup → (direvisi) | Bendahara tutup buku / koreksi | Label "direvisi" di laporan |
| Pinjaman | berjalan → lunas | Pengembalian mencapai nol | — |
| Saldo penghuni | lebih bayar / lunas / menunggak | Dihitung dari transaksi | — (pengingat WA di M2) |

## 4. Wireframe / referensi
- Mockup interaktif: Artifact canvas **Guyub — Mockup Jimpitan** (artboard: Petugas Ronda, Bendahara, Laporan Kas Bulanan, Rekap Iuran per Penghuni).
- Format laporan kas: mengikuti laporan bendahara "Laporan Kas Jimpitan September 2026".
