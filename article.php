<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : article.php
 *  Description : صفحة الخبر
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$id = get_int('id');
$n = $id ? db_row(news_base_sql() . ' WHERE n.id = ?', [$id]) : null;
if (!$n) {
    render_404('الخبر المطلوب غير موجود.');
}

$isLive = $n['status'] === 'published' && strtotime((string)$n['published_at']) <= time();
$preview = false;
if (!$isLive) {
    $u = current_user();
    $allowed = $u && (in_array($u['role'], ['admin', 'editor'], true) || (int)$u['id'] === (int)$n['author_id']);
    if (!$allowed) {
        render_404('الخبر المطلوب غير متاح.');
    }
    $preview = true;
}
if (!$preview && pretty_urls()) {
    $reqPath = rawurldecode((string)strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?'));
    $expPath = rawurldecode(news_url($n));
    if ($reqPath !== $expPath) {
        redirect(news_url($n), 301);
    }
}
if (empty($n['published_at'])) {
    $n['published_at'] = $n['created_at'];
}

if (!$preview && empty($_SESSION['viewed_news'][$id]) && !preg_match('/bot|crawl|spider|slurp/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
    if (!cfg('buffer_views', false) || !views_buffer_add($id)) {
        dbq('UPDATE news SET views = views + 1 WHERE id = ?', [$id]);
        track_daily_view($id);
    }
    $_SESSION['viewed_news'][$id] = 1;
    do_action('article_viewed', $id);
    $n['views'] = (int)$n['views'] + 1;
}

$n = apply_filters('article_data', $n, $preview);
$video = !empty($n['video_id']) && module_on('videos') ? db_row("SELECT * FROM videos WHERE id = ? AND status = 'published' AND published_at <= ?", [(int)$n['video_id'], now()]) : null;
$albumPhotos = !empty($n['album_id']) ? db_all('SELECT * FROM media WHERE album_id = ? ORDER BY id ASC LIMIT 30', [(int)$n['album_id']]) : [];
// news_base_sql قد لا يختار أعمدة الصوت، لذا نقرأها مباشرة
$au = (int)setting('schema_version', '1') >= 16 ? db_row('SELECT audio_id, audio_album_id FROM news WHERE id = ?', [$id]) : null;
if (!module_on('audios')) {
    $au = null;
}
$audio = !empty($au['audio_id']) ? db_row(audio_select_sql() . " WHERE a.id = ? AND a.status = 'published' AND a.published_at <= ?", [(int)$au['audio_id'], now()]) : null;
$audioTracks = !empty($au['audio_album_id']) ? db_all(audio_select_sql() . " WHERE a.album_id = ? AND a.status = 'published' AND a.published_at <= ? ORDER BY a.id ASC LIMIT 50", [(int)$au['audio_album_id'], now()]) : [];
$tags = news_tags($id);
$related = $preview ? [] : related_news($n, 3);
$prevNews = $nextNews = null;
if (!$preview) {
    $pn = fn(string $cmp, string $ord) => db_row(news_list_sql() . " WHERE n.status = 'published' AND n.published_at <= ? AND n.id <> ? AND (n.published_at {$cmp} ? OR (n.published_at = ? AND n.id {$cmp} ?)) ORDER BY n.published_at {$ord}, n.id {$ord} LIMIT 1", [now(), $id, $n['published_at'], $n['published_at'], $id]);
    $prevNews = $pn('<', 'DESC');
    $nextNews = $pn('>', 'ASC');
}
$mostRead = cache_remember('most_read_side', 300, fn() => public_news(['order' => 'views', 'limit' => 5, 'since' => date('Y-m-d H:i:s', strtotime('-30 days'))]));
$mostRead = array_values(array_filter($mostRead, fn($r) => (int)$r['id'] !== $id));

$page_title = $n['title'];
$meta_desc = $n['summary'] ?: str_limit((string)$n['body'], 200);
$meta_type = 'article';
$meta_image = cover_url($n, 'full');
$preload_image = $meta_image;
$preload_srcset = cover_srcset($n);
// مع وجود AVIF لا نحمّل WebP مسبقاً حتى لا تُنزَّل الصورة مرتين
if (!empty($n['cover_path']) && variant_srcset((string)$n['cover_path'], (int)($n['cover_w'] ?? 0), 'avif')) {
    $preload_image = $preload_srcset = '';
}
$meta_canonical = news_url($n);
$nav_active = $n['category_id'] ? 'cat:' . $n['category_id'] : '';
$shareUrl = abs_url(news_url($n));
$shareText = $n['title'];
$meta_published = $n['published_at'];
$meta_modified = $n['updated_at'] ?: $n['published_at'];
$meta_section = (string)($n['category_name'] ?? '');
$meta_tags = array_column($tags, 'name');
$wasUpdated = !empty($n['updated_at']) && strtotime((string)$n['updated_at']) - strtotime((string)$n['published_at']) > 3600;

$ld = [
    '@context' => 'https://schema.org',
    '@type' => 'NewsArticle',
    'headline' => (string)$n['title'],
    'description' => (string)$meta_desc,
    'datePublished' => date('c', strtotime((string)$n['published_at'])),
    'dateModified' => date('c', strtotime((string)($n['updated_at'] ?: $n['published_at']))),
    'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $shareUrl],
    'author' => ['@type' => 'Person', 'name' => (string)($n['author_name'] ?: setting('site_name'))],
    'publisher' => ['@type' => 'Organization', 'name' => (string)setting('site_name')],
    'inLanguage' => 'ar',
    'isAccessibleForFree' => true,
];
$pubLogo = logo_src((string)setting('site_logo', '')) ?: logo_src((string)setting('site_logo_dark', ''));
if ($pubLogo !== '') {
    $ld['publisher']['logo'] = ['@type' => 'ImageObject', 'url' => abs_url($pubLogo)];
}
if ($meta_section !== '') {
    $ld['articleSection'] = $meta_section;
}
if ($meta_tags) {
    $ld['keywords'] = implode(', ', $meta_tags);
}
if (!empty($n['author_id'])) {
    $ld['author']['url'] = abs_url(author_url(['id' => $n['author_id']]));
}
$crumbs = [['الرئيسية', url('')]];
if ($meta_section !== '') {
    $crumbs[] = [$meta_section, category_url(['id' => $n['category_id'], 'slug' => $n['category_slug'] ?: slugify($meta_section)])];
}
$crumbs[] = [(string)$n['title'], news_url($n)];
$ldCrumbs = breadcrumb_jsonld($crumbs);
if ($meta_image) {
    $ld['image'] = [abs_url($meta_image)];
}

$bodyHtml = inject_mid_article((string)$n['body'], ad_slot('article_mid', 'ad-in-article'));
$bodyHtml = (string)apply_filters('article_body', $bodyHtml, $n);
$ld = apply_filters('article_jsonld', $ld, $n);

require ext_partial('front_header.php');
?>
<div class="read-progress" aria-hidden="true"><i id="read-progress-bar"></i></div>
<script type="application/ld+json"><?= json_for_script($ld) ?></script>
<script type="application/ld+json"><?= json_for_script($ldCrumbs) ?></script>

<?php if ($preview): ?>
  <div class="preview-bar"><div class="container"><?= icon('eye', 16) ?> وضع المعاينة — هذا الخبر غير منشور (الحالة: <?= e(status_label(news_display_status($n))) ?>) ولا يراه الزوار.</div></div>
<?php endif; ?>

<div class="container layout article-layout">
  <article class="layout-main article">
    <nav class="crumbs" aria-label="مسار التصفح">
      <a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?>
      <?php if ($n['category_name']): ?><a href="<?= e(category_url(['id' => $n['category_id'], 'slug' => $n['category_slug'] ?: slugify((string)$n['category_name'])])) ?>"><?= e($n['category_name']) ?></a><?= icon('chevron-left', 14) ?><?php endif; ?>
      <span>الخبر</span>
    </nav>

    <header class="article-head">
      <?= category_tag($n) ?>
      <h1><?= e($n['title']) ?></h1>
      <?php if ($n['summary']): ?><p class="lead"><?= e($n['summary']) ?></p><?php endif; ?>
      <div class="byline">
        <span class="by-item"><?= icon('user', 16) ?><?php if (!empty($n['author_id'])): ?><a href="<?= e(author_url(['id' => $n['author_id']])) ?>"><?= e($n['author_name'] ?: 'التحرير') ?></a><?php else: ?><span>التحرير</span><?php endif; ?></span>
        <span class="by-item"><?= icon('calendar', 16) ?><time datetime="<?= e(date('c', strtotime((string)$n['published_at']))) ?>"><?= e(ar_date($n['published_at'], true)) ?></time></span>
        <?php if ($wasUpdated): ?><span class="by-item by-updated"><?= icon('edit', 16) ?>آخر تحديث: <time datetime="<?= e(date('c', strtotime((string)$n['updated_at']))) ?>"><?= e(ar_date($n['updated_at'], true)) ?></time></span><?php endif; ?>
        <span class="by-item"><?= icon('clock', 16) ?><?= e(reading_time((string)$n['body'])) ?> د للقراءة</span>
        <span class="by-item"><?= icon('eye', 16) ?><?= e(number_format((int)$n['views'])) ?></span>
        <?php if (!$preview && comments_enabled('news')): ?><a class="by-item by-comments" href="#comments"><?= icon('message', 16) ?><?= e(number_format(comments_count('news', $id))) ?> تعليق</a><?php endif; ?>
      </div>
    </header>

    <?php if ($n['cover_path']): ?>
      <figure class="article-cover"><?= cover_img($n, 'full', $n['title'], '', true) ?></figure>
    <?php endif; ?>

    <div class="article-dock">
    <div class="article-tools">
      <?= share_buttons($shareUrl, $shareText, 'مشاركة الخبر') ?>
      <?php if (!$preview): ?><button class="print-btn save-btn" type="button" data-save="<?= (int)$id ?>" aria-pressed="false" title="حفظ للقراءة لاحقاً"><?= icon('bookmark', 16) ?><span>حفظ</span></button><?php endif; ?>
      <button class="print-btn" type="button" data-print title="طباعة المقال"><?= icon('printer', 16) ?><span>طباعة</span></button>
      <button class="print-btn" type="button" data-zen title="وضع القراءة الهادئ"><?= icon('news', 16) ?><span>قراءة هادئة</span></button>
      <div class="font-tools" aria-label="حجم الخط">
        <button type="button" data-font-act="down" title="تصغير الخط">أ-</button>
        <button type="button" data-font-act="reset" title="الحجم الافتراضي">أ</button>
        <button type="button" data-font-act="up" title="تكبير الخط">أ+</button>
      </div>
    </div>

    <?php
      $__hasAi = !$preview && ai_enabled() && (setting('ai_reader_summary', '1') === '1' || setting('ai_reader_translate', '1') === '1');
      $__hasTts = setting('tts_enabled', '1') === '1';
    ?>
    <?php if ($__hasAi || $__hasTts): ?>
    <div class="dock-capsules" role="toolbar" aria-label="أدوات إضافية">
      <?php if ($__hasTts): $GLOBALS['__reader_js'] = true; ?>
        <button type="button" class="cap-btn" data-cap="tts" aria-expanded="false"><?= icon('play', 16) ?> استمع</button>
      <?php endif; ?>
      <?php if ($__hasAi): $GLOBALS['__ai_js'] = true; $aiLangs = ai_enabled_langs(); ?>
        <button type="button" class="cap-btn" data-cap="ai" aria-expanded="false"><?= icon('sparkles', 16) ?> ذكاء اصطناعي</button>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($__hasAi): ?>
    <div class="ai-tools cap-panel" id="ai-tools" data-id="<?= (int)$id ?>" data-endpoint="<?= e(url('api/ai.php')) ?>" hidden>
      <div class="ai-bar">
        <?php if (setting('ai_reader_summary', '1') === '1'): ?><button class="ai-btn" type="button" data-ai="summary"><?= icon('sparkles', 17) ?><span>لخّص بالذكاء الاصطناعي</span></button><?php endif; ?>
        <?php if (setting('ai_reader_translate', '1') === '1'): ?>
          <span class="ai-tr"><button class="ai-btn" type="button" data-ai="translate"><?= icon('globe', 17) ?><span>ترجم الخبر</span></button>
          <select name="lang" aria-label="لغة الترجمة"><?php foreach ($aiLangs as $lc => $lv): ?><option value="<?= e($lc) ?>" data-dir="<?= e($lv[2]) ?>"><?= e($lv[1]) ?> — <?= e($lv[0]) ?></option><?php endforeach; ?></select></span>
        <?php endif; ?>
      </div>
      <div class="ai-out" hidden>
        <div class="ai-head"><strong></strong><button type="button" class="ai-x" data-ai="close" aria-label="إغلاق">&times;</button></div>
        <div class="ai-body"></div>
        <p class="ai-note"></p>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($__hasTts): ?>
    <div class="tts cap-panel" id="tts" data-state="idle" data-title="<?= e($n['title']) ?>" data-summary="<?= e((string)$n['summary']) ?>" role="group" aria-label="القارئ الصوتي" hidden>
      <button type="button" class="tts-main" data-tts="play"><?= icon('play', 18) ?><span data-tts="label">استمع للخبر</span></button>
      <button type="button" class="tts-ib" data-tts="prev" title="المقطع السابق" hidden>›</button>
      <button type="button" class="tts-ib" data-tts="next" title="المقطع التالي" hidden>‹</button>
      <button type="button" class="tts-ib" data-tts="stop" title="إيقاف" hidden>■</button>
      <select data-tts="rate" aria-label="سرعة القراءة"><option value="0.8">بطيء</option><option value="1" selected>عادي</option><option value="1.25">سريع</option><option value="1.5">أسرع</option></select>
      <select data-tts="voice" aria-label="الصوت" hidden></select>
      <p class="tts-note" data-tts="note" hidden></p>
      <i class="tts-bar" data-tts="bar"></i>
    </div>
    <?php endif; ?>
    </div>

    <nav class="article-toc" id="article-toc" hidden aria-label="محتويات الخبر">
      <strong class="toc-title">محتويات الخبر</strong>
      <ol class="toc-list"></ol>
    </nav>

    <?= ad_slot('article_top') ?>

    <?php do_action('article_before_body', $n); ?>
    <div class="article-body" id="article-body"<?= $preview ? '' : ' data-article-id="' . (int)$id . '"' ?>><?= $bodyHtml ?></div>
    <?php do_action('article_after_body', $n); ?>

    <?php if ($albumPhotos): ?>
      <section class="article-album">
        <h3><?= icon('image', 19) ?> معرض الصور المرفق</h3>
        <div class="photo-grid"><?php foreach ($albumPhotos as $m): ?><?= photo_tile($m) ?><?php endforeach; ?></div>
      </section>
    <?php endif; ?>

    <?php if ($audio): ?>
      <section class="article-audio">
        <h2><?= icon('music', 20) ?> مقطع صوتي مرفق</h2>
        <?= audio_player_html($audio) ?>
      </section>
    <?php endif; ?>

    <?php if ($audioTracks): ?>
      <section class="article-audio">
        <h2><?= icon('music', 20) ?> ألبوم صوتي مرفق</h2>
        <?= audio_playlist_html($audioTracks) ?>
      </section>
    <?php endif; ?>

    <?php if ($video): ?>
      <section class="article-video">
        <h2><?= icon('video', 20) ?> فيديو مرفق: <?= e($video['title']) ?></h2>
        <div class="video-frame"><?= video_embed_html($video) ?></div>
      </section>
    <?php endif; ?>

    <?php if ($tags): ?>
      <div class="article-tags" aria-label="الوسوم">
        <span class="tags-lbl"><?= icon('tag', 15) ?> الوسوم:</span>
        <?php foreach ($tags as $t): ?><a class="tag-pill" href="<?= e(tag_url($t)) ?>">#<?= e($t['name']) ?></a><?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($n['source']): ?><p class="source">المصدر: <strong><?= e($n['source']) ?></strong></p><?php endif; ?>

    <?php if ($prevNews || $nextNews): ?>
    <nav class="pn-nav" aria-label="التنقل بين الأخبار">
      <?php if ($prevNews): ?><a class="pn pn-prev" href="<?= e(news_url($prevNews)) ?>" rel="prev"><small><?= icon('chevron-right', 14) ?> الخبر السابق</small><strong><?= e($prevNews['title']) ?></strong></a><?php else: ?><span></span><?php endif; ?>
      <?php if ($nextNews): ?><a class="pn pn-next" href="<?= e(news_url($nextNews)) ?>" rel="next"><small>الخبر التالي <?= icon('chevron-left', 14) ?></small><strong><?= e($nextNews['title']) ?></strong></a><?php endif; ?>
    </nav>
    <?php endif; ?>

    <?= author_card($n) ?>
    <?php if (!$preview): ?><?= comments_section('news', $id, 'التعليقات والردود') ?><?php endif; ?>
    <?php do_action('article_after', $n); ?>
  </article>

  <aside class="layout-side">
    <?php do_action('article_sidebar_top', $n); ?>
    <?= ad_slot('sidebar') ?>
    <?= sidebar_tabs([
        ['id' => 'read', 'label' => 'الأكثر قراءة', 'html' => rank_rows($mostRead)],
        ['id' => 'cmt', 'label' => 'الأكثر تعليقاً', 'html' => rank_rows(array_values(array_filter(most_commented_news(6), fn($r) => (int)$r['id'] !== $id)))],
    ]) ?>
  </aside>
</div>

<?php if ($related): ?>
<section class="container section">
  <?= section_head('أخبار ذات صلة') ?>
  <div class="news-grid news-grid-3"><?php foreach ($related as $r): ?><?= news_card($r) ?><?php endforeach; ?></div>
</section>
<?php endif; ?>

<?php $GLOBALS['__lightbox_js'] = true; ?>
<script>
(function(){
  var body=document.getElementById('article-body'), bar=document.getElementById('read-progress-bar');
  if(body&&bar){
    var upd=function(){
      var r=body.getBoundingClientRect(), h=body.offsetHeight-window.innerHeight*0.5;
      var p=h>0?Math.min(100,Math.max(0,((-r.top+120)/h)*100)):100;
      bar.style.width=p+'%';
    };
    window.addEventListener('scroll',upd,{passive:true});upd();
  }
  document.querySelectorAll('[data-print]').forEach(function(b){b.addEventListener('click',function(){window.print();});});
  if(body){
    var sz=18;
    try{var sv=parseInt(localStorage.getItem('newsroom_font')||'18',10);if(sv>=15&&sv<=24)sz=sv;}catch(e){}
    var apply=function(){body.style.fontSize=sz+'px';try{localStorage.setItem('newsroom_font',String(sz));}catch(e){}};
    apply();
    document.querySelectorAll('[data-font-act]').forEach(function(b){
      b.addEventListener('click',function(){
        var a=b.getAttribute('data-font-act');
        if(a==='up')sz=Math.min(24,sz+2);
        else if(a==='down')sz=Math.max(15,sz-2);
        else sz=18;
        apply();
      });
    });
  }

  /* كبسولات TTS / AI */
  document.querySelectorAll('[data-cap]').forEach(function(btn){
    btn.addEventListener('click',function(){
      var key=btn.getAttribute('data-cap');
      var panel=key==='tts'?document.getElementById('tts'):document.getElementById('ai-tools');
      if(!panel)return;
      var open=panel.hidden;
      document.querySelectorAll('.cap-panel').forEach(function(p){p.hidden=true;});
      document.querySelectorAll('[data-cap]').forEach(function(b){b.setAttribute('aria-expanded','false');b.classList.remove('is-on');});
      if(open){
        panel.hidden=false;
        btn.setAttribute('aria-expanded','true');
        btn.classList.add('is-on');
      }
    });
  });

  /* وضع القراءة الهادئ */
  var zenBtn=document.querySelector('[data-zen]');
  if(zenBtn){
    zenBtn.addEventListener('click',function(){
      var on=!document.body.classList.contains('zen-mode');
      document.body.classList.toggle('zen-mode',on);
      zenBtn.setAttribute('aria-pressed',on?'true':'false');
      var sp=zenBtn.querySelector('span'); if(sp)sp.textContent=on?'خروج من الهدوء':'قراءة هادئة';
    });
    document.addEventListener('keydown',function(e){
      if(e.key==='Escape'&&document.body.classList.contains('zen-mode')){
        document.body.classList.remove('zen-mode');
        zenBtn.setAttribute('aria-pressed','false');
        var sp=zenBtn.querySelector('span'); if(sp)sp.textContent='قراءة هادئة';
      }
    });
  }

  /* جدول محتويات تلقائي */
  if(body){
    var heads=body.querySelectorAll('h2,h3');
    var toc=document.getElementById('article-toc');
    var list=toc?toc.querySelector('.toc-list'):null;
    if(toc&&list&&heads.length>=3){
      heads.forEach(function(h,i){
        if(!h.id){h.id='sec-'+(i+1);}
        var li=document.createElement('li');
        li.className=h.tagName==='H3'?'toc-h3':'toc-h2';
        var a=document.createElement('a');
        a.href='#'+h.id;
        a.textContent=h.textContent.trim();
        li.appendChild(a);
        list.appendChild(li);
      });
      toc.hidden=false;
    }
  }
})();
</script>
<?php require ext_partial('front_footer.php'); ?>