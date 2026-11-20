#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR="${APP_DIR:-/home/coldstorage}"
BRANCH="${DEPLOY_BRANCH:-main}"
HEALTH_PORT="${APP_PORT:-8020}"
PM2_NAME="${PM2_NAME:-cold-storage}"
QUEUE_PM2_NAME="${QUEUE_PM2_NAME:-${PM2_NAME}-queue}"

log() { printf '[deploy] %s\n' "$*"; }
fail() { log "ERROR: $*" >&2; exit 1; }

[[ -d "$APP_DIR/.git" ]] || fail "APP_DIR is not a git checkout: $APP_DIR"
command -v git >/dev/null || fail "git is required"
command -v php >/dev/null || fail "php is required"
command -v composer >/dev/null || fail "composer is required"
command -v pm2 >/dev/null || fail "pm2 is required"
command -v npm >/dev/null || fail "npm is required"
[[ -f "$APP_DIR/.env" ]] || fail "environment file is missing: $APP_DIR/.env"

cd "$APP_DIR"

# The workflow uses /tmp for this helper. Remove only a stale untracked copy
# left by an earlier deployment attempt before checking out the tracked script.
if ! git ls-files --error-unmatch deploy/scripts/deploy.sh >/dev/null 2>&1; then
  rm -f "$APP_DIR/deploy/scripts/deploy.sh"
fi

PREVIOUS_COMMIT="$(git rev-parse HEAD)"
log "Fetching origin/$BRANCH"
git fetch --prune origin "$BRANCH"

rollback() {
  status=$?
  if (( status != 0 )); then
    log "Deployment failed; restoring $PREVIOUS_COMMIT"
    git checkout --detach "$PREVIOUS_COMMIT" || true

    # Incident 2026-09-07 09:42 WIB: a failure AFTER `config:cache` succeeded
    # but BEFORE `route:cache`/`view:cache` finished (see PR that added this
    # comment) left bootstrap/cache/*.php holding a cache built from the NEW
    # code's config/routes, while the checkout above had just reverted the
    # CODE back to the old commit -- old code booting against a stale cache
    # built for different code is exactly the kind of mismatch that produces
    # unpredictable breakage, not a clean "back to last known-good state".
    # `git checkout` never touches bootstrap/cache/ (gitignored runtime
    # artifact, not tracked), so nothing here does that for us automatically.
    # Clear it explicitly so a failed deploy actually leaves the server in
    # the OLD, previously-working state -- not old code plus leftover new
    # cache. `|| true`: rollback must not itself abort and hide the real
    # failure this trap exists to report.
    log "Clearing cache left behind by the failed deploy attempt"
    php artisan optimize:clear || true
    php artisan filament:clear-cached-components || true
  fi
  exit "$status"
}
trap rollback EXIT

git merge --ff-only "origin/$BRANCH"

log "Installing PHP dependencies"
composer install --no-interaction --prefer-dist --optimize-autoloader

# public/hot is written by `npm run dev` (Vite's dev server) and read by
# Laravel's @vite directive to decide where to point asset URLs. It is
# gitignored (never tracked, purely a local runtime artifact) and Vite is
# supposed to delete it when the dev server exits cleanly -- but if that
# process ever got killed instead of stopped normally (server restart, OOM,
# manual kill -9), the file is left behind. Laravel then unconditionally
# routes EVERY asset request to that dead dev server address forever,
# breaking all CSS/JS on the live site with no visible error except 503s in
# the browser network tab. Production must never run in dev-server mode, so
# remove it unconditionally before building.
log "Removing any stray Vite hot-file from a previous dev-server run"
rm -f public/hot

log "Installing JS dependencies and building assets"
npm ci
npm run build

# nginx passes the full /cold-storage/... URI through to this app (see
# AppServiceProvider for why), so static assets under public/ only resolve if
# this self-referencing symlink exists. It's environment-specific, not
# git-tracked, so it has to be (re)created on every deploy.
log "Ensuring public asset symlink for URL subpath exists"
ln -sfn . public/cold-storage

# Review 2 O11 (2026-09-07): public/storage (Laravel's standard symlink to
# storage/app/public) NEVER existed here -- confirmed missing on this
# checkout, and this step was never in deploy.sh either. Harmless as long
# as nothing wrote to disk('public'), but the new Upload Logo field
# (Pengaturan.php, FileUpload component) does exactly that -- without this,
# uploaded logos save fine but 404 the moment anyone tries to actually view
# them (same class of subpath/asset gotcha as the cold-storage symlink
# above). `storage:link` is idempotent (skips silently if the symlink
# already exists), safe to run every deploy like the other artisan commands
# here.
log "Ensuring public/storage symlink exists"
php artisan storage:link

