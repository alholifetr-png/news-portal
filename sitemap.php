<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : sitemap.php
 *  Description : خريطة الموقع XML
 *  Version     : 2.8.0 (Hooks API 1)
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

// صورة الغلاف لنتائج صور Google
$img = fn(array $n) => !empty($n['cover_path'])
    ? '<image:image><image:loc>' . $x(abs_url(upload_url((string)$n['cover_path']))) . '</image:loc></image:image>' : '';
$imgNs = ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';

// وسوم video:video (ملفات محلية ويوتيوب وفيميو)
function video_sitemap_tag(array $v, callable $x): string
{
    $id = rawurlencode((string)($v['external_id'] ?? ''));
    $thumb = video_thumb_url($v);
    if (!empty($v['file_path'])) {
        $loc = ['content_loc', abs_url(upload_url((string)$v['file_path']))];
    } elseif ($id !== '' && ($v['source'] ?? '') === 'youtube') {
        $loc = ['player_loc', 'https://www.youtube.com/embed/' . $id];
    } elseif ($id !== '' && ($v['source'] ?? '') === 'vimeo') {
        $loc = ['player_loc', 'https://player.vimeo.com/video/' . $id];
    } else {
        return '';
    }
    if ($thumb === '') {
        return '';
    }
    $desc = trim(strip_tags((string)($v['description'] ?? ''))) ?: (string)$v['title'];
    return '    <video:video><video:thumbnail_loc>' . $x(abs_url($thumb)) . '</video:thumbnail_loc><video:title>' . $x($v['title'])
        . '</video:title><video:description>' . $x(mb_substr($desc, 0, 2000)) . '</video:description><video:' . $loc[0] . '>'
        . $x($loc[1]) . '</video:' . $loc[0] . '></video:video>';
}

if ($type === 'news') {
    echo $remember('sitemap_news_xml', function () use ($x, $img, $imgNs) {
        $items = public_news(['since' => date('Y-m-d H:i:s', strtotime('-48 hours')), 'limit' => 1000]);
        $site = (string)setting('site_name');
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"' . $imgNs . '>' . "\n";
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
                . $img($n)
                . "  </url>\n";
        }
        return $out . "</urlset>\n";
    });
    exit;
}

// فهرس مقسّم عند تجاوز 1000 خبر حتى لا تُفقد الأخبار القديمة
$total = (int)(db_all("SELECT COUNT(*) AS c FROM news WHERE status = 'published' AND published_at <= ?", [now()])[0]['c'] ?? 0);
$pages = (int)ceil($total / 1000);
$page = (int)get_str('page');

if ($type === 'articles' && $page >= 1 && $page <= $pages) {
    echo $remember('sitemap_articles_' . $page, function () use ($x, $page, $img, $imgNs) {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . $imgNs . '>' . "\n";
        foreach (public_news(['limit' => 1000, 'offset' => ($page - 1) * 1000]) as $n) {
            $out .= '  <url><loc>' . $x(abs_url(news_url($n))) . '</loc><lastmod>'
                . date('c', strtotime((string)($n['updated_at'] ?: $n['published_at']))) . '</lastmod>' . $img($n) . "</url>\n";
        }
        return $out . "</urlset>\n";
    });
    exit;
}

if ($type === '' && $pages > 1) {
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $out .= '  <sitemap><loc>' . $x(abs_url(url('sitemap.php?type=pages'))) . "</loc></sitemap>\n";
    for ($i = 1; $i <= $pages; $i++) {
        $out .= '  <sitemap><loc>' . $x(abs_url(url('sitemap.php?type=articles&page=' . $i))) . "</loc></sitemap>\n";
    }
    echo $out . "</sitemapindex>\n";
    exit;
}

echo $remember('sitemap_main_xml' . ($type === 'pages' ? '_pages' : ''), function () use ($x, $type) {
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
    $u = function (string $loc, string $freq = 'daily', string $prio = '0.7', ?string $mod = null) use ($x, &$out) {
        $out .= "  <url>\n    <loc>" . $x($loc) . "</loc>\n"
            . ($mod ? '    <lastmod>' . date('c', strtotime($mod)) . "</lastmod>\n" : '')
            . "    <changefreq>{$freq}</changefreq>\n    <priority>{$prio}</priority>\n  </url>\n";
    };

    $u(abs_url(url('')), 'hourly', '1.0');
    $u(abs_url(url('gallery.php')), 'daily', '0.7');
    if (module_on('videos')) {
        $u(abs_url(url('videos.php')), 'daily', '0.7');
    }
    if (module_on('audios')) {
        $u(abs_url(url('audios.php')), 'daily', '0.7');
    }
    $u(abs_url(url('contact.php')), 'monthly', '0.3');
    if ((int)setting('schema_version', '1') >= 19) {
        foreach (db_all('SELECT slug FROM pages') as $pg) {
            $u(abs_url(url('page.php?slug=' . rawurlencode((string)$pg['slug']))), 'monthly', '0.4');
        }
    }

    foreach (nav_categories() as $c) {
        if (!empty($c['link_url'])) continue;
        $u(abs_url(category_url($c)), 'hourly', '0.8');
    }
    foreach ($type === 'pages' ? [] : public_news(['limit' => 1000]) as $n) {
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
        $extra = video_sitemap_tag($v, $x);
        if ($extra !== '') {
            $out = substr($out, 0, -strlen("  </url>\n")) . $extra . "\n  </url>\n";
        }
    }
    foreach ((module_on('videos') ? db_all('SELECT id FROM video_albums ORDER BY id DESC LIMIT 200') : []) as $va) {
        $u(abs_url(video_album_url($va)), 'weekly', '0.6');
    }
    foreach (latest_audios(200) as $au) {
        $u(abs_url(audio_url($au)), 'weekly', '0.6', (string)$au['published_at']);
    }
    foreach ((module_on('audios') ? db_all('SELECT id FROM audio_albums ORDER BY id DESC LIMIT 200') : []) as $aa) {
        $u(abs_url(audio_album_url($aa)), 'weekly', '0.6');
    }
    return $out . "</urlset>\n";
});