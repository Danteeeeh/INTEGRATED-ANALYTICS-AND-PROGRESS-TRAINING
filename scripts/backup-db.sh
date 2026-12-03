#!/usr/bin/env bash
#
# Back up the LMS MariaDB/MySQL database before migrations or deploys.
#
#   ./scripts/backup-db.sh                 # reads DB_* from .env
#   ./scripts/backup-db.sh /path/out.sql.gz
#
# --single-transaction gives a consistent snapshot without locking tables
# (InnoDB). --routines --triggers keep stored procedures and triggers.
# Nothing is deleted or modified; the dump is a new file.
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="${PROJECT_ROOT}/.env"

if [[ ! -f "$ENV_FILE" ]]; then
    echo "ERROR: ${ENV_FILE} not found. Copy .env.example and configure DB_* first." >&2
    exit 1
fi

# Read only the DB_* keys we need; never source the whole .env as shell.
env_value() {
    grep -E "^$1=" "$ENV_FILE" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

DB_HOST="$(env_value DB_HOST)"; DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="$(env_value DB_PORT)"; DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="$(env_value DB_DATABASE)"
DB_USERNAME="$(env_value DB_USERNAME)"
DB_PASSWORD="$(env_value DB_PASSWORD)"

if [[ -z "$DB_DATABASE" || -z "$DB_USERNAME" ]]; then
    echo "ERROR: DB_DATABASE / DB_USERNAME missing from .env." >&2
    exit 1
fi

STAMP="$(date +%Y-%m-%d_%H%M%S)"
OUT="${1:-${PROJECT_ROOT}/storage/backups/db-${DB_DATABASE}-${STAMP}.sql.gz}"
mkdir -p "$(dirname "$OUT")"

echo "Dumping ${DB_DATABASE}@${DB_HOST}:${DB_PORT} -> ${OUT}"
MYSQL_PWD="$DB_PASSWORD" mysqldump \
    --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USERNAME" \
    --single-transaction --routines --triggers --events \
    --default-character-set=utf8mb4 \
    "$DB_DATABASE" | gzip > "$OUT"

echo "Done: $(du -h "$OUT" | cut -f1)  ${OUT}"
echo "Restore with: gunzip -c '${OUT}' | mysql -h ${DB_HOST} -u ${DB_USERNAME} -p ${DB_DATABASE}"