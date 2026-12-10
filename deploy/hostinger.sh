#!/usr/bin/env bash
# Deploys the `production` branch on Hostinger shared hosting. hPanel's cron runs it every few minutes:
#   bash $HOME/domains/umerfarooqtech.com/public_html/pharmiclh/deploy/hostinger.sh >> $HOME/pharmic-deploy.log 2>&1
# The production branch is built by GitHub Actions (tests passed, vendor/ and public/build/ included),
# so the server needs no Composer or Node: it pulls, migrates and caches. It does nothing when
# there is no new commit. "--force" deploys even when nothing changed.
set -euo pipefail

APP="${APP_DIR:-$HOME/domains/umerfarooqtech.com/public_html/pharmiclh}"
PHP="${PHP_BIN:-/opt/alt/php84/usr/bin/php}"
[ -x "$PHP" ] || PHP=php
cd "$APP"

stamp() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

git fetch --quiet origin production
if [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/production)" ] && [ "${1:-}" != "--force" ] && [ -f storage/.deployed ]; then
    exit 0
fi

stamp "Deploying $(git rev-parse --short origin/production) with $("$PHP" -r 'echo PHP_VERSION;')"

# First run: make the .env from the template with production defaults and a fresh key.
if [ ! -f .env ]; then
    cp .env.example .env
    sed -i \
        -e 's|^APP_ENV=.*|APP_ENV=production|' \
        -e 's|^APP_DEBUG=.*|APP_DEBUG=false|' \
        -e 's|^APP_URL=.*|APP_URL=https://pharmiclh.umerfarooqtech.com|' \
        -e 's|^LOG_LEVEL=.*|LOG_LEVEL=warning|' \
        -e 's|^DB_HOST=.*|DB_HOST=localhost|' \
        -e 's|^QUEUE_CONNECTION=.*|QUEUE_CONNECTION=sync|' \
        .env
    echo 'SESSION_SECURE_COOKIE=true' >> .env
    chmod 600 .env
    stamp "Created .env. Fill in DB_DATABASE, DB_USERNAME, DB_PASSWORD and SEED_OWNER_PASSWORD, then wait for the next run."
fi

git reset --hard --quiet origin/production
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

grep -q '^APP_KEY=base64:' .env || "$PHP" artisan key:generate --force --no-interaction

# PDF imports need poppler's pdftotext. Hostinger has none, so the build ships one: use it unless
# .env already points somewhere else.
if [ -x "$APP/tools/pdftotext-linux/pdftotext" ] && ! grep -q '^PDFTOTEXT_PATH=.\+' .env; then
    sed -i "s|^PDFTOTEXT_PATH=.*|PDFTOTEXT_PATH=$APP/tools/pdftotext-linux/pdftotext|" .env
    grep -q '^PDFTOTEXT_PATH=' .env || echo "PDFTOTEXT_PATH=$APP/tools/pdftotext-linux/pdftotext" >> .env
fi

# Report whether PDF imports can run here (they need proc_open and poppler's pdftotext).
"$PHP" -r 'echo "proc_open: ".(function_exists("proc_open") ? "yes" : "NO")."\n";'
PDF="$(grep '^PDFTOTEXT_PATH=' .env | cut -d= -f2-)"
if [ -n "$PDF" ] && [ -x "$PDF" ]; then stamp "pdftotext: $PDF"; elif command -v pdftotext >/dev/null; then stamp "pdftotext: $(command -v pdftotext)"; else stamp "pdftotext: NOT FOUND (PDF imports will fail)"; fi

if ! grep -q '^DB_PASSWORD=.\+' .env; then
    stamp "Waiting: the database settings in .env are empty, so nothing was migrated."
    exit 0
fi

"$PHP" artisan down --retry=30 || true
"$PHP" artisan migrate --force --no-interaction
if [ ! -f storage/.seeded ]; then
    "$PHP" artisan db:seed --force --no-interaction && touch storage/.seeded
    stamp "Seeded roles, products, distributors and reps; the Super admin is owner@example.com with SEED_OWNER_PASSWORD."
fi
[ -e public/storage ] || "$PHP" artisan storage:link --no-interaction
"$PHP" artisan optimize --no-interaction
"$PHP" artisan up
touch storage/.deployed
stamp "Live: https://pharmiclh.umerfarooqtech.com"
