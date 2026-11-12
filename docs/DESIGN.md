# DESIGN — Guyub Design System

> Semua UI WAJIB mengikuti dokumen ini dan mockup "Guyub — Mockup Jimpitan".

## 1. Karakter visual
- Kata kunci: **rukun, jelas, tenang.** Aplikasi warga, bukan aplikasi bank.
- Dipakai orang tua, malam hari, sambil berjalan → keterbacaan & tombol besar di atas segalanya.
- **Tema terang sebagai bawaan, mode gelap opsional** per HP (F-21): kartu putih bersih, label kecil huruf kapital, angka besar, dan warna hanya untuk status.
- Dashboard admin (mockup v2 A1): sidebar terang 248px (`--surface` + garis kanan) dengan menu berkelompok (Utama · Keuangan · Data), item aktif `--primary-soft` + garis kiri `--primary`; top bar 68px berisi jejak halaman, tombol tema, dan tombol keluar; kartu angka putih dengan chip ikon berwarna lembut. Di HP menu menjadi strip mendatar.
- Hindari: gradien, emoji di UI, shadow tebal, ikon dekoratif, teks abu-abu tipis, angka tanpa pemisah ribuan.

## 2. Warna (design tokens v2)

> **Sumber kebenaran tampilan: `docs/mockup-v2/README.md`** (handoff desain v2 "simpel" + mode gelap, 2026-10-07) dan
> `docs/mockup-v2/guyub-mockup-v2.dc.html` (inline style = nilai pasti). Bagian ini meringkasnya; bila berbeda, README mockup yang berlaku.

Token hidup sebagai **CSS custom property** di `:root` (terang) dan `[data-theme="dark"]` (gelap) di `resources/css/app.css`,
lalu dipetakan ke kelas Tailwind lewat `@theme inline`. Mode gelap = `data-theme="dark"` di `<html>` (lihat §7 ARCHITECTURE dan `resources/js/lib/theme.js`).
Default: terang. Laporan cetak selalu terang (`data-theme="light"`).

| Token | Terang | Gelap | Kelas Tailwind | Pemakaian |
|---|---|---|---|---|
| `--bg` | #F4F5F2 | #0F1512 | `bg-bg` | Latar halaman / layar HP |
| `--surface` | #FFFFFF | #161E1A | `bg-surface` | Kartu, sheet, bottom nav, sidebar |
| `--surface-2` | #F0F2EE | #1C2520 | `bg-surface-2` | Segmented control, track progress, header tabel |
| `--border` | #E4E7E1 | #26312B | `border-line` | Garis kartu & baris |
| `--border-strong` | #D3D8D0 | #34413A | `border-line-strong` | Input, tombol sekunder, garis putus-putus |
| `--text` | #131A15 | #EDF1EC | `text-ink` | Teks utama |
| `--muted` | #5F6A62 | #9DA9A1 | `text-muted` | Teks sekunder, eyebrow |
| `--primary` / `--on-primary` | #1F6B47 / #FFFFFF | #4DBF85 / #06170E | `bg-primary` `text-on-primary` | Tombol utama, centang, progress |
| `--primary-soft` / `--primary-text` | #E6F2EB / #17603D | #173226 / #7FD8A9 | `bg-primary-soft` `text-primary-text` | Badge sukses, chip "Terkirim", teks hijau |
| `--danger` / `--danger-soft` | #B42318 / #FCECE9 | #F08A7E / #3A1D19 | `text-danger` `bg-danger-soft` | Menunggak, selisih, keluar |
| `--warn` / `--warn-soft` / `--warn-border` | #9A5B00 / #FDF3E1 / #EBC57A | #F0B95A / #33270F / #6B4F1C | `text-warn` `bg-warn-soft` `border-warn-line` | Sisa pinjaman, chip "Tersimpan di HP", kotak peringatan |
| `--todo-bg` / `-border` / `-text` | #FFF7E6 / #E6A93A / #8A5300 | #2C2410 / #C98F2A / #F3C66E | `bg-todo` `border-todo-line` `text-todo-text` | Kotak rumah "belum" |
| `--done-bg` / `-border` / `-text` | #EAF5EE / #A9D5BA / #17603D | #13261B / #2F6A4A / #A7E3C3 | `bg-done` `border-done-line` `text-done-text` | Kotak rumah "sudah" |
| `--blue` `--violet` `--teal` (+ `-soft`) | lihat README mockup | | `text-blue` `bg-blue-soft` … | Ikon KPI admin |
| `--accent` / `--on-accent` | #F2B544 / #1A1200 | sama | `bg-accent` `text-on-accent` | Tombol perhatian, titik chip offline |
| `--overlay` | rgba(14,22,17,.45) | rgba(0,0,0,.6) | `bg-overlay` | Backdrop bottom sheet |
| `--bar` / `--bar-none` | #2F8F5B / #D5DBD6 | #4DBF85 / #34413A | `bg-bar` `bg-bar-none` | Grafik batang |
| `--wa` / `--on-wa` | #1F7A4D / #FFFFFF | #4DBF85 / #06170E | `bg-wa` `text-on-wa` | Tombol "Kirim ke Grup WA", lingkaran sukses |

Nama kelas dari desain v1 (`bg-background`, `bg-surface-soft`, `text-success`, `bg-pending-soft`, `bg-online`, `bg-table-head`, …) tetap ada sebagai **alias** ke token v2,
supaya halaman yang belum dibangun ulang ikut berganti tema. Halaman baru memakai nama v2. Sidebar admin v1 (hijau tua) sudah diganti sidebar terang mockup A1 (T-63).

