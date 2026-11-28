# Guyub (versi Apps Script) — Paket Dokumen

Paket dokumen untuk membangun ulang **Guyub** (aplikasi jimpitan perumahan) sebagai **1 aplikasi untuk 1 perumahan**:
frontend Vue di Vercel + backend Google Apps Script + Google Sheets sebagai database.

> Berasal dari proyek Laravel `mhikmatyar/guyub` (PRD v1.0). Nomor fitur (F-xx) dan gaya dokumen dipertahankan supaya mudah dibandingkan.
> **Status: draf untuk disetujui.** Belum ada kode.

## Cara memakai paket ini
1. Buat repo baru (mis. `guyub-app`).
2. Salin **isi folder ini** ke root repo baru: `CLAUDE.md`, `README.md`, dan folder `docs/` (termasuk `docs/mockup-v2/`).
3. Buka sesi Claude Code di repo baru. `CLAUDE.md` akan terbaca otomatis.
4. Mulai dari `docs/TASKS.md` → **Fase 0 (pembuktian)**. Jangan lanjut ke Fase 1 sebelum keputusan go/no-go.

## Isi
| File | Fungsi |
|---|---|
| `CLAUDE.md` | Aturan kerja AI di repo baru |
| `docs/PRD.md` | Fitur, role, scope, kriteria selesai (inti dulu, sisanya fase berikutnya) |
| `docs/FLOWS.md` | Alur per role dan daftar halaman |
| `docs/DESIGN.md` | Aturan tampilan (token, komponen) |
| `docs/ARCHITECTURE.md` | Stack, skema Sheets, API, struktur repo, keamanan |
| `docs/TASKS.md` | Urutan kerja per fase |
| `docs/QA.md` | Test case = definisi "selesai" |
| `docs/PROGRESS.md` | Keputusan, asumsi, usulan, status |
| `docs/mockup-v2/` | Mockup visual (sumber kebenaran tampilan) |

## Perbedaan utama dari versi Laravel
- **Tanpa multi-tenant.** Satu spreadsheet = satu perumahan.
- **Tanpa server sendiri.** Tidak ada Docker, MySQL, atau home server.
- **Basis data = Google Sheets**, jadi integritas dijaga oleh kode (satu pintu tulis + audit), bukan oleh database.
- **Cakupan dipecah:** M1-Inti dulu, M1-Lanjutan menyusul (lihat PRD §5).
