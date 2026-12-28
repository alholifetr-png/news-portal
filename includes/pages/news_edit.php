<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/news_edit.php
 *  Description : صفحة محرر الخبر
 *  Version     : 2.1.1 (Hooks API 1)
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

$id = get_int('id');
$news = null;
if ($id) {
    $news = db_row(news_base_sql() . ' WHERE n.id = ?', [$id]);
    if (!$news) {
        flash('error', 'الخبر غير موجود.');
        redirect(panel_url('news.php'));
    }
    $isOwner = (int)$news['author_id'] === $uid;
    if (!can('news.view_all') && !$isOwner) {
        deny();
    }
    if (!can('news.edit', $news)) {
        flash('error', 'لا يمكنك تعديل هذا الخبر في حالته الحالية.');
        redirect(panel_url('news.php'));
    }
} elseif (!can('news.create')) {
    deny();
}

$canPublish = can('news.publish');
$cats = all_categories();
$videos = db_all('SELECT id, title, status FROM videos ORDER BY id DESC LIMIT 300');
$albums = db_all('SELECT id, name FROM albums ORDER BY sort_order, id DESC LIMIT 200');
$audioList = db_all('SELECT id, title, status FROM audios ORDER BY CASE WHEN id = ? THEN 0 ELSE 1 END, id DESC LIMIT 300', [(int)($news['audio_id'] ?? 0)]);
$audioAlbums = db_all('SELECT id, name FROM audio_albums ORDER BY sort_order, id DESC LIMIT 200');
$errors = [];

$existingTags = $id ? implode('، ', array_column(news_tags($id), 'name')) : '';

$f = [
    'title' => $news['title'] ?? '',
    'summary' => $news['summary'] ?? '',
    'body' => $news['body'] ?? '',
    'category_id' => (int)($news['category_id'] ?? 0),
    'cover_id' => (int)($news['cover_id'] ?? 0),
    'slug' => (string)($news['slug'] ?? ''),
    'video_id' => (int)($news['video_id'] ?? 0),
    'album_id' => (int)($news['album_id'] ?? 0),
    'audio_id' => (int)($news['audio_id'] ?? 0),
    'audio_album_id' => (int)($news['audio_album_id'] ?? 0),
    'tags' => $existingTags,
    'source' => $news['source'] ?? '',
    'is_featured' => (int)($news['is_featured'] ?? 0),
    'is_breaking' => (int)($news['is_breaking'] ?? 0),
    'published_at' => !empty($news['published_at']) ? date('Y-m-d\TH:i', strtotime((string)$news['published_at'])) : '',
];

