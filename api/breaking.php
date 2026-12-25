<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/breaking.php
 *  Description : API تنبيه الأخبار العاجلة (آخر خبر عاجل منشور)
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

[$lim, $win] = rate_limit_for('api_breaking');
rate_limit_guard('api_breaking', $lim, $win);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=20');
if (setting('breaking_alerts', '1') !== '1') {
    echo json_encode(['ok' => true, 'item' => null], JSON_UNESCAPED_UNICODE);
    exit;
}
$item = cache_remember('breaking_alert', 20, function () {
    $r = public_news(['breaking' => true, 'limit' => 1, 'since' => date('Y-m-d H:i:s', strtotime('-6 hours'))]);
    if (!$r) {
        return false;
    }
    $n = $r[0];
    return ['id' => (int)$n['id'], 'title' => (string)$n['title'], 'url' => abs_url(news_url($n)), 'time' => (string)$n['published_at']];
});
echo json_encode(['ok' => true, 'item' => $item ?: null], JSON_UNESCAPED_UNICODE);
