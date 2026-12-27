<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/audio_upload.php
 *  Description : واجهة رفع الملفات الصوتية
 *  Version     : 2.1.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_staff_json();
[$lim, $win] = rate_limit_for('upload');
rate_limit_guard('upload', $lim, $win, 'user:' . (string)$user['id']);

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'طريقة الطلب غير مسموحة.'], 405);
}
csrf_guard(true);
if (!can('audio.create')) {
    json_out(['ok' => false, 'error' => 'ليست لديك صلاحية الرفع.'], 403);
}

$albumId = post_int('album_id');
if ($albumId && !db_val('SELECT COUNT(*) FROM audio_albums WHERE id = ?', [$albumId])) {
    $albumId = 0;
}
$publish = post_int('publish') === 1 && can('audio.publish');

$files = normalize_files($_FILES['files'] ?? ($_FILES['file'] ?? []));
if (!$files) {
    json_out(['ok' => false, 'error' => 'لم يصل أي ملف. قد يتجاوز الحجم الحد المسموح في السيرفر.'], 400);
}
if (count($files) > 20) {
    json_out(['ok' => false, 'error' => 'الحد الأقصى 20 ملفاً في المرة الواحدة.'], 400);
}
$duration = preg_match('/^\d{1,2}(:\d{2}){1,2}$/', post_str('duration')) ? post_str('duration') : null;

$items = [];
$errors = [];
foreach ($files as $f) {
    $name = (string)($f['name'] ?? 'ملف');
    try {
        $r = save_uploaded_audio($f);
        $title = trim((string)preg_replace('/[_\-]+/', ' ', (string)pathinfo($name, PATHINFO_FILENAME)));
        $title = mb_substr($title !== '' ? $title : 'مقطع صوتي', 0, 190);
        $id = db_insert('audios', [
            'title' => $title, 'source' => 'file', 'file_path' => $r['path'], 'duration' => count($files) === 1 ? $duration : null,
            'album_id' => $albumId ?: null, 'status' => $publish ? 'published' : 'draft', 'published_at' => $publish ? now() : null,
            'is_featured' => 0, 'views' => 0, 'created_by' => (int)$user['id'], 'created_at' => now(),
        ]);
        log_activity('audio.create', 'audio', $id, $title);
        $items[] = ['id' => $id, 'title' => $title];
    } catch (Throwable $e) {
        $errors[] = $name . ': ' . $e->getMessage();
    }
}

json_out(['ok' => $items !== [], 'items' => $items, 'errors' => $errors, 'error' => $items ? '' : ($errors[0] ?? 'فشل الرفع.')], $items ? 200 : 422);
