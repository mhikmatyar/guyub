# FLOWS — Guyub (Apps Script)

> Sumber: PRD.md (2.0-gas) + mockup `docs/mockup-v2/`. Satu perumahan: URL tanpa slug.
> Bertanda **[L]** = M1-Lanjutan (belum dibangun di Inti).

## 1. Alur per role

### Petugas Ronda (akun kelompok, HP, malam hari)
```mermaid
flowchart TD
  A[Login: akun kelompok + PIN] --> B[Centang petugas hadir]
  B --> C[Input: kotak nomor rumah per blok]
  C -->|ketuk kotak / cari nomor| D[Panel nominal: Kosong/500/1.000/2.000/5.000/Lainnya]
  D -->|tersimpan di HP, panel tertutup| C
  C -->|semua rumah aktif tercatat| E[Serah terima: ringkasan]
  E --> F[Kirim laporan]
  F -->|online| G1[Terkirim ✓]
  F -->|offline| G2[Tersimpan di HP, sinkron nanti]
  G1 --> H[Kirim ke Grup WA]
  G2 --> H
```
Aturan:
- Akun kelompok hanya membuka sesi pada hari tugasnya. Satu sesi per malam; anggota lain melanjutkan sesi yang sama.
- Urutan pengambilan bebas. Rumah terlewat ditemukan lewat filter **Belum**.
- Setiap input langsung tersimpan di HP (offline-first) dan disinkron otomatis. Status sinkron selalu terlihat di kanan atas.
- Logout diblokir selama masih ada data belum terkirim.
- Tombol "Kirim ke Grup WA" baru aktif setelah laporan terkonfirmasi sampai ke server.

### Bendahara (HP)
```mermaid
flowchart TD
  A[Beranda] --> B[Setoran: cocokkan uang fisik]
  B -->|cocok| C[Konfirmasi & kunci sesi]
  B -->|selisih| B2[Isi keterangan wajib] --> C
  A --> D[Kas: daftar transaksi]
  D --> D2[Catat pengeluaran: kategori, nominal, keterangan]
  A --> E[Warga: saldo per penghuni]
  E --> E2[Detail penghuni: rincian harian]
  A --> G[Laporan bulanan: layar + ekspor Excel/CSV]
  D -.-> F[Tutup buku bulanan [L]]
```

### Admin perumahan (HP atau desktop)
1. Pengaturan awal: nama perumahan, format kode rumah, tarif harian + tanggal berlaku, tanggal mulai pakai.
2. Data rumah (import CSV) → periode penghunian → status aktif/kosong.
3. Kelompok ronda: kelompok, hari tugas, anggota, PIN, periode jadwal (rotasi 3 bulan).
4. Saldo awal: saldo kas, saldo per penghuni (opsional), catatan pinjaman berjalan (teks, sampai F-20 tersedia).
5. Akun pengurus (bendahara, admin) dan format pesan WA.

### Warga (viewer) **[L]**
Halaman tanpa login (opsional kode akses): total pemasukan, pengeluaran, saldo kas. Tanpa data per rumah.

## 2. Daftar halaman
Router frontend memakai mode history; Vercel mengarahkan semua path ke `index.html` (lihat ARCHITECTURE §9).

| Route | Halaman | Role | Isi utama | Aksi |
|---|---|---|---|---|
| `/login` | Login | Semua | Pilih akun kelompok / no. HP, PIN | Masuk |
| `/ronda` | Beranda petugas | Petugas | Sesi malam ini, riwayat sesi kelompok, antrean belum terkirim | Mulai / lanjut sesi |
| `/ronda/hadir` | Absensi petugas | Petugas | Daftar anggota kelompok | Centang, mulai keliling |
| `/ronda/input` | Input jimpitan | Petugas | Progres, cari, filter, kotak rumah per blok, status sinkron | Ketuk rumah → nominal |
| `/ronda/serah` | Serah terima | Petugas | Total, rumah setor/kosong, petugas | Kirim laporan |
| `/ronda/selesai` | Konfirmasi | Petugas | Status terkirim/tersimpan, pratinjau pesan WA | Kirim ke Grup WA, selesai |
| `/bendahara` | Beranda | Bendahara | Saldo kas, sesi malam ini, malam terlewat, perlu perhatian | Ke setoran / warga |
| `/bendahara/setoran` | Setoran | Bendahara | Catatan petugas, input uang fisik, selisih, setoran langsung | Konfirmasi & kunci, catat setoran langsung |
| `/bendahara/kas` | Kas | Bendahara | Transaksi bulan berjalan, form pengeluaran | Catat pengeluaran; tutup buku [L] |
| `/bendahara/warga` | Saldo penghuni | Bendahara, Admin | Filter, daftar rumah + status saldo | Buka detail |
| `/bendahara/warga/:id` | Detail penghuni | Bendahara, Admin | Saldo, statistik bulan, rincian harian, riwayat penghunian | Koreksi (audit) |
| `/laporan/kas/:bulan` | Laporan kas | Bendahara, Admin | Format buku kas bendahara | Ekspor Excel/CSV, salin ringkasan |
| `/laporan/penghuni/:bulan` | Rekap penghuni | Bendahara, Admin | Tabel per penghuni + total | Ekspor Excel/CSV |
| `/laporan/tahunan/:tahun` [L] | Rekap tahunan | Bendahara, Admin | Matriks 12 bulan | Ekspor |
| `/admin/*` | Pengaturan | Admin | Rumah, penghunian, kelompok, tarif, saldo awal, pengguna, pesan WA, format kode rumah | CRUD, import CSV |
| `/info` [L] | Data umum | Warga | Ringkasan kas | — |

## 3. Status & notifikasi
| Objek | Status | Pemicu | Notifikasi |
|---|---|---|---|
| Sesi ronda | belum mulai → berjalan → diserahkan → dikonfirmasi (terkunci) | Petugas buka sesi / kirim; bendahara konfirmasi | Pesan WA ke grup saat diserahkan (tombol) |
| Malam tanpa sesi | tanpa keterangan → ada keterangan | Tidak ada sesi sampai pagi; bendahara isi alasan | Tanda di dashboard bendahara |
| Catatan input | tersimpan di HP → terkirim ke server | Sinkronisasi | Indikator di layar petugas |
| Bulan [L] | berjalan → ditutup → (direvisi) | Bendahara tutup buku / koreksi | Label "direvisi" di laporan |
| Saldo penghuni | lebih bayar / lunas / menunggak | Dihitung dari transaksi | — |
| Koneksi API | normal → sibuk (kunci/kuota) → gagal | Respons server | Pesan sederhana + coba lagi otomatis |

## 4. Referensi
- Mockup interaktif: `docs/mockup-v2/guyub-mockup-v2.dc.html`; rincian per layar di `docs/mockup-v2/README.md` (P1–P6, B1–B5, W1, A1, L1).
- Format laporan kas: mengikuti laporan bendahara "Laporan Kas Jimpitan September 2026".
