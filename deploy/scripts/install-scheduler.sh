#!/usr/bin/env bash
set -Eeuo pipefail

# Install once under the Unix account responsible for this deployment.
# Only our tagged line is replaced; other cron tasks are preserved.
APP_DIR="${APP_DIR:-$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)}"
PHP_BIN="${PHP_BIN:-$(command -v php)}"
[[ -f "$APP_DIR/artisan" ]] || { echo 'Laravel artisan tidak ditemukan.' >&2; exit 1; }
[[ "$APP_DIR" =~ ^/[A-Za-z0-9_./-]+$ ]] || { echo 'Path aplikasi harus tanpa spasi atau karakter shell.' >&2; exit 1; }
[[ "$PHP_BIN" =~ ^/[A-Za-z0-9_./-]+$ ]] || exit 1
command -v crontab >/dev/null
cron_file=$(mktemp)
cron_errors=$(mktemp)
trap 'rm -f "$cron_file" "$cron_errors"' EXIT
if ! crontab -l > "$cron_file" 2> "$cron_errors"; then
    if ! /usr/bin/grep -q 'no crontab for' "$cron_errors"; then
        cat "$cron_errors" >&2
        exit 1
    fi
fi
# Fixed marker belongs exclusively to this application.
sed -i '\|# wms-cold-storage-scheduler$|d' "$cron_file"
printf '\n* * * * * cd %s && %s artisan schedule:run >> %s/storage/logs/scheduler.log 2>&1 # wms-cold-storage-scheduler\n' "$APP_DIR" "$PHP_BIN" "$APP_DIR" >> "$cron_file"
crontab "$cron_file"
echo 'Scheduler WMS terpasang setiap menit; draft bulanan dijalankan tanggal 1 pukul 00.10 WIB.'
