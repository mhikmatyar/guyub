# DESIGN — Guyub Design System

> Semua UI WAJIB mengikuti dokumen ini dan mockup "Guyub — Mockup Jimpitan".

## 1. Karakter visual
- Kata kunci: **rukun, jelas, tenang.** Aplikasi warga, bukan aplikasi bank.
- Dipakai orang tua, malam hari, sambil berjalan → keterbacaan & tombol besar di atas segalanya.
- **Satu tema terang** untuk semua layar (petugas, bendahara, warga, admin): latar krem lembut, kartu putih, hijau tua sebagai warna utama. Tidak ada mode gelap.
- Dashboard admin: sidebar hijau tua, top bar putih, kartu angka berwarna (gradasi kalem, teks putih) dengan ikon.
- Hindari: gradien, emoji di UI, shadow tebal, ikon dekoratif, teks abu-abu tipis, angka tanpa pemisah ribuan.

## 2. Warna
### Mode siang (bendahara, admin, laporan)
| Token | Hex | Pemakaian |
|---|---|---|
| primary | #1F5C3F | Tombol utama, header tabel, kartu saldo |
| primary-soft | #E3F2E9 | Tab aktif, badge sukses latar |
| on-primary | #FFFFFF | Teks di atas primary |
| background | #F6F4EE | Latar halaman |
| surface | #FFFFFF | Kartu, panel |
| border | #E3DFD3 | Garis kartu / tabel (#D5D0C2 untuk input) |
| text | #17221B | Teks utama |
| muted | #5B665E | Teks sekunder (min. 4.5:1 di surface) |
| accent | #F2B544 | Tombol perhatian (teks #1A1200) |
| success | #17603D on #E3F2E9 | Lebih bayar, cocok, masuk |
| neutral | #3F4A43 on #ECEAE3 | Lunas, tidak berpenghuni |
| danger | #A11E14 on #FBE7E4 | Menunggak, selisih, keluar |
| warning-text | #9A5B00 | Sisa pinjaman |

### Layar petugas (memakai token mode siang)
| Elemen | Warna |
|---|---|
| Tombol utama & nominal terpilih | #1F5C3F, teks putih |
| Rumah **belum dicek** | latar #FFF6E0, garis #E0A030, teks "belum" #8A5300 |
| Rumah sudah tercatat | latar #E3F2E9, garis #8CC5A3, teks #17603D |
| Chip sinyal: terkirim | latar #E3F2E9, titik #1F7A4D |
| Chip sinyal: tersimpan di HP | latar #FFF1D6, garis #E0A030, teks #7A4A00, titik #D98E04 |
| Layar sukses / tombol WA | #1F7A4D, teks putih |

### Dashboard admin
| Elemen | Warna |
|---|---|
| Latar halaman | #EEF2EF |
| Sidebar | #10291F, teks #CFE0D5, item aktif #1F5C3F |
| Kartu angka (gradasi 135°, teks putih) | Saldo kas #23855A→#165C3A · Pemasukan #2B62B8→#1B4482 · Pengeluaran #B45309→#8F4207 · Tunggakan #B42318→#8E1B12 · Rumah #6247AD→#46307D · Pinjaman #0F7A74→#0B524E |
| Kotak "Perlu perhatian" | latar #FFF6F4, garis #F3C9C2 |
| Grafik batang | #2F8F5B; malam tanpa setoran #C9D1CB; sorot #F2B544 |

Aturan: warna tidak pernah dipakai sendirian (selalu ada label/ikon); gradasi dibuat gelap agar teks putih kontras ≥ 4.5:1; maksimal satu grafik utama per halaman.

### Mode gelap (opsional, F-21)
Default selalu terang. Bila pengguna memilih gelap:
| Token | Hex |
|---|---|
| background | #0F1A14 |
| surface | #18261E |
| border | #2C3D33 |
| text | #F2EFE6 |
| muted | #A9B5AC |
| primary (tombol) | #F2B544, teks #1A1200 |
| sudah tercatat | #A7E3C3 on #13261B |

