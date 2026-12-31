<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : comment.php
 *  Description : استقبال التعليقات والردود وحذفها (POST + CSRF)
 *  Version     : 2.5.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (in_array($_POST['action'] ?? '', ['like', 'report'], true)) {
        rate_limit_guard('react', 30, 600); // حدّ مستقل حتى لا يستهلك التفاعل حصة التعليقات
    } else {
        [$lim, $win] = rate_limit_for('comment');
        rate_limit_guard('comment', $lim, $win);
    }
}

if (!is_post()) {
    redirect('');
}
csrf_guard();

$action = post_str('action', 'add');
$type = post_str('type');
$id = post_int('id');
if (!isset(comment_types()[$type]) || $id <= 0) {
    redirect('');
}
$entityUrl = comment_entity_url($type, $id);
if ($entityUrl === null) {
    render_404('المحتوى المطلوب غير موجود.');
}
$u = current_user();

// لا نحوّل إلى رابط محتوى غير منشور (يكشف عنوان المسودة أو الخبر المحظور نشره)
if ($action !== 'delete' && comment_target($type, $id) === null) {
    redirect(url(''));
}

if ($action === 'delete') {
    $cid = post_int('comment_id');
    $c = db_row('SELECT * FROM comments WHERE id = ? AND entity_type = ? AND entity_id = ?', [$cid, $type, $id]);
    if (!$u || !$c || !can('comment.delete', $c)) {
        comment_flash('error', 'لا يمكنك حذف هذا التعليق.');
    } else {
        comment_delete_tree($cid);
        log_activity('comment.delete', 'comment', $cid, $type . '#' . $id);
        comment_flash('success', 'تم حذف التعليق.');
    }
    redirect($entityUrl . '#comments');
}

if ($action === 'like' || $action === 'report') {
    $cid = post_int('comment_id');
    $ok = $u && db_val("SELECT id FROM comments WHERE id = ? AND entity_type = ? AND entity_id = ? AND status = 'approved'", [$cid, $type, $id]);
    comment_flash($ok ? 'success' : 'error', $ok ? comment_react($cid, (int)$u['id'], $action) : 'سجّل دخولك للتفاعل مع التعليقات.');
    redirect($entityUrl . '#comments');
}

// إضافة تعليق/رد
if ($u && !can('comment.moderate') && !turnstile_ok()) {
    comment_flash('error', 'تعذّر التحقق من أنك لست روبوتاً. أعد المحاولة.');
    redirect($entityUrl . '#comments');
}
if (!$u) {
    $next = safe_next_path((string)parse_url($entityUrl, PHP_URL_PATH));
    redirect(url('login.php' . ($next !== '' ? '?next=' . rawurlencode($next . '#comments') : '')));
}
if (!can('comment.post')) {
    comment_flash('error', 'ليست لديك صلاحية التعليق.');
    redirect($entityUrl . '#comments');
}
$target = comment_target($type, $id);
if (!$target) {
    comment_flash('error', 'التعليقات مغلقة على هذا المحتوى.');
    redirect($entityUrl . '#comments');
}
[$ok, $msg, $newId, $status] = comment_add($u, $type, $id, (string)($_POST['body'] ?? ''), post_int('reply_to'));
comment_flash($ok ? ($status === 'approved' ? 'success' : 'info') : 'error', $msg);
redirect($entityUrl . ($ok && $status === 'approved' ? '#comment-' . $newId : '#comments'));
