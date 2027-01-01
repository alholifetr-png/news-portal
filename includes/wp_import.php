<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/wp_import.php
 *  Description : استيراد WordPress
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/** استيراد المقالات والتصنيفات من ملف تصدير WordPress (WXR) */
declare(strict_types=1);

/** روابط المرفقات (رقم => رابط) ومضيف الموقع القديم */
function wp_scan(string $file): array
{
    $files = [];
    $host = '';
    $xml = new XMLReader();
    if (!@$xml->open($file, null, LIBXML_NONET)) {
        throw new RuntimeException('تعذّرت قراءة الملف.');
    }
    while (@$xml->read()) {
        if ($xml->nodeType !== XMLReader::ELEMENT) {
            continue;
        }
        if ($xml->name === 'wp:base_blog_url' || $xml->name === 'wp:base_site_url') {
            $host = $host ?: (string)parse_url($xml->readString(), PHP_URL_HOST);
        } elseif ($xml->name === 'item') {
            $s = $xml->readOuterXml();
            if (preg_match('~<wp:attachment_url>(?:<!\[CDATA\[)?([^<\]]+)~', $s, $u) && preg_match('~<wp:post_id>(\d+)~', $s, $i)) {
                $files[(int)$i[1]] = html_entity_decode(trim($u[1]), ENT_QUOTES | ENT_XML1);
            }
        }
    }
    $xml->close();
    return [$files, strtolower($host)];
}

/** ينزّل صورة الغلاف من مضيف الموقع القديم فقط (لا عناوين داخلية ولا تحويلات) */
function wp_fetch_cover(string $url, string $host, string $title, int $userId, int $hops = 0): ?int
{
    $p = parse_url($url);
    $h = strtolower((string)($p['host'] ?? ''));
    $scheme = (string)($p['scheme'] ?? '');
    if ($h === '' || preg_replace('~^www\.~', '', $h) !== preg_replace('~^www\.~', '', $host) || !in_array($scheme, ['http', 'https'], true) || isset($p['port']) || !function_exists('curl_init')) {
        return null;
    }
    $ip = gethostbyname($h);
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return null;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'wp');
    $out = fopen($tmp, 'w');
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_FILE => $out, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_RESOLVE => [$h . ':' . ($scheme === 'https' ? 443 : 80) . ':' . $ip],
        CURLOPT_NOPROGRESS => false, CURLOPT_PROGRESSFUNCTION => fn($ch, $total, $got) => $got > 12 * 1024 * 1024 ? 1 : 0,
    ]);
    $ok = curl_exec($c) && curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200;
    $next = (string)curl_getinfo($c, CURLINFO_REDIRECT_URL);
    fclose($out);
    // تحويل http/www: يُتبع مرتين على الأكثر ويُعاد فحصه بالشروط نفسها
    if (!$ok && $next !== '' && $hops < 2) {
        @unlink($tmp);
        return wp_fetch_cover($next, $host, $title, $userId, $hops + 1);
    }
    try {
        if (!$ok) {
            return null;
        }
        $r = store_image_from_path($tmp, basename((string)($p['path'] ?? 'image')));
        return (int)db_insert('media', [
            'title' => $title, 'alt' => $title, 'caption' => null, 'path' => $r['path'], 'thumb_path' => $r['thumb'],
            'width' => $r['width'], 'height' => $r['height'], 'size' => $r['size'], 'mime' => $r['mime'],
            'album_id' => null, 'is_cover' => 1, 'uploaded_by' => $userId, 'created_at' => now(),
        ]);
    } catch (Throwable $e) {
        error_log('wp cover: ' . $e->getMessage());
        return null;
    } finally {
        @unlink($tmp);
    }
}

/** مفتاح ثابت لرابط قديم: المسار، أو p=رقم للروابط الافتراضية */
function wp_link_key(string $path): string
{
    return md5(mb_strtolower(trim(rawurldecode($path), '/')));
}

function wp_remember_link(string $link, int $postId, int $newsId): void
{
    if ((int)setting('schema_version', '1') < 22) {
        return;
    }
    $keys = [wp_link_key('p=' . $postId)];
    $path = trim((string)parse_url($link, PHP_URL_PATH), '/');
    if ($path !== '') {
        $keys[] = wp_link_key($path);
    }
    foreach ($keys as $k) {
        if (!db_val('SELECT news_id FROM wp_redirects WHERE old_key = ?', [$k])) {
            db_insert('wp_redirects', ['old_key' => $k, 'news_id' => $newsId]);
        }
    }
}