if (is_post()) {
    csrf_guard();
    $act = post_str('action', 'save');

    if ($act === 'restore_rev' && $news) {
        $revId = post_int('rev_id');
        $rev = db_row('SELECT * FROM news_revisions WHERE id = ? AND news_id = ?', [$revId, $id]);
        if ($rev) {
            save_news_revision($news, $uid);
            db_update('news', [
                'title' => $rev['title'],
                'slug' => slugify((string)$rev['title']),
                'summary' => $rev['summary'],
                'body' => $rev['body'],
                'updated_at' => now(),
            ], 'id = ?', [$id]);
            log_activity('news.update', 'news', $id, 'استعادة نسخة سابقة: ' . $rev['title']);
            flash('success', 'تمت استعادة النسخة السابقة بنجاح.');
        }
        redirect(panel_url('news_edit.php?id=' . $id));
    }

    $f['title'] = mb_substr(post_str('title'), 0, 255);
    $f['summary'] = mb_substr(post_str('summary'), 0, 600);
    $f['body'] = clean_html((string)($_POST['body'] ?? ''));
    $f['category_id'] = post_int('category_id');
    $f['cover_id'] = post_int('cover_id');
    $f['video_id'] = post_int('video_id');
    $f['album_id'] = post_int('album_id');
    $f['audio_id'] = post_int('audio_id');
    $f['audio_album_id'] = post_int('audio_album_id');
    $f['tags'] = mb_substr(post_str('tags'), 0, 400);
    $f['slug'] = mb_substr(post_str('slug'), 0, 120);
    $f['source'] = mb_substr(post_str('source'), 0, 190);
    $f['published_at'] = post_str('published_at');
    if ($canPublish) {
        $f['is_featured'] = isset($_POST['is_featured']) ? 1 : 0;
        $f['is_breaking'] = isset($_POST['is_breaking']) ? 1 : 0;
    }

    if ($f['title'] === '' || mb_strlen($f['title']) < 5) {
        $errors[] = 'عنوان الخبر مطلوب (5 أحرف على الأقل).';
    }
    if (plain_text($f['body']) === '' && !preg_match('/<(img|iframe)/i', $f['body'])) {
        $errors[] = 'نص الخبر فارغ.';
    }
    if ($f['category_id'] && !category_by_id($f['category_id'])) {
        $f['category_id'] = 0;
    }
    if ($f['cover_id'] && !db_val('SELECT COUNT(*) FROM media WHERE id = ?', [$f['cover_id']])) {
        $f['cover_id'] = 0;
    }
    if ($f['video_id'] && !db_val('SELECT COUNT(*) FROM videos WHERE id = ?', [$f['video_id']])) {
        $f['video_id'] = 0;
    }
    if ($f['album_id'] && !db_val('SELECT COUNT(*) FROM albums WHERE id = ?', [$f['album_id']])) {
        $f['album_id'] = 0;
    }
    if ($f['audio_id'] && !db_val('SELECT COUNT(*) FROM audios WHERE id = ?', [$f['audio_id']])) {
        $f['audio_id'] = 0;
    }
    if ($f['audio_album_id'] && !db_val('SELECT COUNT(*) FROM audio_albums WHERE id = ?', [$f['audio_album_id']])) {
        $f['audio_album_id'] = 0;
    }
    if (($act === 'publish' || $act === 'submit') && !$f['category_id']) {
        $errors[] = 'اختر تصنيفاً قبل ' . ($act === 'publish' ? 'النشر' : 'الإرسال للمراجعة') . '.';
    }
    if ($act === 'publish' && !$canPublish) {
        $errors[] = 'ليست لديك صلاحية النشر.';
    }

    $errors = (array)apply_filters('news_validate', $errors, $f, $news ?? null);
    if (!$errors) {
        $status = $news['status'] ?? 'draft';
        $pubAt = $news['published_at'] ?? null;
        $note = $news['reject_note'] ?? null;
        $logAct = $news ? 'news.update' : 'news.create';
        $hasScheduledCol = (int)setting('schema_version', '1') >= 14;

        if ($act === 'submit') {
            $status = 'pending';
            $note = null;
            $logAct = 'news.submit';
        } elseif ($act === 'publish') {
            $status = 'published';
            $note = null;
            $ts = $f['published_at'] !== '' ? strtotime($f['published_at']) : false;
            $pubAt = $ts ? date('Y-m-d H:i:s', $ts) : (($news['status'] ?? '') === 'published' && $pubAt ? $pubAt : now());
            $logAct = 'news.publish';
        } elseif ($canPublish && in_array($news['status'] ?? '', ['published', 'scheduled'], true) && $f['published_at'] !== '') {
            $ts = strtotime($f['published_at']);
            if ($ts) {
                $pubAt = date('Y-m-d H:i:s', $ts);
                $status = ($hasScheduledCol && $ts > time()) ? 'scheduled' : 'published';
            }
        }

        $isScheduled = $status === 'published' && $pubAt && strtotime((string)$pubAt) > time();
        if ($isScheduled && $hasScheduledCol) {
            $status = 'scheduled';
        }

        $data = [
            'title' => $f['title'], 'slug' => slugify($f['slug'] !== '' ? $f['slug'] : $f['title']), 'summary' => $f['summary'] ?: null, 'body' => $f['body'],
            'category_id' => $f['category_id'] ?: null, 'cover_id' => $f['cover_id'] ?: null,
            'video_id' => $f['video_id'] ?: null, 'album_id' => $f['album_id'] ?: null,
            'audio_id' => $f['audio_id'] ?: null, 'audio_album_id' => $f['audio_album_id'] ?: null,
            'source' => $f['source'] ?: null, 'status' => $status, 'published_at' => $pubAt, 'reject_note' => $note,
            'updated_at' => now(),
        ];
        if ($hasScheduledCol) {
            $data['scheduled_at'] = $status === 'scheduled' ? $pubAt : null;
        }
        if ($canPublish) {
            $data['is_featured'] = $f['is_featured'];
            $data['is_breaking'] = $f['is_breaking'];
        }

        $data = (array)apply_filters('news_save_data', $data, $news ?? null);
        if ($news) {
            if ($news['title'] !== $f['title'] || $news['body'] !== $f['body'] || (string)$news['summary'] !== $f['summary']) {
                save_news_revision($news, $uid);
            }
            db_update('news', $data, 'id = ?', [$id]);
            $newsId = $id;
        } else {
            $data['author_id'] = $uid;
            $data['created_at'] = now();
            $newsId = db_insert('news', $data);
        }
        sync_news_tags($newsId, $f['tags']);
        do_action('news_saved', $newsId, $data, $news ?? null, $act);
        if ($act === 'submit' && function_exists('notify_panel')) {
            notify_panel(
                'news.submit',
                'خبر بانتظار المراجعة: ' . mb_substr($f['title'], 0, 80),
                (string)($user['name'] ?? ''),
                panel_url('news_edit.php?id=' . $newsId),
                null,
                'editor',
                'news',
                $newsId
            );
            notify_panel(
                'news.submit',
                'خبر بانتظار المراجعة: ' . mb_substr($f['title'], 0, 80),
                (string)($user['name'] ?? ''),
                panel_url('news_edit.php?id=' . $newsId),
                null,
                'admin',
                'news',
                $newsId
            );
        }
        log_activity($logAct, 'news', $newsId, $f['title']);

        $msgs = ['submit' => 'أُرسل الخبر للمراجعة بنجاح.', 'publish' => $status === 'scheduled' ? 'تمت جدولة الخبر للنشر في الوقت المحدد.' : 'تم نشر الخبر.'];
        flash('success', $msgs[$act] ?? 'تم حفظ الخبر.');
        if ($act === 'save') {
            redirect(panel_url('news_edit.php?id=' . $newsId . '&saved=1'));
        }
        redirect(panel_url('news.php?saved=1'));
    }
}

