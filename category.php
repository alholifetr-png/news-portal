<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : category.php
 *  Description : صفحة التصنيف
 *  Version     : 1.8.5 (Hooks API 1)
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

$perPage = max(6, (int)setting('per_page', 12));
$total = public_news_count(['category_id' => $id]);
$pg = paginate($total, $perPage, get_int('page', 1));
$items = $total ? public_news(['category_id' => $id, 'order' => list_sort(), 'limit' => $perPage, 'offset' => $pg['offset']]) : [];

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
  <?php if ($items): ?>
    <?= sort_bar() ?>
    <div class="news-grid news-grid-3"><?php foreach ($items as $n): ?><?= news_card($n) ?><?php endforeach; ?></div>
    <?= pagination($pg, ['id']) ?>
  <?php else: ?>
    <?= empty_state('لا توجد أخبار في هذا التصنيف حالياً.') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>
