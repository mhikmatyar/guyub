# QA — Test Case, Edge Case & Bug Log

> Status: ⬜ belum dites · ✅ lolos · ❌ gagal
> Test case ditulis SEBELUM fitur dikoding. Setiap bug yang diperbaiki → tambah test case regresi.

## 1. Test case per fitur

### F-01 — <Nama fitur>
| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| F01-01 | Jalur normal | ... | ... | ⬜ |
| F01-02 | Field wajib kosong | ... | Muncul pesan error, data tidak tersimpan | ⬜ |
| F01-03 | Data duplikat | ... | Ditolak, tidak dobel | ⬜ |

## 2. Akses per role
| ID | Skenario | Hasil yang diharapkan | Status |
|---|---|---|---|
| ROLE-01 | User buka URL admin langsung | Ditolak / redirect | ⬜ |
| ROLE-02 | Belum login buka halaman privat | Redirect ke login | ⬜ |
| ROLE-03 | User A akses data user B lewat ID di URL | Ditolak | ⬜ |

## 3. Edge case umum
- [ ] Input kosong, sangat panjang, karakter khusus / emoji
- [ ] Angka negatif, nol, desimal
- [ ] Upload file terlalu besar / format salah
- [ ] Klik submit berkali-kali (tidak boleh dobel)
- [ ] Refresh / back di tengah proses
- [ ] Koneksi lambat
- [ ] Tampilan mobile (360px) & desktop
- [ ] Data kosong (empty state) & data sangat banyak (pagination)

## 4. Keamanan dasar
- [ ] Validasi input di server
- [ ] Permission dicek di setiap endpoint, bukan hanya di UI
- [ ] Password di-hash, tidak pernah dikirim/ditampilkan
- [ ] `.env` tidak ter-commit, secret tidak ada di kode frontend
- [ ] Upload file dibatasi tipe & ukuran
- [ ] Rate limit di login / form publik (bila perlu)

## 5. Performa / beban (bila relevan)
- [ ] Target: ... pengguna bersamaan / ... data
- [ ] Halaman utama load < 3 detik
- [ ] Query berat sudah di-index

## 6. Bug log
<!-- Format: - [ ] BUG-XX (YYYY-MM-DD): deskripsi → penyebab → fix → test regresi -->
- [ ] BUG-01 (YYYY-MM-DD): ...
