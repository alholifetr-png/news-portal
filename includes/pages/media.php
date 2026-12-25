<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/media.php
 *  Description : صفحة مكتبة الصور
 *  Version     : 2.0.6 (Hooks API 1)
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
$uid = (int)$user['id'];

$albums = db_all('SELECT id, name FROM albums ORDER BY sort_order, id DESC');

/* ---------- الإجراءات ---------- */
$action = panel_post_action();
if ($action !== '' && $action !== 'bulk') {
    $mid = post_int('id');
    $m = db_row('SELECT * FROM media WHERE id = ?', [$mid]);
    if (!$m) {
        flash('error', 'الصورة غير موجودة.');
        panel_back('media.php');
    }
    if ($action === 'update') {
        if (!can('media.edit', $m)) {
            deny();
        }
        $aid = post_int('album_id');
        if ($aid && !db_val('SELECT COUNT(*) FROM albums WHERE id = ?', [$aid])) {
            $aid = 0;
        }
        db_update('media', [
            'title' => mb_substr(post_str('title'), 0, 190), 'alt' => mb_substr(post_str('alt'), 0, 250),
            'caption' => mb_substr(post_str('caption'), 0, 500) ?: null, 'album_id' => $aid ?: null,
        ], 'id = ?', [$mid]);
        log_activity('media.update', 'media', $mid, (string)$m['title']);
        flash('success', 'تم تحديث بيانات الصورة.');
    } elseif ($action === 'delete') {
        if (!can('media.delete', $m)) {
            deny();
        }
        $used = (int)db_val('SELECT COUNT(*) FROM news WHERE cover_id = ?', [$mid]);
        if ($used > 0) {
            flash('error', 'لا يمكن حذف الصورة لأنها مستخدمة كغلاف في ' . $used . ' خبر. غيّر الغلاف أولاً.');
        } else {
            delete_upload($m['path']);
            delete_upload($m['thumb_path']);
            db_update('albums', ['cover_media_id' => null], 'cover_media_id = ?', [$mid]);
            db_delete('media', 'id = ?', [$mid]);
            log_activity('media.delete', 'media', $mid, (string)$m['title']);
            flash('success', 'تم حذف الصورة.');
        }
    }
    panel_back('media.php');
}

if ($action === 'bulk') {
    $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
    $bulkAct = post_str('bulk_act');
    if (!$ids) {
        flash('error', 'لم يُحدد أي صورة.');
        panel_back('media.php');
    }
    $ok = 0;
    $skip = 0;
    if ($bulkAct === 'move') {
        $aid = post_int('bulk_album');
        if ($aid && !db_val('SELECT COUNT(*) FROM albums WHERE id = ?', [$aid])) {
            $aid = 0;
        }
        foreach ($ids as $mid) {
            $m = db_row('SELECT * FROM media WHERE id = ?', [$mid]);
            if (!$m || !can('media.edit', $m)) {
                $skip++;
                continue;
            }
            db_update('media', ['album_id' => $aid ?: null], 'id = ?', [$mid]);
            $ok++;
        }
        flash('success', "نُقلت {$ok} صورة" . ($skip ? " (وتُخطّي {$skip})" : '') . '.');
    } elseif ($bulkAct === 'delete') {
        foreach ($ids as $mid) {
            $m = db_row('SELECT * FROM media WHERE id = ?', [$mid]);
            if (!$m || !can('media.delete', $m)) {
                $skip++;
                continue;
            }
            $used = (int)db_val('SELECT COUNT(*) FROM news WHERE cover_id = ?', [$mid]);
            if ($used > 0) {
                $skip++;
                continue;
            }
            delete_upload($m['path']);
            delete_upload($m['thumb_path']);
            db_update('albums', ['cover_media_id' => null], 'cover_media_id = ?', [$mid]);
            db_delete('media', 'id = ?', [$mid]);
            $ok++;
        }
        log_activity('media.bulk_delete', 'media', 0, "حذف {$ok} صورة");
        flash('success', "حُذفت {$ok} صورة" . ($skip ? " (وتُخطّي {$skip})" : '') . '.');
    } else {
        flash('error', 'إجراء غير معروف.');
    }
    panel_back('media.php');
}

