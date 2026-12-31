#!/usr/bin/env bash
# Backs up a filled database, restores it into a second, empty one and compares every table.
# Usage: DB_DATABASE=filled tests/restore-drill.sh EMPTY_DATABASE
set -euo pipefail
cd "$(dirname "$0")/.."
target=$1
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
php artisan app:backup-key > "$work/keys"
private=$(sed -n 4p "$work/keys")
BACKUP_PUBLIC_KEY=$(grep -o 'BACKUP_PUBLIC_KEY=.*' "$work/keys" | cut -d= -f2-)
export BACKUP_PUBLIC_KEY BACKUP_DIR="$work"
php artisan app:backup
file=$(ls "$work"/maahad-*.backup)

# A second installation, so that nothing of this one is overwritten.
mkdir "$work/new"
git ls-files -co --exclude-standard | tar -cf - -T - | tar -xf - -C "$work/new"
cp .env "$work/new/.env"
ln -s "$PWD/vendor" "$work/new/vendor"
rm -f "$work/new/bootstrap/cache/"*.php
(cd "$work/new" && printf '%s\n' "$private" | DB_DATABASE="$target" php artisan app:restore "$file")
cmp .env "$work/new/.env.restored"
diff -r storage/app/private "$work/new/storage/app/private"

count() {
    # shellcheck disable=SC2016
    DB_DATABASE="$1" php -r '
        require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $pdo = Illuminate\Support\Facades\DB::connection()->getPdo();
        foreach (App\Support\Backup\Database::tables() as $t) {
            if (in_array($t, ["sessions", "cache", "cache_locks"])) continue;
            echo $t, " ", $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), " ", $pdo->query("CHECKSUM TABLE `$t`")->fetchAll()[0][1], "\n";
        }'
}
diff <(count "$DB_DATABASE") <(count "$target")
echo "Restore drill passed: $(count "$target" | wc -l) tables are identical."
