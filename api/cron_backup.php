<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/cron_backup.php
 *  Description : نسخة احتياطية تلقائية إلى Cloudflare R2 عبر الكرون (CLI أو رابط بمفتاح سري)
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

$cli = PHP_SAPI === 'cli';
$say = static function (string $msg, int $code = 200) use ($cli): never {
    if (!$cli) {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo $msg . "\n";
    exit($cli ? ($code >= 400 ? 1 : 0) : 0);
};

if (!$cli) {
    $given = (string)($_GET['key'] ?? ($_SERVER['HTTP_X_CRON_KEY'] ?? ''));
    $real = (string)setting('r2_cron_key', '');
    if ($real === '' || $given === '' || !hash_equals($real, $given)) {
        $say('Forbidden', 403);
    }
}
$force = $cli ? in_array('--force', $argv ?? [], true) : (($_GET['force'] ?? '') === '1');

if (!r2_backup_on()) {
    $say('R2 backup is disabled or not configured.', 409);
}
if (!$force && !r2_backup_due()) {
    $say('Not due yet.');
}

$lock = @fopen(APP_ROOT . '/cache/r2_backup.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    $say('Another backup is already running.', 409);
}
try {
    $name = updater_create_backup();
    $st = r2_backup_status();
    if (empty($st['ok']) || ($st['name'] ?? '') !== $name) {
        $say('Backup created locally but the upload to R2 failed: ' . (string)($st['error'] ?? 'unknown error'), 500);
    }
    r2_backup_local_cleanup($name);
    log_activity('system.backup', 'system', null, 'نسخة احتياطية تلقائية إلى R2: ' . $name);
    $say('OK ' . $name);
} catch (Throwable $e) {
    $say('Backup failed: ' . $e->getMessage(), 500);
}
