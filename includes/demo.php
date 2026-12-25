<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/demo.php
 *  Description : المحتوى التجريبي
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/**
 * حذف المحتوى التجريبي الذي أُضيف أثناء التثبيت الأولي.
 * لا يحذف أي خبر عدّله المستخدم بعد إنشائه (updated_at مختلف عن created_at)،
 * ولا صورة غلاف ما زالت مستخدمة في خبر باقٍ.
 */
function delete_demo_content(): int
{
    $raw = (string)setting('demo_ids', '');
    $ids = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($ids)) {
        return 0;
    }
    $count = 0;
    foreach (($ids['news'] ?? []) as $id) {
        $n = db_row('SELECT created_at, updated_at FROM news WHERE id = ?', [(int)$id]);
        if ($n && $n['created_at'] === $n['updated_at']) {
            $count += db_delete('news', 'id = ?', [(int)$id]);
            db_delete('news_tags', 'news_id = ?', [(int)$id]);
            db_delete('news_revisions', 'news_id = ?', [(int)$id]);
        }
    }
    foreach (($ids['media'] ?? []) as $id) {
        $id = (int)$id;
        if ((int)db_val('SELECT COUNT(*) FROM news WHERE cover_id = ?', [$id]) > 0) {
            continue;
        }
        $m = db_row('SELECT path, thumb_path FROM media WHERE id = ?', [$id]);
        if ($m) {
            delete_upload($m['path']);
            delete_upload($m['thumb_path']);
            db_delete('media', 'id = ?', [$id]);
        }
    }
    foreach (($ids['albums'] ?? []) as $id) {
        if (!(int)db_val('SELECT COUNT(*) FROM media WHERE album_id = ?', [(int)$id])) {
            db_delete('albums', 'id = ?', [(int)$id]);
        }
    }
    set_setting('demo_ids', '');
    return $count;
}
