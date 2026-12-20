<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : video.php
 *  Description : صفحة الفيديو
 *  Version     : 1.6.6 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$id = get_int('id');
$v = $id ? db_row('SELECT v.*, a.name AS album_name FROM videos v LEFT JOIN video_albums a ON a.id = v.album_id WHERE v.id = ?', [$id]) : null;
if (!$v) {
    render_404('الفيديو المطلوب غير موجود.');
}
$live = $v['status'] === 'published' && strtotime((string)($v['published_at'] ?: $v['created_at'])) <= time();
$preview = false;
if (!$live) {
    $u = current_user();
    if (!$u || !(in_array($u['role'], ['admin', 'editor'], true) || (int)$u['id'] === (int)$v['created_by'])) {
        render_404('الفيديو المطلوب غير متاح.');
    }
    $preview = true;
}
if (!$preview && empty($_SESSION['viewed_video'][$id]) && !preg_match('/bot|crawl|spider|slurp/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
    dbq('UPDATE videos SET views = views + 1 WHERE id = ?', [$id]);
    track_daily_view();
    $_SESSION['viewed_video'][$id] = 1;
    $v['views'] = (int)$v['views'] + 1;
}
$others = latest_videos(6, [$id]);

$page_title = $v['title'];
$meta_desc = $v['description'] ?: 'شاهد: ' . $v['title'];
$meta_type = 'video.other';
$meta_image = video_thumb_url($v);
$nav_active = 'videos';
$shareUrl = abs_url(video_url($v));
$shareText = (string)$v['title'];
require ext_partial('front_header.php');
?>
<?php if ($preview): ?><div class="preview-bar"><div class="container"><?= icon('eye', 16) ?> وضع المعاينة — هذا الفيديو غير منشور بعد.</div></div><?php endif; ?>
<div class="container layout page-pad">
  <article class="layout-main">
    <nav class="crumbs"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><a href="<?= e(url('videos.php')) ?>">مكتبة الفيديو</a><?php if (!empty($v['album_id']) && !empty($v['album_name'])): ?><?= icon('chevron-left', 14) ?><a href="<?= e(video_album_url(['id' => $v['album_id']])) ?>"><?= e($v['album_name']) ?></a><?php endif; ?><?= icon('chevron-left', 14) ?><span>الفيديو</span></nav>
    <div class="video-frame video-frame-lg"><?= video_embed_html($v) ?></div>
    <h1 class="video-title"><?= e($v['title']) ?></h1>
    <div class="byline">
      <span class="by-item"><?= icon('calendar', 16) ?><?= e(ar_date($v['published_at'] ?: $v['created_at'])) ?></span>
      <span class="by-item"><?= icon('eye', 16) ?><?= e(number_format((int)$v['views'])) ?> مشاهدة</span>
      <?php if ($v['duration']): ?><span class="by-item"><?= icon('clock', 16) ?><?= e($v['duration']) ?></span><?php endif; ?>
      <?php if (!$preview && comments_enabled('video')): ?><a class="by-item by-comments" href="#comments"><?= icon('message', 16) ?><?= e(number_format(comments_count('video', $id))) ?> تعليق</a><?php endif; ?>
    </div>
    <div class="article-tools"><?= share_buttons($shareUrl, $shareText, 'مشاركة الفيديو') ?></div>
    <?php if ($v['description']): ?><div class="article-body video-desc"><p><?= nl2br(e($v['description'])) ?></p></div><?php endif; ?>
    <?php if (!$preview): ?><?= comments_section('video', $id, 'التعليقات والردود') ?><?php endif; ?>
  </article>
  <aside class="layout-side">
    <?= ad_slot('sidebar') ?>
    <?php if ($others): ?>
      <div class="widget">
        <?= section_head('فيديوهات أخرى', url('videos.php')) ?>
        <div class="video-stack"><?php foreach ($others as $o): ?><?= video_card($o) ?><?php endforeach; ?></div>
      </div>
    <?php endif; ?>
  </aside>
</div>
<?php require ext_partial('front_footer.php'); ?>