# VoldCloud Bot — WordPress Hosting / Shared Hosting Edition

This edition runs **VoldCloud Bot** natively on standard shared hosting (cPanel, DirectAdmin, Plesk, WordPress Hosting) with **PHP 8.2+ and MySQL** — **no Root, no SSH, and no Systemd required**.

## How It Works on Shared Hosting

- **Telegram Updates**: Processed instantaneously via **HTTPS Telegram Webhook** with secret token verification and atomic `update_id` deduplication.
- **Scheduled Tasks**: Executed via a single **cPanel / DirectAdmin Cron Job** calling `cronbot/run.php` (CLI) or `cron/run_all.php?key=SECRET` (HTTP fallback), protected by atomic `flock()` locking against overlapping executions.
- **Browser Setup Wizard**: Upload & extract `VoldCloud-Bot-WordPress-Hosting.zip`, open `https://yourdomain.com/setup_wizard.php`, complete the wizard, and delete `setup_wizard.php`.

## Step-by-Step Guides (Persian)

- cPanel Guide: `docs/installation-cpanel-fa.md`
- DirectAdmin Guide: `docs/installation-directadmin-fa.md`
- Webhook & Cron Guide: `docs/webhook-and-cron-fa.md`
- Shared Hosting Limitations & Troubleshooting: `docs/troubleshooting-fa.md`
