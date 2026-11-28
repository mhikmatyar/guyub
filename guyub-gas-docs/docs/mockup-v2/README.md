# Handoff: Guyub — Modul 1 Jimpitan (UI v2 "simpel" + mode gelap)

## Overview
Guyub adalah aplikasi web mobile-first untuk mencatat iuran jimpitan perumahan. Petugas ronda mencatat nominal per rumah saat keliling, bendahara mencocokkan uang & mengelola kas, warga melihat info kas total (tanpa data per rumah), admin mengelola perumahan. Paket ini berisi desain final untuk Milestone 1 (pilot 1 perumahan, 100 rumah, 7 kelompok ronda).

Stack target (dari PRD): **Laravel + Inertia + Vue 3 + MySQL, Tailwind CSS**, FrankenPHP/Octane, PWA (Add to Home Screen, layar petugas jalan offline).

## About the Design Files
File di paket ini adalah **referensi desain berbentuk HTML** — prototipe yang menunjukkan tampilan & perilaku, **bukan kode produksi untuk disalin**. Tugasnya adalah **membangun ulang desain ini di codebase Laravel/Inertia/Vue** dengan komponen Vue + Tailwind sendiri.

- `Guyub Mockup v2 (offline).html` — buka langsung di browser (offline). Semua layar dalam satu kanvas; tombol "Mode gelap" di kanan atas.
- `Guyub Mockup Jimpitan v2.dc.html` (+ `support.js`) — sumber yang sama, mudah dibaca: markup + inline style + class logika di bagian bawah (data rumah, logika input P3).

## Fidelity
**High-fidelity.** Warna, tipografi, spacing, radius, copy, dan interaksi sudah final. Bangun ulang sedekat mungkin piksel-per-piksel. Angka contoh (saldo, transaksi) konsisten satu sama lain, tapi hanya data dummy.

---

## Design Tokens

Implementasikan sebagai **CSS custom properties** di `:root` dan `[data-theme="dark"]`, lalu petakan ke Tailwind (`theme.extend.colors.bg = 'var(--bg)'`, dst). Mode gelap = set `data-theme="dark"` di `<html>`; simpan pilihan per HP di `localStorage` (F-21). Default: terang.

| Token | Terang | Gelap | Pemakaian |
|---|---|---|---|
| `--bg` | #F4F5F2 | #0F1512 | Latar halaman / layar HP |
| `--surface` | #FFFFFF | #161E1A | Kartu, sheet, bottom nav, sidebar |
| `--surface-2` | #F0F2EE | #1C2520 | Segmented control, track progress, header tabel, avatar rumah |
| `--border` | #E4E7E1 | #26312B | Garis kartu & baris |
| `--border-strong` | #D3D8D0 | #34413A | Input, tombol sekunder, garis putus-putus |
| `--text` | #131A15 | #EDF1EC | Teks utama |
| `--muted` | #5F6A62 | #9DA9A1 | Teks sekunder, eyebrow |
| `--primary` | #1F6B47 | #4DBF85 | Tombol utama, centang, progress |
| `--on-primary` | #FFFFFF | #06170E | Teks di atas primary |
| `--primary-soft` | #E6F2EB | #173226 | Badge sukses, item nav aktif, chip "Terkirim" |
| `--primary-text` | #17603D | #7FD8A9 | Teks hijau (lebih bayar, masuk, aksen judul) |
| `--danger` | #B42318 | #F08A7E | Menunggak, selisih, keluar |
| `--danger-soft` | #FCECE9 | #3A1D19 | Latar kotak peringatan/badge danger |
| `--warn` | #9A5B00 | #F0B95A | Sisa pinjaman, chip "Tersimpan di HP" |
| `--warn-soft` | #FDF3E1 | #33270F | Latar warning |
| `--warn-border` | #EBC57A | #6B4F1C | Garis warning |
| `--todo-bg` / `--todo-border` / `--todo-text` | #FFF7E6 / #E6A93A / #8A5300 | #2C2410 / #C98F2A / #F3C66E | Kotak rumah "belum" |
| `--done-bg` / `--done-border` / `--done-text` | #EAF5EE / #A9D5BA / #17603D | #13261B / #2F6A4A / #A7E3C3 | Kotak rumah "sudah" |
| `--blue` / `--blue-soft` | #2459B8 / #E9F0FC | #8DB2F5 / #1A2640 | Ikon KPI pemasukan |
| `--violet` / `--violet-soft` | #5B3FB0 / #F0ECFB | #B9A6F2 / #251F3D | Ikon KPI rumah |
| `--teal` / `--teal-soft` | #0F6E68 / #E4F4F2 | #7CD3CB / #122D2B | Ikon KPI pinjaman |
| `--accent` / `--on-accent` | #F2B544 / #1A1200 | sama | Tombol perhatian ("Cocokkan ›"), batang tertinggi |
| `--overlay` | rgba(14,22,17,.45) | rgba(0,0,0,.6) | Backdrop bottom sheet |
| `--bar` / `--bar-none` | #2F8F5B / #D5DBD6 | #4DBF85 / #34413A | Grafik batang |
| `--wa` / `--on-wa` | #1F7A4D / #FFFFFF | #4DBF85 / #06170E | Tombol "Kirim ke Grup WA", lingkaran sukses |

