<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : category.php
 *  Description : صفحة التصنيف
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$id = get_int('id');
$cat = $id ? category_by_id($id) : null;
if (!$cat || !(int)$cat['is_active']) {
    render_404('التصنيف المطلوب غير موجود.');
}

$order = get_str('order') === 'views' ? 'views' : 'latest';
$perPage = max(6, (int)setting('per_page', 12));
$total = public_news_count(['category_id' => $id]);
$pg = paginate($total, $perPage, get_int('page', 1));
$items = $total ? public_news(['category_id' => $id, 'limit' => $perPage, 'offset' => $pg['offset'], 'order' => $order]) : [];

$page_title = $cat['name'];
$meta_desc = $cat['description'] ?: 'أحدث أخبار ' . $cat['name'];
$meta_canonical = category_url($cat);
$meta_rss = abs_url(url('rss.php') . '?cat=' . $id);
$nav_active = 'cat:' . $id;

require ext_partial('front_header.php');
?>
<div class="page-hero" style="--accent:<?= e($cat['color']) ?>">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>التصنيفات</span></nav>
    <h1><?= e($cat['name']) ?></h1>
    <?php if ($cat['description']): ?><p><?= e($cat['description']) ?></p><?php endif; ?>
    <span class="count-pill"><?= number_format($total) ?> خبر</span>
    <a class="count-pill rss-pill" href="<?= e(url('rss.php') . '?cat=' . $id) ?>"><?= icon('rss', 14) ?> اشتراك RSS</a>
  </div>
</div>

<div class="container page-pad">
  <?php if ($total): ?>
  <div class="sort-pills" role="group" aria-label="ترتيب النتائج">
    <a class="sort-pill<?= $order === 'latest' ? ' is-active' : '' ?>" href="<?= e(url('category.php?id=' . $id)) ?>">الأحدث</a>
    <a class="sort-pill<?= $order === 'views' ? ' is-active' : '' ?>" href="<?= e(url('category.php?id=' . $id . '&order=views')) ?>">الأكثر قراءة</a>
  </div>
  <?php endif; ?>
  <?php if ($items): ?>
    <div class="news-grid news-grid-3" id="news-feed" data-infinite data-feed-url="<?= e(url('api/news_feed.php')) ?>" data-cat="<?= (int)$id ?>" data-order="<?= e($order) ?>" data-page="<?= (int)$pg['page'] ?>" data-total="<?= (int)$total ?>" data-per="<?= (int)$perPage ?>">
      <?php foreach ($items as $n): ?><?= news_card($n) ?><?php endforeach; ?>
    </div>
    <div class="infinite-status" data-infinite-status hidden>
      <span class="infinite-loading">جاري التحميل…</span>
      <span class="infinite-end" hidden>لا مزيد من الأخبار</span>
    </div>
    <noscript><?= pagination($pg, $order === 'views' ? ['id', 'order'] : ['id']) ?></noscript>
    <div class="pager-fallback" data-infinite-fallback><?= pagination($pg, $order === 'views' ? ['id', 'order'] : ['id']) ?></div>
  <?php else: ?>
    <?= empty_state('لا توجد أخبار في هذا التصنيف حالياً.') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>
