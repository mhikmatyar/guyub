# Guyub

Aplikasi iuran & jimpitan perumahan: petugas ronda mencatat jimpitan per rumah dari HP (bisa offline), bendahara mencocokkan setoran & mengelola kas, warga melihat ringkasan kas lewat link.

- **Status:** perencanaan selesai (PRD v1.0, design, architecture). Berikutnya: `/plan` → coding.
- **Stack:** Laravel + Inertia/Vue + Tailwind + MySQL, dijalankan dengan FrankenPHP (Octane). Pilot di homeserver via Cloudflare Tunnel.
- **Mockup interaktif:** https://claude.ai/artifact/J7nj3NgNbCMkhag5Vd672e (private; buka dengan akun pemilik)
- **Mulai di Claude Code:** `cd guyub && claude`, lalu: *"Baca CLAUDE.md dan semua file di docs/, lalu jalankan /plan."*

| Dokumen | Isi |
|---|---|
| [docs/PRD.md](docs/PRD.md) | Fitur, role, keputusan, roadmap |
| [docs/FLOWS.md](docs/FLOWS.md) | Alur per role & daftar halaman |
| [docs/DESIGN.md](docs/DESIGN.md) | Warna, tipografi, komponen |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Stack, skema DB, saldo, offline, permission |
| [docs/DEPLOY.md](docs/DEPLOY.md) | Dev lokal, homeserver + Cloudflare Tunnel, backup |
| [docs/MENYALAKAN-DI-LAPTOP.md](docs/MENYALAKAN-DI-LAPTOP.md) | Cara menyalakan/mematikan Guyub di laptop Windows + WSL |
| [docs/PROGRESS.md](docs/PROGRESS.md) | Status & log keputusan |

---

## Cara kerja (template vibe coding)

Template proyek untuk vibe coding (Claude Code, Cursor, Codex, dll.) dengan alur:
**Brief → PRD → Flow → Design → Architecture → Tasks → Build → QA → Deploy**

Semua konteks untuk AI ada di folder `/docs`. Aturan kerja AI ada di `CLAUDE.md`.

---

## 1. Pasang sekali di GitHub (jadikan template)

1. Buat repo baru di GitHub, misal `vibe-coding-template` (boleh private).
2. Upload/push semua file ini ke repo tersebut:
   ```bash
   git init
   git add .
   git commit -m "init: vibe coding template"
   git branch -M main
   git remote add origin https://github.com/<username>/vibe-coding-template.git
   git push -u origin main
   ```
3. Di GitHub buka **Settings → General → centang "Template repository"**.

Selesai. Repo ini sekarang bisa dipakai berulang.

## 2. Setiap mulai proyek baru

**Lewat GitHub:** buka repo template → klik **Use this template → Create a new repository** → beri nama proyek → clone.

**Lewat terminal (GitHub CLI):**
```bash
gh repo create nama-proyek --template <username>/vibe-coding-template --private --clone
cd nama-proyek
```

Lalu buka folder proyek di Claude Code dan jalankan alur di bawah.

## 3. Alur kerja (pakai slash command di Claude Code)

| Urutan | Command | Hasil |
|---|---|---|
| 1 | `/kickoff <ide singkat proyek>` | AI mewawancarai Anda, lalu mengisi `PRD.md` |
| 2 | `/design` | AI mengisi `FLOWS.md` + `DESIGN.md` (lampirkan wireframe/screenshot referensi bila ada) |
| 3 | `/architecture` | AI mengisi `ARCHITECTURE.md` (stack, skema DB, folder) |
| 4 | `/plan` | AI memecah pekerjaan ke `TASKS.md` + membuat test case di `QA.md` |
| 5 | `/next` | Kerjakan 1 task berikutnya (plan → kode → cek QA → update docs) |
| 6 | `/qa` | Jalankan/cek seluruh test case, update status di `QA.md` |
| 7 | `/bug <deskripsi>` | Catat bug, cari penyebab, perbaiki, tambah test regresi |
| 8 | `/release` | Checklist pre-deploy + update `DEPLOY.md` & `PROGRESS.md` |

Ulangi langkah 5–7 sampai semua task selesai. **Commit git setiap 1 task selesai.**

> Tool lain (Cursor, Codex, Windsurf): isi command ada di `.claude/commands/*.md` — copy-paste isinya sebagai prompt. `AGENTS.md` sudah diarahkan ke `CLAUDE.md`.

## 4. Struktur

```
CLAUDE.md               → aturan kerja AI (dibaca otomatis tiap sesi)
AGENTS.md               → pointer untuk Cursor/Codex/dll.
docs/
  PRD.md                → apa & kenapa (fitur, role, scope)
  FLOWS.md              → alur user per role + daftar halaman
  DESIGN.md             → design system (warna, font, komponen)
  ARCHITECTURE.md       → stack, skema DB, folder, integrasi
  TASKS.md              → checklist kerja berurutan
  QA.md                 → test case, edge case, bug log
  PROGRESS.md           → log keputusan & status sesi
  DEPLOY.md             → cara deploy & env
.claude/commands/       → slash command alur kerja
.github/                → template issue & pull request
```

## 5. Aturan emas

1. **Dokumen dulu, kode belakangan.** Minimal PRD + DESIGN + ARCHITECTURE terisi sebelum coding.
2. **Satu task per prompt.** Jangan minta "buatkan semua fitur".
3. **Commit setiap task selesai** → selalu ada titik aman untuk rollback.
4. **Test case dibuat sebelum fitur dikoding** → itu definisi "selesai".
5. **AI mulai ngaco? Buka sesi baru**, suruh baca ulang `/docs`.
6. **Dokumen adalah sumber kebenaran.** Ubah keputusan → ubah dokumennya juga.

## 6. Memperbarui template

Kalau menemukan aturan/pola baru yang berguna, perbarui di repo template ini (bukan hanya di proyek), supaya proyek berikutnya ikut membaik.