$cover = $f['cover_id'] ? db_row('SELECT id, thumb_path FROM media WHERE id = ?', [$f['cover_id']]) : null;
$curStatus = $news ? news_display_status($news) : 'draft';
$isPendingForEditor = $news && $news['status'] === 'pending' && $canPublish;
$revisions = $news ? news_revisions($id) : [];

panel_begin($news ? 'تعديل الخبر' : 'خبر جديد', $news ? 'news' : 'news_new');
?>
<?php foreach ($errors as $er): ?><div class="flash flash-error"><?= icon('alert', 18) ?><span><?= e($er) ?></span></div><?php endforeach; ?>

<?php if ($news && $news['status'] === 'draft' && $news['reject_note']): ?>
  <div class="flash flash-warn"><?= icon('info', 18) ?><span><b>ملاحظة المحرر:</b> <?= e($news['reject_note']) ?></span></div>
<?php endif; ?>

<div class="flash flash-info autosave-bar" id="autosave-banner" hidden>
  <?= icon('history', 18) ?>
  <span id="autosave-msg">توجد نسخة محفوظة تلقائياً في المتصفح.</span>
  <button class="btn btn-soft" type="button" id="autosave-restore">استعادة</button>
  <button class="btn btn-ghost" type="button" id="autosave-discard">تجاهل</button>
</div>

<div class="editor-tools" id="editor-tools">
  <button class="btn btn-soft" type="button" data-ed-focus title="إخفاء كل ما عدا الكتابة (Ctrl+Shift+F)"><?= icon('eye', 17) ?> وضع التركيز</button>
  <button class="btn btn-soft" type="button" data-ed-preview title="معاينة حية بشكل الموقع"><?= icon('image', 17) ?> معاينة حية</button>
  <span class="dirty-chip" id="dirty-chip" hidden><?= icon('alert', 14) ?> تغييرات غير محفوظة</span>
</div>

