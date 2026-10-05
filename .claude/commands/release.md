---
description: Checklist pre-deploy dan update docs/DEPLOY.md
argument-hint: [staging | production]
---
Target: $ARGUMENTS (default: staging)

1. Jalankan `/qa` secara menyeluruh (atau cek hasil terakhirnya). Daftar bug yang belum selesai dan minta keputusan saya.
2. Pastikan build produksi sukses, tidak ada secret di kode, `.env.example` lengkap, dan migrasi DB aman.
3. Lengkapi `docs/DEPLOY.md`: env, langkah deploy, checklist pre/pasca-deploy, dan cara rollback sesuai stack/hosting.
4. Tampilkan checklist pre-deploy dengan status tiap item.
5. Update `docs/PROGRESS.md` dan sarankan tag versi (misal `v0.1.0`).
