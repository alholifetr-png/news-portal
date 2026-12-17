<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$heroNews = cache_remember('home_hero', 60, function () {
    $feat = public_news(['featured' => 1, 'limit' => 3]);
    if (count($feat) < 3) {
        $ex = array_column($feat, 'id');
        $feat = array_merge($feat, public_news(['exclude' => $ex, 'limit' => 3 - count($feat)]));
    }
    return $feat;
});
$heroNews = apply_filters('home.hero_news', $heroNews);

$heroIds = array_column($heroNews, 'id');
$latestNews = cache_remember('home_latest', 60, fn() => public_news(['exclude' => $heroIds, 'limit' => 6]));
$latestNews = apply_filters('home.latest_news', $latestNews);

$mostRead = cache_remember('home_most_read', 300, fn() => public_news(['order' => 'views', 'limit' => 5, 'since' => date('Y-m-d H:i:s', strtotime('-30 days'))]));
$mostRead = apply_filters('home.most_read', $mostRead);

$photos = cache_remember('home_photos_8', 120, fn() => latest_photos(8));
$photos = apply_filters('home.photos', $photos);

$videos = cache_remember('home_videos', 120, fn() => latest_videos(3));
$videos = apply_filters('home.videos', $videos);

$tags = cache_remember('home_tags', 300, fn() => popular_tags(14));
$tags = apply_filters('home.tags', $tags);

$cats = array_values(array_filter(nav_categories(), fn($c) => empty($c['link_url'])));
$cats = apply_filters('home.categories', $cats);

$shownIds = array_merge($heroIds, array_column($latestNews, 'id'));
$matchesOn = setting('matches_enabled', '1') === '1';
$nextMatch = $matchesOn ? cached_next_match() : null;

$preload_image = !empty($heroNews[0]['cover_path']) ? upload_url($heroNews[0]['cover_path']) : '';
$page_title = '';
$nav_active = 'home';
require APP_ROOT . '/includes/partials/front_header.php';
?>

<?php if ($nextMatch):
  $se = [
      '@context' => 'https://schema.org',
      '@type' => 'SportsEvent',
      'name' => $nextMatch['home_name'] . ' × ' . $nextMatch['away_name'],
      'startDate' => date('c', (int)$nextMatch['timestamp']),
      'location' => ['@type' => 'Place', 'name' => (string)$nextMatch['venue']],
      'homeTeam' => ['@type' => 'SportsTeam', 'name' => (string)$nextMatch['home_name']],
      'awayTeam' => ['@type' => 'SportsTeam', 'name' => (string)$nextMatch['away_name']],
  ];
?>
<script type="application/ld+json"><?= json_for_script($se) ?></script>
<?php endif; ?>

<?php do_action('front.home_before_hero'); ?>

<?php if ($heroNews): ?>
<section class="hero">
  <div class="container">
    <div class="hero-grid <?= count($heroNews) === 1 ? 'hero-1' : (count($heroNews) === 2 ? 'hero-2' : '') ?>">
      <?php foreach ($heroNews as $i => $n): ?>
        <?= news_overlay($n, $i === 0 ? 'is-main' : '', $i === 0 ? 'full' : 'thumb', $i === 0) ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php do_action('front.home_after_hero'); ?>

<?php if ($matchesOn): ?>
<section class="container section" id="matches-center" data-api="<?= e(url('api_matches.php')) ?>">
  <div class="mc-shell">
    <div class="mc-banner">
      <div class="mc-banner-title">
        <span class="mc-shield-icon"><?= brand_crest_svg(34) ?></span>
        <div>
          <h2>
            مركز المباريات
            <span id="mc-live-badge" class="mc-live-pill" hidden>مباشر الآن</span>
          </h2>
          <div class="mc-sync-txt" id="mc-sync-label">جاري مزامنة المباريات والنتائج...</div>
        </div>
      </div>
      <div class="mc-tabs" id="mc-tabs">
        <button type="button" class="mc-tab is-active" data-tab="month">مباريات الشهر</button>
        <button type="button" class="mc-tab" data-tab="upcoming">القادمة</button>
        <button type="button" class="mc-tab" data-tab="finished">النتائج السابقة</button>
      </div>
    </div>
    <div class="mc-body">
      <div id="mc-hero-box"></div>
      <div id="mc-grid" class="mc-grid">
        <div class="mc-empty-note">جاري تحميل جدول المباريات...</div>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php do_action('front.home_after_matches'); ?>

