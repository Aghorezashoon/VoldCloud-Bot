# VoldCloud Bot — Ubuntu Edition (22.04 LTS / 24.04 LTS)

This edition provides a turnkey, production-hardened deployment of **VoldCloud Bot** on Ubuntu VPS servers using Nginx, PHP 8.2/8.3-FPM, MariaDB/MySQL, Let's Encrypt SSL, and Systemd.

## Quick Install

```bash
sudo bash installer/install.sh
```

## Service Management

```bash
systemctl start voldcloud-bot
systemctl stop voldcloud-bot
systemctl restart voldcloud-bot
systemctl status voldcloud-bot
journalctl -u voldcloud-bot -f
```

## Maintenance Scripts (`/opt/voldcloud-bot/scripts/`)

- `sudo bash /opt/voldcloud-bot/scripts/backup.sh` — Create an encrypted-permission database + config backup.
- `sudo bash /opt/voldcloud-bot/scripts/restore.sh <archive.tar.gz>` — Restore database & config from backup.
- `sudo bash /opt/voldcloud-bot/scripts/update.sh` — Zero-data-loss update with automatic pre-backup and migrations.
- `sudo bash /opt/voldcloud-bot/scripts/healthcheck.sh` — Verify Nginx, MariaDB, systemd worker, Mini App, API, and Telegram Webhook.

For the full Persian step-by-step installation guide, see `docs/installation-ubuntu-fa.md`.
