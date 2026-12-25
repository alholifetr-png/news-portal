<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/media.php
 *  Description : API مكتبة الوسائط
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff_json();

$page = max(1, get_int('page', 1));
$q = mb_substr(get_str('q'), 0, 60);
$album = get_int('album');
$per = 24;

$w = ['is_cover = 0'];
$p = [];
if ($q !== '') {
    $w[] = "(title LIKE ? ESCAPE '!' OR caption LIKE ? ESCAPE '!')";
    $like = '%' . like_escape($q) . '%';
    array_push($p, $like, $like);
}
if ($album) {
    $w[] = 'album_id = ?';
    $p[] = $album;
}
$where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
$total = (int)db_val('SELECT COUNT(*) FROM media' . $where, $p);
$pg = paginate($total, $per, $page);
$rows = db_all('SELECT id, title, alt, path, thumb_path, width, height FROM media' . $where . ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . $pg['offset'], $p);

json_out([
    'ok' => true,
    'page' => $pg['page'],
    'pages' => $pg['pages'],
    'total' => $total,
    'items' => array_map(fn($r) => [
        'id' => (int)$r['id'],
        'title' => (string)$r['title'],
        'alt' => (string)($r['alt'] ?? ''),
        'url' => upload_url($r['path']),
        'thumb' => upload_url($r['thumb_path']),
        'width' => (int)$r['width'],
        'height' => (int)$r['height'],
    ], $rows),
]);