<form method="post" class="editor-grid" id="news-form" novalidate>
  <?= csrf_field() ?>
  <div class="editor-main">
    <div class="panel-card">
      <label class="lbl" for="title">عنوان الخبر</label>
      <input class="in in-title" id="title" name="title" type="text" value="<?= e($f['title']) ?>" maxlength="255" placeholder="اكتب عنواناً واضحاً وجذاباً" required>
      <div class="slug-row" id="slug-row" data-locked="<?= $news ? '1' : '0' ?>" data-base="<?= e(abs_url(url('news/'))) ?>">
        <span class="slug-lbl"><?= icon('link', 14) ?> الرابط:</span>
        <span class="slug-base" dir="ltr"><?= e(rtrim(abs_url(url('news/')), '/')) ?>/<?= $news ? (int)$news['id'] . '-' : '' ?></span>
        <input class="slug-in" id="slug" name="slug" type="text" dir="ltr" value="<?= e($f['slug']) ?>" maxlength="120" placeholder="يُولَّد من العنوان" readonly aria-label="رابط الخبر (Slug)">
        <button class="ib" type="button" data-slug-lock title="تثبيت / فك التثبيت"><?= icon('edit', 16) ?></button>
        <button class="ib" type="button" data-slug-regen title="توليد من العنوان الحالي"><?= icon('history', 16) ?></button>
      </div>
      <div class="seo-meter" data-meter="title" data-min="35" data-max="65" aria-live="polite"><i><b></b></i><span></span></div>
      <label class="lbl" for="summary">ملخص / مقدمة قصيرة <small>(يظهر في القوائم ومحركات البحث)</small></label>
      <textarea class="in" id="summary" name="summary" rows="3" maxlength="600" placeholder="سطران يلخّصان الخبر"><?= e($f['summary']) ?></textarea>
      <div class="seo-meter" data-meter="summary" data-min="110" data-max="160" aria-live="polite"><i><b></b></i><span></span></div>
      <label class="lbl" for="body">نص الخبر <small id="autosave-status"></small></label>
      <textarea id="body" name="body" data-editor rows="16"><?= e($f['body']) ?></textarea>
      <div class="edit-stats" id="edit-stats" aria-live="polite"><span><?= icon('clock', 14) ?> وقت القراءة: <b id="st-read">—</b></span><span>الكلمات: <b id="st-words">0</b></span><span>الحروف: <b id="st-chars">0</b></span><span class="edit-keys">اختصار الحفظ: <kbd>Ctrl</kbd>+<kbd>S</kbd></span></div>
    </div>
    <?php do_action('news_edit_main', $news ?? null); ?>
  </div>

  <aside class="editor-side">
    <?php if (ai_enabled()): ?>
    <details class="panel-card ai-editor side-fold" id="ai-editor" data-endpoint="<?= e(url('api/ai.php')) ?>">
      <summary class="side-title"><?= icon('sparkles', 16) ?> مساعد الذكاء الاصطناعي</summary>
      <div class="side-fold-body">
      <button class="btn btn-soft btn-block" type="button" data-ai="summary"><?= icon('sparkles', 17) ?> <span>لخّص النص في خانة الملخص</span></button>
      <label class="lbl" for="ai-lang">ترجمة النص إلى</label>
      <select class="in" id="ai-lang"><?php foreach (ai_enabled_langs() as $lc => $lv): ?><option value="<?= e($lc) ?>" data-dir="<?= e($lv[2]) ?>"><?= e($lv[0]) ?> — <?= e($lv[1]) ?></option><?php endforeach; ?></select>
      <button class="btn btn-soft btn-block" type="button" data-ai="translate" style="margin-top:8px"><?= icon('globe', 17) ?> <span>ترجم العنوان والنص</span></button>
      <div class="ai-result" hidden>
        <textarea class="in" rows="9" readonly></textarea>
        <button class="btn btn-ghost btn-block" type="button" data-ai="copy" style="margin-top:6px"><?= icon('copy', 16) ?> <span>نسخ الترجمة</span></button>
      </div>
      <p class="hint">المخرجات مسودة آلية؛ راجعها قبل النشر.</p>
      </div>
    </details>
    <script src="<?= e(asset('js/ai.js')) ?>" defer></script>
    <?php endif; ?>

    <div class="panel-card">
      <div class="side-title">الحالة والنشر</div>
      <p class="state-line">الحالة الحالية: <?= status_badge($curStatus) ?></p>

      <?php if ($canPublish): ?>
        <label class="lbl" for="published_at">وقت النشر <small>(اتركه فارغاً للنشر الفوري، أو اختر وقتاً مستقبلياً للجدولة)</small></label>
        <input class="in" id="published_at" name="published_at" type="datetime-local" value="<?= e($f['published_at']) ?>">
        <label class="chk"><input type="checkbox" name="is_featured" value="1" <?= $f['is_featured'] ? 'checked' : '' ?>><span>خبر مميز (يظهر في أعلى الصفحة الرئيسية)</span></label>
        <label class="chk"><input type="checkbox" name="is_breaking" value="1" <?= $f['is_breaking'] ? 'checked' : '' ?>><span>خبر عاجل (شريط الأخبار العاجلة)</span></label>
      <?php endif; ?>

      <div class="publish-ready" id="publish-ready" aria-live="polite" hidden></div>
      <div class="btn-stack">
        <?php if ($canPublish): ?>
          <button class="btn btn-primary btn-block" type="submit" name="action" value="publish"><?= icon('check', 18) ?> <?= ($news['status'] ?? '') === 'published' ? 'حفظ ونشر التعديلات' : 'نشر الخبر' ?></button>
        <?php else: ?>
          <button class="btn btn-primary btn-block" type="submit" name="action" value="submit"><?= icon('send', 18) ?> إرسال للمراجعة</button>
        <?php endif; ?>
        <button class="btn btn-soft btn-block" type="submit" name="action" value="save"><?= icon('edit', 18) ?> حفظ <?= ($news['status'] ?? 'draft') === 'draft' ? 'كمسودة' : 'التعديلات' ?></button>
        <?php if ($news): ?><a class="btn btn-ghost btn-block" target="_blank" rel="noopener" href="<?= e(news_url($news)) ?>"><?= icon('eye', 18) ?> معاينة</a>
        <button class="btn btn-ghost btn-block" type="button" id="copy-link" data-url="<?= e(abs_url(news_url($news))) ?>"><?= icon('copy', 18) ?> <span>نسخ رابط الخبر</span></button><?php endif; ?>
      </div>
    </div>

    <div class="panel-card">
      <div class="side-title">التصنيف والوسوم</div>
      <select class="in" name="category_id" aria-label="التصنيف">
        <option value="0">— اختر التصنيف —</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
      <label class="lbl" for="tags-input">الكلمات المفتاحية / الوسوم <small>(تُضاف تلقائياً ويمكنك حذف أي كلمة)</small></label>
      <div class="tags-box" id="tags-box">
        <div class="tags-chips" id="tags-chips" aria-live="polite"></div>
        <input class="in tags-input" id="tags-input" type="text" maxlength="80" placeholder="اكتب كلمة ثم Enter أو فاصلة" autocomplete="off" aria-label="إضافة وسم">
      </div>
      <input type="hidden" name="tags" id="tags" value="<?= e($f['tags']) ?>">
      <div class="tags-actions">
        <button class="btn btn-soft btn-sm" type="button" id="tags-auto" title="استخراج كلمات من العنوان والنص"><?= icon('bolt', 15) ?> استخراج تلقائي</button>
        <button class="btn btn-ghost btn-sm" type="button" id="tags-clear" title="مسح كل الوسوم"><?= icon('trash', 15) ?> مسح</button>
      </div>
      <p class="hint" id="tags-hint">حد أقصى 12 كلمة. اضغط × لحذف أي كلمة لا تريدها.</p>
      <label class="lbl" for="source">المصدر <small>(اختياري)</small></label>
      <input class="in" id="source" name="source" type="text" value="<?= e($f['source']) ?>" maxlength="190" placeholder="مثال: وكالة، موقع، تصريح رسمي">
    </div>

    <div class="panel-card">
      <div class="side-title">صورة الغلاف</div>
      <input type="hidden" name="cover_id" id="cover_id" value="<?= (int)$f['cover_id'] ?>">
      <div class="cover-box" id="cover-box" data-drop-cover>
        <?php if ($cover): ?><img src="<?= e(upload_url($cover['thumb_path'])) ?>" alt=""><?php else: ?><span><?= icon('image', 34) ?><br>اسحب صورة هنا أو اختر</span><?php endif; ?>
      </div>
      <div class="btn-row">
        <button class="btn btn-soft" type="button" data-pick-cover><?= icon('image', 17) ?> اختيار / رفع</button>
        <button class="btn btn-ghost" type="button" data-clear-cover <?= $cover ? '' : 'hidden' ?>><?= icon('trash', 17) ?></button>
      </div>
    </div>

    <details class="panel-card side-fold">
      <summary class="side-title">وسائط مرفقة</summary>
      <div class="side-fold-body">
      <label class="lbl" for="video_id">فيديو مرتبط</label>
      <select class="in" id="video_id" name="video_id">
        <option value="0">— بدون فيديو —</option>
        <?php foreach ($videos as $v): ?><option value="<?= (int)$v['id'] ?>" <?= $f['video_id'] === (int)$v['id'] ? 'selected' : '' ?>><?= e(str_limit((string)$v['title'], 50)) ?><?= $v['status'] !== 'published' ? ' (غير منشور)' : '' ?></option><?php endforeach; ?>
      </select>
      <label class="lbl" for="album_id">ألبوم صور مرفق <small>(يظهر كمعرض أسفل المقال)</small></label>
      <select class="in" id="album_id" name="album_id">
        <option value="0">— بدون ألبوم —</option>
        <?php foreach ($albums as $al): ?><option value="<?= (int)$al['id'] ?>" <?= $f['album_id'] === (int)$al['id'] ? 'selected' : '' ?>><?= e($al['name']) ?></option><?php endforeach; ?>
      </select>
      <label class="lbl" for="audio_id">مقطع صوتي مرتبط</label>
      <select class="in" id="audio_id" name="audio_id">
        <option value="0">— بدون صوت —</option>
        <?php foreach ($audioList as $au): ?><option value="<?= (int)$au['id'] ?>" <?= $f['audio_id'] === (int)$au['id'] ? 'selected' : '' ?>><?= e(str_limit((string)$au['title'], 50)) ?><?= $au['status'] !== 'published' ? ' (غير منشور)' : '' ?></option><?php endforeach; ?>
      </select>
      <label class="lbl" for="audio_album_id">ألبوم صوتي مرفق <small>(يظهر كقائمة تشغيل أسفل المقال)</small></label>
      <select class="in" id="audio_album_id" name="audio_album_id">
        <option value="0">— بدون ألبوم —</option>
        <?php foreach ($audioAlbums as $al): ?><option value="<?= (int)$al['id'] ?>" <?= $f['audio_album_id'] === (int)$al['id'] ? 'selected' : '' ?>><?= e($al['name']) ?></option><?php endforeach; ?>
      </select>
      </div>
    </details>

    <?php if ($revisions): ?>
    <details class="panel-card side-fold">
      <summary class="side-title">سجل التعديلات (آخر <?= count($revisions) ?>)</summary>
      <div class="side-fold-body">
      <ul class="revisions-list">
        <?php foreach ($revisions as $rev): ?>
          <li>
            <div><b><?= e($rev['uname'] ?: 'محرر') ?></b><small><?= e(time_ago($rev['created_at'])) ?></small></div>
            <button class="ib" type="submit" form="rev-form-<?= (int)$rev['id'] ?>" title="استعادة هذه النسخة" data-confirm="استعادة هذه النسخة؟ سيتم حفظ النسخة الحالية في السجل أولاً."><?= icon('undo', 15) ?></button>
          </li>
        <?php endforeach; ?>
      </ul>
      </div>
    </details>
    <?php endif; ?>
    <?php do_action('news_edit_sidebar', $news ?? null); ?>
  </aside>