## 3. Tipografi
- Font: **Plus Jakarta Sans** (400/500/600/700/800), satu keluarga untuk semua. Angka memakai `font-variant-numeric: tabular-nums`.
- Skala HP: angka besar 34–54px/800 · judul 22–28px/800 · tombol 17–26px/700–800 · body 15–16px · keterangan min. 13px.
- Skala laporan (cetak): judul 28–30px · tabel 13–14px · min. 12px.
- Bahasa: Indonesia, nada sopan dan sederhana. Uang: `Rp 1.250.000`. Saldo bertanda: `+3.000` / `−1.500` (pakai minus asli "−").
- Tanggal: `Senin, 5 Okt 2026` di UI; `05 Sep` di tabel laporan.

## 4. Spacing, radius, shadow
- Spacing dasar 4px; jarak antar kartu 12px; padding kartu 16–20px; tepi layar 16px.
- Radius: tombol besar 16–18px · kartu 20–22px · input 12–14px · chip/badge 999px · bottom sheet 26px (atas).
- Tanpa shadow; pemisahan dengan border & warna latar.

## 5. Komponen
- **Stack:** Tailwind CSS + komponen sendiri yang mengikuti token di atas (boleh shadcn/ui sebagai dasar, gaya diganti). Ikon: Lucide (stroke 2), atau SVG garis sederhana.
- **Target sentuh:** min. 44px; tombol aksi utama petugas 64px; tombol nominal 70px.
- **Tombol utama:** satu per layar, lebar penuh, di bawah. Tombol nonaktif = garis putus-putus + teks yang menjelaskan kenapa ("Masih 3 rumah belum dicek").
- **Kotak rumah (petugas):** grid 4 kolom per blok, tinggi 68px; belum = garis kuning + "belum"; sudah = hijau + nominal; tidak berpenghuni = garis putus-putus redup, tidak bisa diketuk.
- **Bottom sheet nominal:** label rumah besar + nama + status; 6 tombol (Kosong/500/1.000/2.000/5.000/Lainnya); "Lainnya" → keypad angka di sheet yang sama.
- **Chip status sinkron:** selalu tampil di top bar layar petugas.
- **Badge saldo:** Lebih bayar (success) · Lunas (neutral) · Menunggak (danger) · Tidak berpenghuni (neutral).
- **Form:** label di atas input, input tinggi 48–56px, pesan error/selisih sebagai kotak berwarna di bawah input, keterangan wajib muncul hanya saat dibutuhkan.
- **Tabel laporan:** header hijau primary, baris tipis, kolom angka rata kanan, baris tanpa setoran miring abu, baris keluar merah, kotak ringkasan + catatan + tanda tangan.
- **Empty / loading / error state:** wajib di setiap halaman data, dengan kalimat sederhana ("Belum ada pengeluaran bulan ini").
- **Bottom nav bendahara:** 4 tab (Beranda, Setoran, Kas, Warga), ikon + label.

## 6. Layout & responsif
- **Mobile-first.** Layar petugas & bendahara dirancang 360–430px; konten maks 480px di tengah pada layar lebar.
- Admin & laporan: responsif sampai desktop (konten maks 1100px); tabel lebar dibungkus `overflow-x: auto` di HP.
- Laporan bisa dicetak A4 (print stylesheet) dan diekspor PDF.
- PWA: bisa "Add to Home Screen", ikon Guyub, layar petugas tetap berfungsi offline.

## 7. Bahasa & copy
- Nada: sopan, singkat, tidak teknis. Hindari istilah "sync", "server error", "kredit/debet".
- Contoh: "Masuk", "Mulai Keliling", "Kirim Laporan & Serahkan", "Tersimpan di HP, menunggu sinyal", "Cocokkan ›", "Konfirmasi & Kunci Sesi", "Catat Pengeluaran".
- Data tunggakan per rumah tidak pernah muncul di pesan grup WA atau halaman warga.
