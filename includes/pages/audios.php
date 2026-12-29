<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/audios.php
 *  Description : صفحة مكتبة الصوتيات
 *  Version     : 2.1.2 (Hooks API 1)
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
$canPublish = can('audio.publish');
$albums = db_all('SELECT id, name FROM audio_albums ORDER BY sort_order, id DESC');

$deleteAudio = static function (array $a): void {
    db_update('news', ['audio_id' => null], 'audio_id = ?', [(int)$a['id']]);
    delete_upload($a['file_path']);
    delete_upload($a['thumb_path']);
    db_delete('audios', 'id = ?', [(int)$a['id']]);
    log_activity('audio.delete', 'audio', (int)$a['id'], (string)$a['title']);
};
$setStatus = static function (array $a, string $to): void {
    db_update('audios', ['status' => $to, 'published_at' => $to === 'published' ? ($a['published_at'] ?: now()) : $a['published_at']], 'id = ?', [(int)$a['id']]);
    log_activity('audio.update', 'audio', (int)$a['id'], ($to === 'published' ? 'نشر: ' : 'إلغاء نشر: ') . $a['title']);
};

$action = panel_post_action();
if ($action !== '') {
    $id = post_int('id');
    $a = $id ? db_row('SELECT * FROM audios WHERE id = ?', [$id]) : null;

    if ($action === 'delete') {
        if (!$a || !can('audio.delete', $a)) {
            deny();
        }
        $deleteAudio($a);
        flash('success', 'تم حذف المقطع الصوتي.');
        panel_back('audios.php');
    }

    if ($action === 'toggle') {
        if (!$a || !$canPublish) {
            deny();
        }
        $to = $a['status'] === 'published' ? 'draft' : 'published';
        $setStatus($a, $to);
        flash('success', $to === 'published' ? 'تم نشر المقطع.' : 'أُعيد المقطع كمسودة.');
        panel_back('audios.php');
    }

    if ($action === 'bulk') {
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
        $do = post_str('bulk_act');
        if (!$ids || !in_array($do, ['move', 'publish', 'draft', 'delete'], true)) {
            flash('error', 'حدد المقاطع والإجراء.');
            panel_back('audios.php');
        }
        $aid = post_int('bulk_album');
        if ($aid && !db_val('SELECT COUNT(*) FROM audio_albums WHERE id = ?', [$aid])) {
            $aid = 0;
        }
        $ok = 0;
        $skip = 0;
        foreach ($ids as $bid) {
            $row = db_row('SELECT * FROM audios WHERE id = ?', [$bid]);
            $allowed = $row && ($do === 'delete' ? can('audio.delete', $row) : ($do === 'move' ? can('audio.edit', $row) : $canPublish));
            if (!$allowed) {
                $skip++;
                continue;
            }
            if ($do === 'delete') {
                $deleteAudio($row);
            } elseif ($do === 'move') {
                db_update('audios', ['album_id' => $aid ?: null], 'id = ?', [$bid]);
            } else {
                $setStatus($row, $do === 'publish' ? 'published' : 'draft');
            }
            $ok++;
        }
        flash('success', "تم تنفيذ الإجراء على {$ok} مقطع" . ($skip ? " (وتُخطّي {$skip})" : '') . '.');
        panel_back('audios.php');
    }

    if ($action === 'save') {
        if ($id && (!$a || !can('audio.edit', $a))) {
            deny();
        }
        $title = mb_substr(post_str('title'), 0, 190);
        $mode = post_str('mode', 'file');
        $aid = post_int('album_id');
        if ($aid && !db_val('SELECT COUNT(*) FROM audio_albums WHERE id = ?', [$aid])) {
            $aid = 0;
        }
        $err = '';
        $data = [
            'title' => $title,
            'album_id' => $aid ?: null,
            'description' => mb_substr(post_str('description'), 0, 3000) ?: null,
            'duration' => preg_match('/^\d{1,2}(:\d{2}){1,2}$/', post_str('duration')) ? post_str('duration') : null,
        ];
        $newFiles = [];
        $oldFiles = []; // تُحذف بعد نجاح الحفظ فقط كي لا يضيع الملف إن فشلت خطوة لاحقة
        try {
            if ($title === '') {
                throw new RuntimeException('عنوان المقطع مطلوب.');
            }
            if ($mode === 'url') {
                $parsed = parse_audio_url(post_str('url'));
                if (!$parsed) {
                    throw new RuntimeException('الرابط غير صالح. المدعوم: رابط ساوند كلاود أو رابط مباشر لملف mp3 / m4a / aac / ogg / wav.');
                }
                $data['source'] = $parsed[0];
                $data['external_url'] = $parsed[1];
                if ($a && $a['file_path']) {
                    $oldFiles[] = $a['file_path'];
                }
                $data['file_path'] = null;
            } else {
                $has = !empty($_FILES['audio']['name']) && (int)($_FILES['audio']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE;
                if ($has) {
                    $r = save_uploaded_audio($_FILES['audio']);
                    $newFiles[] = $r['path'];
                    if ($a && $a['file_path']) {
                        $oldFiles[] = $a['file_path'];
                    }
                    $data['source'] = 'file';
                    $data['file_path'] = $r['path'];
                    $data['external_url'] = null;
                } elseif (!($a && $a['source'] === 'file')) {
                    throw new RuntimeException('اختر ملفاً صوتياً للرفع.');
                }
            }
            if (!empty($_FILES['thumb']['name']) && (int)($_FILES['thumb']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
                $t = save_uploaded_image($_FILES['thumb']);
                delete_upload($t['path']);
                $newFiles[] = $t['thumb'];
                if ($a && $a['thumb_path']) {
                    $oldFiles[] = $a['thumb_path'];
                }
                $data['thumb_path'] = $t['thumb'];
            } elseif (post_str('remove_thumb') === '1' && $a && $a['thumb_path']) {
                $oldFiles[] = $a['thumb_path'];
                $data['thumb_path'] = null;
            }
        } catch (Throwable $ex) {
            $err = $ex->getMessage();
            foreach ($newFiles as $nf) {
                delete_upload($nf);
            }
        }

        if ($err !== '') {
            flash('error', $err);
            redirect(panel_url('audios.php' . ($id ? '?edit=' . $id : '?new=1')));
        }

        if ($canPublish) {
            $pub = isset($_POST['publish']);
            $ts = post_str('published_at') !== '' ? strtotime(post_str('published_at')) : false;
            $data['status'] = $pub ? 'published' : 'draft';
            $data['published_at'] = $ts ? date('Y-m-d H:i:s', $ts) : ($pub ? ($a['published_at'] ?? now()) : ($a['published_at'] ?? null));
            $data['is_featured'] = isset($_POST['is_featured']) ? 1 : 0;
        }

        if ($a) {
            db_update('audios', $data, 'id = ?', [$id]);
            foreach ($oldFiles as $of) {
                delete_upload($of);
            }
            log_activity('audio.update', 'audio', $id, $title);
            flash('success', 'تم تحديث المقطع الصوتي.');
        } else {
            $data += ['status' => 'draft', 'is_featured' => 0, 'views' => 0, 'created_by' => $uid, 'created_at' => now(), 'published_at' => null];
            $nid = db_insert('audios', $data);
            log_activity('audio.create', 'audio', $nid, $title);
            flash('success', $canPublish ? 'تمت إضافة المقطع.' : 'تمت إضافة المقطع كمسودة، وسيراجعه المحرر قبل النشر.');
        }
        redirect(panel_url('audios.php'));
    }
    panel_back('audios.php');
}

$editId = get_int('edit');
$edit = $editId ? db_row('SELECT * FROM audios WHERE id = ?', [$editId]) : null;
if ($edit && !can('audio.edit', $edit)) {
    deny();
}
$showForm = $edit || get_str('new') === '1';

$q = mb_substr(get_str('q'), 0, 60);
$albumFilter = get_int('album');
$w = [];
$p = [];
if ($q !== '') {
    $w[] = "a.title LIKE ? ESCAPE '!'";
    $p[] = '%' . like_escape($q) . '%';
}
if ($albumFilter) {
    $w[] = 'a.album_id = ?';
    $p[] = $albumFilter;
}
$where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
$total = (int)db_val('SELECT COUNT(*) FROM audios a' . $where, $p);
$pg = paginate($total, 12, get_int('page', 1));
$rows = db_all('SELECT a.*, u.name AS uname, al.name AS album_name, al.cover_thumb AS album_cover FROM audios a LEFT JOIN users u ON u.id = a.created_by LEFT JOIN audio_albums al ON al.id = a.album_id' . $where . ' ORDER BY a.id DESC LIMIT 12 OFFSET ' . $pg['offset'], $p);

$mode = $edit && $edit['source'] !== 'file' ? 'url' : 'file';
$srcLabel = ['file' => 'ملف مرفوع', 'url' => 'رابط مباشر', 'soundcloud' => 'ساوند كلاود'];
$maxMb = (int)setting('max_audio_mb', 50);

panel_begin('مكتبة الصوتيات', 'audios');
?>
<?php if ($showForm): ?>
<section class="panel-card">
  <div class="card-head"><h3><?= $edit ? 'تعديل المقطع الصوتي' : 'إضافة مقطع صوتي' ?></h3><a href="<?= e(panel_url('audios.php')) ?>">إلغاء</a></div>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label class="lbl">عنوان المقطع</label><input class="in" name="title" value="<?= e($edit['title'] ?? '') ?>" maxlength="190" required></div>
      <div>
        <label class="lbl">الألبوم الصوتي <small>(اختياري)</small></label>
        <select class="in" name="album_id">
          <option value="0">— بدون ألبوم —</option>
          <?php foreach ($albums as $al): ?><option value="<?= (int)$al['id'] ?>" <?= (int)($edit['album_id'] ?? $albumFilter) === (int)$al['id'] ? 'selected' : '' ?>><?= e($al['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="span-2">
        <label class="lbl">مصدر الصوت</label>
        <div class="seg">
          <label><input type="radio" name="mode" value="file" <?= $mode === 'file' ? 'checked' : '' ?>><span><?= icon('upload', 17) ?> رفع ملف</span></label>
          <label><input type="radio" name="mode" value="url" <?= $mode === 'url' ? 'checked' : '' ?>><span><?= icon('link', 17) ?> ساوند كلاود / رابط مباشر</span></label>
        </div>
      </div>
      <div class="span-2" data-mode="file">
        <input class="in" type="file" name="audio" accept=".mp3,.m4a,.aac,.ogg,.oga,.wav,audio/*" data-audio-file>
        <p class="hint">MP3 · M4A · AAC · OGG · WAV — حتى <?= $maxMb ?> م.ب (وقد يحدّه السيرفر: upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?>).<?= $edit && $edit['source'] === 'file' ? ' اترك الحقل فارغاً للإبقاء على الملف الحالي.' : '' ?></p>
        <?php if ($edit && audio_src($edit) !== ''): ?><audio controls preload="none" src="<?= e(audio_src($edit)) ?>" style="width:100%"></audio><?php endif; ?>
      </div>
      <div class="span-2" data-mode="url" hidden>
        <input class="in" dir="ltr" name="url" value="<?= e($edit && $edit['source'] !== 'file' ? (string)$edit['external_url'] : '') ?>" maxlength="500" placeholder="https://soundcloud.com/... أو https://example.com/file.mp3">
      </div>
      <div><label class="lbl">المدة <small>(تُقرأ تلقائياً من الملف)</small></label><input class="in" dir="ltr" name="duration" value="<?= e($edit['duration'] ?? '') ?>" placeholder="3:45" maxlength="8" data-audio-duration></div>
      <div>
        <label class="lbl">صورة الغلاف <small>(اختياري — وإلا يُستخدم غلاف الألبوم)</small></label>
        <input class="in" type="file" name="thumb" accept="image/jpeg,image/png,image/webp">
        <?php if ($edit && !empty($edit['thumb_path'])): ?>
          <div class="audio-cover-now"><img src="<?= e(upload_url($edit['thumb_path'])) ?>" alt=""><label class="chk"><input type="checkbox" name="remove_thumb" value="1"><span>إزالة الغلاف</span></label></div>
        <?php endif; ?>
      </div>
      <div class="span-2"><label class="lbl">الوصف</label><textarea class="in" name="description" rows="3" maxlength="3000"><?= e($edit['description'] ?? '') ?></textarea></div>
      <?php if ($canPublish): ?>
        <div><label class="lbl">وقت النشر</label><input class="in" type="datetime-local" name="published_at" value="<?= !empty($edit['published_at']) ? e(date('Y-m-d\TH:i', strtotime((string)$edit['published_at']))) : '' ?>"></div>
        <div class="chk-col">
          <label class="chk"><input type="checkbox" name="publish" value="1" <?= ($edit['status'] ?? '') === 'published' ? 'checked' : '' ?>><span>منشور للزوار</span></label>
          <label class="chk"><input type="checkbox" name="is_featured" value="1" <?= !empty($edit['is_featured']) ? 'checked' : '' ?>><span>مقطع مميز</span></label>
        </div>
      <?php else: ?>
        <div class="span-2"><p class="hint">سيُحفظ المقطع كمسودة ويراجعه المحرر قبل نشره.</p></div>
      <?php endif; ?>
    </div>
    <div class="btn-row" style="margin-top:18px"><button class="btn btn-primary" type="submit"><?= icon('check', 18) ?> حفظ المقطع</button></div>
  </form>
</section>
<?php else: ?>
<section class="panel-card">
  <div class="card-head"><h3>رفع صوتيات</h3></div>
  <div class="dropzone" data-audio-drop data-upload-url="<?= e(url('api/audio_upload.php')) ?>">
    <?= icon('music', 38) ?>
    <p><b>اسحب الملفات الصوتية وأفلتها هنا</b> أو اضغط للاختيار</p>
    <small>MP3 · M4A · AAC · OGG · WAV — حتى <?= $maxMb ?> م.ب للملف. يمكنك تعديل العنوان وإضافة الغلاف بعد الرفع.</small>
    <input type="file" accept=".mp3,.m4a,.aac,.ogg,.oga,.wav,audio/*" multiple hidden>
  </div>
  <div class="dz-opts">
    <label>إضافة إلى ألبوم:
      <select class="in in-sm" data-audio-album><option value="0">— بدون ألبوم —</option>
        <?php foreach ($albums as $al): ?><option value="<?= (int)$al['id'] ?>" <?= $albumFilter === (int)$al['id'] ? 'selected' : '' ?>><?= e($al['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php if ($canPublish): ?><label class="chk chk-inline"><input type="checkbox" data-audio-publish><span>نشر مباشرة</span></label><?php endif; ?>
  </div>
  <ul class="dz-list" data-audio-list></ul>
</section>
<div class="toolbar">
  <form class="filters inline-f" method="get">
    <div class="input-ic"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="ابحث في الصوتيات..."></div>
    <select name="album" aria-label="الألبوم"><option value="0">كل الألبومات</option>
      <?php foreach ($albums as $al): ?><option value="<?= (int)$al['id'] ?>" <?= $albumFilter === (int)$al['id'] ? 'selected' : '' ?>><?= e($al['name']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-soft" type="submit">تصفية</button>
  </form>
  <a class="btn btn-primary" href="<?= e(panel_url('audios.php?new=1')) ?>"><?= icon('plus', 18) ?> إضافة مقطع</a>
</div>

<?php if ($rows): ?>
<form method="post" id="audio-bulk-form" hidden><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="bulk"></form>
<div class="bulk-bar" data-audio-bulk hidden>
  <label class="chk"><input type="checkbox" data-audio-all><span>تحديد الكل</span></label>
  <span class="bulk-count" data-audio-count></span>
  <select class="in in-sm" name="bulk_album" form="audio-bulk-form" aria-label="الألبوم">
    <option value="0">— بدون ألبوم —</option>
    <?php foreach ($albums as $al): ?><option value="<?= (int)$al['id'] ?>"><?= e($al['name']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-soft" type="submit" form="audio-bulk-form" name="bulk_act" value="move">نقل للألبوم</button>
  <?php if ($canPublish): ?>
    <button class="btn btn-soft" type="submit" form="audio-bulk-form" name="bulk_act" value="publish">نشر</button>
    <button class="btn btn-soft" type="submit" form="audio-bulk-form" name="bulk_act" value="draft">إلغاء النشر</button>
  <?php endif; ?>
  <button class="btn btn-danger" type="submit" form="audio-bulk-form" name="bulk_act" value="delete" data-confirm="حذف المقاطع المحددة نهائياً؟">حذف المحدد</button>
</div>
<div class="video-admin">
  <?php foreach ($rows as $a): $cover = audio_cover_url($a); ?>
    <div class="va">
      <div class="va-thumb"><?php if ($cover): ?><img src="<?= e($cover) ?>" alt="" loading="lazy"><?php else: ?><span><?= icon('music', 30) ?></span><?php endif; ?>
        <label class="media-check"><input type="checkbox" name="ids[]" value="<?= (int)$a['id'] ?>" form="audio-bulk-form" data-audio-check></label>
        <?php if ($a['duration']): ?><em><?= e($a['duration']) ?></em><?php endif; ?></div>
      <div class="va-body">
        <b><?= e(str_limit((string)$a['title'], 70)) ?></b>
        <div class="t-sub"><?= status_badge($a['status']) ?> <span><?= e($srcLabel[$a['source']] ?? $a['source']) ?></span><?= $a['album_name'] ? ' · ' . e($a['album_name']) : '' ?> · <?= e($a['uname'] ?: '—') ?> · <?= icon('eye', 13) ?> <?= (int)$a['views'] ?></div>
        <?php if (audio_src($a) !== ''): ?><audio controls preload="none" src="<?= e(audio_src($a)) ?>" style="width:100%;margin-top:10px"></audio><?php endif; ?>
        <div class="row-actions">
          <?php if (can('audio.edit', $a)): ?><a class="ib" title="تعديل" href="<?= e(panel_url('audios.php?edit=' . (int)$a['id'])) ?>"><?= icon('edit', 16) ?></a><?php endif; ?>
          <a class="ib" title="معاينة" target="_blank" rel="noopener" href="<?= e(audio_url($a)) ?>"><?= icon('eye', 16) ?></a>
          <?php if ($canPublish): ?>
            <form method="post" class="inline"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <button class="ib <?= $a['status'] === 'published' ? '' : 'ok' ?>" type="submit" title="<?= $a['status'] === 'published' ? 'إلغاء النشر' : 'نشر' ?>"><?= icon($a['status'] === 'published' ? 'undo' : 'check', 16) ?></button></form>
          <?php endif; ?>
          <?php if (can('audio.delete', $a)): ?>
            <form method="post" class="inline"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <button class="ib danger" type="submit" title="حذف" data-confirm="حذف المقطع الصوتي نهائياً؟"><?= icon('trash', 16) ?></button></form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?= pagination($pg) ?>
<?php else: ?>
  <section class="panel-card"><div class="empty-p"><?= icon('music', 44) ?><p>لا توجد صوتيات بعد.</p></div></section>
<?php endif; ?>
<?php endif; ?>
<?php panel_end(); ?>
