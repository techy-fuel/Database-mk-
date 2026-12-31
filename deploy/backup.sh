#!/usr/bin/env bash
# Encrypted backup of the database, uploaded files and .env. Usage: backup.sh /etc/maahad/backup.conf
# Data is encrypted while it is being written: nothing readable ever lies in the backup folder.
set -euo pipefail
umask 077

# shellcheck source=/dev/null
source "${1:?Usage: backup.sh CONFIG}"
: "${APP_DIR:?}" "${DB_NAME:?}" "${MYSQL_CNF:?}" "${BACKUP_DIR:?}" "${AGE_RECIPIENT:?The public key is missing}"

mkdir -p "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.lock"
flock -n 9 || { echo "Another backup is still running." >&2; exit 1; }

name=$(date +%Y-%m-%d_%H%M%S)
part="$BACKUP_DIR/$name.partial"
trap 'rm -rf "$part"' EXIT
mkdir "$part"

# The database first: files it mentions then already exist when they are copied.
mysqldump --defaults-extra-file="$MYSQL_CNF" --single-transaction --no-tablespaces --set-gtid-purged=OFF \
    --routines --triggers --default-character-set=utf8mb4 "$DB_NAME" | gzip | age -r "$AGE_RECIPIENT" -o "$part/database.sql.gz.age"

# tar reports 1 when a file changes while it is read; that is not a failure.
{ tar -C "$APP_DIR" -cf - .env storage/app/private || [ $? -eq 1 ]; } | gzip | age -r "$AGE_RECIPIENT" -o "$part/files.tar.gz.age"

(cd "$part" && sha256sum ./*.age > SHA256SUMS)
mv "$part" "$BACKUP_DIR/$name"

if [ -n "${COPY_TO:-}" ]; then
    rsync -a "$BACKUP_DIR/$name" "$COPY_TO"
fi

# The application warns administrators when this mark is too old.
# Written as the web user: that folder is theirs, and root must not follow a link placed there.
web=${WEB_USER:-www-data}
date +%s | setpriv --reuid="$web" --regid="$web" --init-groups tee "$APP_DIR/storage/app/last-backup" > /dev/null

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20??-??-??_??????' -mtime +"${KEEP_DAYS:-30}" -exec rm -rf {} +
echo "Backup $name finished: $(du -sh "$BACKUP_DIR/$name" | cut -f1)"
