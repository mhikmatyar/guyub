#!/bin/sh
# Penjaga pilot di laptop/homeserver: jalankan berkala (mis. tiap 5 menit) sebagai root dari mana saja.
# Di Windows + WSL dipanggil oleh docker/pilot-watchdog.ps1 (dari sisi Windows, supaya WSL yang mati
# ikut dinyalakan lagi).
#
# Yang diperiksa dan diperbaiki sendiri (DEPLOY §5):
#   1. Docker daemon mati                     → `service docker start`
#   2. Ada container yang berhenti            → `docker compose up -d` (mis. cloudflared/scheduler
#                                               yang tidak ikut menyala lagi setelah Docker restart)
#   3. DNS internal Docker rusak (container    → `service docker restart` + `docker compose up -d`
#      tidak bisa menemukan `mysql`)             (kejadian 21/10–03/11/2026: tunnel putus dan backup
#                                               harian gagal tanpa ada yang tahu)
#   4. Alamat publik `APP_URL/up` gagal 2×     → container cloudflared dinyalakan ulang
#      berturut-turut
#   5. (Bila argumen pertama diberikan) arsip backup baru disalin ke folder itu paling sering sekali per
#      jam, mis. /mnt/c/Users/<user>/Guyub-backup yang disinkronkan Google Drive for Desktop: salinan di
#      luar laptop tanpa R2 (DEPLOY §5). Yang sudah ada tidak ditimpa dan tidak ada yang ikut terhapus
#      bila arsip di server hilang; salinan lebih dari 60 hari dibuang. Arsip terbaru lebih tua dari
#      2 hari dicatat sebagai kegagalan backup.
# Hanya tindakan dan kegagalan yang dicatat, di /var/log/guyub-watchdog.log (dipangkas ke 500 baris).

set -u
COPY_DIR=${1:-}
cd "$(dirname "$0")/.." || exit 1

LOG=/var/log/guyub-watchdog.log
STATE=/tmp/guyub-watchdog.public-fail

log() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >> "$LOG"
}

# 1. Docker daemon
if ! docker info > /dev/null 2>&1; then
    log "docker tidak menjawab, menyalakan"
    service docker start > /dev/null 2>&1
    sleep 10
fi

# 2. Container yang berhenti
stopped=$(docker compose ps -a --status exited --status dead --format '{{.Service}}' 2> /dev/null | tr '\n' ' ')
if [ -n "$stopped" ]; then
    log "container berhenti: $stopped- menyalakan"
    docker compose up -d > /dev/null 2>&1
    sleep 20
fi

# 3. DNS internal (scheduler harus bisa menemukan mysql). Dilewati selama scheduler belum berjalan
#    (mis. baru menyala dan masih menunggu mysql), supaya Docker tidak di-restart tanpa alasan.
if docker compose ps --status running --services 2> /dev/null | grep -qx scheduler \
    && ! docker compose exec -T scheduler getent hosts mysql > /dev/null 2>&1; then
    sleep 15
    if ! docker compose exec -T scheduler getent hosts mysql > /dev/null 2>&1; then
        log "DNS internal Docker rusak, restart docker"
        service docker restart > /dev/null 2>&1
        sleep 10
        docker compose up -d > /dev/null 2>&1
        sleep 30
    fi
fi

# 4. Alamat publik lewat tunnel
url=$(grep -E '^APP_URL=' .env 2> /dev/null | head -n 1 | cut -d= -f2- | tr -d '"'"'"'\r')
case "$url" in
    https://*)
        if curl -fsS -o /dev/null -m 20 "$url/up"; then
            rm -f "$STATE"
        elif [ -f "$STATE" ]; then
            log "$url/up gagal 2x, restart cloudflared"
            docker compose restart cloudflared > /dev/null 2>&1
            rm -f "$STATE"
        else
            log "$url/up gagal (dicek lagi berikutnya)"
            touch "$STATE"
        fi
        ;;
esac

# 5. Salinan arsip backup di luar server
COPY_STAMP=/tmp/guyub-watchdog.copy
if [ -n "$COPY_DIR" ] && [ -z "$(find "$COPY_STAMP" -mmin -60 2> /dev/null)" ]; then
    tmp=$(mktemp -d)
    if docker compose cp app:/app/storage/app/backups/guyub/. "$tmp" > /dev/null 2>&1 \
        && mkdir -p "$COPY_DIR"; then
        copied=0
        for f in "$tmp"/*.zip; do
            [ -f "$f" ] || continue
            if [ ! -f "$COPY_DIR/$(basename "$f")" ]; then
                cp --preserve=timestamps "$f" "$COPY_DIR/" && copied=$((copied + 1))
            fi
        done
        [ "$copied" -gt 0 ] && log "salin backup: $copied arsip baru ke $COPY_DIR"
        find "$COPY_DIR" -maxdepth 1 -name '*.zip' -mtime +60 -delete 2> /dev/null
        if [ -z "$(find "$tmp" -maxdepth 1 -name '*.zip' -mtime -2 2> /dev/null)" ]; then
            log "PERINGATAN: tidak ada arsip backup baru dalam 2 hari terakhir"
        fi
        touch "$COPY_STAMP"
    else
        log "salin backup gagal (arsip tidak bisa diambil dari container app atau folder tujuan)"
    fi
    rm -rf "$tmp"
fi

if [ -f "$LOG" ] && [ "$(wc -l < "$LOG")" -gt 500 ]; then
    tail -n 500 "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
fi
