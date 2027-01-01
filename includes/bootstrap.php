<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/bootstrap.php
 *  Description : الإقلاع: تحميل النواة والإعدادات والجلسة والترخيص والإضافات
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/hooks.php';
require_once __DIR__ . '/credit_guard.php';
credit_guard_start();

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
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/secrets.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/extend.php';
require_once __DIR__ . '/widgets.php';
require_once __DIR__ . '/upgrade.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/scanner.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/r2.php';
require_once __DIR__ . '/repo.php';
require_once __DIR__ . '/audio.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/panel.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/members.php';
require_once __DIR__ . '/google.php';
require_once __DIR__ . '/comments.php';
require_once __DIR__ . '/integrations.php';
require_once __DIR__ . '/presets.php';
require_once __DIR__ . '/ai.php';
require_once __DIR__ . '/newsletter.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/home.php';
require_once __DIR__ . '/updater.php';
require_once __DIR__ . '/plugin_manager.php';
require_once __DIR__ . '/license.php';

start_secure_session();
send_security_headers();
if (cfg('db') !== null) {
    license_guard();
    maybe_upgrade_schema();
    if (function_exists('publish_due_news')) {
        publish_due_news();
    }
    ext_boot();
}