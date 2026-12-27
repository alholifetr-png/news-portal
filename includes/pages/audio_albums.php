<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/audio_albums.php
 *  Description : صفحة الألبومات الصوتية
 *  Version     : 2.1.0 (Hooks API 1)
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
            flash('error', 'اسم الألبوم الصوتي مطلوب.');
            panel_back('audio_albums.php');
        }
        $old = $id ? db_row('SELECT * FROM audio_albums WHERE id = ?', [$id]) : null;
        $data = [
            'name' => $name,
            'description' => mb_substr(post_str('description'), 0, 500) ?: null,
            'sort_order' => post_int('sort_order'),
        ];

        if (!empty($_FILES['cover']['name']) && (int)($_FILES['cover']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
            try {
                $t = save_uploaded_image($_FILES['cover']);
                delete_upload($t['path']);
                if ($old && !empty($old['cover_thumb'])) {
                    delete_upload($old['cover_thumb']);
                }
                $data['cover_thumb'] = $t['thumb'];
            } catch (Throwable $e) {
                flash('error', $e->getMessage());
                panel_back('audio_albums.php');
            }
        } elseif ($old && post_str('remove_cover') === '1') {
            delete_upload($old['cover_thumb']);
            $data['cover_thumb'] = null;
        }

        if ($old) {
            $data['slug'] = unique_slug('audio_albums', 'slug', $name, $id);
            db_update('audio_albums', $data, 'id = ?', [$id]);
            log_activity('album.update', 'audio_album', $id, $name);
            flash('success', 'تم تحديث الألبوم الصوتي.');
        } else {
            $data['slug'] = unique_slug('audio_albums', 'slug', $name);
            $data['created_by'] = (int)$user['id'];
            $data['created_at'] = now();
            $nid = db_insert('audio_albums', $data);
            log_activity('album.create', 'audio_album', $nid, $name);
            flash('success', 'تم إنشاء الألبوم الصوتي.');
        }
    } elseif ($action === 'delete') {
        $a = db_row('SELECT * FROM audio_albums WHERE id = ?', [$id]);
        if ($a) {
            db_update('audios', ['album_id' => null], 'album_id = ?', [$id]);
            db_update('news', ['audio_album_id' => null], 'audio_album_id = ?', [$id]);
            delete_upload($a['cover_thumb']);
            db_delete('audio_albums', 'id = ?', [$id]);
            log_activity('album.delete', 'audio_album', $id, (string)$a['name']);
            flash('success', 'حُذف الألبوم (المقاطع الصوتية بقيت في المكتبة).');
        }
    }
    panel_back('audio_albums.php');
}

$editId = get_int('edit');
$edit = $editId ? db_row('SELECT * FROM audio_albums WHERE id = ?', [$editId]) : null;
$albums = audio_albums_with_counts(false);

panel_begin('الألبومات الصوتية', 'audio_albums');
?>
<div class="grid-side">
  <section class="panel-card">
    <div class="card-head"><h3><?= $edit ? 'تعديل الألبوم' : 'ألبوم صوتي جديد' ?></h3><?php if ($edit): ?><a href="<?= e(panel_url('audio_albums.php')) ?>">إلغاء</a><?php endif; ?></div>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <label class="lbl">اسم الألبوم</label><input class="in" name="name" value="<?= e($edit['name'] ?? '') ?>" maxlength="160" required>
      <label class="lbl">الوصف</label><textarea class="in" name="description" rows="3" maxlength="500"><?= e($edit['description'] ?? '') ?></textarea>
      <label class="lbl">الترتيب <small>(الأصغر يظهر أولاً)</small></label><input class="in" type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? 0) ?>">
      <label class="lbl">صورة غلاف مخصصة <small>(اختياري — وإلا يُؤخذ غلاف أحدث مقطع تلقائياً)</small></label>
      <input class="in" type="file" name="cover" accept="image/jpeg,image/png,image/webp">
      <?php if ($edit && !empty($edit['cover_thumb'])): ?>
        <label class="chk"><input type="checkbox" name="remove_cover" value="1"><span>إزالة الغلاف المخصص واستخدام التلقائي</span></label>
      <?php endif; ?>
      <div class="btn-row" style="margin-top:16px"><button class="btn btn-primary" type="submit"><?= $edit ? 'حفظ التعديلات' : 'إنشاء الألبوم' ?></button></div>
    </form>
  </section>

  <section>
    <?php if ($albums): ?>
    <div class="album-admin">
      <?php foreach ($albums as $a): ?>
        <div class="aa">
          <div class="aa-cover"><?php if ($a['cover_url']): ?><img src="<?= e($a['cover_url']) ?>" alt="" loading="lazy"><?php else: ?><span><?= icon('music', 30) ?></span><?php endif; ?></div>
          <div class="aa-body">
            <b><?= e($a['name']) ?></b>
            <small><?= (int)$a['audios_count'] ?> مقطع</small>
            <div class="row-actions">
              <a class="ib" title="المقاطع الصوتية" href="<?= e(panel_url('audios.php?album=' . (int)$a['id'])) ?>"><?= icon('music', 16) ?></a>
              <a class="ib" title="تعديل" href="<?= e(panel_url('audio_albums.php?edit=' . (int)$a['id'])) ?>"><?= icon('edit', 16) ?></a>
              <a class="ib" title="عرض في الموقع" target="_blank" rel="noopener" href="<?= e(audio_album_url($a)) ?>"><?= icon('external', 16) ?></a>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button class="ib danger" type="submit" title="حذف" data-confirm="حذف الألبوم الصوتي؟ ستبقى المقاطع الصوتية في المكتبة بدون ألبوم."><?= icon('trash', 16) ?></button></form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
      <div class="panel-card"><div class="empty-p"><?= icon('music', 44) ?><p>لا توجد ألبومات فيديو بعد.</p></div></div>
    <?php endif; ?>
  </section>
</div>
<?php panel_end(); ?>