<?php do_action('front.footer_before'); ?>
</main>

<footer class="footer">
  <div class="container footer-grid">
    <div class="footer-about">
      <a class="brand brand-light" href="<?= e(url('')) ?>">
        <span class="brand-crest"><?= site_logo_html(40) ?></span>
        <span class="brand-text"><strong><?= e(setting('site_name')) ?></strong></span>
      </a>
      <?php if (trim((string)setting('footer_about')) !== ''): ?><p><?= e(setting('footer_about')) ?></p><?php endif; ?>
    </div>
    <div>
      <h3>التصنيفات</h3>
      <ul class="footer-links">
        <?php foreach (nav_categories() as $c): $cu = category_url($c); ?>
          <li><a href="<?= e($cu) ?>"<?= external_link_attrs($cu) ?>><?= e($c['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <h3>النادي والوسائط</h3>
      <ul class="footer-links">
        <?php if (setting('matches_enabled', '1') === '1'): ?><li><a href="<?= e(url('#matches-center')) ?>">مركز المباريات</a></li><?php endif; ?>
        <li><a href="<?= e(url('squad.php')) ?>">قائمة الفريق</a></li>
        <li><a href="<?= e(url('trophies.php')) ?>">خزانة البطولات</a></li>
        <li><a href="<?= e(url('gallery.php')) ?>">مكتبة الصور</a></li>
        <li><a href="<?= e(url('videos.php')) ?>">مكتبة الفيديو</a></li>
        <li><a href="<?= e(url('rss.php')) ?>">خلاصة RSS</a></li>
        <?php do_action('front.footer_links'); ?>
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
  </div>
  <div class="footer-bottom">
    <div class="container footer-bottom-in">
      <span><?= e(setting('footer_text') ?: '© ' . date('Y') . ' ' . setting('site_name') . ' — جميع الحقوق محفوظة') ?></span>
      <?php do_action('front.footer_bottom'); ?>
      <span class="footer-credit">التصميم والتطوير الرقمي بواسطة <a href="https://alrase.site" target="_blank" rel="noopener noreferrer" dir="ltr">alrase.site</a></span>
    </div>
  </div>
</footer>

<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<?php if (is_file(APP_ROOT . '/assets/js/custom.js')): ?>
<script src="<?= e(asset('js/custom.js')) ?>" defer></script>
<?php endif; ?>
<?php do_action('front.body_end'); ?>
<script>if('serviceWorker' in navigator){window.addEventListener('load',function(){navigator.serviceWorker.register(<?= json_for_script(url('sw.js')) ?>).catch(function(){});});}</script>
</body>
</html>