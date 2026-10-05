# PROGRESS — Log Keputusan & Status

## Status saat ini
- Fase: Architecture selesai → berikutnya Plan
- Selesai: PRD v1.0, mockup (6 layar) disetujui, FLOWS.md, DESIGN.md, ARCHITECTURE.md, CLAUDE.md (konvensi & perintah), DEPLOY.md
- Berikutnya: TASKS.md + QA.md (/plan)
- Blocker: —

## Log
### 2026-10-05
- Kickoff selesai; PRD v1.0 (20 fitur M1). Nama aplikasi: Guyub.
- Keputusan utama: model saldo per penghuni; akun ronda per kelompok; offline-first; laporan WA lewat tombol; pengeluaran per kategori; pinjaman antar kas (sisa Rp1.500.000 ke Kas Bapak-bapak); laporan kas mengikuti format bendahara.
- Mockup disetujui: input petugas urutan bebas (kotak per blok + cari + filter Belum/Sudah).
- Tema: semua layar terang; mode gelap opsional (F-21). Halaman warga (F-12) jadi P0.
- Stack: Laravel + Inertia/Vue + MySQL + FrankenPHP/Octane; multi-tenant `tenant_id`; saldo di `occupancies`.
- Hosting pilot: laptop cadangan + Cloudflare Tunnel (DEPLOY.md).
- Usulan M2: stiker QR per rumah, warga cek saldo, kas bulanan & sampah.
