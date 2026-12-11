<?php
/**
 * VoldCloud Bot — Lightweight Systemd Worker Runner
 * Supervised by voldcloud-bot.service.
 * Executes cronbot/run.php every 60 seconds in an isolated PHP child process
 * to keep memory usage near zero and log status cleanly to journald.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$appDir = getenv('VOLDCLOUD_APP_DIR') ?: '/var/www/voldcloud-bot';
$cronScript = rtrim($appDir, '/') . '/cronbot/run.php';
$phpBin = PHP_BINARY ?: '/usr/bin/php';
$running = true;

if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$running): void {
        $running = false;
    });
    pcntl_signal(SIGINT, static function () use (&$running): void {
        $running = false;
    });
}

fwrite(STDOUT, sprintf("[%s] VoldCloud Bot worker started (app=%s)\n", date('Y-m-d H:i:s'), $appDir));

while ($running) {
    $start = microtime(true);
    if (is_file($cronScript)) {
        $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($cronScript);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $descriptors, $pipes, dirname($cronScript));
        if (is_resource($proc)) {
            fclose($pipes[0]);
            $stdout = trim((string)stream_get_contents($pipes[1]));
            $stderr = trim((string)stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($proc);
            if ($exitCode !== 0 || $stderr !== '') {
                fwrite(STDERR, sprintf("[%s] cron tick exit=%d err=%s\n", date('Y-m-d H:i:s'), $exitCode, $stderr ?: 'none'));
            } elseif ($stdout !== '') {
                fwrite(STDOUT, sprintf("[%s] cron tick ok: %s\n", date('Y-m-d H:i:s'), $stdout));
            }
        }
    } else {
        fwrite(STDERR, sprintf("[%s] cron script missing: %s\n", date('Y-m-d H:i:s'), $cronScript));
    }

    // Sleep in 1-second slices until next 60s tick so SIGTERM responds immediately
    $elapsed = (int)floor(microtime(true) - $start);
    $sleepLeft = max(1, 60 - $elapsed);
    for ($i = 0; $i < $sleepLeft && $running; $i++) {
        sleep(1);
    }
}

fwrite(STDOUT, sprintf("[%s] VoldCloud Bot worker stopped cleanly.\n", date('Y-m-d H:i:s')));
