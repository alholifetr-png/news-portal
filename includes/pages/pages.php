<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/pages.php
 *  Description : إدارة الصفحات الثابتة والرسائل
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
$user = require_panel(PANEL);
if ($user['role'] !== 'admin') {
    deny();
}
$action = panel_post_action();
if ($action === 'save') {
    $id = post_int('id');
    $slug = trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', post_str('slug') ?: post_str('title')), '-');
    $d = ['title' => mb_substr(trim(post_str('title')), 0, 200), 'slug' => mb_substr($slug, 0, 120), 'body' => clean_html((string)($_POST['body'] ?? ''))];
    if ($d['title'] === '' || $d['slug'] === '' || db_all('SELECT id FROM pages WHERE slug = ? AND id <> ?', [$d['slug'], $id])) {
        flash('error', 'العنوان مطلوب ويجب ألا يتكرر الرابط.');
    } else {
        $id ? db_update('pages', $d, 'id = ?', [$id]) : db_insert('pages', $d + ['created_at' => now()]);
        flash('success', 'تم حفظ الصفحة.');
    }
    panel_back('pages.php');
}
if ($action === 'delete' || $action === 'delete_msg') {
    db_delete($action === 'delete' ? 'pages' : 'contact_messages', 'id = ?', [post_int('id')]);
    log_activity('content.delete', $action === 'delete' ? 'page' : 'contact', post_int('id'), '');
    flash('success', 'تم الحذف.');
    panel_back('pages.php');
}
$edit = db_all('SELECT * FROM pages WHERE id = ?', [(int)get_str('edit')])[0] ?? [];
$del = fn(string $a, int $id) => '<form method="post" style="display:inline" onsubmit="return confirm(\'تأكيد الحذف؟\')">' . csrf_field()
    . '<input type="hidden" name="action" value="' . $a . '"><input type="hidden" name="id" value="' . $id . '"><button class="btn btn-ghost btn-sm">حذف</button></form>';
panel_begin('الصفحات والرسائل', 'pages');
?>
<section class="panel-card">
  <h2><?= $edit ? 'تعديل صفحة' : 'صفحة جديدة' ?></h2>
  <form method="post" style="display:grid;gap:10px">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <input class="in" name="title" placeholder="العنوان (من نحن، سياسة الخصوصية...)" required value="<?= e($edit['title'] ?? '') ?>">
    <input class="in" name="slug" placeholder="الرابط (اختياري)" value="<?= e($edit['slug'] ?? '') ?>">
    <textarea class="in" name="body" rows="10" placeholder="المحتوى (نص أو HTML)"><?= e($edit['body'] ?? '') ?></textarea>
    <button class="btn btn-primary">حفظ</button>
  </form>
  <?php foreach (db_all('SELECT id, slug, title FROM pages ORDER BY id') as $p): ?>
    <p><a href="<?= e(url('page.php?slug=' . rawurlencode($p['slug']))) ?>" target="_blank"><?= e($p['title']) ?></a>
      <a class="btn btn-ghost btn-sm" href="?edit=<?= (int)$p['id'] ?>">تعديل</a> <?= $del('delete', (int)$p['id']) ?></p>
  <?php endforeach; ?>
</section>
<section class="panel-card">
  <h2>رسائل «اتصل بنا» (آخر 100)</h2>
  <?php foreach (db_all('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 100') as $m): ?>
    <article><h3><?= e($m['subject']) ?></h3><p><?= e($m['name']) ?> — <?= e($m['email']) ?> — <?= e($m['created_at']) ?></p>
      <p><?= nl2br(e($m['message'])) ?></p><?= $del('delete_msg', (int)$m['id']) ?></article>
  <?php endforeach; ?>
</section>
<?php panel_end(); ?>
