<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : rss.php
 *  Description : خلاصة RSS
 *  Version     : 1.6.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$items = public_news(['limit' => 30]);
header('Content-Type: application/rss+xml; charset=utf-8');
$x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
  <title><?= $x(setting('site_name')) ?></title>
  <link><?= $x(abs_url(url(''))) ?></link>
  <description><?= $x(setting('site_description')) ?></description>
  <language>ar</language>
  <atom:link href="<?= $x(abs_url(url('rss.php'))) ?>" rel="self" type="application/rss+xml"/>
<?php foreach ($items as $n): ?>
  <item>
    <title><?= $x($n['title']) ?></title>
    <link><?= $x(abs_url(news_url($n))) ?></link>
    <guid isPermaLink="false">news-<?= (int)$n['id'] ?></guid>
    <pubDate><?= date(DATE_RSS, strtotime((string)$n['published_at'])) ?></pubDate>
<?php if ($n['category_name']): ?>    <category><?= $x($n['category_name']) ?></category>
<?php endif; ?>
    <description><?= $x($n['summary'] ?: str_limit((string)$n['body'], 240)) ?></description>
<?php if ($n['cover_path']): ?>    <enclosure url="<?= $x(abs_url(upload_url($n['cover_path']))) ?>" type="image/jpeg" length="0"/>
<?php endif; ?>
  </item>
<?php endforeach; ?>
</channel>
</rss>