## 3. Tipografi
- **Plus Jakarta Sans** 400/500/600/700/800 untuk semua UI; `font-variant-numeric: tabular-nums` global.
- **JetBrains Mono** 500/600 (`font-mono`) hanya untuk *eyebrow*, pill angka, nominal di daftar transaksi, dan header tabel admin.
- Eyebrow: mono 12px (11px di sidebar/tabel), `letter-spacing: .16em`, kapital, `--muted` → komponen `Eyebrow`.
- Judul layar HP 26–30px / 800 / `-0.03em`; judul admin 40px / 800.
- Angka besar 34–50px / 800 / `-0.03em` dengan awalan "Rp" kecil terangkat → komponen `MoneyBig`.
- Tombol utama 17–19px / 800. Body 15–16px. Keterangan min. 13px.
- Satu kata/nama di judul diberi warna `--primary-text`.
- Format: uang `Rp 1.250.000`; saldo bertanda `+3.000` / `−1.500` (minus asli U+2212); tanggal UI `Selasa, 6 Okt 2026`; tabel laporan `05 Sep`.

## 4. Spacing, radius, border
- Basis 4px. Tepi layar HP 16px; gap antar kartu 12px; padding kartu 16–22px.
- Radius: kartu 20px · tombol besar 18px · tombol nominal & kotak rumah 16px · input 14px · chip/badge 999px · bottom sheet 26px (atas).
- **Tanpa shadow.** Pemisah = border 1px `--border`; pemisah ringkasan di dalam kartu = `1px dashed --border-strong`.
- Target sentuh min. 44px; tombol aksi utama 64px; tombol nominal 70px; kotak rumah 96px (layar input) / 68px (riwayat, baca saja).

## 5. Komponen
- **Stack:** Tailwind CSS + komponen Vue sendiri. Ikon: `lucide-vue-next` (stroke 2, 18–22px).
- **Kerangka layar HP** (`Layouts/PhoneScreen`): top bar → konten yang bisa digulir → tombol utama tetap di bawah (border-top); lebar maks 480px.
- **Komponen dasar:** `AppCard`, `AppButton` (primary / secondary / accent / whatsapp / danger / todo; nonaktif = garis putus-putus + teks alasan), `AppInput`, `AppBadge`, `BalanceBadge`, `Eyebrow`, `MoneyBig`, `SyncChip`, `SegmentedControl`, `PinInput`, `BottomSheet`, `ThemeToggle`, `EmptyState`.
- **Tombol utama:** satu per layar, lebar penuh, di bawah. Tombol nonaktif menjelaskan kenapa ("Masih 3 rumah belum dicek").
- **Kotak rumah (petugas, layar input):** grid **3 kolom** per blok, tinggi 96px, isi: nomor rumah (19px tebal), **nama penghuni** (12,5px, maks. 2 baris lalu dipotong "…"; nama lengkap di panel nominal), status. Belum = `todo` + "belum"; sudah = `done` + nominal ("1.000" / "Kosong"); tak dihuni = garis putus-putus redup tanpa nama, tidak bisa diketuk. (T-65, permintaan pemilik 2026-11-12: petugas yang belum hafal rumah warga.) Riwayat sesi (baca saja) tetap 4 kolom tanpa nama.
- **Scan stiker QR (T-69):** tombol **Scan** (primary, ikon garis scan, 50px) di samping kolom cari, hanya saat sesi masih bisa diisi. Kamera layar penuh latar hitam: judul + tombol tutup di atas, video di tengah dengan bingkai area scan, di bawah pesan status (mis. "Rumah 165 tercatat Rp 500. Scan rumah berikutnya.") lalu tombol **Senter** (bila HP mendukung) dan **Ketuk kotak saja** (putih). Kamera gagal dibuka → kotak pesan putih di tengah, petugas kembali ke kotak rumah.
- **Stiker QR (PDF):** A4, 3 × 4 stiker per halaman dengan garis potong putus-putus; tiap stiker: QR 44 mm, kode rumah 26px tebal, nama perumahan kecil, "Jimpitan · scan dengan aplikasi Guyub". Tanpa nama penghuni.
- **Bottom sheet nominal:** pegangan 40×4, label rumah (pill primary-soft) + nama; grid 3 kolom tombol 70px (Kosong / nominal cepat / Lainnya); "Lainnya" → keypad di sheet yang sama. Geser naik ~200ms.
- **Chip status kirim** (`SyncChip`): selalu tampil di top bar layar petugas.
- **Badge saldo:** Lebih bayar · Lunas · Menunggak · Tak dihuni.
- **Form:** label di atas input, input 48–56px, pesan error sebagai kotak berwarna di bawah input.
- **Empty / loading / error state:** wajib di setiap halaman data, dengan kalimat sederhana.
- Rincian per layar (P1–P6, B1–B5, W1, A1, L1): lihat `docs/mockup-v2/README.md`.

## 6. Layout & responsif
- **Mobile-first.** Layar petugas & bendahara dirancang 360–430px; konten maks 480px di tengah pada layar lebar.
- Admin & laporan: responsif sampai desktop (konten maks 1100px); tabel lebar dibungkus `overflow-x: auto` di HP.
- Laporan bisa dicetak A4 (print stylesheet) dan diekspor PDF.
- PWA: bisa "Add to Home Screen", ikon Guyub, layar petugas tetap berfungsi offline.

## 7. Bahasa & copy
- Nada: sopan, singkat, tidak teknis. Hindari istilah "sync", "server error", "kredit/debet".
- Contoh: "Masuk", "Mulai Keliling", "Kirim Laporan & Serahkan", "Tersimpan di HP, menunggu sinyal", "Cocokkan ›", "Konfirmasi & Kunci Sesi", "Catat Pengeluaran".
- Data tunggakan per rumah tidak pernah muncul di pesan grup WA atau halaman warga.
