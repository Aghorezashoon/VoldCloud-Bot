#!/usr/bin/env bash
# ==============================================================================
# VoldCloud Bot — Health Check Script (Ubuntu)
# ==============================================================================
set -euo pipefail

APP_DIR="${VOLDCLOUD_APP_DIR:-/var/www/voldcloud-bot}"
[[ -f "${APP_DIR}/.env" ]] || { echo "[FAIL] ${APP_DIR}/.env missing"; exit 1; }

set -a
# shellcheck disable=SC1090
source "${APP_DIR}/.env"
set +a

echo "=== VoldCloud Bot Health Check ==="
for svc in nginx mariadb voldcloud-bot; do
    if systemctl is-active --quiet "${svc}" 2>/dev/null; then
        echo "[OK]   Service ${svc}: active"
    else
        echo "[WARN] Service ${svc}: not active"
    fi
done

HTTP_APP="$(curl -ks -o /dev/null -w '%{http_code}' "https://${APP_DOMAIN}/app/" || echo '000')"
echo "[INFO] Mini App https://${APP_DOMAIN}/app/ -> HTTP ${HTTP_APP}"

HTTP_API="$(curl -ks -o /dev/null -w '%{http_code}' "https://${APP_DOMAIN}/api/miniapp.php?actions=system_info" || echo '000')"
echo "[INFO] API system_info -> HTTP ${HTTP_API}"

echo "[INFO] Telegram Webhook status:"
curl -fsS --max-time 10 "https://api.telegram.org/bot${BOT_TOKEN}/getWebhookInfo" | jq '{ok, url: .result.url, pending: .result.pending_update_count, last_error: .result.last_error_message}' || echo "[WARN] Could not query Telegram API"
