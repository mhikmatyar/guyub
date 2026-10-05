---
description: Jalankan/cek seluruh test case di docs/QA.md dan laporkan
argument-hint: [ID fitur opsional, misal F-01]
---
Scope: $ARGUMENTS (jika kosong, semua fitur yang sudah dikerjakan)

1. Baca `docs/QA.md` dan kode terkait.
2. Untuk tiap test case: jalankan test otomatis bila ada; jika belum ada, periksa kode dengan teliti dan jelaskan langkah uji manual yang harus saya lakukan.
3. Jika stack mendukung dan belum ada, tawarkan membuat test otomatis (unit test untuk logika penting, Playwright/E2E untuk alur utama).
4. Periksa juga bagian Akses per role, Edge case, dan Keamanan dasar.
5. Update status di `docs/QA.md`. Catat setiap kegagalan sebagai bug di Bug log.
6. Laporkan tabel ringkas: lolos / gagal / perlu uji manual, lalu urutkan bug berdasarkan tingkat keparahan. Jangan langsung memperbaiki kecuali saya minta.
