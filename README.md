# VoldCloud Bot

[![License: AGPL v3](https://img.shields.io/badge/License-AGPL_v3-purple.svg)](LICENSE)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D%208.2-777BB4.svg)](https://www.php.net/)
[![Ubuntu](https://img.shields.io/badge/Ubuntu-22.04%20%7C%2024.04%20LTS-E95420.svg)](ubuntu/README.md)
[![Shared Hosting](https://img.shields.io/badge/Hosting-cPanel%20%7C%20DirectAdmin-22C55E.svg)](wordpress-hosting/README.md)

A production-ready, self-hosted **Telegram VPN Sales, Subscription Management & Mini App Platform** built on a unified PHP 8.2+ core, distributed in **two independent, ready-to-deploy editions**:

1. **Ubuntu VPS Edition** (`VoldCloud-Bot-Ubuntu.zip`) — Automated Nginx + PHP-FPM + MariaDB + Let's Encrypt SSL + Systemd service installer for Ubuntu 22.04 / 24.04 LTS.
2. **WordPress Hosting / Shared Hosting Edition** (`VoldCloud-Bot-WordPress-Hosting.zip`) — Zero-SSH, zero-root package with a Browser Setup Wizard, HTTPS Webhook, and flock-protected Cron Job runner for cPanel & DirectAdmin hosting.

---

## Downloads (Latest Release `v1.0.0`)

| Package | Target Environment | Direct Download |
| :--- | :--- | :--- |
| **Ubuntu Edition** | Ubuntu 22.04 / 24.04 LTS VPS (Root/SSH) | [Download `VoldCloud-Bot-Ubuntu.zip`](https://github.com/Aghorezashoon/VoldCloud-Bot/releases/latest/download/VoldCloud-Bot-Ubuntu.zip) |
| **WordPress / Shared Hosting Edition** | cPanel / DirectAdmin / Shared Hosting (No SSH) | [Download `VoldCloud-Bot-WordPress-Hosting.zip`](https://github.com/Aghorezashoon/VoldCloud-Bot/releases/latest/download/VoldCloud-Bot-WordPress-Hosting.zip) |
| **Full Monorepo Source** | Developers & Custom Deployments | [Download `VoldCloud-Bot-Source.zip`](https://github.com/Aghorezashoon/VoldCloud-Bot/releases/latest/download/VoldCloud-Bot-Source.zip) |

---

## Key Features (Preserved Across Both Editions)

- **Complete User & Role Management**: 4-tier role system (`Normal User`, `Agent`, `Advanced Agent`, `Seller`) with per-role product visibility, pricing, discounts, cashback, and charge limits.
- **Service Creation**:
  - Support for both **custom service usernames** (validated client-side & server-side against panel & DB duplicates) and **one-click unique random usernames**.
  - Multi-location server selection, test accounts, and optional multi-user/IP limits.
- **Smart Service Renewal**:
  - Strict database-backed separation between **Traffic-based** and **Unlimited** services.
  - **Custom Volume Renewal** for traffic-based services with dynamic min/max volume & per-GB pricing read directly from panel/product DB settings (zero hardcoded bounds).
  - Duplicate order prevention & atomic balance deduction with automatic refund on panel failure.
- **Telegram Mini App 2.0 & Web Login**: Full SPA (`/app/`) with subscription link & QR code viewer, in-app renewal modal, custom volume sliders, wallet top-up, online support chat, and 5-digit Telegram web login.
- **Admin Web Panel (`/panel/`)**: Order/service management, user management, live support chat with Mini App users, and financial reporting.
- **14+ External Panel Drivers**: Marzban, SolidLayer, 3x-ui / Sanayi (`x-ui_single`), Hiddify, Marzneshin, WGDashboard, WGMate, Nexora, Rebeca, Mikrotik, IBSng, Manualsale, and Bot-to-Bot Agent (`DoumanAgent` / `MirzaAgent`).
- **Multiple Payment Gateways**: Card-to-Card with receipt verification, Zarinpal, NowPayments, Plisio, Telegram Stars, Tron/TRX, AqayePardakht, Variza, HooshPay, and IranPay gateways.
- **Hardened Security**:
  - Secret-protected Telegram Webhook (`?secret=...`) + atomic `update_id` deduplication guard.
  - `.env` secret isolation (supports storing `.env` one directory *above* `public_html` on shared hosting).
  - Self-locking Setup Wizard (`storage/install.lock`) and hardened `.htaccess` / Nginx deny rules.
  - `flock()`-locked Cron dispatcher preventing overlapping runs or duplicate charges/notifications.

---

## Edition Comparison Table

| Feature | Ubuntu VPS Edition | WordPress / Shared Hosting Edition |
| :--- | :---: | :---: |
| User, Agent, Advanced Agent & Seller Roles | ✅ Full | ✅ Full |
| Service Creation (Custom Name & Random Name) | ✅ Full | ✅ Full |
| Traffic-based & Unlimited Service Separation | ✅ Full | ✅ Full |
| Normal Renewal & Custom Volume Renewal | ✅ Full | ✅ Full |
| Payment Gateways & Wallet System | ✅ Full | ✅ Full |
| Telegram Mini App 2.0 & Admin Web Panel | ✅ Full | ✅ Full |
| All 14+ External VPN Panel Drivers | ✅ Full | ⚠️ Depends on host outbound firewall ports |
| Telegram Webhook + Duplicate Update Guard | ✅ Full | ✅ Full |
| Scheduled Tasks (Expiry Alerts, Auto-Backup, Sync) | ✅ Systemd Worker (`1 min`) | ✅ cPanel/DA Cron (`1–5 min`, `flock` safe) |
| Installation Method | `sudo bash install.sh` | Browser Setup Wizard (`setup_wizard.php`) |
| Root / SSH Required | Yes | **No** |
| Dedicated Systemd Service & `journalctl` Logs | ✅ Full | ❌ Not available on shared hosting (uses Cron + file logs) |
| Custom Outbound Ports (e.g., `:2053`, `:8080`) | ✅ Unrestricted | ⚠️ Some shared hosts block non-80/443 outbound ports |
| Automated One-Command CLI Update & Restore | ✅ `update.sh` / `restore.sh` | ⚠️ Manual ZIP upload + DB backup via phpMyAdmin |

---

## Architecture & Directory Structure

```text
VoldCloud-Bot/
├── shared/                # Unified PHP 8.2+ core (Bot, Mini App, Admin Panel, APIs, Drivers, DB, Cron)
├── ubuntu/                # Ubuntu 22.04/24.04 automated installer, Systemd units & ops scripts
├── wordpress-hosting/     # Browser Setup Wizard, flock-safe HTTP/CLI Cron runner & .htaccess
├── docs/                  # Complete Persian installation, configuration & troubleshooting guides
├── tests/                 # Secret scanner, core PHP logic tests & ZIP package verifier
├── .env.example           # Environment variables template
├── CHANGELOG.md           # Version history
└── LICENSE                # GNU Affero General Public License v3.0 (AGPL-3.0-or-later)
```

---

## Prerequisites

- **PHP**: `>= 8.2` (8.2 or 8.3 recommended)
- **PHP Extensions**: `pdo_mysql`, `curl`, `json`, `mbstring`, `openssl`, `gd`, `zip`
- **Database**: MySQL `8.0+` or MariaDB `10.5+`
- **HTTPS / SSL**: Valid SSL certificate (required by Telegram Bot Webhooks & Mini App)
- **Telegram Bot Token**: From [@BotFather](https://t.me/BotFather)

### Environment Variables (`.env`)

| Variable | Required | Description |
| :--- | :---: | :--- |
| `DB_HOST` | Yes | MySQL host (e.g., `127.0.0.1` or `localhost`) |
| `DB_PORT` | Yes | MySQL port (default `3306`) |
| `DB_NAME` | Yes | Database name |
| `DB_USER` | Yes | Database username |
| `DB_PASS` | Yes | Database password |
| `BOT_TOKEN` | Yes | Telegram Bot API token from `@BotFather` |
| `BOT_USERNAME` | Yes | Bot username without `@` |
| `ADMIN_ID` | Yes | Primary administrator numeric Telegram ID |
| `APP_DOMAIN` | Yes | Domain/subdomain without `https://` or trailing `/` |
| `WEBHOOK_SECRET` | Yes | 48-char random hex secret protecting `index.php` |
| `CRON_SECRET_KEY` | Yes | 32-char random hex secret protecting HTTP Cron triggers |
| `BYPASS_IP_CHECK` | No | Set `true` behind Cloudflare/reverse proxies/shared hosting |

---

## Quick Start

### 1. Ubuntu VPS (22.04 / 24.04 LTS)

```bash
git clone https://github.com/Aghorezashoon/VoldCloud-Bot.git
cd VoldCloud-Bot
sudo bash ubuntu/installer/install.sh
```

Manage the bot service anytime:
```bash
systemctl status voldcloud-bot
systemctl restart voldcloud-bot
journalctl -u voldcloud-bot -f
```

### 2. WordPress Hosting / Shared Hosting (cPanel & DirectAdmin)

1. Download `VoldCloud-Bot-WordPress-Hosting.zip` from [GitHub Releases](https://github.com/Aghorezashoon/VoldCloud-Bot/releases/latest).
2. Upload & extract it into `public_html` (or a subdomain folder) via File Manager.
3. Create a MySQL database & user in cPanel / DirectAdmin.
4. Open `https://yourdomain.com/setup_wizard.php` in your browser and follow the wizard.
5. Delete `setup_wizard.php` and add the Cron Job shown at the end of installation.

---

## Persian Documentation (`docs/`)

- 📘 [راهنمای کامل نصب روی سرور Ubuntu (VPS)](docs/installation-ubuntu-fa.md)
- 📗 [راهنمای کامل نصب روی هاست اشتراکی cPanel](docs/installation-cpanel-fa.md)
- 📙 [راهنمای کامل نصب روی هاست اشتراکی DirectAdmin](docs/installation-directadmin-fa.md)
- 🔗 [راهنمای تنظیم Webhook تلگرام و Cron Job](docs/webhook-and-cron-fa.md)
- ⚙️ [راهنمای متغیرهای محیطی، پنل‌ها و درگاه‌های پرداخت](docs/configuration-fa.md)
- 🛠️ [عیب‌یابی و محدودیت‌های هاست اشتراکی](docs/troubleshooting-fa.md)

---

## License

This project is licensed under the **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)** — see the [LICENSE](LICENSE) file for full details. Third-party PHP libraries (`endroid/qr-code`, `phpoffice/phpspreadsheet`) are MIT-licensed and fully compatible with AGPL-3.0.
