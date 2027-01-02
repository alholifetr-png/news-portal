<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : audio.php
 *  Description : صفحة المقطع الصوتي
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
if (!module_on('audios')) {
    redirect('');
}

$id = get_int('id');
$a = $id ? db_row(audio_select_sql() . ' WHERE a.id = ?', [$id]) : null;
if (!$a) {
    render_404('المقطع الصوتي المطلوب غير موجود.');
}
$live = $a['status'] === 'published' && strtotime((string)($a['published_at'] ?: $a['created_at'])) <= time();
$preview = false;
if (!$live) {
    $u = current_user();
    if (!$u || !(in_array($u['role'], ['admin', 'editor'], true) || (int)$u['id'] === (int)$a['created_by'])) {
        render_404('المقطع الصوتي المطلوب غير متاح.');
    }
    $preview = true;
}
if (!$preview && empty($_SESSION['viewed_audio'][$id]) && !preg_match('/bot|crawl|spider|slurp/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
    dbq('UPDATE audios SET views = views + 1 WHERE id = ?', [$id]);
    track_daily_view();
    $_SESSION['viewed_audio'][$id] = 1;
    $a['views'] = (int)$a['views'] + 1;
}
$siblings = $a['album_id'] ? db_all(audio_select_sql() . " WHERE a.album_id = ? AND a.id <> ? AND a.status = 'published' AND a.published_at <= ? ORDER BY a.id ASC LIMIT 30", [(int)$a['album_id'], $id, now()]) : [];
$others = latest_audios(5, [$id]);

$page_title = $a['title'];
$meta_desc = $a['description'] ?: 'استمع: ' . $a['title'];
$meta_type = 'music.song';
$meta_image = audio_cover_url($a);
$nav_active = 'audios';
$shareUrl = abs_url(audio_url($a));
require ext_partial('front_header.php');
?>
<?php if ($preview): ?><div class="preview-bar"><div class="container"><?= icon('eye', 16) ?> وضع المعاينة — هذا المقطع غير منشور بعد.</div></div><?php endif; ?>
<div class="container layout page-pad">
  <article class="layout-main">
    <nav class="crumbs"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><a href="<?= e(url('audios.php')) ?>">مكتبة الصوتيات</a><?php if (!empty($a['album_id']) && !empty($a['album_name'])): ?><?= icon('chevron-left', 14) ?><a href="<?= e(audio_album_url(['id' => $a['album_id']])) ?>"><?= e($a['album_name']) ?></a><?php endif; ?><?= icon('chevron-left', 14) ?><span>المقطع</span></nav>
    <div class="audio-sticky" data-audio-sticky><?= audio_player_html($a) ?></div>
    <h1 class="video-title"><?= e($a['title']) ?></h1>
    <div class="byline">
      <span class="by-item"><?= icon('calendar', 16) ?><?= e(ar_date($a['published_at'] ?: $a['created_at'])) ?></span>
      <span class="by-item"><?= icon('eye', 16) ?><?= e(number_format((int)$a['views'])) ?> استماع</span>
      <?php if ($a['duration']): ?><span class="by-item"><?= icon('clock', 16) ?><?= e($a['duration']) ?></span><?php endif; ?>
      <?php if (!$preview && comments_enabled('audio')): ?><a class="by-item by-comments" href="#comments"><?= icon('message', 16) ?><?= e(number_format(comments_count('audio', $id))) ?> تعليق</a><?php endif; ?>
    </div>
    <div class="article-tools"><?= share_buttons($shareUrl, (string)$a['title'], 'مشاركة المقطع') ?></div>
    <?php if ($a['description']): ?><div class="article-body video-desc"><p><?= nl2br(e($a['description'])) ?></p></div><?php endif; ?>
    <?php if ($siblings): ?>
      <section class="article-audio">
        <h2><?= icon('music', 20) ?> من نفس الألبوم</h2>
        <?= audio_playlist_html($siblings) ?>
      </section>
    <?php endif; ?>
    <?php if (!$preview): ?><?= comments_section('audio', $id, 'التعليقات والردود') ?><?php endif; ?>
  </article>
  <aside class="layout-side">
    <?= ad_slot('sidebar') ?>
    <?php if ($others): ?>
      <div class="widget">
        <?= section_head('صوتيات أخرى', url('audios.php')) ?>
        <div class="audio-stack"><?php foreach ($others as $o): ?><?= audio_card($o) ?><?php endforeach; ?></div>
      </div>
    <?php endif; ?>
  </aside>
</div>
<?php require ext_partial('front_footer.php'); ?>
