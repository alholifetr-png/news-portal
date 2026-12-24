<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/panel_search.php
 *  Description : بحث سريع داخل لوحة التحكم (أخبار، تصنيفات، مستخدمين)
 *  Version     : 1.8.8 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

[$lim, $win] = rate_limit_for('panel_search');
rate_limit_guard('panel_search', $lim, $win);
$user = require_staff_json();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$q = trim(mb_substr(get_str('q'), 0, 80));
if (mb_strlen($q) < 2) {
    echo json_encode(['ok' => true, 'items' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$like = '%' . like_escape($q) . '%';
$items = [];

// أخبار
if (can('news.view_all') || can('news.create')) {
    $scope = can('news.view_all') ? '1=1' : 'author_id = ' . (int)$user['id'];
    $news = db_all(
        "SELECT id, title, status FROM news WHERE {$scope} AND (title LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!') ORDER BY updated_at DESC LIMIT 8",
        [$like, $like]
    );
    foreach ($news as $n) {
        $items[] = [
            't' => (string)$n['title'],
            'u' => panel_url('news_edit.php?id=' . (int)$n['id']),
            'k' => 'خبر · ' . status_label((string)$n['status']),
        ];
    }
}

// تصنيفات
$cats = db_all("SELECT id, name FROM categories WHERE name LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!' ORDER BY sort_order ASC LIMIT 6", [$like, $like]);
foreach ($cats as $c) {
    $items[] = [
        't' => (string)$c['name'],
        'u' => panel_url('categories.php') . '#cat-' . (int)$c['id'],
        'k' => 'تصنيف',
    ];
}

// مستخدمون (للمدير والمحرر)
if (in_array($user['role'], ['admin', 'editor'], true)) {
    $users = db_all(
        "SELECT id, name, username, role FROM users WHERE role <> 'member' AND (name LIKE ? ESCAPE '!' OR username LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!') ORDER BY name ASC LIMIT 6",
        [$like, $like, $like]
    );
    foreach ($users as $u) {
        $items[] = [
            't' => (string)$u['name'] . ' (@' . $u['username'] . ')',
            'u' => panel_url('users.php') . (can('users.manage') ? '?q=' . rawurlencode((string)$u['username']) : ''),
            'k' => 'عضو · ' . role_label((string)$u['role']),
        ];
    }
}

echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