/** @return array{added:int,skipped:int} */
function wp_import(string $file, int $authorId, bool $keepPublished): array
{
    [$files, $host] = wp_scan($file);
    $xml = new XMLReader();
    $xml->open($file, null, LIBXML_NONET);
    $res = ['added' => 0, 'skipped' => 0];
    $cats = [];
    while (@$xml->read()) {
        if ($xml->nodeType !== XMLReader::ELEMENT || $xml->name !== 'item') {
            continue;
        }
        $item = @simplexml_load_string($xml->readOuterXml(), SimpleXMLElement::class, LIBXML_NONET);
        if (!$item) {
            $res['skipped']++;
            continue;
        }
        $ns = $item->getNamespaces(true);
        $wp = $item->children($ns['wp'] ?? 'http://wordpress.org/export/1.2/');
        $type = (string)$wp->post_type;
        $state = (string)$wp->status;
        if ($type !== 'post' || in_array($state, ['trash', 'auto-draft'], true)) {
            continue;
        }
        $title = mb_substr(trim((string)$item->title), 0, 255);
        $date = (string)$wp->post_date;
        $date = preg_match('/^[1-9]\d{3}-\d\d-\d\d \d\d:\d\d:\d\d$/', $date) ? $date : now();
        // إعادة استيراد الملف نفسه لا تكرر المقالات
        $thumbId = 0;
        foreach ($wp->postmeta as $pm) {
            if ((string)$pm->children($ns['wp'])->meta_key === '_thumbnail_id') {
                $thumbId = (int)$pm->children($ns['wp'])->meta_value;
            }
        }
        $cover = isset($files[$thumbId]) ? $files[$thumbId] : '';
        $old = $title === '' ? null : db_row('SELECT id, cover_id FROM news WHERE title = ? AND created_at = ?', [$title, $date]);
        if ($title === '' || $old) {
            // إعادة الاستيراد تكمل الأغلفة والروابط الناقصة
            if ($old) {
                if (!$old['cover_id'] && $cover !== '' && ($mid = wp_fetch_cover($cover, $host, $title, $authorId))) {
                    db_update('news', ['cover_id' => $mid], 'id = ?', [$old['id']]);
                }
                wp_remember_link((string)$item->link, (int)$wp->post_id, (int)$old['id']);
            }
            $res['skipped']++;
            continue;
        }
        $catId = null;
        foreach ($item->category as $c) {
            $name = mb_substr(trim((string)$c), 0, 120);
            if ((string)$c['domain'] !== 'category' || $name === '') {
                continue;
            }
            if (!isset($cats[$name])) {
                $cats[$name] = (int)db_val('SELECT id FROM categories WHERE name = ?', [$name]) ?: (int)db_insert('categories', [
                    'name' => $name, 'slug' => 'wp-' . bin2hex(random_bytes(4)), 'is_active' => 1, 'created_at' => now(),
                ]);
            }
            $catId = $cats[$name];
            break;
        }
        $body = (string)$item->children($ns['content'] ?? 'http://purl.org/rss/1.0/modules/content/')->encoded;
        $body = (string)preg_replace('~<!--.*?-->|\[/?(caption|gallery|embed|audio|video)\b[^\]]*\]~s', '', $body);
        // المحرر الكلاسيكي يفصل الفقرات بأسطر فارغة بلا وسوم
        if (!preg_match('~<p[\s>]~i', $body)) {
            $body = '<p>' . implode('</p><p>', preg_split('/\R\s*\R/', trim($body)) ?: [trim($body)]) . '</p>';
        }
        $excerpt = (string)$item->children($ns['excerpt'] ?? 'http://wordpress.org/export/1.2/excerpt/')->encoded;
        $published = $keepPublished && $state === 'publish';
        $newId = (int)db_insert('news', [
            'cover_id' => $cover !== '' ? wp_fetch_cover($cover, $host, $title, $authorId) : null,
            'title' => $title, 'slug' => slugify($title), 'summary' => trim(strip_tags($excerpt)),
            'body' => clean_html($body), 'category_id' => $catId, 'author_id' => $authorId,
            'status' => $published ? 'published' : 'draft', 'published_at' => $published ? $date : null,
            'created_at' => $date, 'updated_at' => $date,
        ]);
        wp_remember_link((string)$item->link, (int)$wp->post_id, $newId);
        $res['added']++;
    }
    $xml->close();
    return $res;
}
