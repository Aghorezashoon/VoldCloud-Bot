#!/usr/bin/env bash
# ==============================================================================
# VoldCloud Bot — Zero-Data-Loss Updater (Ubuntu)
# Preserves .env, config.php, database, and storage; runs backup & migrations.
# ==============================================================================
set -euo pipefail

APP_DIR="${VOLDCLOUD_APP_DIR:-/var/www/voldcloud-bot}"
SCRIPTS_DIR="${VOLDCLOUD_SCRIPTS_DIR:-/opt/voldcloud-bot/scripts}"
REPO_URL="${VOLDCLOUD_REPO_URL:-https://github.com/Aghorezashoon/VoldCloud-Bot.git}"
BRANCH="${VOLDCLOUD_BRANCH:-main}"

[[ "${EUID}" -eq 0 ]] || { echo "[ERROR] Run as root: sudo bash update.sh" >&2; exit 1; }

# 1. Take automatic pre-update backup
if [[ -x "${SCRIPTS_DIR}/backup.sh" ]]; then
    echo "[INFO] Taking automatic pre-update backup..."
    bash "${SCRIPTS_DIR}/backup.sh"
fi

# 2. Fetch latest source into temporary directory
TMP_DIR="$(mktemp -d)"
trap 'rm -rf "${TMP_DIR}"' EXIT

echo "[INFO] Downloading latest VoldCloud-Bot (${BRANCH})..."
git clone --depth 1 --branch "${BRANCH}" "${REPO_URL}" "${TMP_DIR}/repo"

if [[ ! -d "${TMP_DIR}/repo/shared" ]]; then
    echo "[ERROR] Downloaded repository missing shared/ directory." >&2
    exit 1
fi

echo "[INFO] Stopping voldcloud-bot service..."
systemctl stop voldcloud-bot || true

# 3. Sync core files WITHOUT overwriting .env, config.php, or runtime storage
rsync -a --delete \
    --exclude='.env' \
    --exclude='config.php' \
    --exclude='storage/' \
    --exclude='cronbot/.run.lock' \
    "${TMP_DIR}/repo/shared/" "${APP_DIR}/"

# Update management scripts
cp -a "${TMP_DIR}/repo/ubuntu/scripts/." "${SCRIPTS_DIR}/"
chmod +x "${SCRIPTS_DIR}/"*.sh

chown -R www-data:www-data "${APP_DIR}"
chmod 600 "${APP_DIR}/.env"
chmod 640 "${APP_DIR}/config.php"

# 4. Run safe database migrations
echo "[INFO] Running database migrations..."
sudo -u www-data php "${APP_DIR}/db/bootstrap.php"

# 5. Restart services
echo "[INFO] Restarting PHP-FPM and voldcloud-bot..."
systemctl reload php8.3-fpm 2>/dev/null || systemctl reload php8.2-fpm 2>/dev/null || true
systemctl start voldcloud-bot

echo "[OK] VoldCloud Bot updated to version: $(cat "${APP_DIR}/version" 2>/dev/null || echo 'latest')"