<div class="container layout">
  <div class="layout-main">
    <?php do_action('front.home_main_top'); ?>

    <?= section_head('آخر الأخبار', url('search.php')) ?>
    <?php if ($latestNews): ?>
      <div class="news-grid">
        <?php foreach ($latestNews as $n): ?><?= news_card($n) ?><?php endforeach; ?>
      </div>
    <?php else: ?>
      <?= empty_state('لا توجد أخبار منشورة بعد.') ?>
    <?php endif; ?>

    <?php do_action('front.home_after_latest'); ?>

    <?= ad_slot('home_mid', 'ad-in-article') ?>

    <?php do_action('front.home_before_categories'); ?>

    <?php foreach (array_slice($cats, 0, 4) as $c):
      $catItems = cache_remember('home_cat_' . $c['id'], 120, fn() => public_news(['category_id' => $c['id'], 'exclude' => $shownIds, 'limit' => 5]));
      if (!$catItems) continue;
    ?>
      <section class="section">
        <?= section_head($c['name'], category_url($c), 'المزيد', $c['color']) ?>
        <?php if (count($catItems) > 1): ?>
          <div class="cat-block">
            <div><?= news_card($catItems[0], 'is-large') ?></div>
            <div class="cat-block-list">
              <?php foreach (array_slice($catItems, 1) as $row): ?><?= news_row($row) ?><?php endforeach; ?>
            </div>
          </div>
        <?php else: ?>
          <div class="cat-single"><?= news_card($catItems[0], 'is-large') ?></div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>

    <?php do_action('front.home_after_categories'); ?>
    <?php do_action('front.home_after_content'); ?>
  </div>

  <aside class="layout-side">
    <?php do_action('front.home_sidebar_top'); ?>
    <?= ad_slot('sidebar') ?>

    <?php if ($matchesOn): ?>
    <div class="widget" id="mc-standings-widget" hidden>
      <?= section_head('ترتيب دوري روشن') ?>
      <div id="mc-standings-box"></div>
    </div>
    <?php endif; ?>

    <?php do_action('front.home_sidebar_after_standings'); ?>

    <?php if ($mostRead): ?>
    <div class="widget">
      <?= section_head('الأكثر قراءة') ?>
      <div><?php foreach ($mostRead as $i => $r): ?><?= news_row($r, $i + 1) ?><?php endforeach; ?></div>
    </div>
    <?php endif; ?>

    <?php do_action('front.home_sidebar_after_most_read'); ?>

    <?php if ($videos): ?>
    <div class="widget widget-dark">
      <div class="widget-title"><?= icon('video', 19) ?> أحدث الفيديوهات</div>
      <div class="video-stack"><?php foreach (array_slice($videos, 0, 2) as $v): ?><?= video_card($v) ?><?php endforeach; ?></div>
      <a class="widget-link" href="<?= e(url('videos.php')) ?>">كل الفيديوهات <?= icon('chevron-left', 15) ?></a>
    </div>
    <?php endif; ?>

    <?php do_action('front.home_sidebar_after_videos'); ?>

    <?php if ($tags): ?>
    <div class="widget">
      <?= section_head('الوسوم الشائعة') ?>
      <div style="display:flex;gap:7px;flex-wrap:wrap">
        <?php foreach ($tags as $t): ?><a class="tag-pill" href="<?= e(tag_url($t)) ?>">#<?= e($t['name']) ?></a><?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php do_action('front.home_sidebar_bottom'); ?>
  </aside>
</div>

<?php do_action('front.home_before_photos'); ?>

<?php if ($photos): ?>
<section class="band band-photos">
  <div class="container">
    <div class="section-head section-head-light">
      <h2><span class="bar"></span> مكتبة الصور</h2>
      <a class="more" href="<?= e(url('gallery.php')) ?>">المعرض الكامل <?= icon('chevron-left', 16) ?></a>
    </div>
    <?php if (count($photos) >= 5): ?>
      <div class="mosaic">
        <?php
        $showPhotos = count($photos) === 8 ? $photos : array_slice($photos, 0, 5);
        foreach ($showPhotos as $i => $m):
            $cls = $i === 0 ? 'is-big' : (count($showPhotos) === 8 && $i === 5 ? 'is-wide' : '');
        ?><?= photo_tile($m, $cls) ?><?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="photo-grid">
        <?php foreach ($photos as $m): ?><?= photo_tile($m) ?><?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php do_action('front.home_after_photos'); ?>

<?php if ($videos): ?>
<section class="container section">
  <?= section_head('مكتبة الفيديو', url('videos.php')) ?>
  <div class="video-grid">
    <?php foreach ($videos as $v): ?><?= video_card($v) ?><?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php do_action('front.home_bottom'); ?>

<?php if ($matchesOn): ?>
<dialog class="modal" id="mc-events-modal">
  <div class="modal-body">
    <div class="modal-head">
      <h3 id="mc-modal-title">تفاصيل المباراة</h3>
      <button type="button" class="ib" id="mc-modal-close" aria-label="إغلاق"><?= icon('close', 18) ?></button>
    </div>
    <div class="mc-modal-tabs" id="mc-modal-tabs">
      <button type="button" class="mc-mtab is-active" data-mtab="events">الأحداث</button>
      <button type="button" class="mc-mtab" data-mtab="lineups">التشكيلة</button>
      <button type="button" class="mc-mtab" data-mtab="stats">الإحصائيات</button>
    </div>
    <div id="mc-modal-body" style="display:grid;gap:8px;max-height:55vh;overflow:auto"></div>
  </div>
</dialog>

<script src="<?= e(asset('js/matches.js')) ?>" defer></script>
<?php endif; ?>

<?php require APP_ROOT . '/includes/partials/front_footer.php'; ?>