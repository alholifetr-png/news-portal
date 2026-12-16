<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require_once __DIR__ . '/version.php';

require_once __DIR__ . '/helpers.php';

$__configFile = __DIR__ . '/config.php';
if (is_file($__configFile)) {
    $CONFIG = require $__configFile;
} elseif (defined('APP_INSTALLING')) {
    $CONFIG = [];
} else {
    header('Location: ' . detect_base_path() . '/install/');
    exit;
}
$GLOBALS['CONFIG'] = $CONFIG;

date_default_timezone_set((string)($CONFIG['timezone'] ?? 'Asia/Riyadh'));
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/cache.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/upgrade.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/repo.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/panel.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/updater.php';

if (!defined('APP_UPDATING') && !defined('APP_INSTALLING') && upd_maintenance_active()) {
    http_response_code(503);
    header('Retry-After: 120');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>صيانة</title><body style="font-family:sans-serif;text-align:center;padding:80px 20px;direction:rtl"><h2>الموقع قيد التحديث</h2><p>سنعود خلال دقائق قليلة.</p></body>';
    exit;
}

start_secure_session();
send_security_headers();
maybe_upgrade_schema();