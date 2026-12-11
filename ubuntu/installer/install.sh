#!/usr/bin/env bash
# ==============================================================================
# VoldCloud Bot — Automated Ubuntu Installer (Ubuntu 22.04 LTS / 24.04 LTS)
# ==============================================================================
set -euo pipefail

APP_DIR="/var/www/voldcloud-bot"
SCRIPTS_DIR="/opt/voldcloud-bot/scripts"
BACKUP_DIR="/var/backups/voldcloud-bot"
SCRIPT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPO_ROOT="$(cd "${SCRIPT_ROOT}/.." && pwd)"

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; CYAN='\033[0;36m'; NC='\033[0m'
info()  { echo -e "${CYAN}[INFO]${NC} $*"; }
ok()    { echo -e "${GREEN}[OK]${NC} $*"; }
warn()  { echo -e "${YELLOW}[WARN]${NC} $*"; }
fail()  { echo -e "${RED}[ERROR]${NC} $*"; exit 1; }

[[ "${EUID}" -eq 0 ]] || fail "Please run this installer as root (sudo bash install.sh)."

echo -e "${CYAN}"
echo "================================================================"
echo "        VoldCloud Bot — Ubuntu Automated Installer v1.0.0       "
echo "================================================================"
echo -e "${NC}"

# 1. Detect Ubuntu version
if [[ -f /etc/os-release ]]; then
    # shellcheck disable=SC1091
    source /etc/os-release
    info "Detected OS: ${PRETTY_NAME:-Unknown}"
else
    warn "Could not detect OS release; continuing on Debian/Ubuntu compatible system."
fi

# 2. Install system packages (Nginx, PHP 8.2/8.3, MySQL/MariaDB, Certbot)
info "Updating apt repositories and installing required packages..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y software-properties-common curl wget git unzip jq openssl ca-certificates lsb-release gnupg nginx mariadb-server certbot python3-certbot-nginx

# Pick PHP 8.3 on Ubuntu 24.04 or PHP 8.2 via ondrej/php on Ubuntu 22.04
if apt-cache show php8.3-fpm >/dev/null 2>&1; then
    PHP_VER="8.3"
elif apt-cache show php8.2-fpm >/dev/null 2>&1; then
    PHP_VER="8.2"
else
    info "Adding ppa:ondrej/php for PHP 8.2..."
    add-apt-repository -y ppa:ondrej/php
    apt-get update -y
    PHP_VER="8.2"
fi

info "Installing PHP ${PHP_VER} and required extensions..."
apt-get install -y \
    "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-mysql" \
    "php${PHP_VER}-curl" "php${PHP_VER}-mbstring" "php${PHP_VER}-xml" \
    "php${PHP_VER}-gd" "php${PHP_VER}-zip" "php${PHP_VER}-bcmath" \
    "php${PHP_VER}-intl"

systemctl enable --now mariadb || systemctl enable --now mysql || true
systemctl enable --now "php${PHP_VER}-fpm"
systemctl enable --now nginx
ok "Core stack installed (Nginx + PHP ${PHP_VER}-FPM + MariaDB)."

# 3. Collect configuration interactively
echo ""
info "Please provide your VoldCloud Bot configuration:"

while true; do
    read -rp "1. Telegram Bot Token (from @BotFather): " BOT_TOKEN
    BOT_TOKEN="$(echo -n "${BOT_TOKEN}" | tr -d '[:space:]')"
    [[ -n "${BOT_TOKEN}" ]] || { warn "Bot token is required."; continue; }
    info "Verifying token with Telegram API..."
    TG_JSON="$(curl -fsS --max-time 15 "https://api.telegram.org/bot${BOT_TOKEN}/getMe" || true)"
    if echo "${TG_JSON}" | jq -e '.ok == true' >/dev/null 2>&1; then
        BOT_USERNAME="$(echo "${TG_JSON}" | jq -r '.result.username')"
        ok "Verified bot: @${BOT_USERNAME}"
        break
    else
        warn "Invalid Telegram token or Telegram API unreachable. Try again."
    fi
done

while true; do
    read -rp "2. Primary Admin Telegram Numeric ID: " ADMIN_ID
    [[ "${ADMIN_ID}" =~ ^[0-9]+$ ]] && break
    warn "Admin ID must be numeric (get it from @userinfobot)."
done

