<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : photo.php
 *  Description : صفحة الصورة: عرض ومشاركة وتعليقات
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$id = get_int('id');
$m = $id ? db_row('SELECT m.*, a.name AS album_name FROM media m LEFT JOIN albums a ON a.id = m.album_id WHERE m.id = ? AND m.is_cover = 0', [$id]) : null;
if (!$m) {
    render_404('الصورة المطلوبة غير موجودة.');
}

$albumId = (int)($m['album_id'] ?? 0);
$scope = 'is_cover = 0' . ($albumId ? ' AND album_id = ' . $albumId : '');
$prev = db_row("SELECT id, title FROM media WHERE {$scope} AND id < ? ORDER BY id DESC LIMIT 1", [$id]);
$next = db_row("SELECT id, title FROM media WHERE {$scope} AND id > ? ORDER BY id ASC LIMIT 1", [$id]);
$albumPhotos = $albumId ? db_all("SELECT id, title, thumb_path, path, alt FROM media WHERE is_cover = 0 AND album_id = ? ORDER BY id ASC", [$albumId]) : [];
$others = db_all("SELECT * FROM media WHERE {$scope} AND id <> ? ORDER BY id DESC LIMIT 8", [$id]);

$title = trim((string)$m['title']) !== '' ? (string)$m['title'] : 'صورة رقم ' . $id;
$caption = trim((string)($m['caption'] ?? ''));
$full = upload_url($m['path']);

$page_title = $title;
$meta_desc = $caption !== '' ? $caption : 'صورة من ' . setting('site_name') . ($m['album_name'] ? ' — ألبوم ' . $m['album_name'] : '');
$meta_type = 'article';
$meta_image = $full;
$meta_canonical = photo_url($m);
$nav_active = 'gallery';
$shareUrl = abs_url(photo_url($m));
$shareText = $title;
require ext_partial('front_header.php');
?>
<div class="container layout page-pad">
  <article class="layout-main photo-page">
    <nav class="crumbs"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><a href="<?= e(url('gallery.php')) ?>">مكتبة الصور</a><?php if ($albumId && $m['album_name']): ?><?= icon('chevron-left', 14) ?><a href="<?= e(album_url(['id' => $albumId])) ?>"><?= e($m['album_name']) ?></a><?php endif; ?><?= icon('chevron-left', 14) ?><span>الصورة</span></nav>

    <figure class="photo-view">
      <a href="<?= e($full) ?>" data-lightbox="gallery" data-caption="<?= e($caption !== '' ? $caption : $title) ?>" aria-label="تكبير الصورة">
        <img src="<?= e($full) ?>" alt="<?= e($m['alt'] ?: $title) ?>"<?= (int)$m['width'] > 0 ? ' width="' . (int)$m['width'] . '" height="' . (int)$m['height'] . '"' : '' ?> decoding="async">
      </a>
    </figure>
    <?php if (count($albumPhotos) > 1): ?>
    <div class="photo-strip" aria-label="صور الألبوم">
      <?php foreach ($albumPhotos as $ap): $isCur = (int)$ap['id'] === $id; ?>
        <a class="photo-strip-item<?= $isCur ? ' is-current' : '' ?>" href="<?= e(photo_url($ap)) ?>"<?= $isCur ? ' aria-current="true"' : '' ?>>
          <img src="<?= e(upload_url($ap['thumb_path'] ?: $ap['path'])) ?>" alt="<?= e($ap['alt'] ?: $ap['title'] ?: '') ?>" loading="lazy">
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <h1 class="video-title"><?= e($title) ?></h1>
    <?php if ($caption !== ''): ?><p class="lead photo-caption"><?= e($caption) ?></p><?php endif; ?>
    <div class="byline">
      <span class="by-item"><?= icon('calendar', 16) ?><?= e(ar_date($m['created_at'])) ?></span>
      <?php if ((int)$m['width'] > 0): ?><span class="by-item"><?= icon('image', 16) ?><span dir="ltr"><?= (int)$m['width'] ?> × <?= (int)$m['height'] ?></span></span><?php endif; ?>
      <?php if (comments_enabled('media')): ?><a class="by-item by-comments" href="#comments"><?= icon('message', 16) ?><?= e(number_format(comments_count('media', $id))) ?> تعليق</a><?php endif; ?>
    </div>

    <div class="article-tools">
      <?= share_buttons($shareUrl, $shareText, 'مشاركة الصورة') ?>
      <a class="btn btn-soft photo-dl" href="<?= e($full) ?>" download><?= icon('download', 16) ?> تحميل الصورة</a>
    </div>

    <?php if ($prev || $next): ?>
    <nav class="photo-nav" aria-label="التنقل بين الصور">
      <?php if ($prev): ?><a class="pager-nav" rel="prev" href="<?= e(photo_url($prev)) ?>"><?= icon('chevron-right', 16) ?><span>الصورة السابقة</span></a><?php else: ?><span></span><?php endif; ?>
      <?php if ($next): ?><a class="pager-nav" rel="next" href="<?= e(photo_url($next)) ?>"><span>الصورة التالية</span><?= icon('chevron-left', 16) ?></a><?php endif; ?>
    </nav>
    <?php endif; ?>

    <?= comments_section('media', $id, 'تعليقات الصورة') ?>
  </article>

  <aside class="layout-side">
    <?= ad_slot('sidebar') ?>
    <?php if ($others): ?>
      <div class="widget">
        <?= section_head($albumId ? 'من نفس الألبوم' : 'صور أخرى', $albumId ? album_url(['id' => $albumId]) : url('gallery.php')) ?>
        <div class="photo-grid photo-grid-2"><?php foreach ($others as $o): ?><?= photo_link_tile($o) ?><?php endforeach; ?></div>
      </div>
    <?php endif; ?>
  </aside>
</div>
<?php require ext_partial('front_footer.php'); ?>
