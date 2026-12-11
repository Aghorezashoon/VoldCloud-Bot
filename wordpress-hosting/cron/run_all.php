<?php
/**
 * VoldCloud Bot — Shared Hosting Safe Cron Entrypoint
 * Supports both CLI (`php cron/run_all.php`) and protected HTTP Cron
 * (`https://yourdomain.com/cron/run_all.php?key=CRON_SECRET_KEY`).
 * Uses atomic flock() locking and safe execution timeout to prevent
 * overlapping runs or duplicate order/renewal processing on shared hosting.
 */

declare(strict_types=1);

@set_time_limit(55);
date_default_timezone_set('Asia/Tehran');

$rootDir = dirname(__DIR__);
$configFile = $rootDir . '/config.php';

if (!is_file($configFile)) {
    http_response_code(503);
    exit("VoldCloud Bot is not configured yet.\n");
}

require_once $configFile;

if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    $providedKey = (string)($_GET['key'] ?? $_SERVER['HTTP_X_CRON_KEY'] ?? '');
    $expectedKey = defined('CRON_SECRET_KEY') ? (string)CRON_SECRET_KEY : '';
    if ($expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Unauthorized cron request']);
        exit;
    }
}

$lockDir = $rootDir . '/storage';
if (!is_dir($lockDir)) {
    @mkdir($lockDir, 0750, true);
}
$lockFh = @fopen($lockDir . '/cron_runner.lock', 'c+');
if ($lockFh === false) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Cannot open lock file']);
    }
    exit(1);
}

if (!flock($lockFh, LOCK_EX | LOCK_NB)) {
    fclose($lockFh);
    if (PHP_SAPI !== 'cli') {
        echo json_encode(['ok' => true, 'skipped' => true, 'reason' => 'already_running']);
    }
    exit(0);
}

try {
    // Delegate to unified cronbot dispatcher (also flock-protected internally)
    $dispatcher = $rootDir . '/cronbot/run.php';
    if (is_file($dispatcher)) {
        $_GET['key'] = defined('CRON_SECRET_KEY') ? (string)CRON_SECRET_KEY : '';
        include $dispatcher;
    }
    if (PHP_SAPI !== 'cli') {
        echo json_encode([
            'ok'     => true,
            'ran_at' => date('c'),
            'php'    => PHP_VERSION,
        ]);
    }
} catch (Throwable $e) {
    error_log('VoldCloud shared cron error: ' . $e->getMessage());
    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Cron execution error']);
    }
} finally {
    flock($lockFh, LOCK_UN);
    fclose($lockFh);
}
