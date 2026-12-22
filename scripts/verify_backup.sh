#!/usr/bin/env bash
# ==============================================================================
# KindyManage MY - Backup Verification Script
# Verifies checksums and gzip/tar archive integrity without altering live data.
# ==============================================================================
set -euo pipefail

if [ $# -lt 1 ]; then
    echo "Usage: $0 <backup_directory>" >&2
    exit 1
fi

BACKUP_PATH="$1"

echo "[verify] Checking SHA-256 checksums..."
(cd "${BACKUP_PATH}" && sha256sum -c SHA256SUMS)

echo "[verify] Testing gzip integrity for database.sql.gz..."
gzip -t "${BACKUP_PATH}/database.sql.gz"

echo "[verify] Checking SQL dump contains schema markers..."
if ! gunzip -c "${BACKUP_PATH}/database.sql.gz" | head -n 50 | grep -q "MySQL dump"; then
    echo "ERROR: database.sql.gz does not look like a valid mysqldump!" >&2
    exit 1
fi

echo "[verify] Testing tar archive integrity for private_uploads.tar.gz..."
tar -tzf "${BACKUP_PATH}/private_uploads.tar.gz" > /dev/null

echo "[verify] Backup ${BACKUP_PATH} verified successfully."
