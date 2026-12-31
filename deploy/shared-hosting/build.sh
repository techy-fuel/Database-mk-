#!/usr/bin/env bash
# Makes one zip file with everything ready, so that the server needs neither Node nor Composer.
# Run it on a computer with PHP, Composer, Node and zip: deploy/shared-hosting/build.sh OUTPUT.zip
set -euo pipefail
out=$(realpath -m "${1:?Usage: build.sh OUTPUT.zip}")
cd "$(dirname "$0")/../.."
[ ! -e "$out" ] || { echo "$out already exists." >&2; exit 1; }

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/maahad"
git archive HEAD | tar -x -C "$work/maahad"
# The Urdu font is not in the repository because of its licence.
if [ -f public/fonts/JameelNooriNastaleeq.woff2 ]; then
    mkdir -p "$work/maahad/public/fonts"
    cp public/fonts/JameelNooriNastaleeq.woff2 "$work/maahad/public/fonts/"
else
    echo "Note: without the Urdu heading font public/fonts/JameelNooriNastaleeq.woff2." >&2
fi

cd "$work/maahad"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --quiet
npm ci --silent
npm run build --silent
rm -rf node_modules tests
mv public "$work/web"
cp deploy/shared-hosting/index.php "$work/web/index.php"
cp deploy/shared-hosting/env.example .env.example
# In case somebody unpacks this folder inside the web folder by mistake.
printf 'Require all denied\n' > .htaccess
cd "$work"
zip -qr "$out" maahad web
echo "Ready: $out ($(du -h "$out" | cut -f1))"
