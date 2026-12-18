<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : search.php
 *  Description : صفحة البحث
 *  Version     : 1.4.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$q = mb_substr(get_str('q'), 0, 80);
$perPage = max(6, (int)setting('per_page', 12));
$total = $q !== '' ? public_news_count(['q' => $q]) : 0;
$pg = paginate($total, $perPage, get_int('page', 1));
$items = $total ? public_news(['q' => $q, 'limit' => $perPage, 'offset' => $pg['offset']]) : [];

// عند البحث الفارغ نعرض أحدث الأخبار
$browse = $q === '';
if ($browse) {
    $total = public_news_count();
    $pg = paginate($total, $perPage, get_int('page', 1));
    $items = public_news(['limit' => $perPage, 'offset' => $pg['offset']]);
}

$page_title = $browse ? 'كل الأخبار' : 'نتائج البحث: ' . $q;
$nav_active = '';
require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <h1><?= $browse ? 'أرشيف الأخبار' : 'نتائج البحث' ?></h1>
    <form class="search search-big" action="<?= e(url('search.php')) ?>" method="get" role="search">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="اكتب كلمة للبحث في الأخبار..." aria-label="بحث" maxlength="80" autofocus>
      <button type="submit"><?= icon('search', 20) ?> بحث</button>
    </form>
    <?php if (!$browse): ?><span class="count-pill"><?= number_format($total) ?> نتيجة لعبارة «<?= e($q) ?>»</span><?php endif; ?>
  </div>
</div>

<div class="container page-pad">
  <?php if ($items): ?>
    <div class="news-grid news-grid-3"><?php foreach ($items as $n): ?><?= news_card($n) ?><?php endforeach; ?></div>
    <?= pagination($pg) ?>
  <?php else: ?>
    <?= empty_state($browse ? 'لا توجد أخبار منشورة بعد.' : 'لم نعثر على نتائج مطابقة. جرّب كلمات مختلفة أو أقل تحديداً.', 'search') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>
