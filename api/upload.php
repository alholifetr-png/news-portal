<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/upload.php
 *  Description : API رفع الصور والملفات
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

// يُطبَّق الحد بعد التحقق من الصلاحية أدناه إن أمكن
$user = require_staff_json();
[$lim, $win] = rate_limit_for('upload');
rate_limit_guard('upload', $lim, $win, 'user:' . (string)(current_user()['id'] ?? client_ip()));

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'طريقة الطلب غير مسموحة.'], 405);
}
csrf_guard(true);
if (!can('media.upload')) {
    json_out(['ok' => false, 'error' => 'ليست لديك صلاحية الرفع.'], 403);
}

$isCover = post_int('cover') === 1; // صورة غلاف: لا تدخل مكتبة الصور
$albumId = $isCover ? 0 : post_int('album_id');
if ($albumId && !db_val('SELECT COUNT(*) FROM albums WHERE id = ?', [$albumId])) {
    $albumId = 0;
}

$files = normalize_files($_FILES['files'] ?? ($_FILES['file'] ?? []));
if (!$files) {
    json_out(['ok' => false, 'error' => 'لم يصل أي ملف. قد يتجاوز الحجم الحد المسموح في السيرفر.'], 400);
}
if (count($files) > 30) {
    json_out(['ok' => false, 'error' => 'الحد الأقصى 30 صورة في المرة الواحدة.'], 400);
}

$items = [];
$errors = [];
foreach ($files as $f) {
    $name = (string)($f['name'] ?? 'ملف');
    try {
        $r = save_uploaded_image($f);
        $id = db_insert('media', [
            'title' => $r['title'], 'alt' => $r['title'], 'caption' => null, 'path' => $r['path'], 'thumb_path' => $r['thumb'],
            'width' => $r['width'], 'height' => $r['height'], 'size' => $r['size'], 'mime' => $r['mime'],
            'album_id' => $albumId ?: null, 'is_cover' => $isCover ? 1 : 0, 'uploaded_by' => (int)$user['id'], 'created_at' => now(),
        ]);
        log_activity($isCover ? 'media.cover' : 'media.upload', 'media', $id, $r['title']);
        $items[] = [
            'id' => $id, 'title' => $r['title'], 'alt' => $r['title'],
            'url' => upload_url($r['path']), 'thumb' => upload_url($r['thumb']),
            'width' => $r['width'], 'height' => $r['height'],
        ];
    } catch (Throwable $e) {
        $errors[] = $name . ': ' . $e->getMessage();
    }
}

json_out(['ok' => $items !== [], 'items' => $items, 'errors' => $errors, 'error' => $items ? '' : ($errors[0] ?? 'فشل الرفع.')], $items ? 200 : 422);
