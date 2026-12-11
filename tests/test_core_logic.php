<?php
/**
 * VoldCloud Bot — Automated Core Logic, Security & Edition Verification Suite
 * Runs standalone with zero dependency on any live production database!
 */
declare(strict_types=1);

$repoRoot = dirname(__DIR__);
$sharedDir = $repoRoot . '/shared';
$passed = 0;
$failed = 0;
$report = [];

function t_assert(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed, $report;
    if ($cond) {
        $passed++;
        $report[] = "[PASS] {$name}" . ($detail !== '' ? " ({$detail})" : '');
    } else {
        $failed++;
        $report[] = "[FAIL] {$name}" . ($detail !== '' ? " ({$detail})" : '');
    }
}

// 1. PHP Syntax check across critical shared, ubuntu, and wordpress-hosting PHP files
$phpFiles = [
    $sharedDir . '/index.php',
    $sharedDir . '/function.php',
    $sharedDir . '/panels.php',
    $sharedDir . '/landing.php',
    $sharedDir . '/config.sample.php',
    $sharedDir . '/api/miniapp.php',
    $sharedDir . '/cronbot/run.php',
    $repoRoot . '/ubuntu/scripts/voldcloud-bot-runner.php',
    $repoRoot . '/wordpress-hosting/installer/setup_wizard.php',
    $repoRoot . '/wordpress-hosting/cron/run_all.php',
];

foreach ($phpFiles as $pf) {
    $out = [];
    $ret = 0;
    @exec('php -l ' . escapeshellarg($pf) . ' 2>&1', $out, $ret);
    $rel = str_replace($repoRoot . '/', '', str_replace('\\', '/', $pf));
    t_assert("php_lint:{$rel}", $ret === 0, implode(' ', $out));
}

// 2. Load function.php in isolated context (no DB required for pure helpers)
require_once $sharedDir . '/function.php';

t_assert('normalizePersianDigits', normalizePersianDigits('۱۲۳') === '123' && normalizePersianDigits('٤٥') === '45');
t_assert('isRenewableInvoiceStatus:allow', isRenewableInvoiceStatus('active') && isRenewableInvoiceStatus('disabled') && isRenewableInvoiceStatus('end_of_volume'));
t_assert('isRenewableInvoiceStatus:deny', !isRenewableInvoiceStatus('removebyuser') && !isRenewableInvoiceStatus('unpaid'));
t_assert('safeAgentJsonValue:seller_fallback', intval(safeAgentJsonValue('{"f":"4000","n":"3000"}', 'seller', 0)) === 4000);

// 3. Test custom volume bounds resolution (no hardcoding)
$b1 = resolveProductCustomVolumeBounds(['min_volume_gb' => 25, 'max_volume_gb' => 750, 'price_per_gb' => 6200], null, 'f');
t_assert('custom_volume_bounds:product_db', $b1['min'] === 25 && $b1['max'] === 750 && $b1['price_per_gb'] === 6200, json_encode($b1));
$b2 = resolveProductCustomVolumeBounds(['min_volume_gb' => 0, 'max_volume_gb' => 0, 'price_per_gb' => 0], ['mainvolume' => '{"f":"15"}', 'maxvolume' => '{"f":"400"}', 'pricecustomvolume' => '{"f":"4500"}'], 'f');
t_assert('custom_volume_bounds:panel_fallback', $b2['min'] === 15 && $b2['max'] === 400 && $b2['price_per_gb'] === 4500, json_encode($b2));

// 4. Test traffic vs unlimited separation fallback logic (without DB)
t_assert('separation:traffic_invoice', isServiceUnlimited(['Volume' => 50, 'name_product' => 'Test'], ['data_limit' => 53687091200]) === false);
t_assert('separation:unlimited_invoice', isServiceUnlimited(['Volume' => 0, 'name_product' => 'Test'], ['data_limit' => 0]) === true);

// 5. Test Telegram update_id atomic deduplication guard
$testUid = random_int(800000000, 899999999);
$firstSeen  = isDuplicateTelegramUpdate($testUid);
$secondSeen = isDuplicateTelegramUpdate($testUid);
t_assert('webhook:update_id_deduplication', $firstSeen === false && $secondSeen === true, "uid={$testUid}");
// Clean up test file
@unlink($sharedDir . '/storage/updates/recent_ids.json');
@unlink($sharedDir . '/storage/updates/dedup.lock');

// 6. Test username regex rules (custom & random)
$rx = '/^[a-zA-Z][a-zA-Z0-9_-]{2,31}$/';
t_assert('username:valid_cases', preg_match($rx, 'my_vpn01') === 1 && preg_match($rx, 'vc_a8f9k2') === 1);
t_assert('username:invalid_cases', preg_match($rx, '') === 0 && preg_match($rx, 'a1') === 0 && preg_match($rx, '9user') === 0 && preg_match($rx, 'bad name') === 0);

// 7. Test Setup Wizard lock behavior (simulate install.lock)
$tmpWizardDir = sys_get_temp_dir() . '/vc_wizard_test_' . bin2hex(random_bytes(4));
@mkdir($tmpWizardDir . '/storage', 0755, true);
copy($repoRoot . '/wordpress-hosting/installer/setup_wizard.php', $tmpWizardDir . '/setup_wizard.php');
file_put_contents($tmpWizardDir . '/storage/install.lock', '{"locked":true}');
$lockOut = [];
$lockRet = 0;
@exec('php ' . escapeshellarg($tmpWizardDir . '/setup_wizard.php') . ' 2>&1', $lockOut, $lockRet);
t_assert('setup_wizard:locked_blocks_rerun', $lockRet === 1 && stripos(implode(' ', $lockOut), 'LOCKED') !== false, implode(' ', $lockOut));
@unlink($tmpWizardDir . '/storage/install.lock');
@unlink($tmpWizardDir . '/setup_wizard.php');
@rmdir($tmpWizardDir . '/storage');
@rmdir($tmpWizardDir);

echo implode("\n", $report) . "\n";
echo "SUMMARY: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
