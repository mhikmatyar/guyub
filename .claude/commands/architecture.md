---
description: Susun docs/ARCHITECTURE.md (stack, skema DB, folder, permission)
argument-hint: [preferensi stack/hosting opsional]
---
Preferensi: $ARGUMENTS

Baca `docs/PRD.md` dan `docs/FLOWS.md`. Jangan menulis kode aplikasi.

1. Usulkan tech stack yang sesuai skala, budget, dan hosting (beri 1 rekomendasi + alasan, sebutkan alternatif bila relevan). Tanyakan dulu jika preferensi saya belum jelas.
2. Rancang skema database lengkap: tabel, kolom, tipe, relasi, index penting, dan diagram ER mermaid. Pastikan semua data yang dibutuhkan FLOWS tertampung.
3. Tentukan struktur folder, matriks permission per role, dan integrasi pihak ketiga beserta env-nya.
4. Catat keputusan penting di bagian "Keputusan teknis penting".
5. Isi bagian "Perintah proyek" di `CLAUDE.md` sesuai stack yang dipilih.
6. Tutup dengan ringkasan dan sarankan lanjut ke `/plan`.
