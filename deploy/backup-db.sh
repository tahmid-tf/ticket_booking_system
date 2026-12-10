#!/usr/bin/env bash
# Nightly encrypted, off-site backup of the database and private uploads (KYC).
#
#   crontab (forge user):  30 2 * * * /home/forge/[your-domain]/current/deploy/backup-db.sh
#
# Needs: mysqldump, gzip, age (https://age-encryption.org) and rclone with a
# remote named in BACKUP_REMOTE (e.g. Backblaze B2, S3, Google Drive).
# Only the PUBLIC age key lives on the server; keep the private key offline.
# Restore steps: docs/OPERATIONS.md ("Backups and restore").
set -euo pipefail

SITE="${SITE:-/home/forge/[your-domain]/current}"
BACKUP_REMOTE="${BACKUP_REMOTE:-offsite:[bucket]/ticket-booking}"
AGE_RECIPIENT="${AGE_RECIPIENT:?Set AGE_RECIPIENT to the backup public key (age1...)}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
WORK="$(mktemp -d)"
STAMP="$(date -u +%Y-%m-%dT%H%MZ)"
trap 'rm -rf "$WORK"' EXIT

# Read DB credentials from the app's .env without printing them.
env_value() { grep -E "^$1=" "$SITE/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_HOST="$(env_value DB_HOST)"; DB_PORT="$(env_value DB_PORT)"
DB_NAME="$(env_value DB_DATABASE)"; DB_USER="$(env_value DB_USERNAME)"
export MYSQL_PWD="$(env_value DB_PASSWORD)"

# 1. Database: consistent snapshot without locking tables.
mysqldump --single-transaction --quick --routines --triggers --set-gtid-purged=OFF \
  -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USER" "$DB_NAME" \
  | gzip -9 | age -r "$AGE_RECIPIENT" > "$WORK/db-$STAMP.sql.gz.age"

# 2. Private uploads (KYC documents, invoices).
tar -C "$SITE/storage/app" -czf - private \
  | age -r "$AGE_RECIPIENT" > "$WORK/private-$STAMP.tar.gz.age"

# 3. Ship off-site and drop copies older than the retention window.
rclone copy "$WORK" "$BACKUP_REMOTE/$(date -u +%Y/%m)" --no-traverse
rclone delete "$BACKUP_REMOTE" --min-age "${RETENTION_DAYS}d"
rclone rmdirs "$BACKUP_REMOTE" --leave-root

echo "Backup $STAMP uploaded to $BACKUP_REMOTE"
