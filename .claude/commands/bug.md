---
description: Catat, telusuri, dan perbaiki bug + tambah test regresi
argument-hint: <deskripsi bug / pesan error>
---
Bug: $ARGUMENTS

1. Catat di Bug log `docs/QA.md` (ID, tanggal, deskripsi).
2. Reproduksi dan cari akar penyebab. Jelaskan penyebabnya sebelum memperbaiki. Jangan menambal gejala.
3. Perbaiki dengan perubahan sekecil mungkin, tanpa mengubah perilaku fitur lain.
4. Tambah test case regresi di `docs/QA.md` (dan test otomatis bila ada) agar bug ini tidak muncul lagi.
5. Cek ulang test case fitur terkait yang mungkin terdampak.
6. Update Bug log (penyebab → fix), tambah catatan di `docs/PROGRESS.md`, dan sarankan pesan commit `fix: …`.
