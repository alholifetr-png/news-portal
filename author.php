<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : author.php
 *  Description : صفحة الكاتب
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$id = get_int('id');
$author = $id ? db_row("SELECT id, name, role, job_title, bio, avatar_path FROM users WHERE id = ? AND role <> 'member'", [$id]) : null;
if (!$author) {
    render_404('الكاتب المطلوب غير موجود.');
}

$order = get_str('order') === 'views' ? 'views' : 'latest';
$perPage = max(6, (int)setting('per_page', 12));
$total = public_news_count(['author_id' => $id]);
$pg = paginate($total, $perPage, get_int('page', 1));
$items = $total ? public_news(['author_id' => $id, 'limit' => $perPage, 'offset' => $pg['offset'], 'order' => $order]) : [];

$page_title = $author['name'];
$meta_desc = $author['bio'] ?: 'أرشيف مقالات وأخبار ' . $author['name'];
$meta_canonical = author_url($author);
$nav_active = '';

require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>فريق التحرير</span></nav>
    <div class="author-hero">
      <?= avatar_html((string)$author['name'], $author['avatar_path'] ?? null, 'author-hero-av') ?>
      <div>
        <h1><?= e($author['name']) ?></h1>
        <p><?= e($author['job_title'] ?: role_label($author['role'])) ?></p>
        <?php if (!empty($author['bio'])): ?><p class="author-hero-bio"><?= e($author['bio']) ?></p><?php endif; ?>
        <span class="count-pill"><?= number_format($total) ?> مقال وخبر</span>
      </div>
    </div>
  </div>
</div>

<div class="container page-pad">
  <?php if ($total): ?>
  <div class="sort-pills" role="group" aria-label="ترتيب النتائج">
    <a class="sort-pill<?= $order === 'latest' ? ' is-active' : '' ?>" href="<?= e(url('author.php?id=' . $id)) ?>">الأحدث</a>
    <a class="sort-pill<?= $order === 'views' ? ' is-active' : '' ?>" href="<?= e(url('author.php?id=' . $id . '&order=views')) ?>">الأكثر قراءة</a>
  </div>
  <?php endif; ?>
  <?php if ($items): ?>
    <div class="news-grid news-grid-3"><?php foreach ($items as $n): ?><?= news_card($n) ?><?php endforeach; ?></div>
    <?= pagination($pg, $order === 'views' ? ['id', 'order'] : ['id']) ?>
  <?php else: ?>
    <?= empty_state('لا توجد مقالات منشورة لهذا الكاتب بعد.') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>