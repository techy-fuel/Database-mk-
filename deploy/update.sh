#!/usr/bin/env bash
# Installs the newest version. Run as root in the project folder, after a backup: deploy/update.sh
# If a step fails, the site stays in maintenance mode, so nobody works with a half-finished update.
set -euo pipefail
cd "$(dirname "$0")/.."
web=${WEB_USER:-www-data}
as_web() { setpriv --reuid="$web" --regid="$web" --init-groups "$@"; }

# The program belongs to root: the web server may read it but never change it. It writes only to storage/ and the cache.
permissions() {
    chown -R "root:$web" .
    chmod -R u=rwX,g=rX,o= .
    chown -R "$web:$web" storage bootstrap/cache
}

permissions
as_web php artisan down
trap 'echo "The update did not finish. The site is still in maintenance mode." >&2' ERR
git pull --ff-only
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
permissions
as_web php artisan migrate --force
as_web php artisan db:seed --force
as_web php artisan optimize
as_web php artisan queue:restart
as_web php artisan up
as_web php artisan app:check || echo "Please look at the points above."
