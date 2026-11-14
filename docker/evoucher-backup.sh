#!/usr/bin/env bash
# Nightly backup of the live e-voucher stack: the database and the stored
# files (farmer photographs, imports). Run from cron on the host:
#
#   30 1 * * * $HOME/evoucher-prod/docker/evoucher-backup.sh >> $HOME/evoucher-backups/backup.log 2>&1
#
# Keeps KEEP_DAYS days (default 14). Files are mode 600 in a 700 directory:
# the dump holds every beneficiary's name, ID and phone, and the host is not
# one to leave that world-readable on.
set -euo pipefail
umask 077
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

OUT="${OUT:-$HOME/evoucher-backups}"
KEEP_DAYS="${KEEP_DAYS:-14}"
DB_CONTAINER="${DB_CONTAINER:-evoucher-db-1}"
APP_CONTAINER="${APP_CONTAINER:-evoucher-app-1}"

mkdir -p "$OUT"
chmod 700 "$OUT"
stamp=$(date +%Y%m%d-%H%M)

echo "$(date -Is) start $stamp"

# Written to .part and renamed only once complete and readable, so a half
# written file is never mistaken for a good backup.
docker exec "$DB_CONTAINER" pg_dump -U evoucher -d evoucher --clean --if-exists \
  | gzip > "$OUT/db-$stamp.sql.gz.part"
gzip -t "$OUT/db-$stamp.sql.gz.part"
mv "$OUT/db-$stamp.sql.gz.part" "$OUT/db-$stamp.sql.gz"

docker exec "$APP_CONTAINER" tar -czf - -C /var/www/html/storage app \
  > "$OUT/files-$stamp.tgz.part"
tar -tzf "$OUT/files-$stamp.tgz.part" > /dev/null
mv "$OUT/files-$stamp.tgz.part" "$OUT/files-$stamp.tgz"

# Old ones go only after tonight's pair is known good.
find "$OUT" -maxdepth 1 -type f \( -name 'db-*.sql.gz' -o -name 'files-*.tgz' \) -mtime +"$KEEP_DAYS" -delete
find "$OUT" -maxdepth 1 -type f -name '*.part' -mtime +1 -delete

echo "$(date -Is) done db=$(du -h "$OUT/db-$stamp.sql.gz" | cut -f1) files=$(du -h "$OUT/files-$stamp.tgz" | cut -f1)"