while true; do
    read -rp "3. Domain name (e.g. bot.example.com, WITHOUT https://): " APP_DOMAIN
    APP_DOMAIN="$(echo -n "${APP_DOMAIN}" | sed -E 's#^https?://##; s#/$##; s#[[:space:]]##g')"
    [[ -n "${APP_DOMAIN}" ]] && break
    warn "Domain name is required for Telegram Webhook & Mini App."
done

read -rp "4. Create a new local MySQL database automatically? [Y/n]: " CREATE_LOCAL_DB
CREATE_LOCAL_DB="${CREATE_LOCAL_DB:-Y}"

if [[ "${CREATE_LOCAL_DB}" =~ ^[Yy]$ ]]; then
    DB_HOST="127.0.0.1"
    DB_PORT="3306"
    read -rp "   Database Name [voldcloud_bot]: " DB_NAME
    DB_NAME="${DB_NAME:-voldcloud_bot}"
    read -rp "   Database User [voldcloud_user]: " DB_USER
    DB_USER="${DB_USER:-voldcloud_user}"
    GEN_PASS="$(openssl rand -base64 20 | tr -dc 'A-Za-z0-9' | head -c 20)"
    read -rp "   Database Password [auto-generated]: " DB_PASS
    DB_PASS="${DB_PASS:-$GEN_PASS}"

    info "Creating MySQL database '${DB_NAME}' and user '${DB_USER}'..."
    mysql -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
    ok "MySQL database and user created."
else
    read -rp "   Existing DB Host [127.0.0.1]: " DB_HOST; DB_HOST="${DB_HOST:-127.0.0.1}"
    read -rp "   Existing DB Port [3306]: " DB_PORT; DB_PORT="${DB_PORT:-3306}"
    read -rp "   Existing DB Name: " DB_NAME
    read -rp "   Existing DB User: " DB_USER
    read -rsp "   Existing DB Password: " DB_PASS; echo ""
fi

read -rp "5. Optional — Test connectivity to an external VPN Panel URL (leave blank to skip): " PANEL_TEST_URL
if [[ -n "${PANEL_TEST_URL}" ]]; then
    if curl -kfsS --max-time 10 -o /dev/null "${PANEL_TEST_URL}"; then
        ok "External panel URL is reachable."
    else
        warn "Could not reach ${PANEL_TEST_URL} right now (you can configure panels later inside the bot admin panel)."
    fi
fi

# 4. Deploy application files
info "Deploying VoldCloud Bot core to ${APP_DIR}..."
mkdir -p "${APP_DIR}" "${SCRIPTS_DIR}" "${BACKUP_DIR}"

if [[ -d "${REPO_ROOT}/shared" ]]; then
    SOURCE_DIR="${REPO_ROOT}/shared"
elif [[ -f "${REPO_ROOT}/index.php" ]]; then
    SOURCE_DIR="${REPO_ROOT}"
else
    fail "Could not locate core bot source files (shared/index.php)."
fi

cp -a "${SOURCE_DIR}/." "${APP_DIR}/"
cp -a "${SCRIPT_ROOT}/scripts/." "${SCRIPTS_DIR}/"
chmod +x "${SCRIPTS_DIR}/"*.sh

# 5. Generate secrets, .env, and config.php
WEBHOOK_SECRET="$(openssl rand -hex 24)"
CRON_SECRET_KEY="$(openssl rand -hex 16)"

cat > "${APP_DIR}/.env" <<ENV
DB_HOST=${DB_HOST}
DB_PORT=${DB_PORT}
DB_NAME=${DB_NAME}
DB_USER=${DB_USER}
DB_PASS=${DB_PASS}
BOT_TOKEN=${BOT_TOKEN}
BOT_USERNAME=${BOT_USERNAME}
ADMIN_ID=${ADMIN_ID}
APP_DOMAIN=${APP_DOMAIN}
APP_TIMEZONE=Asia/Tehran
WEBHOOK_SECRET=${WEBHOOK_SECRET}
CRON_SECRET_KEY=${CRON_SECRET_KEY}
BYPASS_IP_CHECK=true
ENV

cp "${APP_DIR}/config.sample.php" "${APP_DIR}/config.php"
chown -R www-data:www-data "${APP_DIR}"
chmod 600 "${APP_DIR}/.env"
chmod 640 "${APP_DIR}/config.php"
ok "Generated .env and config.php with restricted permissions."

