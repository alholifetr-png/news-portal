</main>

<footer class="footer">
  <div class="container footer-grid">
    <div class="footer-about">
      <a class="brand brand-light" href="<?= e(url('')) ?>">
        <span class="brand-crest"><?= brand_crest_svg(40) ?></span>
        <span class="brand-text"><strong><?= e(setting('site_name')) ?></strong></span>
      </a>
      <p><?= e(setting('footer_about')) ?></p>
    </div>
    <div>
      <h3>التصنيفات</h3>
      <ul class="footer-links">
        <?php foreach (nav_categories() as $c): ?>
          <li><a href="<?= e(category_url($c)) ?>"><?= e($c['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <h3>روابط سريعة</h3>
      <ul class="footer-links">
        <?php if (setting('matches_enabled', '0') === '1'): ?><li><a href="<?= e(url('#matches-center')) ?>">مركز المباريات</a></li><?php endif; ?>
        <?php if (trim((string)setting('team_name', '')) !== ''): ?><li><a href="<?= e(url('squad.php')) ?>"><?= e(setting('squad_title') ?: 'قائمة الفريق') ?></a></li><?php endif; ?>
        <?php if (trim((string)setting('trophies_text', '')) !== ''): ?><li><a href="<?= e(url('trophies.php')) ?>">خزانة البطولات</a></li><?php endif; ?>
        <li><a href="<?= e(url('gallery.php')) ?>">مكتبة الصور</a></li>
        <li><a href="<?= e(url('videos.php')) ?>">مكتبة الفيديو</a></li>
        <li><a href="<?= e(url('rss.php')) ?>">خلاصة RSS</a></li>
      </ul>
    </div>
    <div>
      <h3>تواصل معنا</h3>
      <?php if ($s = social_links()): ?>
        <ul class="social social-lg footer-social" aria-label="حسابات التواصل">
          <?php foreach ($s as $x): ?>
            <li><a href="<?= e($x['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($x['label']) ?>" title="<?= e($x['label']) ?>"><?= icon($x['icon'], 18) ?></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (setting('contact_email')): ?>
        <ul class="footer-links" style="margin-top:12px">
          <li><a href="mailto:<?= e(setting('contact_email')) ?>" dir="ltr"><?= e(setting('contact_email')) ?></a></li>
        </ul>
      <?php endif; ?>
    </div>
  </div>
  <div class="footer-bottom">
    <div class="container footer-bottom-in">
      <span><?= e(setting('footer_text') ?: '© ' . date('Y') . ' ' . setting('site_name') . ' — جميع الحقوق محفوظة') ?></span>
      <?php if (setting('show_credit', '1') !== '0'): ?><span class="footer-credit">مدعوم بنظام <a href="<?= e(APP_HOME_URL) ?>" target="_blank" rel="noopener noreferrer"><?= e(APP_NAME) ?></a></span><?php endif; ?>
    </div>
  </div>
</footer>

<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<script>if('serviceWorker' in navigator){window.addEventListener('load',function(){navigator.serviceWorker.register(<?= json_encode(url('sw.js')) ?>).catch(function(){});});}</script>
</body>
</html>