<?php
/**
 * VoldCloud Bot — Shared Hosting / WordPress Hosting Setup Wizard
 * Supports both Browser UI (cPanel / DirectAdmin) and CLI execution.
 * Automatically locks itself via storage/install.lock upon successful installation.
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

$rootDir  = __DIR__;
$lockFile = $rootDir . '/storage/install.lock';
$isCli    = (PHP_SAPI === 'cli');

// ============================================================================
// HARD LOCK CHECK — Prevent re-running installer after completion
// ============================================================================
if (is_file($lockFile)) {
    if ($isCli) {
        fwrite(STDERR, "[LOCKED] VoldCloud Bot is already installed (storage/install.lock exists).\n");
        exit(1);
    }
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><title>نصب قفل شده است</title>'
        . '<style>body{background:#07070C;color:#F8FAFC;font-family:tahoma,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}'
        . '.box{max-width:480px;background:#12101D;border:1px solid rgba(196,181,253,.25);border-radius:18px;padding:32px;text-align:center;}'
        . 'h1{color:#C4B5FD;font-size:20px;margin-bottom:12px;}p{color:#A1A1AA;line-height:1.9;font-size:14px;}</style></head>'
        . '<body><div class="box"><h1>🔒 نصب قبلاً با موفقیت انجام شده است</h1>'
        . '<p>به دلایل امنیتی، فایل نصب قفل شده است. لطفاً فایل <code>setup_wizard.php</code> را از هاست خود حذف کنید.</p>'
        . '</div></body></html>';
    exit;
}

// ============================================================================
// PREFLIGHT ENVIRONMENT CHECKS
// ============================================================================
function voldcloudPreflightChecks(string $rootDir): array
{
    $requiredExts = ['pdo_mysql', 'curl', 'json', 'mbstring', 'openssl', 'gd', 'zip'];
    $checks = [];

    $phpOk = version_compare(PHP_VERSION, '8.2.0', '>=');
    $checks[] = [
        'label'  => 'نسخه PHP (حداقل 8.2)',
        'ok'     => $phpOk,
        'detail' => 'فعلی: ' . PHP_VERSION,
        'fatal'  => true,
    ];

    foreach ($requiredExts as $ext) {
        $loaded = extension_loaded($ext);
        $checks[] = [
            'label'  => "افزونه PHP: {$ext}",
            'ok'     => $loaded,
            'detail' => $loaded ? 'فعال' : 'غیرفعال (از Select PHP Version فعال کنید)',
            'fatal'  => in_array($ext, ['pdo_mysql', 'curl', 'json', 'mbstring', 'openssl'], true),
        ];
    }

    $writePaths = [
        'پوشه اصلی برنامه' => $rootDir,
        'پوشه storage'     => $rootDir . '/storage',
        'پوشه cronbot'     => $rootDir . '/cronbot',
    ];
    foreach ($writePaths as $lbl => $p) {
        if (!is_dir($p)) {
            @mkdir($p, 0755, true);
        }
        $w = is_dir($p) && is_writable($p);
        $checks[] = [
            'label'  => "دسترسی نوشتن: {$lbl}",
            'ok'     => $w,
            'detail' => $w ? 'قابل نوشتن' : 'غیرقابل نوشتن (سطح دسترسی 755 تنظیم کنید)',
            'fatal'  => true,
        ];
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    if (PHP_SAPI !== 'cli') {
        $checks[] = [
            'label'  => 'گواهی SSL / HTTPS',
            'ok'     => $isHttps,
            'detail' => $isHttps ? 'فعال (HTTPS)' : 'هشدار: وب‌هوک تلگرام نیازمند HTTPS است',
            'fatal'  => false,
        ];
    }

    $hasFatal = false;
    foreach ($checks as $c) {
        if (!$c['ok'] && $c['fatal']) {
            $hasFatal = true;
        }
    }

    return ['checks' => $checks, 'can_install' => !$hasFatal];
}

function voldcloudTestTelegramToken(string $token): array
{
    $ch = curl_init("https://api.telegram.org/bot{$token}/getMe");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        return ['ok' => false, 'msg' => "خطا در اتصال به API تلگرام: {$err}"];
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['ok']) || empty($data['result']['username'])) {
        return ['ok' => false, 'msg' => 'توکن ربات تلگرام نامعتبر است. لطفاً توکن دریافتی از @BotFather را دقیق وارد کنید.'];
    }
    return ['ok' => true, 'username' => (string)$data['result']['username']];
}

function voldcloudTestPanelUrl(string $url): array
{
    if ($url === '') {
        return ['ok' => true, 'skipped' => true, 'msg' => 'رد شد'];
    }
    if (!preg_match('#^https?://#i', $url)) {
        return ['ok' => false, 'msg' => 'آدرس پنل باید با http:// یا https:// شروع شود.'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_NOBODY         => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($err !== '' || $code === 0) {
        return ['ok' => false, 'msg' => "اتصال به پنل خارجی برقرار نشد ({$err}). می‌توانید بعداً از پنل ادمین تنظیم کنید."];
    }
    return ['ok' => true, 'msg' => "اتصال به پنل خارجی برقرار است (HTTP {$code})."];
}

$preflight = voldcloudPreflightChecks($rootDir);
$error = null;
$warnings = [];
$installResult = null;
$defaultDomain = preg_replace('#^https?://#', '', rtrim((string)($_SERVER['HTTP_HOST'] ?? ''), '/'));
$parentWritable = is_writable(dirname($rootDir));

if (!$isCli && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $botToken     = trim((string)($_POST['bot_token'] ?? ''));
    $adminId      = trim((string)($_POST['admin_id'] ?? ''));
    $domain       = preg_replace('#^https?://#', '', rtrim(trim((string)($_POST['domain'] ?? '')), '/'));
    $dbHost       = trim((string)($_POST['db_host'] ?? 'localhost'));
    $dbPort       = trim((string)($_POST['db_port'] ?? '3306'));
    $dbName       = trim((string)($_POST['db_name'] ?? ''));
    $dbUser       = trim((string)($_POST['db_user'] ?? ''));
    $dbPass       = (string)($_POST['db_pass'] ?? '');
    $panelUrl     = trim((string)($_POST['panel_url'] ?? ''));
    $envAboveRoot = !empty($_POST['env_above_root']) && $parentWritable;

    if (!$preflight['can_install']) {
        $error = 'پیش‌نیازهای ضروری هاست تکمیل نیست. ابتدا موارد قرمز رنگ بالا را برطرف کنید.';
    } elseif ($botToken === '' || $adminId === '' || $domain === '' || $dbName === '' || $dbUser === '') {
        $error = 'لطفاً تمامی فیلدهای الزامی (توکن ربات، آیدی ادمین، دامنه و اطلاعات دیتابیس) را وارد کنید.';
    } elseif (!ctype_digit($adminId)) {
        $error = 'آیدی عددی ادمین باید فقط شامل ارقام انگلیسی باشد.';
    } elseif (!ctype_digit($dbPort)) {
        $error = 'پورت دیتابیس باید عدد باشد (پیش‌فرض 3306).';
    } else {
        $tgCheck = voldcloudTestTelegramToken($botToken);
        if (!$tgCheck['ok']) {
            $error = $tgCheck['msg'];
        } else {
            $botUsername = $tgCheck['username'];

            // Optional panel connectivity test (non-blocking)
            if ($panelUrl !== '') {
                $panelCheck = voldcloudTestPanelUrl($panelUrl);
                if (!$panelCheck['ok']) {
                    $warnings[] = $panelCheck['msg'];
                }
            }

            // Test MySQL connection
            try {
                $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
                $pdo = new PDO($dsn, $dbUser, $dbPass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
                $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (Throwable $e) {
                $error = 'خطا در اتصال به دیتابیس MySQL: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            }

            if ($error === null) {
                $webhookSecret = bin2hex(random_bytes(24));
                $cronSecret    = bin2hex(random_bytes(16));

                // Escape values safely for .env
                $envQuote = static function (string $v): string {
                    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $v) . '"';
                };

                $envContent = implode("\n", [
                    '# Generated by VoldCloud Bot Setup Wizard — ' . date('Y-m-d H:i:s'),
                    'DB_HOST=' . $envQuote($dbHost),
                    'DB_PORT=' . $envQuote($dbPort),
                    'DB_NAME=' . $envQuote($dbName),
                    'DB_USER=' . $envQuote($dbUser),
                    'DB_PASS=' . $envQuote($dbPass),
                    'BOT_TOKEN=' . $envQuote($botToken),
                    'BOT_USERNAME=' . $envQuote($botUsername),
                    'ADMIN_ID=' . $envQuote($adminId),
                    'APP_DOMAIN=' . $envQuote($domain),
                    'APP_TIMEZONE="Asia/Tehran"',
                    'WEBHOOK_SECRET=' . $envQuote($webhookSecret),
                    'CRON_SECRET_KEY=' . $envQuote($cronSecret),
                    'BYPASS_IP_CHECK="true"',
                    '',
                ]);

                $envTargetPath = $envAboveRoot ? (dirname($rootDir) . '/.env') : ($rootDir . '/.env');
                if (@file_put_contents($envTargetPath, $envContent) === false) {
                    $error = 'امکان ذخیره فایل تنظیمات (.env) وجود ندارد. سطح دسترسی پوشه را بررسی کنید.';
                } else {
                    @chmod($envTargetPath, 0600);

                    // Copy config.sample.php -> config.php
                    $samplePath = $rootDir . '/config.sample.php';
                    $configPath = $rootDir . '/config.php';
                    if (!is_file($samplePath) || !@copy($samplePath, $configPath)) {
                        $error = 'امکان ایجاد فایل config.php از config.sample.php وجود ندارد.';
                    } else {
                        @chmod($configPath, 0640);

                        // Run DB bootstrap & migrations
                        try {
                            require $configPath;
                            require $rootDir . '/db/bootstrap.php';

                            // Save webhook_secret and primary admin
                            $pdo->prepare("UPDATE setting SET webhook_secret = ?")->execute([$webhookSecret]);
                            $chkAdmin = $pdo->prepare("SELECT COUNT(*) FROM admin WHERE id_admin = ?");
                            $chkAdmin->execute([$adminId]);
                            if ((int)$chkAdmin->fetchColumn() === 0) {
                                $pdo->prepare("INSERT INTO admin (id_admin, rule) VALUES (?, 'administrator')")->execute([$adminId]);
                            }
                        } catch (Throwable $e) {
                            $warnings[] = 'هشدار در ایجاد جداول/مایگریشن: ' . $e->getMessage();
                        }

                        // Register Telegram Webhook
                        $hookUrl = "https://{$domain}/index.php?secret={$webhookSecret}";
                        $ch = curl_init("https://api.telegram.org/bot{$botToken}/setWebhook");
                        curl_setopt_array($ch, [
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_POST           => true,
                            CURLOPT_TIMEOUT        => 15,
                            CURLOPT_POSTFIELDS     => [
                                'url'                  => $hookUrl,
                                'drop_pending_updates' => 'true',
                            ],
                        ]);
                        $whRaw = curl_exec($ch);
                        curl_close($ch);
                        $whRes = is_string($whRaw) ? json_decode($whRaw, true) : null;
                        $webhookOk = !empty($whRes['ok']);
                        if (!$webhookOk) {
                            $warnings[] = 'ثبت خودکار وب‌هوک موفق نبود (احتمالاً SSL هنوز فعال نیست): ' . ($whRes['description'] ?? 'خطای نامشخص');
                        }

                        // Create permanent install lock
                        @mkdir(dirname($lockFile), 0755, true);
                        @file_put_contents($lockFile, json_encode([
                            'installed_at' => date('c'),
                            'domain'       => $domain,
                            'env_path'     => $envAboveRoot ? '../.env' : './.env',
                        ], JSON_PRETTY_PRINT));
                        @chmod($lockFile, 0600);

                        $cronCliCmd  = "php " . $rootDir . "/cronbot/run.php >/dev/null 2>&1";
                        $cronHttpCmd = "curl -fsS \"https://{$domain}/cron/run_all.php?key={$cronSecret}\" >/dev/null 2>&1";

                        $installResult = [
                            'bot_username'  => $botUsername,
                            'domain'        => $domain,
                            'webhook_ok'    => $webhookOk,
                            'env_location'  => $envAboveRoot ? 'خارج از public_html (امنیت حداکثری)' : 'پوشه اصلی (محافظت‌شده با .htaccess)',
                            'cron_cli_cmd'  => $cronCliCmd,
                            'cron_http_cmd' => $cronHttpCmd,
                        ];
                    }
                }
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نصب‌کننده VoldCloud Bot — نسخه هاست اشتراکی</title>
    <style>
        :root{--bg:#07070C;--card:#12101D;--border:rgba(192,192,204,.16);--purple:#7C3AED;--violet:#9333EA;--lav:#C4B5FD;--txt:#F8FAFC;--mut:#A1A1AA;--ok:#34D399;--err:#F87171;--warn:#FBBF24;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{background:radial-gradient(circle at 20% 10%,rgba(124,58,237,.18),transparent 55%),var(--bg);color:var(--txt);font-family:Tahoma,system-ui,-apple-system,sans-serif;min-height:100vh;padding:28px 16px;line-height:1.8;}
        .wrap{max-width:740px;margin:0 auto;}
        .card{background:var(--card);border:1px solid var(--border);border-radius:20px;padding:28px;margin-bottom:20px;box-shadow:0 20px 50px rgba(0,0,0,.45);}
        h1{font-size:22px;color:#fff;margin-bottom:6px;}
        h2{font-size:16px;color:var(--lav);margin:18px 0 12px;border-bottom:1px solid var(--border);padding-bottom:6px;}
        .sub{color:var(--mut);font-size:13px;margin-bottom:18px;}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
        @media(max-width:620px){.grid{grid-template-columns:1fr;}}
        .chk{display:flex;justify-content:space-between;align-items:center;padding:9px 12px;border-radius:10px;background:rgba(255,255,255,.03);border:1px solid var(--border);font-size:12.5px;}
        .ok{color:var(--ok);font-weight:700;} .bad{color:var(--err);font-weight:700;} .warn-txt{color:var(--warn);font-weight:700;}
        label{display:block;font-size:13px;color:var(--lav);margin-bottom:5px;font-weight:700;}
        input[type=text],input[type=password]{width:100%;padding:11px 13px;border-radius:10px;border:1px solid var(--border);background:#0A0912;color:#fff;font-size:13px;direction:ltr;text-align:left;}
        input:focus{outline:none;border-color:var(--purple);}
        .field{margin-bottom:14px;}
        .hint{font-size:11.5px;color:var(--mut);margin-top:4px;}
        .btn{width:100%;padding:13px;border:none;border-radius:12px;background:linear-gradient(135deg,var(--purple),var(--violet));color:#fff;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px;}
        .btn:disabled{opacity:.45;cursor:not-allowed;}
        .alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:13px;}
        .alert-err{background:rgba(248,113,113,.12);border:1px solid rgba(248,113,113,.35);color:#FECACA;}
        .alert-warn{background:rgba(251,191,36,.12);border:1px solid rgba(251,191,36,.35);color:#FDE68A;}
        .alert-ok{background:rgba(52,211,153,.12);border:1px solid rgba(52,211,153,.35);color:#A7F3D0;}
        pre{background:#090810;border:1px solid var(--border);border-radius:10px;padding:12px;overflow-x:auto;direction:ltr;text-align:left;font-size:12px;color:#E2E8F0;margin:8px 0;}
        .checkbox-row{display:flex;align-items:center;gap:8px;font-size:13px;color:var(--txt);margin:10px 0;}
        a{color:var(--lav);}
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>⚡ نصب‌کننده هوشمند VoldCloud Bot</h1>
        <p class="sub">نسخه مستقل هاست اشتراکی (cPanel / DirectAdmin / WordPress Hosting)</p>

        <?php if ($installResult !== null): ?>
            <div class="alert alert-ok">
                ✅ <strong>نصب و راه‌اندازی با موفقیت به پایان رسید!</strong><br>
                فایل نصب به‌صورت خودکار قفل شد (<code>storage/install.lock</code>). جهت امنیت بیشتر، فایل <code>setup_wizard.php</code> را از File Manager حذف کنید.
            </div>

            <?php foreach ($warnings as $w): ?>
                <div class="alert alert-warn">⚠️ <?= htmlspecialchars($w, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endforeach; ?>

            <h2>اطلاعات دسترسی سیستم</h2>
            <p>🤖 ربات تلگرام: <a href="https://t.me/<?= urlencode($installResult['bot_username']) ?>" target="_blank">@<?= htmlspecialchars($installResult['bot_username'], ENT_QUOTES, 'UTF-8') ?></a></p>
            <p>📱 مینی‌اپ: <a href="https://<?= htmlspecialchars($installResult['domain'], ENT_QUOTES, 'UTF-8') ?>/app/" target="_blank">https://<?= htmlspecialchars($installResult['domain'], ENT_QUOTES, 'UTF-8') ?>/app/</a></p>
            <p>🛡️ پنل مدیریت وب: <a href="https://<?= htmlspecialchars($installResult['domain'], ENT_QUOTES, 'UTF-8') ?>/panel/" target="_blank">https://<?= htmlspecialchars($installResult['domain'], ENT_QUOTES, 'UTF-8') ?>/panel/</a></p>
            <p>🔐 وضعیت وب‌هوک تلگرام: <?= $installResult['webhook_ok'] ? '<span class="ok">فعال و متصل</span>' : '<span class="warn-txt">نیاز به بررسی SSL</span>' ?></p>
            <p>📁 محل ذخیره فایل <code>.env</code>: <?= htmlspecialchars($installResult['env_location'], ENT_QUOTES, 'UTF-8') ?></p>

            <h2>مرحله آخر: تنظیم Cron Job در cPanel یا DirectAdmin</h2>
            <p class="sub">بازه اجرا را روی <strong>هر ۱ دقیقه (<code>* * * * *</code>)</strong> یا هر ۵ دقیقه (<code>*/5 * * * *</code>) قرار دهید:</p>
            <p><strong>روش اول (پیشنهادی — PHP CLI):</strong></p>
            <pre><?= htmlspecialchars($installResult['cron_cli_cmd'], ENT_QUOTES, 'UTF-8') ?></pre>
            <p><strong>روش دوم (جایگزین در صورت محدودیت PHP CLI روی هاست):</strong></p>
            <pre><?= htmlspecialchars($installResult['cron_http_cmd'], ENT_QUOTES, 'UTF-8') ?></pre>
        <?php else: ?>
            <?php if ($error !== null): ?>
                <div class="alert alert-err">❌ <?= $error ?></div>
            <?php endif; ?>

            <h2>۱. بررسی پیش‌نیازهای هاست</h2>
            <div class="grid">
                <?php foreach ($preflight['checks'] as $c): ?>
                    <div class="chk">
                        <span><?= htmlspecialchars($c['label'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="<?= $c['ok'] ? 'ok' : ($c['fatal'] ? 'bad' : 'warn-txt') ?>">
                            <?= htmlspecialchars($c['detail'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>

            <form method="post" autocomplete="off">
                <h2>۲. اطلاعات ربات تلگرام و دامنه</h2>
                <div class="field">
                    <label for="bot_token">توکن ربات تلگرام (از @BotFather) *</label>
                    <input type="text" id="bot_token" name="bot_token" required placeholder="123456789:AAH..." value="<?= htmlspecialchars((string)($_POST['bot_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="grid">
                    <div class="field">
                        <label for="admin_id">آیدی عددی ادمین اصلی *</label>
                        <input type="text" id="admin_id" name="admin_id" required placeholder="123456789" value="<?= htmlspecialchars((string)($_POST['admin_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="field">
                        <label for="domain">دامنه یا ساب‌دامنه (بدون https://) *</label>
                        <input type="text" id="domain" name="domain" required placeholder="bot.example.com" value="<?= htmlspecialchars((string)($_POST['domain'] ?? $defaultDomain), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>

                <h2>۳. اطلاعات دیتابیس MySQL</h2>
                <div class="grid">
                    <div class="field">
                        <label for="db_host">آدرس سرور دیتابیس *</label>
                        <input type="text" id="db_host" name="db_host" required value="<?= htmlspecialchars((string)($_POST['db_host'] ?? 'localhost'), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="field">
                        <label for="db_port">پورت MySQL *</label>
                        <input type="text" id="db_port" name="db_port" required value="<?= htmlspecialchars((string)($_POST['db_port'] ?? '3306'), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
                <div class="grid">
                    <div class="field">
                        <label for="db_name">نام دیتابیس (Database Name) *</label>
                        <input type="text" id="db_name" name="db_name" required value="<?= htmlspecialchars((string)($_POST['db_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="field">
                        <label for="db_user">نام کاربری دیتابیس (DB User) *</label>
                        <input type="text" id="db_user" name="db_user" required value="<?= htmlspecialchars((string)($_POST['db_user'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                </div>
                <div class="field">
                    <label for="db_pass">رمز عبور دیتابیس *</label>
                    <input type="password" id="db_pass" name="db_pass" required>
                </div>

                <h2>۴. تست اختیاری پنل خارجی و امنیت</h2>
                <div class="field">
                    <label for="panel_url">آدرس پنل VPN خارجی (اختیاری — جهت تست اتصال)</label>
                    <input type="text" id="panel_url" name="panel_url" placeholder="https://panel.example.com:2053" value="<?= htmlspecialchars((string)($_POST['panel_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="hint">می‌توانید این فیلد را خالی بگذارید و پنل‌ها را پس از نصب از داخل ربات یا پنل مدیریت اضافه کنید.</div>
                </div>

                <?php if ($parentWritable): ?>
                    <label class="checkbox-row">
                        <input type="checkbox" name="env_above_root" value="1" checked>
                        <span>ذخیره فایل محرمانه <code>.env</code> یک پوشه بالاتر از <code>public_html</code> (پیشنهادی برای حداکثر امنیت هاست اشتراکی)</span>
                    </label>
                <?php endif; ?>

                <button type="submit" class="btn" <?= $preflight['can_install'] ? '' : 'disabled' ?>>
                    🚀 شروع نصب، ساخت جداول و فعال‌سازی وب‌هوک
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
