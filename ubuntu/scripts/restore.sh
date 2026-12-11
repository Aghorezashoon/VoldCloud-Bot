#!/usr/bin/env bash
# ==============================================================================
# VoldCloud Bot — Safe Backup Restore Script (Ubuntu)
# Usage: sudo bash restore.sh /var/backups/voldcloud-bot/voldcloud-backup-XXXX.tar.gz
# ==============================================================================
set -euo pipefail

ARCHIVE="${1:-}"
APP_DIR="${VOLDCLOUD_APP_DIR:-/var/www/voldcloud-bot}"

if [[ -z "${ARCHIVE}" || ! -f "${ARCHIVE}" ]]; then
    echo "Usage: sudo bash $0 /path/to/voldcloud-backup-YYYYMMDD_HHMMSS.tar.gz" >&2
    exit 1
fi

WORK_DIR="$(mktemp -d)"
trap 'rm -rf "${WORK_DIR}"' EXIT

echo "[INFO] Extracting backup archive..."
tar -xzf "${ARCHIVE}" -C "${WORK_DIR}"

if [[ ! -f "${WORK_DIR}/database.sql" || ! -f "${WORK_DIR}/.env" ]]; then
    echo "[ERROR] Invalid backup archive (missing database.sql or .env)." >&2
    exit 1
fi

echo "[INFO] Stopping voldcloud-bot service..."
systemctl stop voldcloud-bot || true

echo "[INFO] Restoring .env and config.php..."
cp "${WORK_DIR}/.env" "${APP_DIR}/.env"
[[ -f "${WORK_DIR}/config.php" ]] && cp "${WORK_DIR}/config.php" "${APP_DIR}/config.php"
chown www-data:www-data "${APP_DIR}/.env" "${APP_DIR}/config.php"
chmod 600 "${APP_DIR}/.env"
chmod 640 "${APP_DIR}/config.php"

set -a
# shellcheck disable=SC1090
source "${APP_DIR}/.env"
set +a

echo "[INFO] Restoring MySQL database '${DB_NAME}'..."
MYSQL_PWD="${DB_PASS}" mysql \
    -h "${DB_HOST:-127.0.0.1}" \
    -P "${DB_PORT:-3306}" \
    -u "${DB_USER}" \
    "${DB_NAME}" < "${WORK_DIR}/database.sql"

echo "[INFO] Starting voldcloud-bot service..."
systemctl start voldcloud-bot || true

echo "[OK] Restore completed successfully!"
