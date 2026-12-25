<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/albums.php
 *  Description : صفحة ألبومات الصور
 *  Version     : 1.10.0 (Hooks API 1)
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
if (!can('albums.manage')) {
    deny();
}

$action = panel_post_action();
if ($action !== '') {
    $id = post_int('id');
    if ($action === 'save') {
        $name = mb_substr(post_str('name'), 0, 160);
        if ($name === '') {
            flash('error', 'اسم الألبوم مطلوب.');
            panel_back('albums.php');
        }
        $data = ['name' => $name, 'description' => mb_substr(post_str('description'), 0, 500) ?: null, 'sort_order' => post_int('sort_order')];
        if ($id && db_val('SELECT COUNT(*) FROM albums WHERE id = ?', [$id])) {
            $data['slug'] = unique_slug('albums', 'slug', $name, $id);
            $cov = post_int('cover_media_id');
            $data['cover_media_id'] = $cov && db_val('SELECT COUNT(*) FROM media WHERE id = ? AND album_id = ?', [$cov, $id]) ? $cov : null;
            db_update('albums', $data, 'id = ?', [$id]);
            log_activity('album.update', 'album', $id, $name);
            flash('success', 'تم تحديث الألبوم.');
        } else {
            $data['slug'] = unique_slug('albums', 'slug', $name);
            $data['created_by'] = (int)$user['id'];
            $data['created_at'] = now();
            $nid = db_insert('albums', $data);
            log_activity('album.create', 'album', $nid, $name);
            flash('success', 'تم إنشاء الألبوم.');
        }
    } elseif ($action === 'delete') {
        $a = db_row('SELECT * FROM albums WHERE id = ?', [$id]);
        if ($a) {
            db_update('media', ['album_id' => null], 'album_id = ?', [$id]);
            db_delete('albums', 'id = ?', [$id]);
            log_activity('album.delete', 'album', $id, (string)$a['name']);
            flash('success', 'حُذف الألبوم (الصور بقيت في المكتبة).');
        }
    }
    panel_back('albums.php');
}

$editId = get_int('edit');
$edit = $editId ? db_row('SELECT * FROM albums WHERE id = ?', [$editId]) : null;
$albums = albums_with_counts();
$editMedia = $edit ? db_all('SELECT id, thumb_path, title FROM media WHERE album_id = ? ORDER BY id DESC LIMIT 60', [$editId]) : [];

panel_begin('الألبومات', 'albums');
?>
<div class="grid-side">
  <section class="panel-card">
    <div class="card-head"><h3><?= $edit ? 'تعديل الألبوم' : 'ألبوم جديد' ?></h3><?php if ($edit): ?><a href="<?= e(panel_url('albums.php')) ?>">إلغاء</a><?php endif; ?></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <label class="lbl">اسم الألبوم</label><input class="in" name="name" value="<?= e($edit['name'] ?? '') ?>" maxlength="160" required>
      <label class="lbl">الوصف</label><textarea class="in" name="description" rows="3" maxlength="500"><?= e($edit['description'] ?? '') ?></textarea>
      <label class="lbl">الترتيب <small>(الأصغر يظهر أولاً)</small></label><input class="in" type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? 0) ?>">
      <?php if ($edit && $editMedia): ?>
        <label class="lbl">غلاف الألبوم</label>
        <div class="cover-choices">
          <label class="cc"><input type="radio" name="cover_media_id" value="0" <?= !$edit['cover_media_id'] ? 'checked' : '' ?>><span class="cc-auto">تلقائي</span></label>
          <?php foreach ($editMedia as $m): ?>
            <label class="cc"><input type="radio" name="cover_media_id" value="<?= (int)$m['id'] ?>" <?= (int)$edit['cover_media_id'] === (int)$m['id'] ? 'checked' : '' ?>><img src="<?= e(upload_url($m['thumb_path'])) ?>" alt="<?= e($m['title']) ?>" loading="lazy"></label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="btn-row" style="margin-top:16px"><button class="btn btn-primary" type="submit"><?= $edit ? 'حفظ التعديلات' : 'إنشاء الألبوم' ?></button></div>
    </form>
  </section>

  <section>
    <?php if ($albums): ?>
    <div class="album-admin">
      <?php foreach ($albums as $a): ?>
        <div class="aa">
          <div class="aa-cover"><?php if ($a['cover_thumb']): ?><img src="<?= e(upload_url($a['cover_thumb'])) ?>" alt="" loading="lazy"><?php else: ?><span><?= icon('album', 30) ?></span><?php endif; ?></div>
          <div class="aa-body">
            <b><?= e($a['name']) ?></b>
            <small><?= (int)$a['photos_count'] ?> صورة</small>
            <div class="row-actions">
              <a class="ib" title="الصور" href="<?= e(panel_url('media.php?album=' . (int)$a['id'])) ?>"><?= icon('image', 16) ?></a>
              <a class="ib" title="تعديل" href="<?= e(panel_url('albums.php?edit=' . (int)$a['id'])) ?>"><?= icon('edit', 16) ?></a>
              <a class="ib" title="عرض في الموقع" target="_blank" rel="noopener" href="<?= e(album_url($a)) ?>"><?= icon('external', 16) ?></a>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button class="ib danger" type="submit" title="حذف" data-confirm="حذف الألبوم؟ ستبقى الصور في المكتبة بدون ألبوم."><?= icon('trash', 16) ?></button></form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
      <div class="panel-card"><div class="empty-p"><?= icon('album', 44) ?><p>لا توجد ألبومات بعد.</p></div></div>
    <?php endif; ?>
  </section>
</div>
<?php panel_end(); ?>
