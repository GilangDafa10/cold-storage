#!/usr/bin/env bash
set -euo pipefail
umask 077
app_dir=${APP_DIR:-/home/coldstorage}
backup_dir=${WMS_BACKUP_DIR:-/var/backups/cold-storage-db}
install -d -m 0700 "$backup_dir"
exec 9>"$backup_dir/.backup.lock"
flock -n 9 || { echo 'Backup WMS sedang berjalan' >&2; exit 1; }
pending=$(mktemp "$backup_dir/.pending.XXXXXX")
trap 'rm -f -- "$pending"' EXIT
# The PHP process can read the connection as the web user. Only the parent
# opens archive files, so the web process cannot read or remove stored backups.
runuser -u "${WMS_WEB_USER:-coldstorage-web}" -- env APP_DIR="$app_dir" /usr/bin/php "${WMS_DUMP_SCRIPT:-$app_dir/deploy/scripts/backup-db.php}" > "$pending"
pg_restore --list "$pending" >/dev/null
stamp=$(TZ=Asia/Jakarta date +%F_%H%M%S)
archive="$backup_dir/coldstorage-$stamp-WIB.dump"
ln -- "$pending" "$archive"
find "$backup_dir" -maxdepth 1 -type f -name 'coldstorage-????-??-??_??????-WIB.dump' -mtime +7 -delete
echo "Backup WMS selesai: $(basename "$archive") ($(stat -c %s "$archive") byte)"
