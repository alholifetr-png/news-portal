<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/news_edit.php
 *  Description : صفحة محرر الخبر
 *  Version     : 1.4.0 (Hooks API 1)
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
$errors = [];

$existingTags = $id ? implode('، ', array_column(news_tags($id), 'name')) : '';

$f = [
    'title' => $news['title'] ?? '',
    'summary' => $news['summary'] ?? '',
    'body' => $news['body'] ?? '',
    'category_id' => (int)($news['category_id'] ?? 0),
    'cover_id' => (int)($news['cover_id'] ?? 0),
    'video_id' => (int)($news['video_id'] ?? 0),
    'album_id' => (int)($news['album_id'] ?? 0),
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
    $f['tags'] = mb_substr(post_str('tags'), 0, 400);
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
        } elseif ($canPublish && ($news['status'] ?? '') === 'published' && $f['published_at'] !== '') {
            $ts = strtotime($f['published_at']);
            if ($ts) {
                $pubAt = date('Y-m-d H:i:s', $ts);
            }
        }

        $data = [
            'title' => $f['title'], 'slug' => slugify($f['title']), 'summary' => $f['summary'] ?: null, 'body' => $f['body'],
            'category_id' => $f['category_id'] ?: null, 'cover_id' => $f['cover_id'] ?: null,
            'video_id' => $f['video_id'] ?: null, 'album_id' => $f['album_id'] ?: null,
            'source' => $f['source'] ?: null, 'status' => $status, 'published_at' => $pubAt, 'reject_note' => $note,
            'updated_at' => now(),
        ];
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
        log_activity($logAct, 'news', $newsId, $f['title']);

        $msgs = ['submit' => 'أُرسل الخبر للمراجعة بنجاح.', 'publish' => ($pubAt && strtotime((string)$pubAt) > time()) ? 'تمت جدولة الخبر للنشر في الوقت المحدد.' : 'تم نشر الخبر.'];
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

<form method="post" class="editor-grid" id="news-form" novalidate>
  <?= csrf_field() ?>
  <div class="editor-main">
    <div class="panel-card">
      <label class="lbl" for="title">عنوان الخبر</label>
      <input class="in in-title" id="title" name="title" type="text" value="<?= e($f['title']) ?>" maxlength="255" placeholder="اكتب عنواناً واضحاً وجذاباً" required>
      <label class="lbl" for="summary">ملخص / مقدمة قصيرة <small>(يظهر في القوائم ومحركات البحث)</small></label>
      <textarea class="in" id="summary" name="summary" rows="3" maxlength="600" placeholder="سطران يلخّصان الخبر"><?= e($f['summary']) ?></textarea>
      <label class="lbl" for="body">نص الخبر <small id="autosave-status"></small></label>
      <textarea id="body" name="body" data-editor rows="16"><?= e($f['body']) ?></textarea>
    </div>
    <?php do_action('news_edit_main', $news ?? null); ?>
  </div>

  <aside class="editor-side">
    <div class="panel-card">
      <div class="side-title">الحالة والنشر</div>
      <p class="state-line">الحالة الحالية: <?= status_badge($curStatus) ?></p>

      <?php if ($canPublish): ?>
        <label class="lbl" for="published_at">وقت النشر <small>(اتركه فارغاً للنشر الفوري، أو اختر وقتاً مستقبلياً للجدولة)</small></label>
        <input class="in" id="published_at" name="published_at" type="datetime-local" value="<?= e($f['published_at']) ?>">
        <label class="chk"><input type="checkbox" name="is_featured" value="1" <?= $f['is_featured'] ? 'checked' : '' ?>><span>خبر مميز (يظهر في أعلى الصفحة الرئيسية)</span></label>
        <label class="chk"><input type="checkbox" name="is_breaking" value="1" <?= $f['is_breaking'] ? 'checked' : '' ?>><span>خبر عاجل (شريط الأخبار العاجلة)</span></label>
      <?php endif; ?>

      <div class="btn-stack">
        <?php if ($canPublish): ?>
          <button class="btn btn-primary btn-block" type="submit" name="action" value="publish"><?= icon('check', 18) ?> <?= ($news['status'] ?? '') === 'published' ? 'حفظ ونشر التعديلات' : 'نشر الخبر' ?></button>
        <?php else: ?>
          <button class="btn btn-primary btn-block" type="submit" name="action" value="submit"><?= icon('send', 18) ?> إرسال للمراجعة</button>
        <?php endif; ?>
        <button class="btn btn-soft btn-block" type="submit" name="action" value="save"><?= icon('edit', 18) ?> حفظ <?= ($news['status'] ?? 'draft') === 'draft' ? 'كمسودة' : 'التعديلات' ?></button>
        <?php if ($news): ?><a class="btn btn-ghost btn-block" target="_blank" rel="noopener" href="<?= e(news_url($news)) ?>"><?= icon('eye', 18) ?> معاينة</a><?php endif; ?>
      </div>
    </div>

    <div class="panel-card">
      <div class="side-title">التصنيف والوسوم</div>
      <select class="in" name="category_id" aria-label="التصنيف">
        <option value="0">— اختر التصنيف —</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
      <label class="lbl" for="tags">الوسوم <small>(افصل بينها بفاصلة ،)</small></label>
      <input class="in" id="tags" name="tags" type="text" value="<?= e($f['tags']) ?>" maxlength="400" placeholder="مثال: اقتصاد، تقنية، عاجل">
      <label class="lbl" for="source">المصدر <small>(اختياري)</small></label>
      <input class="in" id="source" name="source" type="text" value="<?= e($f['source']) ?>" maxlength="190" placeholder="مثال: وكالة، موقع، تصريح رسمي">
    </div>

    <div class="panel-card">
      <div class="side-title">صورة الغلاف</div>
      <input type="hidden" name="cover_id" id="cover_id" value="<?= (int)$f['cover_id'] ?>">
      <div class="cover-box" id="cover-box">
        <?php if ($cover): ?><img src="<?= e(upload_url($cover['thumb_path'])) ?>" alt=""><?php else: ?><span><?= icon('image', 34) ?><br>لم تُحدد صورة</span><?php endif; ?>
      </div>
      <div class="btn-row">
        <button class="btn btn-soft" type="button" data-pick-cover><?= icon('image', 17) ?> اختيار / رفع</button>
        <button class="btn btn-ghost" type="button" data-clear-cover <?= $cover ? '' : 'hidden' ?>><?= icon('trash', 17) ?></button>
      </div>
    </div>

    <div class="panel-card">
      <div class="side-title">وسائط مرفقة</div>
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
    </div>

    <?php if ($revisions): ?>
    <div class="panel-card">
      <div class="side-title">سجل التعديلات (آخر <?= count($revisions) ?>)</div>
      <ul class="revisions-list">
        <?php foreach ($revisions as $rev): ?>
          <li>
            <div><b><?= e($rev['uname'] ?: 'محرر') ?></b><small><?= e(time_ago($rev['created_at'])) ?></small></div>
            <button class="ib" type="submit" form="rev-form-<?= (int)$rev['id'] ?>" title="استعادة هذه النسخة" data-confirm="استعادة هذه النسخة؟ سيتم حفظ النسخة الحالية في السجل أولاً."><?= icon('undo', 15) ?></button>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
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
  form.addEventListener('submit',function(){try{localStorage.removeItem(key);}catch(e){}});
})();
</script>
<?php panel_end(); ?>