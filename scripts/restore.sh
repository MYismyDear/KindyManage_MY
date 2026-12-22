#!/usr/bin/env bash
# ==============================================================================
# KindyManage MY - Database & Uploads Restore Script
# Usage: ./scripts/restore.sh ./backups/20261205_120000
# ==============================================================================
set -euo pipefail

if [ $# -lt 1 ]; then
    echo "Usage: $0 <backup_directory>" >&2
    exit 1
fi

BACKUP_PATH="$1"
if [ ! -f "${BACKUP_PATH}/database.sql.gz" ] || [ ! -f "${BACKUP_PATH}/private_uploads.tar.gz" ]; then
    echo "ERROR: Missing backup archives in ${BACKUP_PATH}" >&2
    exit 1
fi

if [ -f .env ]; then
    set -a
    # shellcheck disable=SC1091
    source .env
    set +a
fi

DB_NAME="${DB_DATABASE:-kindymanage}"
DB_USER="${DB_USERNAME:-kindy_user}"
DB_PASS="${DB_PASSWORD:-}"
COMPOSE_CMD="${COMPOSE_CMD:-docker compose}"

echo "[restore] Verifying checksums..."
(cd "${BACKUP_PATH}" && sha256sum -c SHA256SUMS)

echo "[restore] WARNING: This will overwrite database '${DB_NAME}' and private_uploads."
read -r -p "Type RESTORE to continue: " CONFIRM
if [ "${CONFIRM}" != "RESTORE" ]; then
    echo "[restore] Aborted."
    exit 1
fi

echo "[restore] Restoring MySQL database..."
gunzip -c "${BACKUP_PATH}/database.sql.gz" | ${COMPOSE_CMD} exec -T database mysql -u"${DB_USER}" -p"${DB_PASS}" "${DB_NAME}"

echo "[restore] Restoring private_uploads..."
${COMPOSE_CMD} exec -T web tar -xzf - -C /var/www/html/storage < "${BACKUP_PATH}/private_uploads.tar.gz"
${COMPOSE_CMD} exec -T web chown -R www-data:www-data /var/www/html/storage/private_uploads

echo "[restore] Restore complete."