/* ---------- العرض ---------- */
$q = mb_substr(get_str('q'), 0, 60);
$albumFilter = get_int('album');
$mine = get_str('mine') === '1';
$w = ['m.is_cover = 0'];
$p = [];
if ($q !== '') {
    $w[] = "(m.title LIKE ? ESCAPE '!' OR m.caption LIKE ? ESCAPE '!')";
    $like = '%' . like_escape($q) . '%';
    array_push($p, $like, $like);
}
if ($albumFilter) {
    $w[] = 'm.album_id = ?';
    $p[] = $albumFilter;
}
if ($mine) {
    $w[] = 'm.uploaded_by = ?';
    $p[] = $uid;
}
$where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
$total = (int)db_val('SELECT COUNT(*) FROM media m' . $where, $p);
$pg = paginate($total, 24, get_int('page', 1));
$rows = db_all('SELECT m.*, a.name AS album_name, u.name AS uploader FROM media m LEFT JOIN albums a ON a.id = m.album_id LEFT JOIN users u ON u.id = m.uploaded_by' . $where . ' ORDER BY m.id DESC LIMIT 24 OFFSET ' . $pg['offset'], $p);

panel_begin('مكتبة الصور', 'media');
?>
<section class="panel-card">
  <div class="card-head"><h3>رفع صور جديدة</h3></div>
  <div class="dropzone" id="dropzone" data-upload-url="<?= e(url('api/upload.php')) ?>">
    <?= icon('upload', 38) ?>
    <p><b>اسحب الصور وأفلتها هنا</b> أو اضغط للاختيار</p>
    <small>JPG · PNG · WEBP · GIF — حتى <?= (int)setting('max_image_mb', 8) ?> م.ب للصورة، ويُنشأ لكل صورة نسخة مصغّرة تلقائياً</small>
    <input type="file" id="dz-input" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden>
  </div>
  <div class="dz-opts">
    <label>إضافة إلى ألبوم:
      <select id="dz-album" class="in in-sm"><option value="0">— بدون ألبوم —</option>
        <?php foreach ($albums as $a): ?><option value="<?= (int)$a['id'] ?>" <?= $albumFilter === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>
  <ul class="dz-list" id="dz-list"></ul>
</section>

<form class="filters" method="get">
  <div class="input-ic"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="ابحث في الصور..."></div>
  <select name="album" aria-label="الألبوم"><option value="0">كل الألبومات</option>
    <?php foreach ($albums as $a): ?><option value="<?= (int)$a['id'] ?>" <?= $albumFilter === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
  </select>
  <label class="chk chk-inline"><input type="checkbox" name="mine" value="1" <?= $mine ? 'checked' : '' ?>><span>صوري فقط</span></label>
  <button class="btn btn-soft" type="submit">تصفية</button>
</form>

