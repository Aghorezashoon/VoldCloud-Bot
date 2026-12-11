<?php
/**
 * VoldCloud Bot — Configuration Sample (config.sample.php)
 *
 * Supports reading secrets from a `.env` file located either:
 *   1) One directory ABOVE the web root (`dirname(__DIR__) . '/.env'`) — recommended for Shared Hosting!
 *   2) Inside the application root (`__DIR__ . '/.env'`) — protected by `.htaccess` / Nginx deny rules.
 * Or you can fill in the fallback values directly in `config.php`.
 */

$__envLoaded = [];
foreach ([dirname(__DIR__) . '/.env', __DIR__ . '/.env'] as $__envFile) {
    if (is_file($__envFile) && is_readable($__envFile)) {
        $__lines = @file($__envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($__lines)) {
            foreach ($__lines as $__line) {
                $__line = trim($__line);
                if ($__line === '' || $__line[0] === '#' || strpos($__line, '=') === false) {
                    continue;
                }
                [$__k, $__v] = explode('=', $__line, 2);
                $__k = trim($__k);
                $__v = trim($__v);
                if (strlen($__v) >= 2 && (($__v[0] === '"' && substr($__v, -1) === '"') || ($__v[0] === "'" && substr($__v, -1) === "'"))) {
                    $__v = substr($__v, 1, -1);
                }
                $__envLoaded[$__k] = $__v;
            }
        }
        break;
    }
}

$__env = static function (string $key, string $default = '') use ($__envLoaded): string {
    if (array_key_exists($key, $__envLoaded) && $__envLoaded[$key] !== '') {
        return $__envLoaded[$key];
    }
    $v = getenv($key);
    return ($v !== false && $v !== '') ? (string)$v : $default;
};

$request_exec_timeout = $__env('REQUEST_EXEC_TIMEOUT', '') !== '' ? (int)$__env('REQUEST_EXEC_TIMEOUT') : null;

$dbhost     = $__env('DB_HOST', 'localhost');
$dbport     = $__env('DB_PORT', '3306');
$dbname     = $__env('DB_NAME', 'YOUR_DB_NAME');
$usernamedb = $__env('DB_USER', 'YOUR_DB_USER');
$passworddb = $__env('DB_PASS', 'YOUR_DB_PASSWORD');

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$dsn = "mysql:host={$dbhost};port={$dbport};dbname={$dbname};charset=utf8mb4";
try {
    $pdo = new PDO($dsn, $usernamedb, $passworddb, $options);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (\PDOException $e) {
    error_log("VoldCloud Bot DB connection failed: " . $e->getMessage());
    http_response_code(503);
    die("Database connection failed. Please verify your configuration.");
}

// Legacy MySQLi handle for modules using $connect
$connect = @mysqli_connect($dbhost, $usernamedb, $passworddb, $dbname, (int)$dbport);
if ($connect) {
    mysqli_set_charset($connect, "utf8mb4");
}

// Telegram Bot & Admin Settings
$APIKEY      = $__env('BOT_TOKEN', 'YOUR_BOT_TOKEN');
$adminnumber = $__env('ADMIN_ID', 'YOUR_TELEGRAM_ADMIN_ID');
$domainhosts = preg_replace('#^https?://#', '', rtrim($__env('APP_DOMAIN', 'bot.example.com'), '/'));
$usernamebot = ltrim($__env('BOT_USERNAME', 'YOUR_BOT_USERNAME'), '@');

// Security & Cron Settings
$bypass_ip_check = strtolower($__env('BYPASS_IP_CHECK', 'true')) === 'true';
if (!defined('BYPASS_IP_CHECK')) {
    define('BYPASS_IP_CHECK', $bypass_ip_check);
}

$cron_secret_key = $__env('CRON_SECRET_KEY', 'REPLACE_WITH_32_CHAR_RANDOM_HEX');
if (!defined('CRON_SECRET_KEY')) {
    define('CRON_SECRET_KEY', $cron_secret_key);
}
