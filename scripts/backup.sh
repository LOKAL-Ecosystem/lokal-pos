#!/usr/bin/env bash
# Backs up what Lokal POS cannot rebuild: the database, the uploaded files and
# the .env file. Run it from cron on the server (see docs/08-deployment.md).
#
#   BACKUP_DIR=/var/backups/lokal-pos KEEP_DAYS=14 scripts/backup.sh
#
# Settings come from the environment first, then from the app's .env file.
# The database password never appears on a command line.
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/lokal-pos}"
KEEP_DAYS="${KEEP_DAYS:-14}"

env_value() {
    # DB_HOST=... from the environment, else from .env (quotes removed)
    local name="$1" fallback="${2:-}"
    if [ -n "${!name:-}" ]; then printf '%s' "${!name}"; return; fi
    local line
    line="$(grep -E "^${name}=" "$APP_DIR/.env" 2>/dev/null | tail -n 1 || true)"
    if [ -z "$line" ]; then printf '%s' "$fallback"; return; fi
    line="${line#*=}"; line="${line%\"}"; line="${line#\"}"; line="${line%\'}"; line="${line#\'}"
    printf '%s' "$line"
}

DB_HOST="$(env_value DB_HOST 127.0.0.1)"
DB_PORT="$(env_value DB_PORT 3306)"
DB_DATABASE="$(env_value DB_DATABASE)"
DB_USERNAME="$(env_value DB_USERNAME)"
DB_PASSWORD="$(env_value DB_PASSWORD)"

if [ -z "$DB_DATABASE" ] || [ -z "$DB_USERNAME" ]; then
    echo "DB_DATABASE and DB_USERNAME are needed (environment or .env)." >&2
    exit 2
fi

STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="$BACKUP_DIR/$STAMP"
mkdir -p "$TARGET"
chmod 700 "$BACKUP_DIR" "$TARGET"

CNF="$(mktemp)"
trap 'rm -f "$CNF"' EXIT
chmod 600 "$CNF"
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' "$DB_HOST" "$DB_PORT" "$DB_USERNAME" "$DB_PASSWORD" > "$CNF"

# One consistent snapshot without locking the tables the till is writing to.
mysqldump --defaults-extra-file="$CNF" --single-transaction --routines --triggers --no-tablespaces \
    --default-character-set=utf8mb4 "$DB_DATABASE" | gzip -9 > "$TARGET/database.sql.gz"

# Receipts for expenses (private) and product pictures (public).
tar --force-local -czf "$TARGET/files.tar.gz" -C "$APP_DIR/storage/app" private public

# Without .env the backup cannot be restored (APP_KEY decrypts cookies and signed data).
if [ -f "$APP_DIR/.env" ]; then
    install -m 600 "$APP_DIR/.env" "$TARGET/env.backup"
fi

( cd "$TARGET" && sha256sum database.sql.gz files.tar.gz > SHA256SUMS )

# The dump must be a complete file: mysqldump ends with this line.
if ! gzip -dc "$TARGET/database.sql.gz" | tail -n 3 | grep -q "Dump completed"; then
    echo "The database dump looks incomplete: $TARGET/database.sql.gz" >&2
    exit 1
fi

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +

echo "Backup written to $TARGET"
echo "Copy it off this server too (another machine or object storage)."
