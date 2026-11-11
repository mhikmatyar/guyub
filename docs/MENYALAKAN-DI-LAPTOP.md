# Menyalakan Guyub di Laptop (Windows + WSL)

Catatan singkat untuk laptop kerja Windows. Laptop ini **tidak punya** PHP, Composer, atau Docker Desktop. Docker berjalan **di dalam WSL** (distro `Ubuntu-22.04`) dan **tidak menyala otomatis**, jadi setiap habis restart laptop perlu dinyalakan lagi.

Semua perintah di bawah diketik di **PowerShell** biasa (tidak perlu Run as Administrator).

---

## 1. Nyalakan Docker di WSL

```powershell
wsl -d Ubuntu-22.04 -u root -- service docker start
```

Hasilnya harus `* Starting Docker: docker ...done.`

## 2. Jalankan container Guyub

```powershell
wsl -d Ubuntu-22.04 -u root -- sh -c "cd /mnt/c/Users/mhikm/guyub && docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d"
```

> Kalau berhenti dengan pesan **mysql unhealthy**, tunggu 1–2 menit lalu jalankan perintah ini sekali lagi. MySQL lambat menyala di laptop ini (pertama kali bisa sampai ±5 menit).

## 3. Buka di browser

**http://localhost:8000/griya-demo/login**

---

## Cek status

```powershell
wsl -d Ubuntu-22.04 -u root -- sh -c "cd /mnt/c/Users/mhikm/guyub && docker compose -f docker-compose.yml -f docker-compose.dev.yml ps"
```

Normalnya ada 4 container: `app` dan `mysql` berstatus **healthy**, `scheduler` dan `worker` berstatus **Up**.

## Mematikan (hemat RAM)

```powershell
wsl -d Ubuntu-22.04 -u root -- sh -c "cd /mnt/c/Users/mhikm/guyub && docker compose -f docker-compose.yml -f docker-compose.dev.yml down"
```

Data database tetap aman, tidak ikut terhapus.

## Menjalankan perintah PHP / artisan

Awali dengan `exec -T app`, contoh:

```powershell
wsl -d Ubuntu-22.04 -u root -- sh -c "cd /mnt/c/Users/mhikm/guyub && docker compose -f docker-compose.yml -f docker-compose.dev.yml exec -T app php artisan migrate"
```

`npm` tetap dijalankan langsung di Windows (di folder `C:\Users\mhikm\guyub`).

---

## Pilot (guyub.omiza.my.id)

Selain stack dev di atas, laptop ini juga menjalankan **pilot** (container `guyub-pilot-*`, salinan repo di WSL `~/guyub-pilot`). Pilot menyala sendiri saat login Windows lewat tugas terjadwal **"Guyub Pilot - WSL Docker"**. Tugas kedua, **"Guyub Pilot - Penjaga"**, berjalan setiap 5 menit: menyalakan lagi WSL, Docker, atau container pilot yang mati, dan me-restart tunnel bila situs tidak bisa dibuka.

- Cek dari luar: buka https://guyub.omiza.my.id/up (harus muncul halaman hijau / 200).
- Catatan penjaga: `wsl -d Ubuntu-22.04 -u root -- tail -20 /var/log/guyub-watchdog.log` (kosong = tidak pernah ada masalah).
- Cloudflare WARP di Windows harus **mati**, karena kalau menyala, jaringan WSL ikut putus.

---

## Kalau ada masalah

| Gejala | Penyebab & solusi |
|---|---|
| `Cannot connect to the Docker daemon` | Docker belum menyala → jalankan langkah 1. |
| mysql `unhealthy` / `Waiting` lama | Disk laptop lambat → tunggu, lalu ulangi langkah 2. |
| Docker gagal start sama sekali | WSL memakai kernel lama (5.10), jadi iptables harus `legacy`. Cek dengan `wsl -d Ubuntu-22.04 -u root -- update-alternatives --display iptables`, harus mengarah ke `iptables-legacy`. |
| `sudo` minta password | Pakai `-u root` seperti di perintah-perintah di atas, tidak perlu sudo. |
| `git` di dalam WSL bilang *dubious ownership* | Jalankan `git` dari Windows saja, atau sekali saja: `wsl -d Ubuntu-22.04 -- git config --global --add safe.directory /mnt/c/Users/mhikm/guyub` |

Panduan setup lengkap (dev lokal, server, backup) ada di [DEPLOY.md](DEPLOY.md).
