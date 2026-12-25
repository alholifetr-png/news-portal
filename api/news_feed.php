<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/news_feed.php
 *  Description : تغذية الأخبار للتحميل التدريجي
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

[$lim, $win] = rate_limit_for('api_search');
rate_limit_guard('api_feed', max(20, $lim), $win);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=20');

$catId = get_int('cat');
$tagId = get_int('tag');
$order = get_str('order') === 'views' ? 'views' : 'latest';
$perPage = max(6, min(24, get_int('per', (int)setting('per_page', 12))));
$page = max(1, get_int('page', 1));

$exclude = [];
foreach (explode(',', get_str('exclude')) as $x) {
    $x = (int)trim($x);
    if ($x > 0) { $exclude[] = $x; }
}

$exclude = array_slice(array_values(array_unique($exclude)), 0, 100); // سقف لحجم الاستعلام

$filters = ['limit' => $perPage, 'offset' => ($page - 1) * $perPage, 'order' => $order];
if ($exclude) {
    $filters['exclude'] = $exclude;
}
if ($catId > 0) {
    $filters['category_id'] = $catId;
}
if ($tagId > 0) {
    $filters['tag_id'] = $tagId;
}

$total = public_news_count($filters);
$items = $total ? public_news($filters) : [];
$html = '';
foreach ($items as $n) {
    $html .= news_card($n);
}
$hasMore = ($page * $perPage) < $total;

echo json_encode([
    'ok'       => true,
    'page'     => $page,
    'total'    => $total,
    'has_more' => $hasMore,
    'html'     => $html,
], JSON_UNESCAPED_UNICODE);
