<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/search.php
 *  Description : API البحث الفوري (نتائج مختصرة للأخبار المنشورة)
 *  Version     : 1.8.7 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

[$lim, $win] = rate_limit_for('api_search');
rate_limit_guard('api_search', $lim, $win);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=30');
$q = trim(mb_substr(get_str('q'), 0, 60));
if (setting('live_search', '1') !== '1' || mb_strlen($q) < 2) {
    echo json_encode(['ok' => true, 'items' => []], JSON_UNESCAPED_UNICODE);
    exit;
}
// حد بسيط للطلبات لكل زائر لتخفيف الحمل
$k = 'ls_' . md5(client_ip()) . '_' . date('YmdHi');
$cnt = (int)cache_get($k, 90) + 1;
cache_set($k, $cnt);
if ($cnt > 40) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'items' => []]);
    exit;
}
$res = public_news(['q' => $q, 'limit' => 6]);
$items = [];
foreach ($res as $n) {
    $items[] = [
        'title' => (string)$n['title'],
        'url' => news_url($n),
        'cat' => (string)($n['category_name'] ?? ''),
        'ago' => time_ago((string)$n['published_at']),
        'img' => !empty($n['cover_thumb']) ? upload_url((string)$n['cover_thumb']) : '',
    ];
}
echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
