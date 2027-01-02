<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : index.php
 *  Description : الصفحة الرئيسية للموقع
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
// رابط WordPress الافتراضي ?p=123
if (isset($_GET['p']) && ctype_digit((string)$_GET['p'])) {
    require __DIR__ . '/wp_redirect.php';
    exit;
}

$heroNews = cache_remember('home_hero', 60, function () {
    $feat = public_news(['featured' => 1, 'limit' => 3]);
    if (count($feat) < 3) {
        $ex = array_column($feat, 'id');
        $feat = array_merge($feat, public_news(['exclude' => $ex, 'limit' => 3 - count($feat)]));
    }
    return $feat;
});

$heroIds = array_column($heroNews, 'id');
$latestNews = cache_remember('home_latest', 60, fn() => public_news(['exclude' => $heroIds, 'limit' => 6]));
$homeLatestTotal = (int)cache_remember('home_latest_total', 60, fn() => public_news_count(['exclude' => $heroIds]));
if (!$latestNews && $heroNews) {
    // عدد الأخبار قليل (أقل من أو يساوي أخبار الواجهة): نعرض أحدثها بدل ترك القسم فارغاً
    $latestNews = array_slice($heroNews, 0, 6);
}
$mostRead = cache_remember('home_most_read', 300, function () {
    $r = public_news(['order' => 'views', 'limit' => 5, 'since' => date('Y-m-d H:i:s', strtotime('-30 days'))]);
    if (count($r) < 3) { // موقع حديث الإطلاق: نوسّع النافذة الزمنية بدل ترك القسم فارغاً
        $r = public_news(['order' => 'views', 'limit' => 5]);
    }
    return $r;
});
$photos = cache_remember('home_photos_8', 120, fn() => latest_photos(8));
$videos = cache_remember('home_videos', 120, fn() => latest_videos(3));
$audios = cache_remember('home_audios', 120, fn() => latest_audios(4));
$tags = cache_remember('home_tags', 300, fn() => popular_tags(14));
$cats = array_values(array_filter(nav_categories(), fn($c) => empty($c['link_url'])));
$shownIds = array_merge($heroIds, array_column($latestNews, 'id'));

// كتل يمكن إخفاؤها من الإعدادات
foreach (['videos' => 'videos', 'photos' => 'photos', 'audios' => 'audios', 'tags' => 'tags'] as $block => $var) {
    if (setting('home_block_' . $block, '1') === '0') {
        $$var = [];
    }
}

$preload_image = !empty($heroNews[0]['cover_path']) ? upload_url($heroNews[0]['cover_path']) : '';
$preload_srcset = !empty($heroNews[0]) ? cover_srcset($heroNews[0]) : '';
// مع وجود AVIF لا نحمّل WebP مسبقاً حتى لا تُنزَّل الصورة مرتين
if (!empty($heroNews[0]['cover_path']) && variant_srcset((string)$heroNews[0]['cover_path'], (int)($heroNews[0]['cover_w'] ?? 0), 'avif')) {
    $preload_image = $preload_srcset = '';
}
$page_title = '';
$nav_active = 'home';
require ext_partial('front_header.php');
ext_zone('home_top');
?>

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
<?php ext_zone('home_after_hero', $heroNews); ?>

<div class="container layout">
  <div class="layout-main">
    <?php ext_zone('home_main_top'); ?>
    <?= section_head('آخر الأخبار', url('search.php')) ?>
    <?php if ($latestNews): ?>
      <div class="news-grid" id="home-news-feed" data-infinite data-home-latest data-feed-url="<?= e(url('api/news_feed.php')) ?>" data-page="1" data-total="<?= (int)($homeLatestTotal ?? count($latestNews)) ?>" data-per="6" data-exclude="<?= e(implode(',', $heroIds ?? [])) ?>">
        <?php foreach ($latestNews as $n): ?><?= news_card($n) ?><?php endforeach; ?>
      </div>
      <div class="infinite-status" data-infinite-status hidden>
        <span class="infinite-loading">جاري التحميل…</span>
        <span class="infinite-end" hidden>لا مزيد من الأخبار</span>
      </div>
    <?php else: ?>
      <?= empty_state('لا توجد أخبار منشورة بعد.') ?>
    <?php endif; ?>

    <?= ad_slot('home_mid', 'ad-in-article') ?>
    <?php ext_zone('home_after_latest'); ?>

    <?php foreach (home_sections_config($cats) as [$c, $tpl]):
      $lim = home_template_limit($tpl);
      $catItems = cache_remember('home_cat_' . $c['id'] . '_' . $lim, 120, fn() => public_news(['category_id' => $c['id'], 'exclude' => $shownIds, 'limit' => $lim]));
      if (!$catItems) { // كل أخبار التصنيف ظاهرة أعلاه (موقع جديد): نعرض أحدثها بدل إخفاء القسم
        $catItems = cache_remember('home_cat_all_' . $c['id'] . '_' . $lim, 120, fn() => public_news(['category_id' => $c['id'], 'limit' => $lim]));
      }
    ?>
      <?= home_section_html($c, $catItems, $tpl) ?>
    <?php endforeach; ?>
    <?php ext_zone('home_main_bottom'); ?>
  </div>

  <aside class="layout-side">
    <?= ad_slot('sidebar') ?>
    <?php ext_zone('home_sidebar_top'); ?>

    <?= sidebar_tabs([
        ['id' => 'read', 'label' => 'الأكثر قراءة', 'html' => rank_rows($mostRead)],
        ['id' => 'cmt', 'label' => 'الأكثر تعليقاً', 'html' => rank_rows(most_commented_news(5))],
        ['id' => 'new', 'label' => 'الأحدث', 'html' => rank_rows(array_slice($latestNews, 0, 5))],
    ]) ?>

    <?php if ($videos): ?>
    <div class="widget widget-dark">
      <div class="widget-title"><?= icon('video', 19) ?> أحدث الفيديوهات</div>
      <div class="video-stack"><?php foreach (array_slice($videos, 0, 2) as $v): ?><?= video_card($v) ?><?php endforeach; ?></div>
      <a class="widget-link" href="<?= e(url('videos.php')) ?>">كل الفيديوهات <?= icon('chevron-left', 15) ?></a>
    </div>
    <?php endif; ?>

    <?php if ($tags): ?>
    <div class="widget">
      <?= section_head('الوسوم الشائعة') ?>
      <div style="display:flex;gap:7px;flex-wrap:wrap">
        <?php foreach ($tags as $t): ?><a class="tag-pill" href="<?= e(tag_url($t)) ?>">#<?= e($t['name']) ?></a><?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php ext_zone('home_sidebar_bottom'); ?>
  </aside>
</div>
<?php ext_zone('home_after_layout'); ?>
<?= home_authors_html() ?>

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
<?php ext_zone('home_after_photos'); ?>

<?php if ($audios): ?>
<section class="container section">
  <?= section_head('مكتبة الصوتيات', url('audios.php')) ?>
  <div class="audio-grid">
    <?php foreach ($audios as $au): ?><?= audio_card($au) ?><?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($videos): ?>
<section class="container section">
  <?= section_head('مكتبة الفيديو', url('videos.php')) ?>
  <div class="video-grid">
    <?php foreach ($videos as $v): ?><?= video_card($v) ?><?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php ext_zone('home_bottom'); ?>
<?php require ext_partial('front_footer.php'); ?>