</form>

<?php foreach ($revisions as $rev): ?>
<form method="post" id="rev-form-<?= (int)$rev['id'] ?>" hidden>
  <?= csrf_field() ?><input type="hidden" name="action" value="restore_rev"><input type="hidden" name="rev_id" value="<?= (int)$rev['id'] ?>">
</form>
<?php endforeach; ?>

<?php if ($isPendingForEditor): ?>
<form method="post" action="<?= e(panel_url('news.php')) ?>" class="panel-card return-box">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$news['id'] ?>"><input type="hidden" name="action" value="return">
  <input type="hidden" name="back" value="<?= e(panel_url('news.php?status=pending')) ?>">
  <div class="side-title">إرجاع الخبر للكاتب للتعديل</div>
  <div class="return-row">
    <input class="in" type="text" name="note" maxlength="500" placeholder="اكتب ملاحظتك للكاتب (مثال: أضف المصدر، عدّل العنوان...)" required>
    <button class="btn btn-warn" type="submit"><?= icon('undo', 17) ?> إرجاع</button>
  </div>
</form>
<?php endif; ?>

<script>
(function(){
  var key='newsroom_draft_<?= (int)$id ?>', form=document.getElementById('news-form');
  var title=document.getElementById('title'), sum=document.getElementById('summary'), body=document.getElementById('body');
  var banner=document.getElementById('autosave-banner'), status=document.getElementById('autosave-status');
  if(!form||!title||!body)return;
  if(location.search.indexOf('saved=1')!==-1){try{localStorage.removeItem(key);}catch(e){}}
  var getBody=function(){var ed=form.querySelector('.ed-area');return ed?ed.innerHTML:body.value;};
  var setBody=function(v){body.value=v;var ed=form.querySelector('.ed-area');if(ed)ed.innerHTML=v;};
  try{
    var raw=localStorage.getItem(key);
    if(raw){
      var d=JSON.parse(raw);
      if(d&&(d.title!==title.value||d.summary!==sum.value||d.body!==getBody())){
        banner.hidden=false;
        document.getElementById('autosave-restore').onclick=function(){
          title.value=d.title||'';sum.value=d.summary||'';setBody(d.body||'');banner.hidden=true;
        };
        document.getElementById('autosave-discard').onclick=function(){
          localStorage.removeItem(key);banner.hidden=true;
        };
      }
    }
  }catch(e){}
  var dirty=false;
  form.addEventListener('input',function(){dirty=true;});
  setInterval(function(){
    if(!dirty)return;
    dirty=false;
    try{
      localStorage.setItem(key,JSON.stringify({title:title.value,summary:sum.value,body:getBody(),ts:Date.now()}));
      if(status)status.textContent='(تم الحفظ تلقائياً)';
    }catch(e){}
  },15000);

  /* ---------- الكلمات المفتاحية (وسوم) ---------- */
  var MAX_TAGS = 12;
  var tagsHidden = document.getElementById('tags');
  var tagsChips = document.getElementById('tags-chips');
  var tagsInput = document.getElementById('tags-input');
  var tagsBox = document.getElementById('tags-box');
  var tagsAuto = document.getElementById('tags-auto');
  var tagsClear = document.getElementById('tags-clear');
  var tagsList = [];

  var STOP = {
    'في':1,'من':1,'على':1,'إلى':1,'الى':1,'عن':1,'مع':1,'هذا':1,'هذه':1,'ذلك':1,'تلك':1,'التي':1,'الذي':1,'الذين':1,
    'ان':1,'أن':1,'إن':1,'كان':1,'كانت':1,'يكون':1,'تكون':1,'بعد':1,'قبل':1,'بين':1,'خلال':1,'حتى':1,'عند':1,'لدى':1,
    'لم':1,'لن':1,'لا':1,'ما':1,'قد':1,'هل':1,'او':1,'أو':1,'ثم':1,'ايضا':1,'أيضا':1,'كذلك':1,'حيث':1,'وقد':1,
    'وقال':1,'قالت':1,'أضاف':1,'اضاف':1,'بحسب':1,'وفق':1,'حول':1,'ضد':1,'نحو':1,'امام':1,'أمام':1,'خلف':1,
    'اليوم':1,'أمس':1,'غدا':1,'هنا':1,'هناك':1,'كل':1,'بعض':1,'غير':1,'سوى':1,'فقط':1,'جدا':1,'أكثر':1,'اقل':1,'أقل':1,
    'the':1,'and':1,'for':1,'with':1,'from':1,'that':1,'this':1,'are':1,'was':1,'were':1,'have':1,'has':1,'not':1,'but':1
  };

  function normTag(s){
    s = (s || '').replace(/[\u064B-\u065F\u0670\u0640]/g, '').trim();
    s = s.replace(/\s+/g, ' ');
    return s.slice(0, 80);
  }
  function parseRaw(raw){
    return (raw || '').split(/[,،]+/).map(normTag).filter(function(x){ return x.length >= 2; });
  }
  function syncHidden(){
    tagsHidden.value = tagsList.join('، ');
  }
  function renderChips(){
    tagsChips.innerHTML = '';
    tagsList.forEach(function(t, i){
      var chip = document.createElement('span');
      chip.className = 'tag-chip';
      chip.innerHTML = '<span class="tag-chip-text"></span><button type="button" class="tag-chip-x" aria-label="حذف">&times;</button>';
      chip.querySelector('.tag-chip-text').textContent = t;
      chip.querySelector('.tag-chip-x').onclick = function(){
        tagsList.splice(i, 1);
        renderChips();
        syncHidden();
      };
      tagsChips.appendChild(chip);
    });
    syncHidden();
  }
  function addTag(name, silent){
    name = normTag(name);
    if(name.length < 2) return false;
    var low = name.toLowerCase();
    for(var i=0;i<tagsList.length;i++){
      if(tagsList[i].toLowerCase() === low) return false;
    }
    if(tagsList.length >= MAX_TAGS){
      if(!silent) alert('الحد الأقصى ' + MAX_TAGS + ' كلمات مفتاحية.');
      return false;
    }
    tagsList.push(name);
    renderChips();
    return true;
  }
  function addMany(arr){
    arr.forEach(function(t){ addTag(t, true); });
  }
  function extractKeywords(){
    var plain = function(html){
      var d = document.createElement('div');
      d.innerHTML = html || '';
      return (d.textContent || d.innerText || '').replace(/\s+/g, ' ');
    };
    var text = [title.value, sum ? sum.value : '', plain(getBody())].join(' ');
    text = text.replace(/[\u064B-\u065F\u0670\u0640]/g, '');
    var words = text.match(/[\u0600-\u06FFa-zA-Z0-9]{3,}/g) || [];
    var freq = {};
    words.forEach(function(w){
      var k = w.toLowerCase();
      if(STOP[k] || STOP[w]) return;
      if(/^\d+$/.test(w)) return;
      freq[w] = (freq[w] || 0) + 1;
    });
    return Object.keys(freq).sort(function(a,b){
      return freq[b] - freq[a] || b.length - a.length;
    }).slice(0, MAX_TAGS);
  }

  parseRaw(tagsHidden.value).forEach(function(t){ addTag(t, true); });

  if(tagsInput){
    tagsInput.addEventListener('keydown', function(e){
      if(e.key === 'Enter' || e.key === ',' || e.key === '،'){
        e.preventDefault();
        var v = tagsInput.value.replace(/[,،]+/g, '');
        if(addTag(v)) tagsInput.value = '';
      } else if(e.key === 'Backspace' && tagsInput.value === '' && tagsList.length){
        tagsList.pop();
        renderChips();
      }
    });
    tagsInput.addEventListener('blur', function(){
      var v = tagsInput.value.replace(/[,،]+/g, '');
      if(v && addTag(v)) tagsInput.value = '';
    });
  }
  if(tagsBox){
    tagsBox.addEventListener('click', function(e){
      if(e.target === tagsBox || e.target === tagsChips) tagsInput && tagsInput.focus();
    });
  }
  if(tagsAuto){
    tagsAuto.addEventListener('click', function(){
      var suggested = extractKeywords();
      if(!suggested.length){
        alert('لم يُعثر على كلمات كافية. اكتب العنوان أو النص أولاً.');
        return;
      }
      addMany(suggested);
    });
  }
  if(tagsClear){
    tagsClear.addEventListener('click', function(){
      if(tagsList.length && !confirm('مسح كل الكلمات المفتاحية؟')) return;
      tagsList = [];
      renderChips();
    });
  }

  /* مزامنة المحرر المرئي والوسوم قبل أي إرسال للنموذج */
  form.addEventListener('submit', function(){
    var ed = form.querySelector('.ed-area');
    if(ed && body) body.value = ed.innerHTML;
    if(tagsInput && tagsInput.value.trim()) addTag(tagsInput.value);
    syncHidden();
    try{localStorage.removeItem(key);}catch(e){}
  }, true);
})();
</script>
<?php panel_end(); ?>

