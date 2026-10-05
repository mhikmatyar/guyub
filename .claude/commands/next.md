---
description: Kerjakan satu task berikutnya dari docs/TASKS.md
argument-hint: [ID task opsional, misal T-06]
---
Task: $ARGUMENTS (jika kosong, ambil task pertama yang belum dicentang di `docs/TASKS.md`)

1. Baca `CLAUDE.md`, `docs/PROGRESS.md`, task tersebut, serta bagian terkait di PRD, FLOWS, DESIGN, ARCHITECTURE, dan QA.
2. Tulis rencana singkat: file yang dibuat/diubah, pendekatan, dan risiko. Jika task terlalu besar, usulkan pecahannya dulu.
3. Implementasikan HANYA task ini. Ikuti DESIGN.md untuk UI dan ARCHITECTURE.md untuk data.
4. Verifikasi: jalankan build/test/dev server bila memungkinkan, lalu cek setiap test case terkait di `docs/QA.md` dan update statusnya (✅/❌).
5. Jika ada yang gagal, perbaiki dulu. Jangan tandai selesai jika masih ❌.
6. Centang task di `docs/TASKS.md`, tambah log di `docs/PROGRESS.md` (selesai, keputusan, masalah).
7. Laporkan ringkas: apa yang dibuat, hasil QA, cara saya mengeceknya manual, dan saran pesan commit.
