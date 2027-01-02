<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/partials/front_footer.php
 *  Description : قالب ذيل الموقع
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)
?>
<?php do_action('front_main_bottom'); ?>
</main>

<footer class="footer">
  <?php $__fcols = 3 + (($__soc0 = social_links()) || trim((string)setting('contact_email')) !== '' ? 1 : 0); ?>
  <div class="container footer-grid" data-cols="<?= $__fcols ?>">
    <div class="footer-about">
      <a class="brand brand-light" href="<?= e(url('')) ?>" data-logo="<?= e(logo_opt('logo_display')) ?>">
        <?= site_logo_wrap('footer') ?>
        <span class="<?= brand_text_class() ?>"><strong><?= e(setting('site_name')) ?></strong></span>
      </a>
      <?php if (trim((string)setting('footer_about')) !== ''): ?><p><?= e(setting('footer_about')) ?></p><?php endif; ?>
    </div>
    <div>
      <h3>التصنيفات</h3>
      <ul class="footer-links<?= count(nav_categories()) > 6 ? ' is-cols' : '' ?>">
        <?php foreach (nav_categories() as $c): $cu = category_url($c); ?>
          <li><a href="<?= e($cu) ?>"<?= external_link_attrs($cu) ?>><?= e($c['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <h3>الوسائط</h3>
      <ul class="footer-links">
        <li><a href="<?= e(url('gallery.php')) ?>">مكتبة الصور</a></li>
        <?php if (module_on('videos')): ?><li><a href="<?= e(url('videos.php')) ?>">مكتبة الفيديو</a></li><?php endif; ?>
        <?php if (module_on('audios')): ?><li><a href="<?= e(url('audios.php')) ?>">مكتبة الصوتيات</a></li><?php endif; ?>
        <li><a href="<?= e(url('rss.php')) ?>">خلاصة RSS</a></li>
        <?php do_action('front_footer_links'); ?>
      </ul>
    </div>
    <div>
      <h3>روابط مهمة</h3>
      <ul class="footer-links">
        <?php if ((int)setting('schema_version', '1') >= 19): foreach (cache_remember('footer_pages', 600, fn() => db_all('SELECT slug, title FROM pages ORDER BY id')) as $fp): ?>
          <li><a href="<?= e(url('page.php?slug=' . rawurlencode($fp['slug']))) ?>"><?= e($fp['title']) ?></a></li>
        <?php endforeach; ?><li><a href="<?= e(url('contact.php')) ?>">اتصل بنا</a></li><?php endif; ?>
        <?php foreach (custom_menu('footer_menu') as $__m): ?>
          <li><a href="<?= e($__m['url']) ?>"<?= external_link_attrs($__m['url']) ?>><?= e($__m['label']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php $__soc = social_links(); $__mail = trim((string)setting('contact_email')); if ($__soc || $__mail): ?>
    <div>
      <h3>تواصل معنا</h3>
      <?php if ($s = $__soc): ?>
        <ul class="social social-lg footer-social" aria-label="حسابات التواصل">
          <?php foreach ($s as $x): ?>
            <li><a data-social="<?= e($x['icon']) ?>" href="<?= e($x['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($x['label']) ?>" title="<?= e($x['label']) ?>"><?= icon($x['icon'], 19) ?></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (setting('contact_email')): ?>
        <ul class="footer-links" style="margin-top:12px">
          <li><a href="mailto:<?= e(setting('contact_email')) ?>" dir="ltr"><?= e(setting('contact_email')) ?></a></li>
        </ul>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php do_action('front_footer_columns'); ?>
  </div>
  <?php if (newsletter_enabled()): ?>
  <div class="container"><div class="footer-news">
    <div class="footer-news-txt"><h3>النشرة البريدية</h3><p><?= e(setting('newsletter_intro')) ?></p></div>
    <form class="nl-form" method="post" action="<?= e(url('subscribe.php')) ?>">
      <?= csrf_field() ?>
      <input class="nl-hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
      <input type="email" name="email" required placeholder="بريدك الإلكتروني" dir="ltr" aria-label="البريد الإلكتروني" autocomplete="email">
      <button type="submit">اشتراك</button>
    </form>
  </div></div>
  <?php endif; ?>
  <div class="footer-bottom">
    <div class="container footer-bottom-in">
      <span><?= e(setting('footer_text') ?: '© ' . date('Y') . ' ' . setting('site_name') . ' — جميع الحقوق محفوظة') ?></span>
      <?= credit_badge_html() ?>
    </div>
  </div>
  <?php do_action('front_footer_bottom'); ?>
</footer>

<button class="to-top" id="to-top" type="button" aria-label="العودة إلى أعلى الصفحة" title="العودة للأعلى" hidden><?= icon('arrow-up', 20) ?></button>
<nav class="m-bar" aria-label="تنقل سريع">
  <a href="<?= e(url('')) ?>"<?= ($nav_active ?? '') === 'home' ? ' class="is-active" aria-current="page"' : '' ?>><?= icon('home', 21) ?><span>الرئيسية</span></a>
  <button type="button" data-m-menu><?= icon('menu', 21) ?><span>الأقسام</span></button>
  <button type="button" data-m-search><?= icon('search', 21) ?><span>بحث</span></button>
  <a href="<?= e(url('saved.php')) ?>"><?= icon('bookmark', 21) ?><span>المحفوظات</span></a>
  <button type="button" data-theme-toggle aria-pressed="false"><?= icon('moon', 21) ?><span>الليلي</span></button>
</nav>
<?php // تحميل الصفحة مسبقاً عند بدء الضغط على الرابط (المتصفحات الداعمة فقط) ?>
<script type="speculationrules">{"prefetch":[{"eagerness":"conservative","where":{"and":[{"href_matches":<?= json_for_script(url('') . '*') ?>},{"not":{"selector_matches":"[rel~=nofollow],[target=_blank],[download],[href*=admin],[href*=api/],[href*=uploads/],[href*=login],[href*=logout],[href*=register],[href*=account],[href*=verify],[href*=reset],[href*=google],[href*=subscribe]"}}]}}]}</script>
<script>
(function(){
  var h=document.querySelector('.header'), t=document.getElementById('to-top'), tick=false;
  function upd(){
    tick=false; var y=window.pageYOffset||document.documentElement.scrollTop||0;
    if(h)h.classList.toggle('is-scrolled',y>8);
    if(t){var on=y>700; if(on&&t.hidden){t.hidden=false;requestAnimationFrame(function(){t.classList.add('is-on');});}else if(!on&&!t.hidden){t.classList.remove('is-on');setTimeout(function(){if(!t.classList.contains('is-on'))t.hidden=true;},220);}}
  }
  window.addEventListener('scroll',function(){if(!tick){tick=true;requestAnimationFrame(upd);}},{passive:true});
  if(t)t.addEventListener('click',function(){var r=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;window.scrollTo({top:0,behavior:r?'auto':'smooth'});});
  upd();
})();
</script>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<script>
document.addEventListener('click',function(e){
  var b=e.target.closest&&e.target.closest('[data-m-menu],[data-m-search]');
  if(!b)return;
  if(b.hasAttribute('data-m-menu')){e.stopPropagation();var t=document.querySelector('[data-nav-toggle]');if(t)t.click();return;}
  var i=document.querySelector('.header .search input[type="search"]');
  if(i){window.scrollTo(0,0);i.focus();}
});
</script>
<script src="<?= e(asset('js/enhance.js')) ?>" defer></script>
<script src="<?= e(asset('js/stories.js')) ?>" defer></script>
<?php if (setting('live_search', '1') === '1'): ?><script src="<?= e(asset('js/livesearch.js')) ?>" defer></script><?php endif; ?>
<?php if (!empty($GLOBALS['__ai_js'])): ?><script src="<?= e(asset('js/ai.js')) ?>" defer></script><?php endif; ?>
<?php if (!empty($GLOBALS['__lightbox_js'])): ?><script src="<?= e(asset('js/lightbox.js')) ?>" defer></script><?php endif; ?>
<?php if (!empty($GLOBALS['__reader_js'])): ?><script src="<?= e(asset('js/reader.js')) ?>" defer></script><?php endif; ?>
<?php if (!empty($GLOBALS['__comments_js'])): ?><script src="<?= e(asset('js/comments.js')) ?>" defer></script><?php endif; ?>
<?php if (setting('breaking_alerts', '1') === '1' && empty($GLOBALS['__no_alerts'])): ?><script>window.__breaking={url:<?= json_encode(url('api/breaking.php'), JSON_UNESCAPED_SLASHES) ?>,poll:<?= (int)setting('breaking_poll', '60') ?>};</script><script src="<?= e(asset('js/alerts.js')) ?>" defer></script><?php endif; ?>
<?= ext_footer_html() ?>
<script>if('serviceWorker' in navigator){window.addEventListener('load',function(){navigator.serviceWorker.register(<?= json_for_script(url('sw.js')) ?>).catch(function(){});});}</script>
<script>
document.addEventListener('click', function (e) {
  var a = e.target.closest && e.target.closest('[data-ad] a[href]');
  if (!a || !navigator.sendBeacon) return;
  var d = new FormData();
  d.append('slot', a.closest('[data-ad]').getAttribute('data-ad'));
  navigator.sendBeacon(<?= json_encode(url('api/ad_click.php'), JSON_HEX_TAG) ?>, d);
}, true);
</script>
</body>
</html>
