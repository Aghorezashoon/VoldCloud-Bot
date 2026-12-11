#!/usr/bin/env bash
# ==============================================================================
# VoldCloud Bot — Automated Database & Config Backup Script (Ubuntu)
# ==============================================================================
set -euo pipefail

APP_DIR="${VOLDCLOUD_APP_DIR:-/var/www/voldcloud-bot}"
BACKUP_DIR="${VOLDCLOUD_BACKUP_DIR:-/var/backups/voldcloud-bot}"
KEEP_LAST="${VOLDCLOUD_BACKUP_KEEP:-14}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
WORK_DIR="$(mktemp -d)"

trap 'rm -rf "${WORK_DIR}"' EXIT

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

if [[ ! -f "${APP_DIR}/.env" ]]; then
    echo "[ERROR] ${APP_DIR}/.env not found." >&2
    exit 1
fi

set -a
# shellcheck disable=SC1090
source "${APP_DIR}/.env"
set +a

echo "[INFO] Dumping MySQL database '${DB_NAME}'..."
MYSQL_PWD="${DB_PASS}" mysqldump \
    --single-transaction \
    --quick \
    --routines \
    --triggers \
    -h "${DB_HOST:-127.0.0.1}" \
    -P "${DB_PORT:-3306}" \
    -u "${DB_USER}" \
    "${DB_NAME}" > "${WORK_DIR}/database.sql"

cp "${APP_DIR}/.env" "${WORK_DIR}/.env"
[[ -f "${APP_DIR}/config.php" ]] && cp "${APP_DIR}/config.php" "${WORK_DIR}/config.php"

ARCHIVE="${BACKUP_DIR}/voldcloud-backup-${TIMESTAMP}.tar.gz"
tar -czf "${ARCHIVE}" -C "${WORK_DIR}" .
chmod 600 "${ARCHIVE}"

# Retention rotation
ls -1t "${BACKUP_DIR}"/voldcloud-backup-*.tar.gz 2>/dev/null | tail -n +"$((KEEP_LAST + 1))" | xargs -r rm -f

echo "[OK] Backup saved: ${ARCHIVE} ($(du -h "${ARCHIVE}" | cut -f1))"