<?php if ($rows): ?>
<form method="post" id="media-bulk-form" hidden><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="bulk"></form>
<div class="bulk-bar" id="media-bulk-bar" hidden>
  <label class="chk"><input type="checkbox" id="media-check-all"><span>تحديد الكل</span></label>
  <span class="bulk-count" id="media-bulk-count">0 محددة</span>
  <select class="in in-sm" name="bulk_album" form="media-bulk-form" aria-label="الألبوم">
    <option value="0">— بدون ألبوم —</option>
    <?php foreach ($albums as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-soft" type="submit" form="media-bulk-form" name="bulk_act" value="move">نقل للألبوم</button>
  <button class="btn btn-danger" type="submit" form="media-bulk-form" name="bulk_act" value="delete" data-confirm="حذف الصور المحددة نهائياً؟">حذف المحدد</button>
</div>
<div class="media-grid" id="media-grid">
  <?php foreach ($rows as $m): $canE = can('media.edit', $m); $canD = can('media.delete', $m); ?>
    <figure class="media-item">
      <label class="media-check"><input type="checkbox" name="ids[]" value="<?= (int)$m['id'] ?>" form="media-bulk-form" data-media-check></label>
      <a class="media-thumb" href="<?= e(upload_url($m['path'])) ?>" target="_blank" rel="noopener"><img src="<?= e(upload_url($m['thumb_path'])) ?>" alt="<?= e($m['alt'] ?: $m['title']) ?>" loading="lazy"></a>
      <figcaption>
        <b title="<?= e($m['title']) ?>"><?= e($m['title'] ?: 'بدون عنوان') ?></b>
        <small><?= (int)$m['width'] ?>×<?= (int)$m['height'] ?> · <?= e(format_bytes((int)$m['size'])) ?><?= $m['album_name'] ? ' · ' . e($m['album_name']) : '' ?></small>
        <div class="media-actions">
          <button class="ib" type="button" title="نسخ الرابط" data-copy="<?= e(abs_url(upload_url($m['path']))) ?>"><?= icon('link', 16) ?></button>
          <?php if ($canE): ?><button class="ib" type="button" title="تعديل" data-edit-media='<?= e(json_encode(['id' => (int)$m['id'], 'title' => $m['title'], 'alt' => $m['alt'], 'caption' => $m['caption'], 'album' => (int)$m['album_id']], JSON_UNESCAPED_UNICODE)) ?>'><?= icon('edit', 16) ?></button><?php endif; ?>
          <?php if ($canD): ?>
            <form method="post" class="inline"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button class="ib danger" type="submit" title="حذف" data-confirm="حذف هذه الصورة نهائياً؟"><?= icon('trash', 16) ?></button></form>
          <?php endif; ?>
        </div>
      </figcaption>
    </figure>
  <?php endforeach; ?>
</div>
<?= pagination($pg) ?>
<script>
(function(){
  var cbs=[].slice.call(document.querySelectorAll('[data-media-check]')),
      all=document.getElementById('media-check-all'),
      bar=document.getElementById('media-bulk-bar'),
      cnt=document.getElementById('media-bulk-count');
  if(!cbs.length||!bar)return;
  function upd(){
    var n=cbs.filter(function(c){return c.checked;}).length;
    bar.hidden=n===0;
    if(cnt)cnt.textContent=n+' محددة';
    if(all){all.checked=n===cbs.length;all.indeterminate=n>0&&n<cbs.length;}
  }
  cbs.forEach(function(c){c.addEventListener('change',upd);});
  if(all){all.addEventListener('change',function(){cbs.forEach(function(c){c.checked=all.checked;});upd();});}
  upd();
})();
</script>
<?php else: ?>
  <section class="panel-card"><div class="empty-p"><?= icon('image', 44) ?><p>لا توجد صور بعد. ارفع أول صورة من الأعلى.</p></div></section>
<?php endif; ?>

<dialog class="modal" id="media-modal">
  <form method="post" class="modal-body">
    <?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="mm-id">
    <div class="modal-head"><h3>بيانات الصورة</h3><button type="button" class="ib" data-modal-close aria-label="إغلاق"><?= icon('close', 18) ?></button></div>
    <label class="lbl">العنوان</label><input class="in" name="title" id="mm-title" maxlength="190">
    <label class="lbl">النص البديل (للوصول وSEO)</label><input class="in" name="alt" id="mm-alt" maxlength="250">
    <label class="lbl">التعليق (يظهر في عارض الصور)</label><textarea class="in" name="caption" id="mm-caption" rows="2" maxlength="500"></textarea>
    <label class="lbl">الألبوم</label>
    <select class="in" name="album_id" id="mm-album"><option value="0">— بدون ألبوم —</option>
      <?php foreach ($albums as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?>
    </select>
    <div class="modal-foot"><button class="btn btn-primary" type="submit">حفظ</button><button class="btn btn-ghost" type="button" data-modal-close>إلغاء</button></div>
  </form>
</dialog>
<?php panel_end(); ?>