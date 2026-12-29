<?php
declare(strict_types=1);

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('ต้องใช้ PHP 8.2 ขึ้นไป (ปัจจุบัน ' . PHP_VERSION . ')');
}

define('ROOT_DIR', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('STORAGE_DIR', ROOT_DIR . '/storage');
define('APP_NAME', 'VCAP');

mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Bangkok');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (is_writable(STORAGE_DIR . '/logs')) {
    ini_set('error_log', STORAGE_DIR . '/logs/php.log');
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_name('VCAPSESS');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    ini_set('session.use_strict_mode', '1');
    session_start();
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}

require APP_DIR . '/core.php';
require APP_DIR . '/Migrator.php';
require APP_DIR . '/sections.php';
require APP_DIR . '/oa.php';
require APP_DIR . '/ui.php';
