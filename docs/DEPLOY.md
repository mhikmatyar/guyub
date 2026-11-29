# DEPLOY — Guyub

> Target pilot: **laptop cadangan sebagai homeserver + Cloudflare Tunnel**.
> Rencana cadangan: pindah ke VPS dengan `docker-compose` yang sama (bagian 6).

## 1. Lingkungan
| Env | URL | Branch | Tempat |
|---|---|---|---|
| Local (dev) | `http://guyub.test` / `http://localhost:8000` | fitur/* | Laptop kerja (Herd atau Docker) |
| Production (pilot) | `https://guyub.<domain-anda>` | `main` | Laptop homeserver + Cloudflare Tunnel |

## 2. Development di laptop kerja
**Opsi A: Laravel Herd (paling praktis)**
1. Install Laravel Herd (sudah termasuk PHP, Composer, Node). MySQL lewat DBngin atau Herd Pro.
2. `composer install && npm install && cp .env.example .env && php artisan key:generate`
3. Atur `DB_*` di `.env`, lalu `php artisan migrate --seed`.
4. `composer run dev`, lalu buka `http://guyub.test`.

**Opsi B: Docker (sama persis dengan server; dipakai di laptop kerja saat ini)**
1. `cp .env.example .env`, lalu isi `DB_PASSWORD` dan `DB_ROOT_PASSWORD` dengan nilai acak.
2. `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build`
3. Pertama kali: `composer install`, `php artisan key:generate`, `php artisan migrate --seed` — semuanya lewat container (lihat awalan di bawah).
4. Di host: `npm install && npm run dev` (Vite). Buka `http://localhost:8000`.

Awalan untuk menjalankan perintah PHP di container:
`docker compose -f docker-compose.yml -f docker-compose.dev.yml exec app <perintah>` (mis. `... exec app php artisan test`).

Catatan mode dev:
- Kode di-mount dari host; MySQL bisa diakses dari laptop di `127.0.0.1:3307`; `cloudflared` tidak dijalankan.
- **Folder `vendor` hidup di volume Docker `vendor`, bukan di folder proyek.** Setiap kali `composer.json`/`composer.lock` berubah (termasuk setelah `git pull`), jalankan `composer install` lewat container. Folder `vendor` di host tidak dipakai container; boleh dibiarkan untuk autocomplete editor. Alasannya: membaca `vendor` lewat bind mount drive Windows membuat test macet dan worker Octane gagal dimuat ulang.
- Octane berjalan dengan worker tetap. Perubahan file PHP dideteksi lewat **polling** (`docker/dev-octane.sh`, ±2 detik) karena `--watch` bawaan FrankenPHP tidak menerima notifikasi file dari bind mount drive Windows.
- Perintah `artisan`/`composer` di container terasa lambat (I/O bind mount Windows). Bila mengganggu, pindahkan repo ke filesystem WSL.
- `worker` bisa menampilkan error sekali saat pertama dijalankan sebelum migrasi; ia pulih sendiri setelah `migrate`.
- Image memuat `mysqldump` (paket `default-mysql-client`) untuk backup. Image yang dibuat sebelum T-57 belum punya: jalankan ulang perintah `up -d --build` sekali.

**Database untuk test otomatis:** `php artisan test` memakai database MySQL terpisah bernama `guyub_test` (diatur di `phpunit.xml`), tidak pernah database development.
- Docker: dibuat otomatis oleh `docker/mysql/init/01-create-test-database.sh` saat volume MySQL masih kosong. Bila volume sudah ada sebelum skrip ini, buat sekali secara manual: `CREATE DATABASE guyub_test; GRANT ALL PRIVILEGES ON guyub_test.* TO '<DB_USERNAME>'@'%';` (sebagai root).
- Herd/host: buat database `guyub_test` di MySQL lokal dengan user yang sama.

**Mencoba di HP atau perangkat lain saat development (Docker):**
- *Lewat Wi-Fi yang sama (tanpa mode offline):* isi `APP_BIND=0.0.0.0` di `.env`, jalankan ulang `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d`, izinkan Docker di Windows Firewall untuk jaringan *Private*, lalu buka `http://<IP laptop>:8000/<slug>/login` di HP (IP laptop: `ipconfig`, baris IPv4 adaptor Wi-Fi). Aset harus sudah di-build (`npm run build`) dan `npm run dev` tidak sedang berjalan, karena Vite dev server hanya melayani `localhost`. Selama `APP_BIND=0.0.0.0`, siapa pun di jaringan itu bisa membuka aplikasi: jangan dipakai di Wi-Fi umum, dan kembalikan ke `127.0.0.1` (atau hapus barisnya) bila sudah selesai.
- *Mode offline dan pasang ke layar utama* hanya jalan di `https` atau `localhost` (syarat service worker), jadi tidak jalan lewat alamat IP di atas. Pakai quick tunnel sementara: `cloudflared tunnel --url http://localhost:8000` (memberi URL `*.trycloudflare.com` acak; jangan untuk data asli). Alternatif tanpa alat tambahan, hanya di HP itu: Chrome Android `chrome://flags/#unsafely-treat-insecure-origin-as-secure`, isi alamat http tadi.

## 3. Menyiapkan laptop homeserver (sekali saja)
1. **Install Ubuntu Server 24.04 LTS** (tanpa desktop, lebih ringan & stabil). Buat user non-root, aktifkan SSH.
2. **Laptop tidak boleh tidur:**
   ```bash
   sudo systemctl mask sleep.target suspend.target hibernate.target hybrid-sleep.target
   # /etc/systemd/logind.conf
   HandleLidSwitch=ignore
   HandleLidSwitchExternalPower=ignore
   HandleLidSwitchDocked=ignore
   sudo systemctl restart systemd-logind
   ```
3. **BIOS:** aktifkan "Power on after AC loss / AC recovery" bila tersedia, agar laptop menyala sendiri setelah listrik padam.
4. **Baterai:** pasang batas pengisian ±80% bila didukung (TLP / pengaturan pabrikan) agar baterai tidak cepat menggelembung karena selalu dicolok.
5. **Jaringan:** pakai kabel LAN bila bisa. Reservasi IP lokal tetap di router (DHCP reservation).
6. **Keamanan:**
   - `sudo ufw allow from 192.168.0.0/16 to any port 22 && sudo ufw enable` (SSH hanya dari jaringan rumah; tidak ada port yang dibuka ke internet, karena tunnel keluar sendiri).
   - `sudo apt install unattended-upgrades` (update keamanan otomatis).
   - Password kuat / SSH key; simpan laptop di tempat aman & berventilasi.
7. **Install Docker:** `curl -fsSL https://get.docker.com | sh && sudo usermod -aG docker $USER`

## 4. Menjalankan aplikasi di homeserver
### 4.1 docker-compose.yml (gambaran; file aslinya ada di root repo)
```yaml
services:
  app:        # image dari Dockerfile (target production): dunglas/frankenphp + pdo_mysql, gd, intl, zip, opcache, pcntl
    command: php artisan octane:start --server=frankenphp --host=0.0.0.0 --port=8000
    env_file: .env
    depends_on: [mysql]
    volumes: [storage:/app/storage]
    restart: unless-stopped
  worker:     # queue
    command: php artisan queue:work --tries=3
    restart: unless-stopped
  scheduler:  # backup harian dll.
    command: php artisan schedule:work
    restart: unless-stopped
  mysql:
    image: mysql:8.4
    volumes: [db:/var/lib/mysql]
    restart: unless-stopped
  cloudflared:
    image: cloudflare/cloudflared:latest
    command: tunnel --no-autoupdate run
    environment: [TUNNEL_TOKEN=${CLOUDFLARE_TUNNEL_TOKEN}]
    restart: unless-stopped
volumes: { db: {}, storage: {} }
```
- Tidak ada port yang di-publish ke luar; `cloudflared` meneruskan trafik ke `http://app:8000` di jaringan Docker.
- HTTPS ditangani Cloudflare. Di Laravel: `APP_URL=https://guyub.<domain>`, `SESSION_SECURE_COOKIE=true`, dan `bootstrap/app.php` mempercayai header `X-Forwarded-*` dari alamat jaringan privat (container cloudflared), sehingga tautan, aset, dan pengalihan memakai `https://`. Alamat dari internet tidak dipercaya.

### 4.2 Cloudflare Tunnel
1. Domain (atau domain NuhaWeb) dikelola DNS-nya di Cloudflare (nameserver diarahkan ke Cloudflare).
2. Cloudflare Dashboard → **Zero Trust → Networks → Tunnels → Create a tunnel** (tipe Cloudflared), beri nama `guyub-home`.
3. Salin **token** → isi `CLOUDFLARE_TUNNEL_TOKEN` di `.env` server.
4. Tab **Public Hostname**: `guyub.<domain>` → Service `HTTP` → `app:8000`.
   - **Alternatif tanpa dashboard (dipakai untuk `guyub.omiza.my.id`):** `cloudflared tunnel login` (buka tautannya, pilih domain, Authorize), `cloudflared tunnel create guyub-home`, `cloudflared tunnel route dns guyub-home guyub` (menambah CNAME `guyub.<domain>`; menolak bila sudah ada), lalu `cloudflared tunnel token guyub-home` → isi `CLOUDFLARE_TUNNEL_TOKEN`. Tunnel jenis ini tidak punya pengaturan Public Hostname; tujuannya diberikan compose lewat `TUNNEL_URL=http://app:8000`. Berkas `cert.pem` hasil login cukup disimpan di mesin tempat perintah itu dijalankan; server hanya butuh token.
   - Alamat `http://` dialihkan ke `https://` oleh aplikasi sendiri (middleware `RedirectToHttps`, aktif bila `SESSION_SECURE_COOKIE=true`). **SSL/TLS → Edge Certificates → Always Use HTTPS** di dashboard boleh dinyalakan juga, tetapi tidak wajib.
5. (Opsional) Lindungi `/admin` dengan **Cloudflare Access** (login email OTP) sebagai lapisan keamanan tambahan.

### 4.3 Pertama kali jalan
```bash
git clone <repo> guyub && cd guyub
cp .env.example .env   # isi APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD, CLOUDFLARE_TUNNEL_TOKEN, BACKUP_*
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan guyub:setup-tenant   # buat perumahan + admin pertama (isian ditanyakan satu per satu)
```
- **Pertama kali dinyalakan, `mysql` bisa butuh beberapa menit** untuk menyiapkan datanya di disk lambat; `docker compose up` lalu berhenti dengan "container mysql is unhealthy". Tunggu sampai `docker compose ps` menampilkan mysql *healthy*, lalu jalankan `docker compose up -d` sekali lagi. Container `worker` dan `scheduler` mencatat galat "table doesn't exist" sampai `migrate` selesai; itu wajar.
- **Tanpa token tunnel** (mis. saat mencoba dulu): nyalakan tanpa cloudflared, `docker compose up -d --build app worker scheduler mysql`.
- `guyub:setup-tenant` menanyakan nama perumahan, alamat di URL (slug), nama dan nomor HP admin, lalu PIN 6 angka (tidak ditampilkan). Bisa juga lewat opsi: `--name= --slug= --admin-name= --admin-phone=` (PIN sebaiknya tetap diketik saat ditanya supaya tidak tersimpan di riwayat terminal). Slug yang sudah dipakai ditolak. Yang dibuat: perumahan, akun admin, jenis iuran jimpitan, dan empat kategori pengeluaran bawaan; sisanya (rumah, tarif, kelompok ronda, bendahara, saldo awal, tanggal mulai pakai) diisi admin dari aplikasi.

### 4.4 Update versi
```bash
cd guyub && git pull
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan octane:reload
```

## 5. Backup & pemantauan (WAJIB untuk homeserver)
- **Backup harian** (spatie/laravel-backup via container `scheduler`, pukul 02.00 WIB): dump database + folder berkas pribadi (`storage/app/private`: foto nota dan logo) dalam satu arsip zip. Arsip lama dibersihkan pukul 01.30 (semua arsip 7 hari terakhir, lalu satu per hari sampai 30 hari); pukul 08.00 `backup:monitor` memeriksa bahwa arsip terbaru tidak lebih tua dari 2 hari.
- **Tujuan arsip** diatur `BACKUP_DISKS` di `.env` (dipisah koma):
  - `backups` = folder `storage/app/backups/guyub/` di server itu sendiri (ikut volume `storage`).
  - `s3` = penyimpanan S3-compatible di luar server. Untuk **Cloudflare R2**: buat bucket + API token, lalu isi `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_DEFAULT_REGION=auto`, `AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com`.
  - **Produksi wajib `BACKUP_DISKS=backups,s3`**: arsip yang hanya ada di laptop server ikut hilang bila laptopnya rusak atau dicuri.
  - **Pilot di laptop Windows (dipakai sekarang, tanpa R2):** penjaga (`docker/pilot-watchdog.ps1`, parameter `-BackupCopyDir`, bawaan `C:\Users\mhikm\Guyub-backup`) menyalin arsip baru dari container ke folder itu paling sering sekali per jam, dan **Google Drive for Desktop** menyinkronkan folder tersebut ke Google Drive (Preferensi → *Folder dari komputer saya* → *Tambahkan folder* → *Sinkronkan dengan Google Drive*). Salinan tidak ditimpa dan tidak ikut terhapus bila arsip di server hilang; salinan lebih dari 60 hari dibuang. Bila arsip terbaru lebih tua dari 2 hari, penjaga mencatat peringatan di `/var/log/guyub-watchdog.log`. Hanya berlaku selama pilot di laptop ini; saat pindah ke server Linux pakai R2.
- **Opsional:** `BACKUP_ARCHIVE_PASSWORD` (arsip dienkripsi; simpan kata sandinya di tempat lain juga) dan `BACKUP_NOTIFY_EMAIL` (email bila backup gagal; butuh `MAIL_*` yang benar). Tanpa email, kegagalan hanya terlihat di `docker compose logs scheduler` dan `backup:list`.
- **Perintah** (awali dengan `docker compose exec app`):
  - `php artisan backup:run` — buat arsip sekarang (mis. sebelum update versi). `--only-db` untuk database saja.
  - `php artisan backup:list` — daftar tujuan, jumlah arsip, umur arsip terbaru, sehat/tidak.
  - `php artisan schedule:list` — memastikan jadwalnya terpasang.
- **Memulihkan arsip (restore)** ke server baru atau laptop kerja:
  1. Jalankan aplikasi kosong seperti §4.3 sampai `migrate --force` (tanpa `guyub:setup-tenant`).
  2. Salin arsip ke server, lalu buka: `unzip 2026-10-08-02-00-00.zip -d pulih` (arsip berkata sandi: `7z x`). Isinya `db-dumps/mysql-guyub.sql` dan `private/…`.
  3. Database: `docker compose exec -T mysql sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' < pulih/db-dumps/mysql-guyub.sql` (dump berisi `DROP TABLE` + `CREATE TABLE`, jadi isi lama tertimpa).
  4. Berkas nota & logo: `docker compose cp pulih/private/. app:/app/storage/app/private/`
  5. `docker compose exec app php artisan octane:reload`, lalu login dan cocokkan saldo kas dengan laporan terakhir.
- **Tes restore** sebulan sekali ke laptop kerja (langkah di atas).
- **Pemantauan uptime:** cek `https://guyub.<domain>/up` tiap 5 menit (UptimeRobot / Cloudflare Health Check) → notifikasi email/WA bila mati.
- **Penjaga otomatis (`docker/pilot-watchdog.sh`):** dijalankan tiap 5 menit sebagai root di server. Menyalakan Docker bila mati, menyalakan container yang berhenti, me-restart Docker bila DNS internalnya rusak (container tidak bisa menemukan `mysql`), dan me-restart `cloudflared` bila `APP_URL/up` gagal dua kali berturut-turut. Hanya tindakan dan kegagalan yang dicatat di `/var/log/guyub-watchdog.log`. Penjaga ini memperbaiki, bukan memberi tahu: pemantau uptime dari luar tetap perlu.
  - Laptop Windows + WSL (pilot sekarang), dua tugas terjadwal:
    - **"Guyub Pilot - WSL Docker"** (saat login): `service docker start` lalu `sleep infinity`, supaya WSL tetap hidup. Bila proses ini berhenti, WSL ikut mati beserta semua container (kejadian 07–11/11/2026, tanpa Windows restart).
    - **"Guyub Pilot - Penjaga"** (tiap 5 menit, dari sisi Windows): `powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File C:\Users\mhikm\guyub\docker\pilot-watchdog.ps1`. Menyalakan lagi tugas pertama bila berhenti, lalu menjalankan `pilot-watchdog.sh` di WSL. Karena dipanggil dari Windows, penjaga tetap jalan walaupun WSL sedang mati. Memasangnya (PowerShell, sekali saja):
      ```powershell
      $a = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "C:\Users\mhikm\guyub\docker\pilot-watchdog.ps1"'
      $t = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 5)
      $s = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10)
      Register-ScheduledTask -TaskName 'Guyub Pilot - Penjaga' -Action $a -Trigger $t -Settings $s
      ```
  - **Update versi di laptop ini (RAM 8 GB):** matikan stack dev dulu, lalu `COMPOSE_PARALLEL_LIMIT=1 docker compose build` sebelum `docker compose up -d`, supaya image tidak dibangun bersamaan.
  - Bila `npm run build` di Docker gagal dengan `Cannot find module '../lightningcss.linux-x64-musl.node'` (atau binding native lain): `npm ci` di build sempat tidak memasang paket opsional Linux (143 dari 144 paket) dan lapisan rusak itu tersimpan di cache build, sehingga mengulang build gagal lagi. Bangun ulang tanpa cache: `COMPOSE_PARALLEL_LIMIT=1 docker compose build --no-cache` (kejadian 12/11/2026; `package-lock.json` sudah benar).
  - Linux biasa: `*/5 * * * * sh /path/ke/guyub/docker/pilot-watchdog.sh` di crontab root.
- Petugas tetap bisa input saat server mati (mode offline); data terkirim saat server hidup lagi. Bendahara & halaman warga butuh server menyala.

## 6. Pindah ke VPS (bila perlu)
1. VPS min. 1 vCPU / 1–2 GB RAM / 20 GB SSD, Ubuntu 24.04 + Docker.
2. `mysqldump` dari homeserver → restore di VPS; salin volume `storage`.
3. Jalankan `docker compose up -d` dengan **token tunnel yang sama** → domain langsung pindah tanpa ubah DNS.
4. Matikan container di laptop.

## 7. Checklist pre-deploy
- [x] Semua test case QA.md ✅ (atau bug sisa sudah disetujui)
- [x] `npm run build` & `php artisan test` sukses
- [x] `.env` produksi: `APP_ENV=production`, `APP_DEBUG=false`, tanpa credential dummy
- [x] Backup DB sebelum migrasi
- [x] Tunnel aktif & HTTPS jalan di HP (data seluler, bukan WiFi rumah)
- [ ] Akun admin produksi dibuat, akun/data demo dihapus
- [x] Backup otomatis berhasil minimal sekali & bisa di-restore
- [x] Monitor uptime aktif

## 8. Checklist pasca-deploy
- [x] Smoke test di HP: login kelompok → input 3 rumah → mode pesawat → input 2 rumah → online → terkirim → serah terima
- [ ] Bendahara: konfirmasi sesi, catat pengeluaran, lihat laporan
  - [x] Catat pengeluaran di HP (29/11, pilot; data uji "Bikin qr" Rp 30.000 belum dihapus)
  - [x] Lihat laporan kas dan rekap penghuni di HP (29/11)
  - [x] Beranda dan layar sesi terkunci tampil benar (29/11; sesi #42 terkunci, sesi #40 ditolak "Masih 72 rumah belum dicek")
  - [x] Konfirmasi sesi: sesi #44 (29/11, Kelompok 7, 74/74 rumah, Rp 78.000) diserahkan dari HP dan dikonfirmasi bendahara, selisih 0, terkunci (diverifikasi di database pilot)
- [x] Halaman warga terbuka dari link grup WA
- [ ] Cek log error 24 jam pertama: `docker compose logs -f app`

## 9. Rollback
1. `git checkout <tag-versi-sebelumnya> && docker compose up -d --build`
2. Bila migrasi bermasalah: restore backup DB terakhir sebelum deploy.
3. Tag setiap rilis: `v0.1.0`, `v0.1.1`, ...
