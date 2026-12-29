<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : sitemap.php
 *  Description : خريطة الموقع XML
 *  Version     : 2.1.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');
$type = get_str('type');
$x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
// الروابط هنا مبنية من «رابط الموقع»؛ إن لم يُضبط فهي تعتمد ترويسة Host التي يتحكم بها الزائر، فلا نخزّنها في الكاش
// (يمنع تسميم الكاش بروابط نطاق غريب وملء القرص بملفات كاش بعدد النطاقات المزوَّرة).
$remember = fn(string $k, callable $f) => trusted_origin() !== null ? cache_remember($k, 600, $f) : $f();

if ($type === 'news') {
    echo $remember('sitemap_news_xml', function () use ($x) {
        $items = public_news(['since' => date('Y-m-d H:i:s', strtotime('-48 hours')), 'limit' => 1000]);
        $site = (string)setting('site_name');
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
        foreach ($items as $n) {
            $out .= "  <url>\n"
                . '    <loc>' . $x(abs_url(news_url($n))) . "</loc>\n"
                . "    <news:news>\n"
                . "      <news:publication>\n"
                . '        <news:name>' . $x($site) . "</news:name>\n"
                . "        <news:language>ar</news:language>\n"
                . "      </news:publication>\n"
                . '      <news:publication_date>' . date('c', strtotime((string)$n['published_at'])) . "</news:publication_date>\n"
                . '      <news:title>' . $x($n['title']) . "</news:title>\n"
                . "    </news:news>\n"
                . "  </url>\n";
        }
        return $out . "</urlset>\n";
    });
    exit;
}

echo $remember('sitemap_main_xml', function () use ($x) {
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $u = function (string $loc, string $freq = 'daily', string $prio = '0.7', ?string $mod = null) use ($x, &$out) {
        $out .= "  <url>\n    <loc>" . $x($loc) . "</loc>\n"
            . ($mod ? '    <lastmod>' . date('c', strtotime($mod)) . "</lastmod>\n" : '')
            . "    <changefreq>{$freq}</changefreq>\n    <priority>{$prio}</priority>\n  </url>\n";
    };

    $u(abs_url(url('')), 'hourly', '1.0');
    $u(abs_url(url('gallery.php')), 'daily', '0.7');
    $u(abs_url(url('videos.php')), 'daily', '0.7');
    $u(abs_url(url('audios.php')), 'daily', '0.7');

    foreach (nav_categories() as $c) {
        if (!empty($c['link_url'])) continue;
        $u(abs_url(category_url($c)), 'hourly', '0.8');
    }
    foreach (public_news(['limit' => 1000]) as $n) {
        $u(abs_url(news_url($n)), 'weekly', '0.9', (string)($n['updated_at'] ?: $n['published_at']));
    }
    foreach (popular_tags(200) as $t) {
        $u(abs_url(tag_url($t)), 'weekly', '0.6');
    }
    foreach (db_all('SELECT id, slug FROM albums ORDER BY id DESC LIMIT 200') as $a) {
        $u(abs_url(album_url($a)), 'weekly', '0.6');
    }
    foreach (latest_videos(200) as $v) {
        $u(abs_url(video_url($v)), 'weekly', '0.6', (string)$v['published_at']);
    }
    foreach (db_all('SELECT id FROM video_albums ORDER BY id DESC LIMIT 200') as $va) {
        $u(abs_url(video_album_url($va)), 'weekly', '0.6');
    }
    foreach (latest_audios(200) as $au) {
        $u(abs_url(audio_url($au)), 'weekly', '0.6', (string)$au['published_at']);
    }
    foreach (db_all('SELECT id FROM audio_albums ORDER BY id DESC LIMIT 200') as $aa) {
        $u(abs_url(audio_album_url($aa)), 'weekly', '0.6');
    }
    return $out . "</urlset>\n";
});