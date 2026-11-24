#!/usr/bin/env bash
# Activate one verified Git SHA. Database schema changes are a separate,
# reversible deployment phase; this activation never migrates or restores data.
set -Eeuo pipefail
umask 022
APP_DIR=${APP_DIR:-/home/coldstorage}
BRANCH=${DEPLOY_BRANCH:-main}
target=${DEPLOY_SHA:?Pass the verified full Git commit in DEPLOY_SHA}
worker=${QUEUE_PM2_NAME:-cold-storage-queue}
health=${HEALTH_URL:-https://151.245.85.180:8100/up}
cd "$APP_DIR"
[[ "$target" =~ ^[[:xdigit:]]{40}$ && -f .env ]] || exit 2
exec 9>storage/framework/.deploy.lock
flock -n 9 || { echo 'Deploy WMS sedang berjalan.' >&2; exit 1; }
git diff --quiet && git diff --cached --quiet || { echo 'Simpan perubahan lokal sebelum aktivasi.' >&2; exit 1; }
previous=$(git rev-parse HEAD)
previous_branch=$(git symbolic-ref --quiet --short HEAD || true)
git fetch --no-tags origin "$BRANCH"
git merge-base --is-ancestor "$target" FETCH_HEAD
pm2 describe "$worker" >/dev/null
[[ ! -e storage/framework/down && ! -e public/hot ]] || { echo 'Periksa maintenance atau Vite dev server.' >&2; exit 1; }

stage=$(mktemp -d "$APP_DIR/.wms-release-XXXXXX")
artifacts=(vendor node_modules public/build)
activated=0
paused=0

refresh_runtime() {
    php artisan clear-compiled
    php artisan config:clear
    php artisan route:clear
    php artisan view:clear
    php artisan package:discover
    php artisan config:cache
    chmod o-rwx bootstrap/cache/config.php
    if command -v getfacl >/dev/null && command -v setfacl >/dev/null; then
        getfacl --access --omit-header .env | setfacl --set-file=- bootstrap/cache/config.php
    fi
    php artisan filament:cache-components
    php artisan route:cache
    php artisan view:cache
}

rollback() {
    status=$?
    trap - EXIT
    if (( status != 0 && paused )); then
        echo "Memulihkan versi $previous" >&2
        if (( activated )); then
            cp -p "$stage/maintenance/down" storage/framework/down
            cp -p "$stage/maintenance/maintenance.php" storage/framework/maintenance.php
            pm2 stop "$worker"
            git checkout --detach "$previous"
            if [[ -n "$previous_branch" ]]; then git switch "$previous_branch"; fi
            for path in "${artifacts[@]}"; do
                if [[ -d "$stage/old/$path" ]]; then
                    if [[ -e "$path" ]]; then mv "$path" "$stage/failed-${path##*/}"; fi
                    mv "$stage/old/$path" "$path"
                fi
            done
            refresh_runtime
        fi
        pm2 restart "$worker"
        php artisan up
    fi
    rm -rf -- "$stage"
    exit "$status"
}
trap rollback EXIT
mkdir -p "$stage/new" "$stage/old/public"
GIT_INDEX_FILE="$stage/build-index" git read-tree "$target"
GIT_INDEX_FILE="$stage/build-index" git checkout-index --all --prefix="$stage/new/"
(
    cd "$stage/new"
    composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts
    npm ci
    npm run verify:frontend
    APP_ENV=testing php scripts/check-blade.php
    # Load the target configuration only after build scripts have finished.
    ln -s "$APP_DIR/.env" .env
    php artisan migrate:status --pending=1
)
for path in "${artifacts[@]}"; do [[ -d "$path" && -d "$stage/new/$path" ]] || exit 1; done
# Keep hashed chunks referenced by pages and offline clients from the prior release.
rsync -a --ignore-existing public/build/assets/ "$stage/new/public/build/assets/"
git diff --quiet && git diff --cached --quiet && [[ "$(git rev-parse HEAD)" = "$previous" ]] || exit 1

php artisan down --render='errors::503' --retry=15
paused=1
mkdir "$stage/maintenance"
cp -p storage/framework/{down,maintenance.php} "$stage/maintenance/"
# A worker in maintenance stops taking new jobs. Let any job already reserved
# finish before replacing its code. Refuse activation on timeout.
php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $deadline=time()+120; while(Illuminate\Support\Facades\DB::table("jobs")->whereNotNull("reserved_at")->exists()){if(time()>=$deadline)exit(1);sleep(1);}'
pm2 stop "$worker"
activated=1
git checkout --detach "$target"
for path in "${artifacts[@]}"; do
    mv "$path" "$stage/old/$path"
    mv "$stage/new/$path" "$path"
done
ln -sfn . public/cold-storage
php artisan storage:link
refresh_runtime
pm2 restart "$worker"
php artisan up
for endpoint in "$health" "${health%/up}/cold-storage/login"; do
    [[ "$(curl --silent --show-error --max-time 15 -w '%{http_code}' -o /dev/null "$endpoint")" = 200 ]]
done
paused=0
echo "WMS aktif pada $(git rev-parse HEAD)"
