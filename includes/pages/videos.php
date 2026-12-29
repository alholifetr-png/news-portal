<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/videos.php
 *  Description : صفحة مكتبة الفيديو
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
$canPublish = can('video.publish');
$albums = db_all('SELECT id, name FROM video_albums ORDER BY sort_order, id DESC');
$hasExternalUrlCol = (int)setting('schema_version', '1') >= 17 || schema_col_exists('videos', 'external_url');

$action = panel_post_action();
if ($action !== '') {
    $id = post_int('id');
    $v = $id ? db_row('SELECT * FROM videos WHERE id = ?', [$id]) : null;

    if ($action === 'delete') {
        if (!$v || !can('video.delete', $v)) {
            deny();
        }
        if ((int)db_val('SELECT COUNT(*) FROM news WHERE video_id = ?', [$id]) > 0) {
            db_update('news', ['video_id' => null], 'video_id = ?', [$id]);
        }
        delete_upload($v['file_path']);
        delete_upload($v['thumb_path']);
        db_delete('videos', 'id = ?', [$id]);
        log_activity('video.delete', 'video', $id, (string)$v['title']);
        flash('success', 'تم حذف الفيديو.');
        panel_back('videos.php');
    }

    if ($action === 'toggle') {
        if (!$v || !$canPublish) {
            deny();
        }
        $to = $v['status'] === 'published' ? 'draft' : 'published';
        db_update('videos', ['status' => $to, 'published_at' => $to === 'published' ? ($v['published_at'] ?: now()) : $v['published_at']], 'id = ?', [$id]);
        log_activity('video.update', 'video', $id, ($to === 'published' ? 'نشر: ' : 'إلغاء نشر: ') . $v['title']);
        flash('success', $to === 'published' ? 'تم نشر الفيديو.' : 'أُعيد الفيديو كمسودة.');
        panel_back('videos.php');
    }

    if ($action === 'save') {
        if ($v && !can('video.edit', $v)) {
            deny();
        }
        $title = mb_substr(post_str('title'), 0, 190);
        $mode = post_str('mode', 'url');
        $aid = post_int('album_id');
        if ($aid && !db_val('SELECT COUNT(*) FROM video_albums WHERE id = ?', [$aid])) {
            $aid = 0;
        }
        $err = '';
        $data = [
            'title'       => $title,
            'album_id'    => $aid ?: null,
            'description' => mb_substr(post_str('description'), 0, 3000) ?: null,
            'duration'    => preg_match('/^\d{1,2}(:\d{2}){1,2}$/', post_str('duration')) ? post_str('duration') : null,
        ];
        $newFiles = [];
        $oldFiles = []; // تُحذف بعد نجاح الحفظ فقط كي لا يضيع الملف إن فشلت خطوة لاحقة
        try {
            if ($title === '') {
                throw new RuntimeException('عنوان الفيديو مطلوب.');
            }
            if ($mode === 'url') {
                $rawUrl = post_str('url');
                $allowDirect = isset($_POST['direct_url']);
                $parsed = parse_video_url($rawUrl, $allowDirect);
                if (!$parsed) {
                    if ($v && $v['source'] !== 'file' && $rawUrl === '') {
                        if ($v['source'] === 'url') {
                            $parsed = ['url', (string)($v['external_url'] ?? '')];
                        } else {
                            $parsed = [$v['source'], (string)$v['external_id']];
                        }
                    } else {
                        throw new RuntimeException('رابط الفيديو غير صالح. المدعوم: يوتيوب، فيميو، ديلي موشن، Streamable، Google Drive، OK.ru، VK، أو رابط فيديو مباشر على سيرفر (mp4 / webm / ogv).');
                    }
                }
                if ($parsed[0] === 'url') {
                    if (!$hasExternalUrlCol) {
                        throw new RuntimeException('قاعدة البيانات بحاجة للترقية لدعم روابط الفيديو المباشرة. أعد تحميل الصفحة.');
                    }
                    $data['source'] = 'url';
                    $data['external_url'] = $parsed[1];
                    $data['external_id'] = null;
                } else {
                    $data['source'] = $parsed[0];
                    $data['external_id'] = $parsed[1];
                    if ($hasExternalUrlCol) {
                        $data['external_url'] = null;
                    }
                }
                if ($v && $v['source'] === 'file') {
                    $oldFiles[] = $v['file_path'];
                }
                $data['file_path'] = null;
            } else {
                $has = !empty($_FILES['video']['name']) && (int)($_FILES['video']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE;
                if ($has) {
                    $r = save_uploaded_video($_FILES['video']);
                    $newFiles[] = $r['path'];
                    if ($v && $v['file_path']) {
                        $oldFiles[] = $v['file_path'];
                    }
                    $data['source'] = 'file';
                    $data['file_path'] = $r['path'];
                    $data['external_id'] = null;
                    if ($hasExternalUrlCol) {
                        $data['external_url'] = null;
                    }
                } elseif (!($v && $v['source'] === 'file')) {
                    throw new RuntimeException('اختر ملف فيديو للرفع.');
                }
            }
            if (!empty($_FILES['thumb']['name']) && (int)($_FILES['thumb']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
                $t = save_uploaded_image($_FILES['thumb']);
                delete_upload($t['path']);
                $newFiles[] = $t['thumb'];
                if ($v && $v['thumb_path']) {
                    $oldFiles[] = $v['thumb_path'];
                }
                $data['thumb_path'] = $t['thumb'];
            }
            if (post_str('remove_thumb') === '1' && empty($data['thumb_path'])) {
                if ($v && $v['thumb_path']) {
                    $oldFiles[] = $v['thumb_path'];
                }
                $data['thumb_path'] = null;
            }
        } catch (Throwable $e) {
            $err = $e->getMessage();
            foreach ($newFiles as $nf) {
                delete_upload($nf);
            }
        }

        if ($err !== '') {
            flash('error', $err);
            redirect(panel_url('videos.php' . ($id ? '?edit=' . $id : '?new=1')));
        }

        if ($canPublish) {
            $pub = isset($_POST['publish']);
            $ts = post_str('published_at') !== '' ? strtotime(post_str('published_at')) : false;
            $data['status'] = $pub ? 'published' : 'draft';
            $data['published_at'] = $ts ? date('Y-m-d H:i:s', $ts) : ($pub ? ($v['published_at'] ?? now()) : ($v['published_at'] ?? null));
            $data['is_featured'] = isset($_POST['is_featured']) ? 1 : 0;
        }

        if ($v) {
            db_update('videos', $data, 'id = ?', [$id]);
            foreach ($oldFiles as $of) {
                delete_upload($of);
            }
            log_activity('video.update', 'video', $id, $title);
            flash('success', 'تم تحديث الفيديو.');
        } else {
            $data += ['status' => 'draft', 'is_featured' => 0, 'views' => 0, 'created_by' => $uid, 'created_at' => now(), 'published_at' => $data['published_at'] ?? null];
            $nid = db_insert('videos', $data);
            log_activity('video.create', 'video', $nid, $title);
            flash('success', $canPublish ? 'تمت إضافة الفيديو.' : 'تمت إضافة الفيديو كمسودة، وسيراجعها المحرر قبل النشر.');
        }
        redirect(panel_url('videos.php'));
    }
    panel_back('videos.php');
}

$editId = get_int('edit');
$edit = $editId ? db_row('SELECT * FROM videos WHERE id = ?', [$editId]) : null;
if ($edit && !can('video.edit', $edit)) {
    deny();
}
$showForm = $edit || get_str('new') === '1';

$q = mb_substr(get_str('q'), 0, 60);
$albumFilter = get_int('album');
$w = [];
$p = [];
if ($q !== '') {
    $w[] = "v.title LIKE ? ESCAPE '!'";
    $p[] = '%' . like_escape($q) . '%';
}
if ($albumFilter) {
    $w[] = 'v.album_id = ?';
    $p[] = $albumFilter;
}
$where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
$total = (int)db_val('SELECT COUNT(*) FROM videos v' . $where, $p);
$pg = paginate($total, 12, get_int('page', 1));
$rows = db_all('SELECT v.*, u.name AS uname, a.name AS album_name FROM videos v LEFT JOIN users u ON u.id = v.created_by LEFT JOIN video_albums a ON a.id = v.album_id' . $where . ' ORDER BY v.id DESC LIMIT 12 OFFSET ' . $pg['offset'], $p);

$mode = $edit && $edit['source'] === 'file' ? 'file' : 'url';
$curUrl = '';
if ($edit) {
    $curUrl = match ($edit['source']) {
        'youtube'     => 'https://www.youtube.com/watch?v=' . $edit['external_id'],
        'vimeo'       => 'https://vimeo.com/' . $edit['external_id'],
        'dailymotion' => 'https://www.dailymotion.com/video/' . $edit['external_id'],
        'streamable'  => 'https://streamable.com/' . $edit['external_id'],
        'gdrive'      => 'https://drive.google.com/file/d/' . $edit['external_id'] . '/view',
        'okru'        => 'https://ok.ru/video/' . $edit['external_id'],
        'vk'          => 'https://vk.com/video' . $edit['external_id'],
        'url'         => (string)($edit['external_url'] ?? ''),
        default       => '',
    };
}

$srcLabel = [
    'file'        => 'ملف مرفوع',
    'url'         => 'رابط سيرفر مباشر',
    'youtube'     => 'يوتيوب',
    'vimeo'       => 'فيميو',
    'dailymotion' => 'ديلي موشن',
    'streamable'  => 'Streamable',
    'gdrive'      => 'Google Drive',
    'okru'        => 'OK.ru',
    'vk'          => 'VK',
];

panel_begin('مكتبة الفيديو', 'videos');
?>
<?php if ($showForm): ?>
<section class="panel-card">
  <div class="card-head"><h3><?= $edit ? 'تعديل الفيديو' : 'إضافة فيديو' ?></h3><a href="<?= e(panel_url('videos.php')) ?>">إلغاء</a></div>
  <form method="post" enctype="multipart/form-data" id="video-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label class="lbl">عنوان الفيديو</label><input class="in" name="title" value="<?= e($edit['title'] ?? '') ?>" maxlength="190" required></div>
      <div>
        <label class="lbl">ألبوم الفيديو <small>(اختياري)</small></label>
        <select class="in" name="album_id">
          <option value="0">— بدون ألبوم —</option>
          <?php foreach ($albums as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)($edit['album_id'] ?? $albumFilter) === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="span-2">
        <label class="lbl">مصدر الفيديو</label>
        <div class="seg">
          <label><input type="radio" name="mode" value="url" <?= $mode === 'url' ? 'checked' : '' ?>><span><?= icon('link', 17) ?> رابط خارجي (يوتيوب / ديلي موشن / فيميو / سيرفر مباشر)</span></label>
          <label><input type="radio" name="mode" value="file" <?= $mode === 'file' ? 'checked' : '' ?>><span><?= icon('upload', 17) ?> رفع ملف</span></label>
        </div>
      </div>
      <div class="span-2" data-mode="url">
        <input class="in" dir="ltr" name="url" value="<?= e($curUrl) ?>" maxlength="500" placeholder="https://www.dailymotion.com/video/... أو https://example.com/video.mp4">
        <p class="hint">المدعوم: يوتيوب، ديلي موشن (dailymotion / dai.ly)، فيميو، Streamable، Google Drive، OK.ru، VK، أو رابط مباشر لملف فيديو (<bdi dir="ltr">.mp4 / .webm / .ogv / .m4v / .mov</bdi>).</p>
        <label class="chk"><input type="checkbox" name="direct_url" value="1" <?= ($edit['source'] ?? '') === 'url' ? 'checked' : '' ?>><span>معاملة الرابط كملف فيديو مباشر على سيرفر (حتى لو لم ينتهِ بامتداد <bdi dir="ltr">.mp4</bdi>)</span></label>
      </div>
      <div class="span-2" data-mode="file" hidden>
        <input class="in" type="file" name="video" accept="video/mp4,video/webm,video/ogg">
        <p class="hint">MP4 (H.264) أفضل توافقاً. الحد الأقصى <?= (int)setting('max_video_mb', 200) ?> م.ب — وقد يحدّه إعداد السيرفر (upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?>).<?= $edit && $edit['source'] === 'file' ? ' اترك الحقل فارغاً للإبقاء على الملف الحالي.' : '' ?></p>
      </div>
      <div><label class="lbl">المدة <small>(مثال 3:45)</small></label><input class="in" dir="ltr" name="duration" value="<?= e($edit['duration'] ?? '') ?>" placeholder="3:45" maxlength="8"></div>
      <div><label class="lbl">صورة مصغّرة <small>(اختياري — تُؤخذ تلقائياً من يوتيوب وديلي موشن)</small></label><input class="in" type="file" name="thumb" accept="image/jpeg,image/png,image/webp"></div>
      <div class="span-2"><label class="lbl">الوصف</label><textarea class="in" name="description" rows="3" maxlength="3000"><?= e($edit['description'] ?? '') ?></textarea></div>
      <?php if ($canPublish): ?>
        <div><label class="lbl">وقت النشر</label><input class="in" type="datetime-local" name="published_at" value="<?= !empty($edit['published_at']) ? e(date('Y-m-d\TH:i', strtotime((string)$edit['published_at']))) : '' ?>"></div>
        <div class="chk-col">
          <label class="chk"><input type="checkbox" name="publish" value="1" <?= ($edit['status'] ?? '') === 'published' ? 'checked' : '' ?>><span>منشور للزوار</span></label>
          <label class="chk"><input type="checkbox" name="is_featured" value="1" <?= !empty($edit['is_featured']) ? 'checked' : '' ?>><span>فيديو مميز</span></label>
        </div>
      <?php else: ?>
        <div class="span-2"><p class="hint">سيُحفظ الفيديو كمسودة ويراجعه المحرر قبل نشره.</p></div>
      <?php endif; ?>
    </div>
    <div class="btn-row" style="margin-top:18px"><button class="btn btn-primary" type="submit"><?= icon('check', 18) ?> حفظ الفيديو</button></div>
  </form>
</section>
<?php else: ?>
<div class="toolbar">
  <form class="filters inline-f" method="get">
    <div class="input-ic"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="ابحث في الفيديوهات..."></div>
    <select name="album" aria-label="الألبوم"><option value="0">كل الألبومات</option>
      <?php foreach ($albums as $a): ?><option value="<?= (int)$a['id'] ?>" <?= $albumFilter === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-soft" type="submit">تصفية</button>
  </form>
  <a class="btn btn-primary" href="<?= e(panel_url('videos.php?new=1')) ?>"><?= icon('plus', 18) ?> إضافة فيديو</a>
</div>
<?php endif; ?>

<?php if (!$showForm): ?>
<?php if ($rows): ?>
<div class="video-admin">
  <?php foreach ($rows as $v): $th = video_thumb_url($v); ?>
    <div class="va">
      <div class="va-thumb"><?php if ($th): ?><img src="<?= e($th) ?>" alt="" loading="lazy"><?php else: ?><span><?= icon('video', 30) ?></span><?php endif; ?>
        <?php if ($v['duration']): ?><em><?= e($v['duration']) ?></em><?php endif; ?></div>
      <div class="va-body">
        <b><?= e(str_limit((string)$v['title'], 70)) ?></b>
        <div class="t-sub"><?= status_badge($v['status']) ?> <span><?= e($srcLabel[$v['source']] ?? $v['source']) ?></span><?= $v['album_name'] ? ' · ' . e($v['album_name']) : '' ?> · <?= e($v['uname'] ?: '—') ?> · <?= icon('eye', 13) ?> <?= (int)$v['views'] ?></div>
        <div class="row-actions">
          <?php if (can('video.edit', $v)): ?><a class="ib" title="تعديل" href="<?= e(panel_url('videos.php?edit=' . (int)$v['id'])) ?>"><?= icon('edit', 16) ?></a><?php endif; ?>
          <a class="ib" title="معاينة" target="_blank" rel="noopener" href="<?= e(video_url($v)) ?>"><?= icon('eye', 16) ?></a>
          <?php if ($canPublish): ?>
            <form method="post" class="inline"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
              <button class="ib <?= $v['status'] === 'published' ? '' : 'ok' ?>" type="submit" title="<?= $v['status'] === 'published' ? 'إلغاء النشر' : 'نشر' ?>"><?= icon($v['status'] === 'published' ? 'undo' : 'check', 16) ?></button></form>
          <?php endif; ?>
          <?php if (can('video.delete', $v)): ?>
            <form method="post" class="inline"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
              <button class="ib danger" type="submit" title="حذف" data-confirm="حذف الفيديو نهائياً؟"><?= icon('trash', 16) ?></button></form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?= pagination($pg) ?>
<?php else: ?>
  <section class="panel-card"><div class="empty-p"><?= icon('video', 44) ?><p>لا توجد فيديوهات بعد.</p><a class="btn btn-primary" href="<?= e(panel_url('videos.php?new=1')) ?>">أضف أول فيديو</a></div></section>
<?php endif; ?>
<?php endif; ?>
<?php panel_end(); ?>