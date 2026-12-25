<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : tag.php
 *  Description : صفحة الوسم
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$id = get_int('id');
$slug = get_str('slug');
$tag = $id ? db_row('SELECT * FROM tags WHERE id = ?', [$id]) : ($slug !== '' ? db_row('SELECT * FROM tags WHERE slug = ?', [$slug]) : null);
if (!$tag) {
    render_404('الوسم المطلوب غير موجود.');
}

$order = get_str('order') === 'views' ? 'views' : 'latest';
$perPage = max(6, (int)setting('per_page', 12));
$total = public_news_count(['tag_id' => (int)$tag['id']]);
$pg = paginate($total, $perPage, get_int('page', 1));
$items = $total ? public_news(['tag_id' => (int)$tag['id'], 'limit' => $perPage, 'offset' => $pg['offset'], 'order' => $order]) : [];

$page_title = '#' . $tag['name'];
$meta_desc = 'كل الأخبار المتعلقة بوسم ' . $tag['name'];
$meta_canonical = tag_url($tag);
$nav_active = '';

require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>الوسوم</span></nav>
    <h1>#<?= e($tag['name']) ?></h1>
    <span class="count-pill"><?= number_format($total) ?> خبر</span>
  </div>
</div>

<div class="container page-pad">
  <?php if ($total): ?>
  <div class="sort-pills" role="group" aria-label="ترتيب النتائج">
    <a class="sort-pill<?= $order === 'latest' ? ' is-active' : '' ?>" href="<?= e(url('tag.php?id=' . (int)$tag['id'])) ?>">الأحدث</a>
    <a class="sort-pill<?= $order === 'views' ? ' is-active' : '' ?>" href="<?= e(url('tag.php?id=' . (int)$tag['id'] . '&order=views')) ?>">الأكثر قراءة</a>
  </div>
  <?php endif; ?>
  <?php if ($items): ?>
    <div class="news-grid news-grid-3"><?php foreach ($items as $n): ?><?= news_card($n) ?><?php endforeach; ?></div>
    <?= pagination($pg, ['id', 'slug']) ?>
  <?php else: ?>
    <?= empty_state('لا توجد أخبار مرتبطة بهذا الوسم حالياً.') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>