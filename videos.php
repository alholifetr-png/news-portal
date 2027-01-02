<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : videos.php
 *  Description : مكتبة الفيديو وألبوماتها
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
if (!module_on('videos')) {
    redirect('');
}

$albumId = get_int('album');
$album = $albumId ? db_row('SELECT * FROM video_albums WHERE id = ?', [$albumId]) : null;
if ($albumId && !$album) {
    render_404('ألبوم الفيديو المطلوب غير موجود.');
}

$perPage = 12;
$where = "status = 'published' AND published_at <= ?";
$params = [now()];
if ($album) {
    $where .= ' AND album_id = ?';
    $params[] = $albumId;
}

$total = (int)db_val("SELECT COUNT(*) FROM videos WHERE {$where}", $params);
$pg = paginate($total, $perPage, get_int('page', 1));
$videos = $total ? db_all("SELECT * FROM videos WHERE {$where} ORDER BY published_at DESC, id DESC LIMIT {$perPage} OFFSET {$pg['offset']}", $params) : [];

$albums = $album ? [] : array_values(array_filter(video_albums_with_counts(true), fn($a) => (int)$a['videos_count'] > 0));

$page_title = $album ? $album['name'] : 'مكتبة الفيديو';
$meta_desc = $album['description'] ?? 'أحدث مقاطع الفيديو وألبومات التغطيات المصوّرة';
$nav_active = 'videos';
require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?>
      <?php if ($album): ?><a href="<?= e(url('videos.php')) ?>">مكتبة الفيديو</a><?= icon('chevron-left', 14) ?><span><?= e($album['name']) ?></span><?php else: ?><span>مكتبة الفيديو</span><?php endif; ?>
    </nav>
    <h1><?= e($page_title) ?></h1>
    <?php if ($album && $album['description']): ?><p><?= e($album['description']) ?></p><?php endif; ?>
    <span class="count-pill"><?= number_format($total) ?> فيديو</span>
  </div>
</div>

<div class="container page-pad">
  <?php if ($albums): ?>
    <?= section_head('ألبومات الفيديو') ?>
    <div class="album-grid">
      <?php foreach ($albums as $a): ?>
        <a class="album" href="<?= e(video_album_url($a)) ?>">
          <span class="album-media">
            <?php if ($a['cover_url']): ?><img src="<?= e($a['cover_url']) ?>" alt="" loading="lazy"><?php else: ?><span class="ph"></span><?php endif; ?>
            <span class="album-count"><?= icon('video', 14) ?> <?= (int)$a['videos_count'] ?></span>
          </span>
          <span class="album-name"><?= e($a['name']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div style="height:34px"></div>
  <?php endif; ?>

  <?php if ($videos): ?>
    <?php if (!$album && $albums): ?><?= section_head('أحدث الفيديوهات') ?><?php endif; ?>
    <div class="video-grid video-grid-4"><?php foreach ($videos as $v): ?><?= video_card($v) ?><?php endforeach; ?></div>
    <?= pagination($pg, $album ? [] : ['album']) ?>
  <?php else: ?>
    <?= empty_state('لا توجد فيديوهات منشورة بعد.', 'video') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>