Laporan cetak (L1) **selalu terang** (paksa `data-theme="light"`), header tabel `#1F5C3F` teks putih.

### Tipografi
- **Plus Jakarta Sans** 400/500/600/700/800 — semua UI. `font-variant-numeric: tabular-nums` global.
- **JetBrains Mono** 500/600 — hanya untuk *eyebrow* (label kecil kapital), delta pill, nominal di daftar transaksi, header tabel admin.
- Eyebrow: mono 12px (11px di sidebar/tabel), `letter-spacing: .16em`, uppercase, `--muted`.
- Judul layar HP: 26–30px / 800 / `letter-spacing: -0.03em`. Judul admin: 40px / 800 / -0.035em.
- Angka besar: 34–50px / 800 / -0.03em, dengan prefix "Rp" 14–18px / 600 / `--muted` / `vertical-align: ~1.2em` (seperti superscript).
- Tombol utama: 17–19px / 800. Body 15–16px. Keterangan min 13px.
- Satu kata/nama di judul diberi warna `--primary-text` (mis. "Selamat malam, **Bu Sari**").

### Spacing, radius, border
- Basis 4px. Tepi layar HP 16px; gap antar kartu 12px; padding kartu 16–22px.
- Radius: kartu 20px · tombol besar 18px · tombol nominal/kotak rumah 16px · input 14px · chip/badge 999px · bottom sheet 26px (atas) · frame admin 20px.
- **Tanpa shadow.** Pemisah = border 1px `--border`. Pemisah ringkasan di dalam kartu = `1px dashed --border-strong`.
- Target sentuh min 44px; tombol aksi utama 64px; tombol nominal 70px; kotak rumah 68px.

### Ikon
Garis sederhana gaya **Lucide** (stroke 2, 24px viewBox, ukuran 18–22px): `home`, `plus-circle`, `wallet`, `users`, `search`, `moon`/`sun`, `check`, `chevron-left/down/right`, `arrow-down-left`/`arrow-up-right`, `alert-circle`, `file-text`, `calendar`, `sliders-horizontal`, `arrow-left-right`, `download`. Gunakan paket `lucide-vue-next`.

---

## Screens / Views

Semua layar HP dirancang 390×844 (rentang 360–430px; di layar lebar konten maks 480px di tengah). Struktur umum layar HP: status bar → top bar (eyebrow + chip/aksi) → area konten scroll (`flex:1; overflow:auto`) → area tombol utama tetap di bawah (border-top) → bottom nav (khusus bendahara). **Catatan implementasi:** kartu di dalam kolom scroll flex harus `flex-shrink: 0` agar tidak terpotong.

### Petugas Ronda

**P1 — Masuk (F-01).** Logo "G" 46px (primary, radius 14) + "Guyub" + mono "griya asri · jimpitan". Eyebrow tanggal, judul 30px "Selamat malam. Masuk untuk *mulai ronda.*". Segmented 2 opsi (Petugas Ronda | Pengurus; aktif = surface + border). Select "Akun kelompok" 56px. PIN 6 kotak 58px (terisi = border 1.5px primary + titik 12px). Teks bantu "Lupa PIN? Hubungi admin perumahan." Tombol "Masuk" 64px. Pengurus: nomor HP + PIN.

**P2 — Buka sesi (F-04).** Top bar: eyebrow "KELOMPOK 3" + chip sinkron. Judul "Selasa, 6 Okt" + "98 rumah berpenghuni · 2 kosong". Kartu checklist anggota: header "Siapa yang hadir malam ini?", baris 56px dengan checkbox 28px (radius 8; tercentang = primary + ikon check putih; belum = border 1.5px, teks muted). Tombol "Mulai Keliling · N hadir". Tanggal sesi = tanggal malam dimulainya ronda. Akun kelompok hanya bisa buka sesi di hari tugasnya.

