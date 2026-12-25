<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : gallery.php
 *  Description : معرض الصور وألبوماته
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$albumId = get_int('album');
$album = $albumId ? db_row('SELECT * FROM albums WHERE id = ?', [$albumId]) : null;
if ($albumId && !$album) {
    render_404('الألبوم المطلوب غير موجود.');
}

$perPage = 24;
$where = $album ? 'is_cover = 0 AND album_id = ?' : 'is_cover = 0';
$params = $album ? [$albumId] : [];
$total = (int)db_val("SELECT COUNT(*) FROM media WHERE {$where}", $params);
$pg = paginate($total, $perPage, get_int('page', 1));
$photos = $total ? db_all("SELECT * FROM media WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT {$perPage} OFFSET {$pg['offset']}", $params) : [];
$albums = $album ? [] : albums_with_counts();
$albums = array_values(array_filter($albums, fn($a) => (int)$a['photos_count'] > 0));

$page_title = $album ? $album['name'] : 'مكتبة الصور';
$meta_desc = $album['description'] ?? 'معرض الصور والألبومات';
$nav_active = 'gallery';
require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?>
      <?php if ($album): ?><a href="<?= e(url('gallery.php')) ?>">مكتبة الصور</a><?= icon('chevron-left', 14) ?><span><?= e($album['name']) ?></span><?php else: ?><span>مكتبة الصور</span><?php endif; ?>
    </nav>
    <h1><?= e($page_title) ?></h1>
    <?php if ($album && $album['description']): ?><p><?= e($album['description']) ?></p><?php endif; ?>
    <span class="count-pill"><?= number_format($total) ?> صورة</span>
  </div>
</div>

<div class="container page-pad">
  <?php if ($albums): ?>
    <?= section_head('الألبومات') ?>
    <div class="album-grid">
      <?php foreach ($albums as $a): ?>
        <a class="album" href="<?= e(album_url($a)) ?>">
          <span class="album-media">
            <?php if ($a['cover_thumb']): ?><img src="<?= e(upload_url($a['cover_thumb'])) ?>" alt="" loading="lazy"><?php else: ?><span class="ph"></span><?php endif; ?>
            <span class="album-count"><?= icon('image', 14) ?> <?= (int)$a['photos_count'] ?></span>
          </span>
          <span class="album-name"><?= e($a['name']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div style="height:34px"></div>
  <?php endif; ?>

  <?php if ($photos): ?>
    <?php if (!$album): ?><?= section_head('أحدث الصور') ?><?php endif; ?>
    <div class="photo-grid">
      <?php foreach ($photos as $m): ?><?= photo_tile($m) ?><?php endforeach; ?>
    </div>
    <?= pagination($pg) ?>
  <?php else: ?>
    <?= empty_state('لا توجد صور بعد.', 'image') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>
