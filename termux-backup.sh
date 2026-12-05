#!/data/data/com.termux/files/usr/bin/bash
# Automated Database Backup & Optional Google Drive Sync (rclone)
set -euo pipefail

cd "$(dirname "$0")"
ROOT_DIR="$(pwd)"

if [ -f "$ROOT_DIR/.termux.env" ]; then
  # shellcheck disable=SC1091
  source "$ROOT_DIR/.termux.env"
fi

PROJECT_NAME="${PROJECT_NAME:-school_m}"
DB_NAME="${DB_NAME:-school_sms}"
DB_USER="${DB_USER:-sms}"
DB_PASS="${DB_PASS:-sms_secret}"
DATA_DIR="${DATA_DIR:-$HOME/ServerData/$PROJECT_NAME}"
BACKUP_KEEP_DAYS="${BACKUP_KEEP_DAYS:-30}"
GDRIVE_REMOTE="${GDRIVE_REMOTE:-}"

BACKUP_DIR="$DATA_DIR/backups"
mkdir -p "$BACKUP_DIR"

STAMP="$(date +%Y-%m-%d_%H%M%S)"
OUT_FILE="$BACKUP_DIR/${DB_NAME}_${STAMP}.sql.gz"

mariadb-dump -h 127.0.0.1 -u "$DB_USER" -p"$DB_PASS" \
  --single-transaction --routines --triggers "$DB_NAME" | gzip > "$OUT_FILE"

cp -f "$OUT_FILE" "$BACKUP_DIR/latest.sql.gz"

# Prune backups older than BACKUP_KEEP_DAYS
find "$BACKUP_DIR" -name "${DB_NAME}_*.sql.gz" -type f -mtime "+${BACKUP_KEEP_DAYS}" -delete 2>/dev/null || true

echo "[$(date '+%Y-%m-%d %I:%M %p')] Backup saved: $OUT_FILE"

# Sync entire DATA_DIR (database backups + uploaded documents/photos) to Google Drive if rclone remote is configured
if [ -n "$GDRIVE_REMOTE" ] && command -v rclone >/dev/null 2>&1; then
  rclone copy "$DATA_DIR" "$GDRIVE_REMOTE" --create-empty-src-dirs >> "$ROOT_DIR/logs/gdrive-sync.log" 2>&1 || true
  echo "[$(date '+%Y-%m-%d %I:%M %p')] Synced to Google Drive: $GDRIVE_REMOTE"
fi