**P3 — Input per rumah (F-04, F-13) — interaktif di prototipe.**
- Top bar: eyebrow 2 baris "KELOMPOK 3 / SELASA · 6 OKT" + chip sinkron (selalu tampil):
  - Terkirim: `--primary-soft`, titik 8px `--primary`, teks `--primary-text` "Terkirim ke server".
  - Offline: `--warn-soft`, border `--warn-border`, titik `--accent`, teks `--warn` "Tersimpan di HP, menunggu sinyal".
- Kartu progres: "63/98" (36px/800, "/98" 20px muted) + pill mono "Rp 33.500"; progress bar 6px.
- Input cari 50px (filter langsung by nomor/nama, mis. "7" atau "A7").
- Segmented 3: "Semua" / "Belum N" / "Sudah N".
- Grid per blok: header "Blok A" + hitungan mono "12/17"; grid 4 kolom gap 8; kotak 68px radius 16:
  - Belum: `--todo-bg`, border 1.5px `--todo-border`, label 19px/800 + "belum" 12px `--todo-text`.
  - Sudah: `--done-bg`, border `--done-border`, label + nominal ("1.000" / "Kosong") `--done-text`.
  - Tak dihuni: border dashed `--border-strong`, opacity .6, "tak dihuni", tidak bisa diketuk.
- Empty state cari: "Tidak ada rumah yang cocok. Coba ketik nomor lain, misalnya "A7"."
- Tombol bawah: jika masih ada yang belum → tombol transparan border dashed `--todo-border` "Masih N rumah belum dicek ›" (klik = filter Belum). Jika semua tercatat → tombol primary "Kirim Laporan & Serahkan".
- **Bottom sheet nominal** (ketuk kotak): handle 40×4, label rumah (pill 72×60 primary-soft, 28px/800) + nama + status saldo ("Saldo +1.500 · Lebih bayar" / "Saldo 0 · Lunas" / "Saldo −2.000 · Menunggak") + bila sudah terisi "Tercatat Rp X · ketuk untuk ubah". Grid 3×2 tombol 70px: Kosong (Rp 0) / 500 / 1.000 / 2.000 / 5.000 / Lainnya. Terpilih = primary. **Satu ketuk langsung simpan & tutup.** "Lainnya" → keypad di sheet yang sama: display 64px, keypad 3×4 tombol 54px (1–9, 000, 0, Hapus), "‹ Kembali" + "Simpan". Ketuk backdrop = tutup.

**P5 — Serahkan (F-05).** Eyebrow "SERAH TERIMA", judul. Kartu total "Rp 61.500" (44px) + divider dashed + "98 dari 98 rumah tercatat". 3 kartu statistik (setor / wadah kosong / tak dihuni). Daftar per blok (nama · N setor · nominal). "Petugas hadir: …". Kotak warning "Setelah diserahkan, nominal tidak bisa diubah…". Tombol "Kirim Laporan & Serahkan" (aktif hanya jika semua rumah aktif tercatat).

**P6 — Terkirim (F-13, F-15a).** Lingkaran 96px primary-soft berisi lingkaran 68px `--wa` + check. Eyebrow, "Laporan sudah terkirim", nominal 50px `--primary-text`, "98 rumah tercatat · 74 setor". Kartu "PESAN GRUP WA" berisi pratinjau pesan. Tombol "Kirim ke Grup WA" (`--wa`) membuka `https://wa.me/?text=<urlencoded>`; tombol sekunder "Selesai". Pesan **tidak boleh** memuat data per rumah. Format pesan:
```
*Laporan Jimpitan Griya Asri*
Selasa, 6 Okt 2026 · Kelompok 3
Petugas: Pak Darto, Pak Yanto, Mas Fajar
Terkumpul: Rp 61.500 (74 rumah setor)
Serah terima: menunggu bendahara
Saldo kas jimpitan: Rp 3.049.500
Info kas: guyub.id/griya-asri
```

### Bendahara (bottom nav 4 tab: Beranda, Setoran, Kas, Warga — tinggi 78px, aktif = ikon dalam pill primary-soft + label 800 `--primary-text`)

**B1 — Beranda (F-08).** Header: eyebrow tanggal + "Selamat malam, **Bu Sari**" + tombol bulan/matahari 44px (toggle mode gelap). Kartu saldo kas (ikon wallet di chip primary-soft, delta pill "↗ +152.500", angka 40px, divider dashed, Masuk hari ini / Masuk Oktober). Kartu "SESI MALAM INI" + badge status (belum mulai / berjalan / menunggu serah terima / selesai), kelompok + total, tombol accent "Cocokkan ›". Kotak danger "Jumat, 2 Okt belum ada sesi maupun keterangan · Catat ›" (malam terlewat). Kartu "Tunggakan terbesar" (3 teratas, nominal mono danger, link "23 rumah ›"). Kartu sisa pinjaman (`--warn`).

