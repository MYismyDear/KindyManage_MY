#!/usr/bin/env bash
# ==============================================================================
# KindyManage MY - Automated Backup Script (Database + Private Uploads)
# Remember: Docker volumes alone are NOT a backup. Store backups off-host.
# ==============================================================================
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-./backups}"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
TIMESTAMP="$(date -u +%Y%m%d_%H%M%S)"
TARGET_DIR="${BACKUP_DIR}/${TIMESTAMP}"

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

mkdir -p "${TARGET_DIR}"

echo "[backup] Dumping MySQL database '${DB_NAME}'..."
${COMPOSE_CMD} exec -T database mysqldump \
    --single-transaction \
    --routines \
    --triggers \
    --hex-blob \
    --no-tablespaces \
    -u"${DB_USER}" \
    -p"${DB_PASS}" \
    "${DB_NAME}" | gzip -9 > "${TARGET_DIR}/database.sql.gz"

echo "[backup] Archiving private_uploads..."
${COMPOSE_CMD} exec -T web tar -czf - -C /var/www/html/storage private_uploads > "${TARGET_DIR}/private_uploads.tar.gz"

echo "[backup] Writing SHA-256 checksums..."
(cd "${TARGET_DIR}" && sha256sum database.sql.gz private_uploads.tar.gz > SHA256SUMS)

echo "[backup] Applying retention policy (${RETENTION_DAYS} days)..."
find "${BACKUP_DIR}" -mindepth 1 -maxdepth 1 -type d -mtime +"${RETENTION_DAYS}" -exec rm -rf {} +

echo "[backup] Complete: ${TARGET_DIR}"
