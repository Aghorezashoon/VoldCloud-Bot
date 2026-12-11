# Changelog

All notable changes to **VoldCloud Bot** are documented in this file.

## [1.0.0] - 2026-12-11

### Added
- **Dual Standalone Distribution Architecture**:
  - Unified `shared/` PHP 8.2+ core preserving 100% of VoldCloud Bot features (4-tier roles including `seller`, 14+ VPN panel drivers, all payment gateways, Mini App 2.0, Admin Web Panel, online support chat).
  - **Ubuntu VPS Edition** (`ubuntu/`): automated `install.sh` for Ubuntu 22.04/24.04 LTS, `voldcloud-bot.service` Systemd unit, `voldcloud-bot-runner.php`, `backup.sh`, `restore.sh`, `update.sh`, and `healthcheck.sh`.
  - **WordPress / Shared Hosting Edition** (`wordpress-hosting/`): enhanced self-locking Browser Setup Wizard (`setup_wizard.php`) with preflight checks, `.env` placement above `public_html`, `flock()`-safe `cron/run_all.php`, and hardened `.htaccess`.
- **Service Renewal & Custom Volume Engine**:
  - Strict DB-driven separation between traffic-based and unlimited services across both Telegram Bot and Mini App (`renew_options`, `renew_service`).
  - Dynamic custom-volume renewal reading live `min_volume_gb`, `max_volume_gb`, and `price_per_gb` directly from database settings with zero hardcoded limits.
  - Atomic duplicate-order protection and renewable status support for `disabled` services.
- **Custom & Random Service Name Creation**:
  - Fixed root cause where manual custom username submission in Telegram text messages failed silently due to `Editmessagetext` on user messages.
  - Full client + server validation, duplicate checks, and unique random name generation in both Bot and Mini App.
- **Webhook & Cron Safety**:
  - Atomic `update_id` deduplication guard (`isDuplicateTelegramUpdate`) preventing duplicate Telegram webhook retry processing.
  - Fixed-secret `.env` configuration loader in `config.sample.php`.
- **Complete Documentation**:
  - English `README.md` with edition comparison matrix + 6 detailed Persian guides in `docs/`.
