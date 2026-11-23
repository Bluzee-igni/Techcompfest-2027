#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="/opt/skinaware-infra/backups"
mkdir -p "$BACKUP_DIR"

TIMESTAMP="$(date +'%Y%m%d_%H%M%S')"
BACKUP_FILE="${BACKUP_DIR}/skinaware_mysql_${TIMESTAMP}.sql.gz"

echo "Starting MySQL backup for skinaware..."
ROOT_PW="$(grep MYSQL_ROOT_PASSWORD /opt/skinaware-infra/env/mysql.env | cut -d= -f2-)"

podman exec -i skinaware-mysql mysqldump \
    --single-transaction \
    --quick \
    -u root \
    -p"$ROOT_PW" \
    skin_aware_fashion | gzip -9 > "$BACKUP_FILE"

echo "Backup saved to: $BACKUP_FILE"

echo "Rotating backups older than 7 days..."
find "$BACKUP_DIR" -type f -name "skinaware_mysql_*.sql.gz" -mtime +7 -delete

echo "Backup process finished."
