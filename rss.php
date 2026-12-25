<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : rss.php
 *  Description : خلاصة RSS
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$rssCat = get_int('cat') ? category_by_id(get_int('cat')) : null;
if (get_int('cat') && (!$rssCat || !(int)$rssCat['is_active'])) {
    http_response_code(404);
    exit('Category not found');
}
$items = public_news(['limit' => 30] + ($rssCat ? ['category_id' => (int)$rssCat['id']] : []));
header('Content-Type: application/rss+xml; charset=utf-8');
$x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
  <title><?= $x(setting('site_name') . ($rssCat ? ' — ' . $rssCat['name'] : '')) ?></title>
  <link><?= $x(abs_url(url(''))) ?></link>
  <description><?= $x(setting('site_description')) ?></description>
  <language>ar</language>
  <atom:link href="<?= $x(abs_url(url('rss.php') . ($rssCat ? '?cat=' . (int)$rssCat['id'] : ''))) ?>" rel="self" type="application/rss+xml"/>
<?php foreach ($items as $n): ?>
  <item>
    <title><?= $x($n['title']) ?></title>
    <link><?= $x(abs_url(news_url($n))) ?></link>
    <guid isPermaLink="false">news-<?= (int)$n['id'] ?></guid>
    <pubDate><?= date(DATE_RSS, strtotime((string)$n['published_at'])) ?></pubDate>
<?php if ($n['category_name']): ?>    <category><?= $x($n['category_name']) ?></category>
<?php endif; ?>
    <description><?= $x($n['summary'] ?: str_limit((string)$n['body'], 240)) ?></description>
<?php if ($n['cover_path']): ?>    <enclosure url="<?= $x(abs_url(upload_url($n['cover_path']))) ?>" type="<?= $x(preg_match('/\.png$/i', (string)$n['cover_path']) ? 'image/png' : (preg_match('/\.webp$/i', (string)$n['cover_path']) ? 'image/webp' : 'image/jpeg')) ?>" length="0"/>
<?php endif; ?>
  </item>
<?php endforeach; ?>
</channel>
</rss>
