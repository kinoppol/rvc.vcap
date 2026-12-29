<?php
declare(strict_types=1);

// ใช้: php app/cli/sync-users.php          ดึงเฉพาะที่เปลี่ยนตั้งแต่รอบก่อน (รอบแรกดึงทั้งหมด)
//      php app/cli/sync-users.php --full   ดึงทั้งหมดใหม่
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';
require APP_DIR . '/portfolio.php';

$args = array_slice($argv, 1);
if (array_diff($args, ['--full'])) {
    fwrite(STDERR, "ใช้: php app/cli/sync-users.php [--full]\n");
    exit(2);
}
try {
    echo oa_sync_summary(oa_sync(in_array('--full', $args, true))), "\n";
} catch (Throwable $ex) {
    if (!$ex instanceof OaException) error_log((string)$ex);
    fwrite(STDERR, 'ซิงค์ไม่สำเร็จ: ' . $ex->getMessage() . "\n");
    exit(1);
}
