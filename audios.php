<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : audios.php
 *  Description : مكتبة الصوتيات وألبوماتها
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
if (!module_on('audios')) {
    redirect('');
}

$albumId = get_int('album');
$album = $albumId ? db_row('SELECT * FROM audio_albums WHERE id = ?', [$albumId]) : null;
if ($albumId && !$album) {
    render_404('الألبوم الصوتي المطلوب غير موجود.');
}

$perPage = $album ? 50 : 12;
$where = "a.status = 'published' AND a.published_at <= ?";
$params = [now()];
if ($album) {
    $where .= ' AND a.album_id = ?';
    $params[] = $albumId;
}

$total = (int)db_val("SELECT COUNT(*) FROM audios a WHERE {$where}", $params);
$pg = paginate($total, $perPage, get_int('page', 1));
// داخل الألبوم: ترتيب الإضافة (المقطع الأول أولاً)
$order = $album ? 'a.id ASC' : 'a.published_at DESC, a.id DESC';
$audios = $total ? db_all(audio_select_sql() . " WHERE {$where} ORDER BY {$order} LIMIT {$perPage} OFFSET {$pg['offset']}", $params) : [];

$albums = $album ? [] : array_values(array_filter(audio_albums_with_counts(true), fn($a) => (int)$a['audios_count'] > 0));

$page_title = $album ? $album['name'] : 'مكتبة الصوتيات';
$meta_desc = ($album['description'] ?? '') ?: 'أحدث المقاطع الصوتية والبرامج والألبومات';
if ($album && !empty($album['cover_thumb'])) {
    $meta_image = upload_url($album['cover_thumb']);
}
$nav_active = 'audios';
require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?>
      <?php if ($album): ?><a href="<?= e(url('audios.php')) ?>">مكتبة الصوتيات</a><?= icon('chevron-left', 14) ?><span><?= e($album['name']) ?></span><?php else: ?><span>مكتبة الصوتيات</span><?php endif; ?>
    </nav>
    <div class="audio-hero">
      <?php if ($album && !empty($album['cover_thumb'])): ?><img class="audio-hero-cover" src="<?= e(upload_url($album['cover_thumb'])) ?>" alt="<?= e($album['name']) ?>"><?php endif; ?>
      <div>
        <h1><?= e($page_title) ?></h1>
        <?php if ($album && $album['description']): ?><p><?= e($album['description']) ?></p><?php endif; ?>
        <span class="count-pill"><?= number_format($total) ?> مقطع</span>
      </div>
    </div>
  </div>
</div>

<div class="container page-pad">
  <?php if ($albums): ?>
    <?= section_head('الألبومات الصوتية') ?>
    <div class="album-grid">
      <?php foreach ($albums as $a): ?>
        <a class="album" href="<?= e(audio_album_url($a)) ?>">
          <span class="album-media">
            <?php if ($a['cover_url']): ?><img src="<?= e($a['cover_url']) ?>" alt="" loading="lazy"><?php else: ?><span class="audio-ph"><?= icon('music', 40) ?></span><?php endif; ?>
            <span class="album-count"><?= icon('music', 14) ?> <?= (int)$a['audios_count'] ?></span>
          </span>
          <span class="album-name"><?= e($a['name']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div style="height:34px"></div>
  <?php endif; ?>

  <?php if ($audios): ?>
    <?php if ($album): ?>
      <?= audio_playlist_html($audios) ?>
    <?php else: ?>
      <?php if ($albums): ?><?= section_head('أحدث الصوتيات') ?><?php endif; ?>
      <div class="audio-grid"><?php foreach ($audios as $a): ?><?= audio_card($a) ?><?php endforeach; ?></div>
    <?php endif; ?>
    <?= pagination($pg, $album ? [] : ['album']) ?>
  <?php else: ?>
    <?= empty_state('لا توجد صوتيات منشورة بعد.', 'music') ?>
  <?php endif; ?>
</div>
<?php require ext_partial('front_footer.php'); ?>
