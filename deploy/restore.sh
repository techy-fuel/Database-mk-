#!/usr/bin/env bash
# Restores a backup into an EMPTY database and a folder without uploads. It never overwrites anything.
# Usage: restore.sh BACKUP_FOLDER PRIVATE_KEY_FILE MYSQL_CNF DB_NAME APP_DIR
set -euo pipefail
umask 077
[ $# -eq 5 ] || { sed -n '2,3p' "$0"; exit 1; }
backup=$1 key=$2 cnf=$3 db=$4 app=$5

(cd "$backup" && sha256sum --quiet -c SHA256SUMS) || { echo "The backup is damaged." >&2; exit 1; }

tables=$(mysql --defaults-extra-file="$cnf" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()" "$db")
[ "$tables" -eq 0 ] || { echo "Database $db is not empty. Nothing was changed." >&2; exit 1; }
if [ -n "$(find "$app/storage/app/private" -type f ! -name .gitignore 2>/dev/null | head -1)" ]; then
    echo "$app/storage/app/private already holds files. Nothing was changed." >&2; exit 1
fi

files=$(mktemp -d)
trap 'rm -rf "$files"' EXIT
age -d -i "$key" "$backup/files.tar.gz.age" | tar -xzf - -C "$files"
age -d -i "$key" "$backup/database.sql.gz.age" | gunzip | mysql --defaults-extra-file="$cnf" --default-character-set=utf8mb4 "$db"
# Without fresh statistics MySQL may need minutes instead of milliseconds for the first pages.
mysqlcheck --defaults-extra-file="$cnf" --analyze --silent "$db"

mkdir -p "$app/storage/app/private"
cp -a "$files/storage/app/private/." "$app/storage/app/private/"
cp "$files/.env" "$app/.env.restored"
echo "Restored. The old settings are in $app/.env.restored: at least APP_KEY must be taken from there."