**B2 — Cocokkan (F-05).** Kartu total catatan petugas + petugas hadir. Input "Uang fisik yang diterima" (focus = border 1.5px primary). Jika beda → kotak danger "Selisih −Rp 1.000 / Uang yang diterima kurang dari catatan." dan field "Keterangan selisih · wajib" muncul. Tombol "Konfirmasi & Kunci Sesi". Setelah dikunci, perubahan hanya lewat koreksi (F-10).

**B3 — Setor langsung (F-06).** Field Rumah (pilih rumah, tampil badge saldo saat ini), Nominal (+ chip cepat 5.000/10.000/15.000/30.000), Tanggal, Keterangan. Pratinjau di kotak primary-soft: "Saldo setelah setor +13.500 · Lebih bayar · Cukup untuk ±27 hari ke depan." (hari = saldo / tarif harian). Tombol "Simpan Setoran".

**B4 — Kas (F-16, F-17).** Eyebrow bulan + "Ganti bulan". Kartu saldo akhir + divider + Awal / Masuk / Keluar. Daftar transaksi (judul 15/700, sub tanggal 13 muted, nominal mono kanan: masuk `--primary-text` "+", keluar `--danger` "−"). Malam tanpa sesi = baris italic muted + sub danger "belum ada keterangan". Kartu "PENGGUNAAN DANA" (bar 6px per kategori + %). Tombol "Catat Pengeluaran".

**B5 — Warga / saldo per penghuni (F-07).** Cari + chip filter (Semua 98 [aktif = `--text` bg, `--bg` teks] / Menunggak 23 / Lebih 31 / Lunas 44; dengan titik warna). Baris: avatar rumah 48×42 (surface-2), nama, sub (setor terakhir / "N malam kosong menunggak"), badge saldo: Lebih bayar (primary-soft "+3.000") · Lunas (surface-2 muted) · Menunggak (danger-soft "−9.500") · Tak dihuni (border dashed, opacity .7). Chip filter wajib wrap.

### Warga

**W1 — Info kas (F-12).** Tanpa login, link khusus perumahan. Header logo kecil + "Griya Asri / info kas jimpitan". Eyebrow "SEPTEMBER 2026 · TUTUP BUKU" (pilihan bulan berjalan & bulan yang sudah tutup buku). Kartu saldo akhir + grid 2×2 (Pemasukan, Pengeluaran, Bayar pinjaman, Malam ada setoran). Kartu "DIPAKAI UNTUK APA" (bar per kategori + catatan kebijakan). Sisa pinjaman. Laporan harian terakhir. Tombol "Unduh Laporan (PDF)". Footer "Hanya total kas. Data per rumah tidak ditampilkan." **Jangan pernah** tampilkan nama/saldo per rumah.

### Admin (desktop, konten maks ~1100px; prototipe 1320px)

**A1 — Dashboard.** Sidebar 248px `--surface` + border kanan: logo, grup menu dengan eyebrow (UTAMA: Beranda, Sesi Ronda, Kelompok Ronda · KEUANGAN: Kas & Pengeluaran, Pinjaman antar kas, Laporan [badge "TUTUP" warn] · DATA: Rumah & Penghuni, Pengaturan), item 44px radius 12 + ikon 18px; aktif = primary-soft + `inset 3px 0 0 var(--primary)`; footer avatar user. Top bar 68px: breadcrumb "Griya Asri › Beranda", cari 280px, toggle tema 42px, avatar. Hero: eyebrow tanggal, "Selamat siang, **Pak Hadi**" 40px, kalimat ringkasan dengan angka penting dicetak tebal hijau, tombol "Ekspor" (sekunder) + "Catat Pengeluaran" (primary). Grid KPI 3×2 (gap 16): tiap kartu = chip ikon 38px berwarna lembut + label + delta pill mono, angka 38px, divider dashed, footnote dengan angka mono tebal. KPI: Saldo kas (primary), Masuk Oktober (blue), Keluar Oktober (warn), Total tunggakan (danger), Rumah berpenghuni (violet), Sisa pinjaman (teal). Baris 1.7fr/1fr: grafik batang pemasukan per malam (30 batang, gap 6, radius atas 5; tanpa sesi = `--bar-none` 8%; tertinggi = `--accent`; legend mono) + kartu "PERLU PERHATIAN" (titik warna + judul + sub). Tabel "REKAP KELOMPOK" (F-14): header mono uppercase di surface-2, kolom angka rata kanan, selisih danger.

