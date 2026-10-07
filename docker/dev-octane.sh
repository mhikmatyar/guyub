#!/bin/sh
# Octane untuk development di Docker.
#
# `octane:start --watch` memakai watcher bawaan FrankenPHP (inotify), yang tidak
# menerima notifikasi perubahan file dari bind mount drive Windows/macOS.
# Skrip ini menggantinya dengan polling: bila ada file yang berubah, worker
# dimuat ulang lewat admin API FrankenPHP.

# public/build/manifest.json ikut dipantau: setelah `npm run build`, worker lama masih memegang nama aset lama (404).
WATCH_PATHS="app bootstrap/app.php bootstrap/providers.php config database lang resources/views routes composer.lock .env public/build/manifest.json"
INTERVAL="${OCTANE_POLL_INTERVAL:-2}"

fingerprint() {
    # shellcheck disable=SC2086
    find $WATCH_PATHS -type f -printf '%T@ %s %p\n' 2>/dev/null | sort | md5sum
}

(
    last="$(fingerprint)"
    while sleep "$INTERVAL"; do
        current="$(fingerprint)"
        if [ "$current" != "$last" ]; then
            last="$current"
            if curl -fsS -X POST http://127.0.0.1:2019/frankenphp/workers/restart >/dev/null 2>&1; then
                echo "[dev] File berubah, worker dimuat ulang."
            fi
        fi
    done
) &

exec php artisan octane:start --server=frankenphp --host=0.0.0.0 --port=8000
