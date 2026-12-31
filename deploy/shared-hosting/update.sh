#!/usr/bin/env bash
# Installs a newer release over SSH, without root. Data, uploads and .env are kept.
# Usage: bash maahad/deploy/shared-hosting/update.sh RELEASE.zip WEB_FOLDER   (in the folder that holds "maahad")
# PHP=/path/to/php before the command chooses another PHP version.
set -euo pipefail
zip=$(realpath "${1:?Usage: update.sh RELEASE.zip WEB_FOLDER}")
web=$(realpath "${2:?Usage: update.sh RELEASE.zip WEB_FOLDER}")
php=${PHP:-php}
[ -f maahad/.env ] || { echo "Run this in the folder that holds maahad/." >&2; exit 1; }
grep -qs "bootstrap/app.php" "$web/index.php" || { echo "$web is not the web folder of this system." >&2; exit 1; }

new=$(mktemp -d ./update.XXXXXX)
trap 'echo "The update did not finish. See DEPLOYMENT_GUIDE_SHARED_HOSTING.md, Updates." >&2' ERR
unzip -q "$zip" -d "$new"
[ -f "$new/maahad/artisan" ] || { echo "This is not a release file." >&2; exit 1; }

# While the lock is held no import or campaign is running, and cron does not start one.
exec 9>>maahad/storage/framework/cron.lock
flock -w 1800 9 || { echo "Background work is still running. Try again later." >&2; exit 1; }
"$php" maahad/artisan app:backup
"$php" maahad/artisan down

old="maahad.old-$(date +%Y%m%d%H%M%S)"
cp -p maahad/.env "$new/maahad/.env"
mv "$new/maahad/storage" "$new/storage-unused"
mv maahad/storage "$new/maahad/storage"
mv maahad "$old"
mv "$new/maahad" maahad
cp -a "$new/web/." "$web/"
rm -rf "$new"

"$php" maahad/artisan migrate --force
"$php" maahad/artisan db:seed --force
"$php" maahad/artisan optimize
"$php" maahad/artisan up
"$php" maahad/artisan app:check || echo "Please look at the points above."
echo "Updated. The previous program is in $old; delete it when everything works."
