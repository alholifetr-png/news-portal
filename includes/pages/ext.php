<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/ext.php
 *  Description : صفحات اللوحة التي تسجّلها الإضافات
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
$user = require_panel(PANEL);

/* صفحة لوحة تسجّلها إحدى الإضافات عبر register_panel_page() */
$slug = get_str('p');
$page = $GLOBALS['__ext_pages']['panel'][$slug] ?? null;
if (!$page || !ext_panel_page_allowed($page, (string)$user['role'], PANEL)) {
    deny('الصفحة غير متاحة.');
}
$title = (string)($page['opts']['title'] ?? $slug);
// المحتوى يُولَّد قبل رسم اللوحة كي تتمكن الصفحة من إعادة التوجيه (حفظ النماذج) بأمان
$body = ext_run_page($page, $user);
panel_begin($title, 'ext:' . $slug);
echo $body;
panel_end();