<script>
/* عدادات SEO ووقت القراءة واختصار Ctrl+S ونسخ الرابط */
(function(){
  var form=document.getElementById('news-form'); if(!form)return;
  var title=document.getElementById('title'), sum=document.getElementById('summary'), body=document.getElementById('body');
  function bodyHtml(){var ed=form.querySelector('.ed-area');return ed?ed.innerHTML:body.value;}
  function plain(h){var d=document.createElement('div');d.innerHTML=h||'';return (d.textContent||'').replace(/\s+/g,' ').trim();}
  function meter(el,val){
    var min=+el.dataset.min,max=+el.dataset.max,n=(val||'').trim().length,bar=el.firstChild,txt=el.lastChild;
    var st=n===0?'empty':(n<min?'short':(n>max?'long':'good'));
    var msg={empty:'لم يُكتب بعد',short:'قصير — يُفضّل '+min+'–'+max+' حرفاً',good:'طول مناسب لمحركات البحث',long:'طويل — قد يُقتطع في نتائج البحث (الأفضل حتى '+max+')'}[st];
    el.className='seo-meter is-'+st; bar.firstChild.style.width=Math.min(100,Math.round(n/max*100))+'%';
    txt.textContent=n+' حرف · '+msg;
  }
  var mt=form.querySelector('[data-meter="title"]'), ms=form.querySelector('[data-meter="summary"]');
  var rd=document.getElementById('st-read'), wd=document.getElementById('st-words'), ch=document.getElementById('st-chars');
  function stats(){
    var t=plain(bodyHtml()), words=t?t.split(/\s+/).length:0, mins=Math.max(1,Math.ceil(words/200));
    if(wd)wd.textContent=words.toLocaleString('ar'); if(ch)ch.textContent=t.length.toLocaleString('ar');
    if(rd)rd.textContent=words?mins+' د':'—';
  }
  function all(){ if(mt)meter(mt,title.value); if(ms)meter(ms,sum.value); stats(); }
  form.addEventListener('input',all); form.addEventListener('keyup',all); setInterval(stats,2000); all();

  document.addEventListener('keydown',function(e){
    if((e.ctrlKey||e.metaKey)&&!e.shiftKey&&!e.altKey&&(e.key==='s'||e.key==='S'||e.key==='س')){
      e.preventDefault();
      var b=form.querySelector('button[name="action"][value="save"]')||form.querySelector('button[name="action"][type="submit"]');
      if(b&&!b.disabled){b.click();}
    }
  });

  var cp=document.getElementById('copy-link');
  if(cp){cp.addEventListener('click',function(){
    var u=cp.dataset.url, lab=cp.querySelector('span'), old=lab.textContent;
    function ok(){lab.textContent='تم نسخ الرابط ✓';setTimeout(function(){lab.textContent=old;},1800);}
    if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(u).then(ok,function(){prompt('انسخ الرابط:',u);});}
    else{var t=document.createElement('textarea');t.value=u;document.body.appendChild(t);t.select();try{document.execCommand('copy');ok();}catch(x){prompt('انسخ الرابط:',u);}document.body.removeChild(t);}
  });}
})();
</script>