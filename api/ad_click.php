<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/ad_click.php
 *  Description : عدّ نقرات الإعلانات
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/** يعدّ نقرة على خانة إعلانية (طلب sendBeacon من الموقع) */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

$slot = post_str('slot');
$sameSite = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') === 'same-origin';
if (is_post() && $sameSite && (int)setting('schema_version', '1') >= 21
    && in_array($slot, ['header', 'home_mid', 'article_top', 'article_mid', 'sidebar'], true)
    && empty($_SESSION['ad_clicked'][$slot])) { // نقرة واحدة لكل خانة في الجلسة
    rate_limit_guard('ad_click', 20, 600);
    $conflict = db_driver() === 'sqlite' ? 'ON CONFLICT(stat_date, slot) DO UPDATE SET' : 'ON DUPLICATE KEY UPDATE';
    dbq("INSERT INTO ad_clicks (stat_date, slot, clicks) VALUES (?, ?, 1) $conflict clicks = clicks + 1", [date('Y-m-d'), $slot]);
    $_SESSION['ad_clicked'][$slot] = 1;
}
http_response_code(204);
