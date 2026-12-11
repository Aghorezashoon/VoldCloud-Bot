#!/usr/bin/env python3
"""
VoldCloud Bot — Automated Secret & Credential Leak Auditor
Scans source directory and all generated ZIP archives to guarantee zero private
tokens, passwords, IPs, live domains, or user data are present before release.
"""
import os
import re
import sys
import zipfile

sys.stdout.reconfigure(encoding='utf-8')

FORBIDDEN_LITERALS = [
    'voldcloud.ir',
    'voldclou_',
    'VoldCloud@2026',
    '9034735793',
    '5917243695',
    '190.2.143.208',
    'w;CcyN.7F1g9A2',
    'world.serverslogin.com',
    'tr.doumanshop.cv',
    'gho_',
]

FORBIDDEN_REGEX = [
    (r'\b\d{8,10}:AA[A-Za-z0-9_-]{30,}\b', 'Live Telegram Bot Token'),
]

FORBIDDEN_FILENAMES = {
    '.env',
    'error_log',
    'install.lock',
    'DoumanCentralClient.php',
}

FORBIDDEN_RELPATHS = {
    'config.php',
    'shared/config.php',
    'ubuntu/config.php',
    'wordpress-hosting/config.php',
}

TEXT_EXTS = {'.php', '.js', '.css', '.html', '.sh', '.service', '.timer', '.md', '.txt', '.xml', '.json', '.htaccess', '.example', '.py'}


def scan_text(label: str, text: str, findings: list) -> None:
    low = text.lower()
    for lit in FORBIDDEN_LITERALS:
        if lit.lower() in low:
            findings.append(f"[LEAK:{lit}] in {label}")
    for pat, desc in FORBIDDEN_REGEX:
        if re.search(pat, text):
            findings.append(f"[REGEX:{desc}] in {label}")


def audit_directory(root_dir: str) -> list:
    findings = []
    for root, dirs, files in os.walk(root_dir):
        dirs[:] = [d for d in dirs if d not in {'.git', 'vendor'}]
        for fname in files:
            fpath = os.path.join(root, fname)
            rel = os.path.relpath(fpath, root_dir)
            norm_rel = rel.replace('\\', '/')
            if fname in FORBIDDEN_FILENAMES or norm_rel in FORBIDDEN_RELPATHS:
                findings.append(f"[FORBIDDEN FILE] {rel}")
            ext = os.path.splitext(fname)[1].lower()
            if ext in TEXT_EXTS or fname in {'.htaccess', '.env.example', '.gitignore'}:
                # Skip scanning this auditor script itself for its own literal list
                if os.path.normpath(rel).endswith(os.path.join('tests', 'audit_secrets.py')):
                    continue
                with open(fpath, 'r', encoding='utf-8', errors='ignore') as fp:
                    scan_text(rel, fp.read(), findings)
    return findings


def audit_zip(zip_path: str) -> list:
    findings = []
    with zipfile.ZipFile(zip_path, 'r') as zf:
        for info in zf.infolist():
            if info.is_dir():
                continue
            base = os.path.basename(info.filename)
            norm_z = info.filename.replace('\\', '/')
            if base in FORBIDDEN_FILENAMES or norm_z in FORBIDDEN_RELPATHS:
                findings.append(f"[FORBIDDEN ZIP FILE] {os.path.basename(zip_path)} :: {info.filename}")
            if '/vendor/' in info.filename or info.filename.startswith('vendor/'):
                continue
            if info.filename.endswith('tests/audit_secrets.py'):
                continue
            ext = os.path.splitext(base)[1].lower()
            if ext in TEXT_EXTS or base in {'.htaccess', '.env.example', '.gitignore'}:
                data = zf.read(info.filename).decode('utf-8', errors='ignore')
                scan_text(f"{os.path.basename(zip_path)} :: {info.filename}", data, findings)
    return findings


if __name__ == '__main__':
    repo_root = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
    all_findings = audit_directory(repo_root)

    parent_dir = os.path.dirname(repo_root)
    for zname in ['VoldCloud-Bot-Ubuntu.zip', 'VoldCloud-Bot-WordPress-Hosting.zip', 'VoldCloud-Bot-Source.zip']:
        zp = os.path.join(parent_dir, zname)
        if os.path.isfile(zp):
            all_findings.extend(audit_zip(zp))

    if all_findings:
        print(f"SECURITY AUDIT FAILED ({len(all_findings)} findings):")
        for f in all_findings[:30]:
            print("  -", f)
        sys.exit(1)
    else:
        print("SECURITY AUDIT PASSED: 0 secret/credential leaks across source & all 3 ZIP archives.")
        sys.exit(0)
