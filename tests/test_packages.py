#!/usr/bin/env python3
"""
VoldCloud Bot — Package Integrity & Structure Verification Test
Verifies all 3 ZIP distributions (Ubuntu, WordPress Hosting, Source),
checking required files, Unix LF line endings on shell scripts, and clean layout.
"""
import os
import sys
import zipfile

sys.stdout.reconfigure(encoding='utf-8')

REPO_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
PARENT_DIR = os.path.dirname(REPO_ROOT)

REQUIRED = {
    'VoldCloud-Bot-Ubuntu.zip': [
        'ubuntu/installer/install.sh',
        'ubuntu/systemd/voldcloud-bot.service',
        'ubuntu/systemd/voldcloud-cron.timer',
        'ubuntu/scripts/voldcloud-bot-runner.php',
        'ubuntu/scripts/backup.sh',
        'ubuntu/scripts/restore.sh',
        'ubuntu/scripts/update.sh',
        'ubuntu/scripts/healthcheck.sh',
        'shared/index.php',
        'shared/function.php',
        'shared/config.sample.php',
        'shared/api/miniapp.php',
        'shared/app/index.php',
        'docs/installation-ubuntu-fa.md',
        '.env.example',
        'README.md',
        'LICENSE',
    ],
    'VoldCloud-Bot-WordPress-Hosting.zip': [
        'index.php',
        'function.php',
        'config.sample.php',
        'setup_wizard.php',
        'cron/run_all.php',
        'cronbot/run.php',
        'api/miniapp.php',
        'app/index.php',
        'panel/index.php',
        'db/bootstrap.php',
        '.htaccess',
        '.env.example',
        'docs/installation-cpanel-fa.md',
        'docs/installation-directadmin-fa.md',
        'docs/webhook-and-cron-fa.md',
        'docs/troubleshooting-fa.md',
        'README.md',
        'LICENSE',
    ],
    'VoldCloud-Bot-Source.zip': [
        'shared/index.php',
        'ubuntu/installer/install.sh',
        'wordpress-hosting/installer/setup_wizard.php',
        'wordpress-hosting/cron/run_all.php',
        'docs/installation-ubuntu-fa.md',
        'docs/installation-cpanel-fa.md',
        'docs/installation-directadmin-fa.md',
        'tests/audit_secrets.py',
        'tests/test_core_logic.php',
        '.env.example',
        'README.md',
        'CHANGELOG.md',
        'LICENSE',
    ],
}

errors = []
for zname, req_files in REQUIRED.items():
    zpath = os.path.join(PARENT_DIR, zname)
    if not os.path.isfile(zpath):
        errors.append(f"Missing ZIP archive: {zname}")
        continue
    with zipfile.ZipFile(zpath, 'r') as zf:
        names = set(zf.namelist())
        size_mb = os.path.getsize(zpath) / (1024 * 1024)
        print(f"[ZIP] {zname}: {len(names)} entries, {size_mb:.2f} MB")
        for req in req_files:
            if req not in names:
                errors.append(f"{zname} missing required file: {req}")
        # Check Unix LF line endings on all .sh scripts & systemd units
        for n in names:
            if n.endswith(('.sh', '.service', '.timer')):
                raw = zf.read(n)
                if b'\r\n' in raw:
                    errors.append(f"{zname} :: {n} contains CRLF line endings (must be LF for Ubuntu!)")

if errors:
    print("PACKAGE VERIFICATION FAILED:")
    for e in errors:
        print("  -", e)
    sys.exit(1)
else:
    print("PACKAGE VERIFICATION PASSED: All 3 ZIP archives are complete, properly structured, and LF-clean.")
    sys.exit(0)