# 6. Run Database Bootstrap & Migrations
info "Initializing database schema and running migrations..."
sudo -u www-data php "${APP_DIR}/db/bootstrap.php"
sudo -u www-data php -r "
require '${APP_DIR}/config.php';
\$stmt = \$pdo->prepare('UPDATE setting SET webhook_secret = ?');
\$stmt->execute(['${WEBHOOK_SECRET}']);
\$chk = \$pdo->prepare('SELECT COUNT(*) FROM admin WHERE id_admin = ?');
\$chk->execute(['${ADMIN_ID}']);
if ((int)\$chk->fetchColumn() === 0) {
    \$ins = \$pdo->prepare('INSERT INTO admin (id_admin, rule) VALUES (?, \"administrator\")');
    \$ins->execute(['${ADMIN_ID}']);
}
"
ok "Database schema, migrations, webhook secret, and primary admin configured."

# 7. Configure Nginx virtual host
NGINX_CONF="/etc/nginx/sites-available/voldcloud-bot"
cat > "${NGINX_CONF}" <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name ${APP_DOMAIN};

    root ${APP_DIR};
    index index.php index.html;

    client_max_body_size 32M;

    # Security headers
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Deny access to sensitive files and internal directories
    location ~* /\.(?!well-known) { deny all; return 404; }
    location ~* ^/(storage|db|vendor|tests)(/|$) { deny all; return 404; }
    location ~* ^/(config(\.sample)?\.php|composer\.(json|lock)|error_log|install\.lock|.*\.(sql|log|bak|sh|zip|env))$ { deny all; return 404; }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php${PHP_VER}-fpm.sock;
        fastcgi_read_timeout 120;
    }

    location ~* \.(css|js|svg|png|jpg|jpeg|webp|woff2?)$ {
        expires 7d;
        access_log off;
    }
}
NGINX

ln -sf "${NGINX_CONF}" /etc/nginx/sites-enabled/voldcloud-bot
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx
ok "Nginx virtual host configured for ${APP_DOMAIN}."

# 8. Issue SSL certificate via Certbot
read -rp "6. Obtain free Let's Encrypt SSL certificate for ${APP_DOMAIN} now? [Y/n]: " RUN_SSL
RUN_SSL="${RUN_SSL:-Y}"
if [[ "${RUN_SSL}" =~ ^[Yy]$ ]]; then
    read -rp "   Email address for Let's Encrypt renewal notices: " SSL_EMAIL
    certbot --nginx -d "${APP_DOMAIN}" --non-interactive --agree-tos --email "${SSL_EMAIL}" --redirect || warn "Certbot failed — ensure DNS A record points to this server and run: certbot --nginx -d ${APP_DOMAIN}"
fi

# 9. Register Telegram Webhook
HOOK_URL="https://${APP_DOMAIN}/index.php?secret=${WEBHOOK_SECRET}"
info "Registering Telegram Webhook: ${HOOK_URL}"
HOOK_RES="$(curl -fsS --max-time 15 "https://api.telegram.org/bot${BOT_TOKEN}/setWebhook" \
    --data-urlencode "url=${HOOK_URL}" \
    --data-urlencode "drop_pending_updates=true" || true)"
if echo "${HOOK_RES}" | jq -e '.ok == true' >/dev/null 2>&1; then
    ok "Telegram Webhook registered successfully!"
else
    warn "Webhook response: ${HOOK_RES}"
fi

# 10. Install and start Systemd service
info "Installing systemd service voldcloud-bot..."
cp "${SCRIPT_ROOT}/systemd/voldcloud-bot.service" /etc/systemd/system/voldcloud-bot.service
systemctl daemon-reload
systemctl enable --now voldcloud-bot
ok "voldcloud-bot service is running and enabled on boot."

echo ""
echo -e "${GREEN}================================================================${NC}"
echo -e "${GREEN}          VoldCloud Bot Installation Complete!                  ${NC}"
echo -e "${GREEN}================================================================${NC}"
echo "  Bot URL        : https://t.me/${BOT_USERNAME}"
echo "  Mini App URL   : https://${APP_DOMAIN}/app/"
echo "  Admin Panel    : https://${APP_DOMAIN}/panel/"
echo "  App Directory  : ${APP_DIR}"
echo "  Scripts Dir    : ${SCRIPTS_DIR}"
echo ""
echo "  Useful Commands:"
echo "    systemctl status voldcloud-bot"
echo "    systemctl restart voldcloud-bot"
echo "    journalctl -u voldcloud-bot -f"
echo "    bash ${SCRIPTS_DIR}/backup.sh"
echo "    bash ${SCRIPTS_DIR}/update.sh"
echo "    bash ${SCRIPTS_DIR}/healthcheck.sh"
echo -e "${GREEN}================================================================${NC}"