### Laporan

**L1 — Laporan Kas Bulanan (F-09, F-17, F-19).** A4 (794px lebar @96dpi), padding 56, selalu terang, print stylesheet. Header: eyebrow perumahan, "Laporan Kas Jimpitan" 29px, periode, badge "Tutup buku · 1 Okt 2026". Tabel kolom **Tanggal · Keterangan · Masuk · Keluar · Saldo** (76px / 1fr / 96 / 96 / 104), header #1F5C3F putih, baris 13px, angka rata kanan, baris keluar merah #B42318, malam tanpa setoran italic abu, baris saldo awal tebal di #F4F5F2. Kotak Ringkasan (Saldo awal / Total masuk / Total keluar / Saldo akhir / Sisa pinjaman) + kotak Penggunaan dana (tanpa pinjaman, dengan %) + catatan kebijakan. Tanda tangan Bendahara & Ketua RT. Footer mono "dihitung otomatis dari transaksi · guyub". Pakai istilah **Masuk/Keluar**, bukan Kredit/Debet.

---

## Interactions & Behavior
- **Simpan instan (F-13):** setiap ketuk nominal → simpan ke IndexedDB dulu, chip berubah "Tersimpan di HP…", lalu antre kirim ke server; sukses → "Terkirim ke server". Gunakan service worker (PWA) + background sync / retry saat `online`.
- **Cegah logout** bila masih ada data belum terkirim (dialog peringatan jelas).
- **Satu sesi per malam per kelompok;** petugas lain di kelompok yang sama melanjutkan sesi yang sama (load dari server/IndexedDB).
- Nominal bisa diubah selama sesi belum diserahkan; setelah dikonfirmasi bendahara → sesi terkunci.
- Tombol nonaktif = garis putus-putus + teks alasan, bukan abu-abu tanpa penjelasan.
- Transisi: sheet slide-up ~200ms ease-out; backdrop fade. Pergantian tema: `transition: background .2s`.
- Empty/loading/error state wajib di setiap halaman data, kalimat sederhana (mis. "Belum ada pengeluaran bulan ini").
- Bahasa: Indonesia, sopan, tidak teknis (hindari "sync", "server error", "kredit/debet"). Uang "Rp 1.250.000"; saldo bertanda "+3.000 / −1.500" (pakai minus asli "−", U+2212). Tanggal UI "Selasa, 6 Okt 2026"; tabel laporan "05 Sep".

## State Management (P3 — layar paling kritis)
- `session`: { date, groupId, attendees[], status: 'open'|'submitted'|'locked' }
- `entries`: Map<houseId, amount|undefined> (0 = wadah kosong)
- `syncState`: 'synced' | 'pending' (dihitung dari antrean IndexedDB)
- UI: `filter` ('semua'|'belum'|'sudah'), `query`, `sheetHouseId|null`, `keypadMode`, `keypadValue`
- Turunan: `doneCount`, `total` (rumah aktif), `remaining`, `sumAmount`, rumah per blok terfilter.
- Saldo per rumah (F-07) dihitung server: `saldo = saldo_awal + Σsetoran − Σ(tarif_harian berlaku × hari aktif)`; status Lebih bayar (>0) / Lunas (=0) / Menunggak (<0). Lihat logika demo di class `Component` pada file `.dc.html`.

## Assets
Tidak ada gambar/raster. Logo = kotak hijau berisi huruf "G" (placeholder sampai branding final). Ikon = Lucide. Font = Google Fonts (Plus Jakarta Sans, JetBrains Mono).

## Files
- `Guyub Mockup v2 (offline).html` — prototipe lengkap, buka di browser.
- `Guyub Mockup Jimpitan v2.dc.html` + `support.js` — sumber yang bisa dibaca (inline style = nilai pasti).
- Kode layar di file sumber ditandai komentar `<!-- P1 -->`, `<!-- B1 -->`, `<!-- A1 -->`, dst. dan atribut `data-screen-label`.

## Saran urutan implementasi di Claude Code
1. Setup token CSS + Tailwind config + font + toggle tema (composable `useTheme`).
2. Komponen dasar Vue: `AppCard`, `Eyebrow`, `MoneyBig`, `SyncChip`, `StatusBadge`, `BottomSheet`, `PrimaryButton` (incl. varian dashed-disabled), `BottomNav`, `AdminSidebar`, `KpiCard`.
3. Layar petugas P1→P6 + offline (IndexedDB + service worker).
4. Bendahara B1→B5, lalu Warga W1, Admin A1, Laporan L1 (print CSS + ekspor PDF/Excel).