log "Running migrations"
php artisan migrate --force

log "Clearing cached config/routes/views"
php artisan optimize:clear

# Review 2 O2 (2026-09-07): optimize:clear di atas membersihkan cache
# config/routes/views SETIAP deploy, tapi TIDAK PERNAH diikuti perintah
# yang membangunnya ulang -- artinya production selama ini jalan TANPA
# cache sama sekali di request manapun. Laravel harus re-parse SEMUA
# file config/*.php (termasuk baca ulang .env lewat vlucas/phpdotenv)
# dan re-resolve seluruh route table dari nol di SETIAP request. Ini
# kandidat kuat untuk keluhan review "semua dropdown pencarian butuh
# 8-15 detik" -- database cuma berisi belasan baris (baca query manual
# lewat tinker: ~47ms), jadi latency itu hampir pasti bukan soal query,
# melainkan overhead bootstrap yang berulang di SETIAP request Livewire
# (dan dropdown searchable ngirim 1 request per ketikan/buka). Ditambah
# saat insiden lama app ini di-serve lewat `php artisan serve` (server development bawaan
# Laravel, single-threaded, BUKAN server produksi sungguhan seperti
# php-fpm+nginx atau Octane -- lihat catatan lain di PROGRESS.md/Fase 0)
# yang membuat overhead per-request ini terasa jauh lebih berat lagi.
#
# Fix: bangun ulang ketiga cache itu setelah dibersihkan. AMAN terhadap
# override runtime yang sudah ada di app ini -- config:cache TIDAK
# mencegah kode PHP mengubah config() saat runtime (AppServiceProvider
# override config('filament.system_route_prefix') & config('print.*')
# dari tabel `settings` tetap jalan tiap request, itu logic PHP biasa
# yang tetap dieksekusi terlepas dari config di-cache atau tidak).
# route:cache sudah dicoba manual lebih dulu di checkout lokal (closure
# route termasuk redirect slug-lama-ke-baru) dan sukses tanpa error.
#
# ⚠️ WAJIB diverifikasi live setelah deploy pertama pakai baris ini --
# kalau ada perilaku aneh (mis. env var yang dibaca lewat env() di luar
# file config/*.php, yang diam-diam berhenti terbaca setelah config
# di-cache), rollback dengan menghapus 3 baris `php artisan *:cache` di
# bawah, JANGAN hapus optimize:clear di atasnya.
log "Rebuilding config/components/routes/views cache"
php artisan config:cache
# Refresh page aliases too: stale aliases reject new screens on Livewire POST.
php artisan filament:cache-components
php artisan route:cache
php scripts/check-blade.php
php artisan view:cache

if [[ -S /run/php/coldstorage.sock ]] && systemctl is-active --quiet php8.3-fpm; then
  php-fpm8.3 -t
  # OPcache validates timestamps on every request. Normal code deploys do not
  # need any process restart; reload only for an explicit FPM config change.
  if [[ "${RELOAD_PHP_FPM:-0}" == "1" ]]; then
    log "Gracefully reloading PHP-FPM configuration"
    systemctl reload php8.3-fpm
  else
    log "PHP-FPM stays running; updated PHP is loaded on the next request"
  fi
else
  log "Restarting legacy cold-storage runtime (pm2)"
  pm2 restart "$PM2_NAME"
fi

# QUEUE_CONNECTION=database (config/queue.php) means exports (and CSV import
# row processing) are only ever *enqueued*, never processed, unless something
# runs `queue:work` continuously. Nothing did -- jobs sat in the `jobs` table
# forever and users clicking "Export Excel" never got their download link
# (see test-dev-a.md #12). This worker must also restart on every deploy,
# same as the web process, otherwise it keeps running stale in-memory job
# classes instead of whatever this deploy just shipped.
log "Ensuring queue worker (pm2: $QUEUE_PM2_NAME) is running"
if pm2 describe "$QUEUE_PM2_NAME" >/dev/null 2>&1; then
  pm2 restart "$QUEUE_PM2_NAME"
else
  pm2 start php --name "$QUEUE_PM2_NAME" --interpreter none --cwd "$APP_DIR" -- \
    artisan queue:work --queue=default --sleep=3 --tries=3 --max-time=3600
fi
pm2 save

if [[ -S /run/php/coldstorage.sock ]] && systemctl is-active --quiet php8.3-fpm; then
  curl --fail --silent --show-error --max-time 15 -o /dev/null "${HEALTH_URL:-https://151.245.85.180:8100/up}"
else
  curl --fail --silent --show-error --max-time 15 -o /dev/null "http://127.0.0.1:$HEALTH_PORT/up"
fi

trap - EXIT
log "Deployment succeeded at $(git rev-parse HEAD)"
