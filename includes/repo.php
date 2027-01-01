<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/repo.php
 *  Description : استعلامات الأخبار والتصنيفات والوسائط
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

function news_base_sql(): string
{
    return 'SELECT n.*, c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
                   m.path AS cover_path, m.thumb_path AS cover_thumb, m.width AS cover_w, m.height AS cover_h,
                   u.name AS author_name, u.job_title AS author_title, u.bio AS author_bio, u.role AS author_role, u.avatar_path AS author_avatar
            FROM news n
            LEFT JOIN categories c ON c.id = n.category_id
            LEFT JOIN media m ON m.id = n.cover_id
            LEFT JOIN users u ON u.id = n.author_id';
}

/** استعلام خفيف لقوائم الأخبار دون جلب كامل حقل body الضخم */
function news_list_sql(): string
{
    $len = db_driver() === 'sqlite' ? 'LENGTH' : 'CHAR_LENGTH'; // SQLite لا يعرف CHAR_LENGTH
    return "SELECT n.id, n.title, n.slug, n.summary,
                   CASE WHEN n.summary IS NOT NULL AND n.summary <> '' THEN '' ELSE SUBSTRING(n.body, 1, 900) END AS body,
                   ($len(n.body) - $len(REPLACE(n.body, ' ', '')) + 1) AS word_count,
                   n.category_id, n.cover_id, n.video_id, n.author_id, n.source, n.status,
                   n.is_featured, n.is_breaking, n.views, n.reject_note, n.published_at, n.created_at, n.updated_at, n.album_id,
                   c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
                   m.path AS cover_path, m.thumb_path AS cover_thumb, m.width AS cover_w, m.height AS cover_h,
                   u.name AS author_name, u.avatar_path AS author_avatar
            FROM news n
            LEFT JOIN categories c ON c.id = n.category_id
            LEFT JOIN media m ON m.id = n.cover_id
            LEFT JOIN users u ON u.id = n.author_id";
}

function public_news_where(array $o): array
{
    $w = ["n.status = 'published'", 'n.published_at <= ?'];
    $p = [now()];
    if (!empty($o['category_id'])) {
        $w[] = 'n.category_id = ?';
        $p[] = (int)$o['category_id'];
    }
    if (!empty($o['author_id'])) {
        $w[] = 'n.author_id = ?';
        $p[] = (int)$o['author_id'];
    }
    if (!empty($o['tag_id'])) {
        $w[] = 'EXISTS (SELECT 1 FROM news_tags nt WHERE nt.news_id = n.id AND nt.tag_id = ?)';
        $p[] = (int)$o['tag_id'];
    }
    if (!empty($o['exclude'])) {
        $ids = array_map('intval', (array)$o['exclude']);
        $w[] = 'n.id NOT IN (' . in_placeholders($ids) . ')';
        array_push($p, ...$ids);
    }
    if (!empty($o['featured'])) {
        $w[] = 'n.is_featured = 1';
    }
    if (!empty($o['breaking'])) {
        $w[] = 'n.is_breaking = 1';
    }
    if (!empty($o['since'])) {
        $w[] = 'n.published_at >= ?';
        $p[] = (string)$o['since'];
    }
    if (isset($o['q']) && $o['q'] !== '') {
        $q = trim((string)$o['q']);
        $words = array_values(array_filter(
            array_map(fn($x) => (string)preg_replace('/[^\p{L}\p{N}]/u', '', $x), preg_split('/\s+/u', $q) ?: []),
            fn($x) => mb_strlen($x) >= 3
        ));
        if (db_driver() === 'mysql' && setting('has_fulltext') === '1' && $words) {
            $bool = implode(' ', array_map(fn($x) => '+' . $x . '*', $words));
            $like = '%' . like_escape($q) . '%';
            $w[] = "(MATCH(n.title, n.summary, n.body) AGAINST(? IN BOOLEAN MODE) OR n.title LIKE ? ESCAPE '!')";
            array_push($p, $bool, $like);
        } else {
            $like = '%' . like_escape($q) . '%';
            $w[] = "(n.title LIKE ? ESCAPE '!' OR n.summary LIKE ? ESCAPE '!' OR n.body LIKE ? ESCAPE '!')";
            array_push($p, $like, $like, $like);
        }
    }
    return apply_filters('public_news_where', [implode(' AND ', $w), $p], $o);
}

function public_news(array $o = []): array
{
    [$where, $params] = public_news_where($o);
    $order = ($o['order'] ?? 'latest') === 'views'
        ? 'n.views DESC, n.published_at DESC'
        : 'n.published_at DESC, n.id DESC';
    $sql = news_list_sql() . ' WHERE ' . $where . ' ORDER BY ' . $order;
    if (isset($o['limit'])) {
        $sql .= ' LIMIT ' . max(1, (int)$o['limit']) . ' OFFSET ' . max(0, (int)($o['offset'] ?? 0));
    }
    return apply_filters('public_news_result', db_all($sql, $params), $o);
}

function public_news_count(array $o = []): int
{
    [$where, $params] = public_news_where($o);
    return (int)db_val('SELECT COUNT(*) FROM news n WHERE ' . $where, $params);
}

function nav_categories(): array
{
    static $c = null;
    if ($c === null) {
        $c = cache_remember('nav_categories', 600, fn() => db_all('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'));
        $c = apply_filters('nav_categories', $c);
    }
    return $c;
}

function all_categories(): array
{
    return db_all('SELECT * FROM categories ORDER BY sort_order ASC, id ASC');
}

function category_by_id(int $id): ?array
{
    return db_row('SELECT * FROM categories WHERE id = ?', [$id]);
}

function news_tags(int $newsId): array
{
    return db_all('SELECT t.* FROM tags t JOIN news_tags nt ON nt.tag_id = t.id WHERE nt.news_id = ? ORDER BY t.name ASC', [$newsId]);
}

function popular_tags(int $limit = 15): array
{
    return db_all('SELECT t.*, COUNT(nt.news_id) AS cnt FROM tags t JOIN news_tags nt ON nt.tag_id = t.id GROUP BY t.id ORDER BY cnt DESC, t.id DESC LIMIT ' . max(1, $limit));
}

function sync_news_tags(int $newsId, string $raw): void
{
    db_delete('news_tags', 'news_id = ?', [$newsId]);
    $parts = array_unique(array_filter(array_map('trim', preg_split('/[,،]+/u', $raw) ?: []), fn($x) => $x !== ''));
    foreach (array_slice($parts, 0, 12) as $name) {
        $name = mb_substr($name, 0, 80);
        $slug = slugify($name, 85);
        $tid = (int)db_val('SELECT id FROM tags WHERE slug = ?', [$slug]);
        if (!$tid) {
            $tid = db_insert('tags', ['name' => $name, 'slug' => $slug, 'created_at' => now()]);
        }
        try {
            dbq('INSERT INTO news_tags (news_id, tag_id) VALUES (?, ?)', [$newsId, $tid]);
        } catch (Throwable $e) {
        }
    }
}

function save_news_revision(array $news, int $userId): void
{
    $id = (int)$news['id'];
    db_insert('news_revisions', [
        'news_id'    => $id,
        'user_id'    => $userId,
        'title'      => (string)$news['title'],
        'summary'    => $news['summary'],
        'body'       => (string)$news['body'],
        'created_at' => now(),
    ]);
    $keep = db_all('SELECT id FROM news_revisions WHERE news_id = ? ORDER BY id DESC LIMIT 10', [$id]);
    if (count($keep) === 10) {
        $minId = (int)$keep[9]['id'];
        db_delete('news_revisions', 'news_id = ? AND id < ?', [$id, $minId]);
    }
}

function news_revisions(int $newsId): array
{
    return db_all('SELECT r.*, u.name AS uname FROM news_revisions r LEFT JOIN users u ON u.id = r.user_id WHERE r.news_id = ? ORDER BY r.id DESC LIMIT 10', [$newsId]);
}

/** يسجّل المشاهدة في ملف مؤقت ويفرغها إلى القاعدة مرة كل دقيقة تقريباً */
function views_buffer_add(int $newsId): bool
{
    if (!cache_ready()) {
        return false;
    }
    $buf = cache_dir() . '/views.buf';
    if (@file_put_contents($buf, date('Y-m-d') . ' ' . $newsId . "\n", FILE_APPEND | LOCK_EX) === false) {
        return false;
    }
    $mark = cache_dir() . '/views.mark';
    if (time() - (int)@filemtime($mark) >= 60) {
        @touch($mark);
        views_buffer_flush();
    }
    return true;
}

function views_buffer_flush(): void
{
    $buf = cache_dir() . '/views.buf';
    $work = cache_dir() . '/views.work';
    $lock = @fopen(cache_dir() . '/views.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return;
    }
    try {
        // ملف متبقٍّ من محاولة فاشلة يُعالج أولاً
        if (!is_file($work) && !@rename($buf, $work)) {
            return;
        }
        $fh = fopen($work, 'r');
        if (!$fh) {
            return;
        }
        flock($fh, LOCK_SH); // ينتظر أي كتابة ما زالت جارية
        $counts = [];
        while (($line = fgets($fh)) !== false) {
            if (preg_match('~^(\d{4}-\d\d-\d\d) (\d+)$~', trim($line), $m)) {
                $counts[$m[1]][(int)$m[2]] = ($counts[$m[1]][(int)$m[2]] ?? 0) + 1;
            }
        }
        fclose($fh);
        $conflict = static fn(string $keys): string => db_driver() === 'sqlite'
            ? "ON CONFLICT($keys) DO UPDATE SET views = views + " : 'ON DUPLICATE KEY UPDATE views = views + ';
        db()->beginTransaction();
        foreach ($counts as $date => $items) {
            foreach ($items as $id => $c) {
                dbq('UPDATE news SET views = views + ? WHERE id = ?', [$c, $id]);
                dbq('INSERT INTO news_views_daily (stat_date, news_id, views) VALUES (?, ?, ?) ' . $conflict('stat_date, news_id') . (int)$c, [$date, $id, $c]);
            }
            $sum = array_sum($items);
            dbq('INSERT INTO daily_stats (stat_date, views) VALUES (?, ?) ' . $conflict('stat_date') . (int)$sum, [$date, $sum]);
        }
        db()->commit();
        @unlink($work);
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        error_log('views_buffer_flush: ' . $e->getMessage());
    } finally {
        fclose($lock);
    }
}

function track_daily_view(int $newsId = 0): void
{
    try {
        $d = date('Y-m-d');
        if ($newsId > 0 && (int)setting('schema_version', '1') >= 12) {
            try {
                if (db_driver() === 'sqlite') {
                    dbq('INSERT INTO news_views_daily (stat_date, news_id, views) VALUES (?, ?, 1) ON CONFLICT(stat_date, news_id) DO UPDATE SET views = views + 1', [$d, $newsId]);
                } else {
                    dbq('INSERT INTO news_views_daily (stat_date, news_id, views) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE views = views + 1', [$d, $newsId]);
                }
                if (random_int(1, 200) === 1) {
                    db_delete('news_views_daily', 'stat_date < ?', [date('Y-m-d', strtotime('-60 day'))]);
                }
            } catch (Throwable $e) {
            }
        }
        if (db_driver() === 'sqlite') {
            dbq('INSERT INTO daily_stats (stat_date, views) VALUES (?, 1) ON CONFLICT(stat_date) DO UPDATE SET views = views + 1', [$d]);
        } else {
            dbq('INSERT INTO daily_stats (stat_date, views) VALUES (?, 1) ON DUPLICATE KEY UPDATE views = views + 1', [$d]);
        }
    } catch (Throwable $e) {
    }
}

function related_news(array $n, int $limit = 3): array
{
    $rel = [];
    $id = (int)$n['id'];
    $tags = db_all('SELECT tag_id FROM news_tags WHERE news_id = ?', [$id]);
    if ($tags) {
        $tids = array_map('intval', array_column($tags, 'tag_id'));
        $ph = in_placeholders($tids);
        $rel = db_all(
            news_list_sql() . " WHERE n.status = 'published' AND n.published_at <= ? AND n.id <> ? AND EXISTS (SELECT 1 FROM news_tags nt WHERE nt.news_id = n.id AND nt.tag_id IN ({$ph})) ORDER BY n.published_at DESC LIMIT " . $limit,
            array_merge([now(), $id], $tids)
        );
    }
    if (count($rel) < $limit && !empty($n['category_id'])) {
        $ex = array_merge([$id], array_column($rel, 'id'));
        $rel = array_merge($rel, public_news(['category_id' => $n['category_id'], 'exclude' => $ex, 'limit' => $limit - count($rel)]));
    }
    if (count($rel) < $limit) {
        $ex = array_merge([$id], array_column($rel, 'id'));
        $rel = array_merge($rel, public_news(['exclude' => $ex, 'limit' => $limit - count($rel)]));
    }
    return $rel;
}

function latest_photos(int $n = 8): array
{
    return db_all('SELECT * FROM media WHERE is_cover = 0 ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $n));
}

function albums_with_counts(): array
{
    return db_all(
        'SELECT a.*,
                (SELECT COUNT(*) FROM media m WHERE m.album_id = a.id AND m.is_cover = 0) AS photos_count,
                (SELECT COALESCE(
                    (SELECT m2.thumb_path FROM media m2 WHERE m2.id = a.cover_media_id),
                    (SELECT m3.thumb_path FROM media m3 WHERE m3.album_id = a.id ORDER BY m3.id DESC LIMIT 1))
                ) AS cover_thumb
         FROM albums a ORDER BY a.sort_order ASC, a.id DESC'
    );
}

function video_albums_with_counts(bool $publicOnly = false): array
{
    $albums = db_all('SELECT * FROM video_albums ORDER BY sort_order ASC, id DESC');
    if (!$albums) {
        return [];
    }
    $cond = $publicOnly ? "album_id IS NOT NULL AND status = 'published' AND published_at <= ?" : 'album_id IS NOT NULL';
    $videos = db_all("SELECT id, album_id, source, external_id, thumb_path FROM videos WHERE {$cond} ORDER BY id DESC", $publicOnly ? [now()] : []);
    $counts = [];
    $covers = [];
    foreach ($videos as $v) {
        $aid = (int)$v['album_id'];
        $counts[$aid] = ($counts[$aid] ?? 0) + 1;
        if (!isset($covers[$aid])) {
            $covers[$aid] = video_thumb_url($v);
        }
    }
    foreach ($albums as &$a) {
        $aid = (int)$a['id'];
        $a['videos_count'] = $counts[$aid] ?? 0;
        $a['cover_url'] = !empty($a['cover_thumb']) ? upload_url($a['cover_thumb']) : ($covers[$aid] ?? '');
    }
    unset($a);
    return $albums;
}

function latest_videos(int $n = 4, array $exclude = []): array
{
    if (!module_on('videos')) {
        return [];
    }
    $w = "status = 'published' AND published_at <= ?";
    $p = [now()];
    if ($exclude) {
        $w .= ' AND id NOT IN (' . in_placeholders($exclude) . ')';
        array_push($p, ...array_map('intval', $exclude));
    }
    return db_all("SELECT * FROM videos WHERE {$w} ORDER BY published_at DESC, id DESC LIMIT " . max(1, $n), $p);
}

function video_thumb_url(array $v): string
{
    if (!empty($v['thumb_path'])) {
        return upload_url($v['thumb_path']);
    }
    if (($v['source'] ?? '') === 'youtube' && !empty($v['external_id'])) {
        return 'https://img.youtube.com/vi/' . rawurlencode((string)$v['external_id']) . '/hqdefault.jpg';
    }
    if (($v['source'] ?? '') === 'dailymotion' && !empty($v['external_id'])) {
        return 'https://www.dailymotion.com/thumbnail/video/' . rawurlencode((string)$v['external_id']);
    }
    return '';
}

function video_embed_html(array $v): string
{
    $src = $v['source'] ?? '';
    if ($src === 'youtube' && !empty($v['external_id'])) {
        return '<iframe src="https://www.youtube-nocookie.com/embed/' . e($v['external_id']) . '?rel=0" title="' . e($v['title']) . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
    }
    if ($src === 'vimeo' && !empty($v['external_id'])) {
        return '<iframe src="https://player.vimeo.com/video/' . e($v['external_id']) . '" title="' . e($v['title']) . '" loading="lazy" allowfullscreen></iframe>';
    }
    if ($src === 'dailymotion' && !empty($v['external_id'])) {
        return '<iframe src="https://www.dailymotion.com/embed/video/' . e($v['external_id']) . '" title="' . e($v['title']) . '" loading="lazy" allowfullscreen allow="autoplay; fullscreen; picture-in-picture"></iframe>';
    }
    if ($src === 'streamable' && !empty($v['external_id'])) {
        return '<iframe src="https://streamable.com/e/' . e($v['external_id']) . '" title="' . e($v['title']) . '" loading="lazy" allowfullscreen></iframe>';
    }
    if ($src === 'gdrive' && !empty($v['external_id'])) {
        return '<iframe src="https://drive.google.com/file/d/' . e($v['external_id']) . '/preview" title="' . e($v['title']) . '" loading="lazy" allowfullscreen></iframe>';
    }
    if ($src === 'okru' && !empty($v['external_id'])) {
        return '<iframe src="https://ok.ru/videoembed/' . e($v['external_id']) . '" title="' . e($v['title']) . '" loading="lazy" allowfullscreen></iframe>';
    }
    if ($src === 'vk' && !empty($v['external_id']) && strpos((string)$v['external_id'], '_') !== false) {
        [$oid, $vid] = explode('_', (string)$v['external_id'], 2);
        return '<iframe src="https://vk.com/video_ext.php?oid=' . e($oid) . '&amp;id=' . e($vid) . '" title="' . e($v['title']) . '" loading="lazy" allowfullscreen></iframe>';
    }
    if ($src === 'url' && !empty($v['external_url'])) {
        $poster = video_thumb_url($v);
        return '<video controls preload="metadata" playsinline' . ($poster ? ' poster="' . e($poster) . '"' : '') . '><source src="' . e((string)$v['external_url']) . '"></video>';
    }
    if ($src === 'file' && !empty($v['file_path'])) {
        $poster = video_thumb_url($v);
        return '<video controls preload="metadata" playsinline' . ($poster ? ' poster="' . e($poster) . '"' : '') . '><source src="' . e(upload_url($v['file_path'])) . '"></video>';
    }
    return '';
}

/** للجوال: يختار المتصفح النسخة المصغّرة (640) بدل الأصلية على الشاشات الصغيرة */
const COVER_SIZES = '(max-width:760px) 100vw, 900px';

/** srcset للنسخ الموجودة فعلاً على القرص من امتداد معيّن */
function variant_srcset(string $rel, int $fullW, string $ext): array
{
    if ($rel === '' || strncmp($rel, 'r2:', 3) === 0) {
        return [];
    }
    $info = pathinfo($rel);
    $set = [];
    foreach (array_unique([400, 800, 1200, $fullW]) as $w) {
        $v = $info['dirname'] . '/' . $info['filename'] . '_w' . $w . '.' . $ext;
        if ($w > 0 && $w <= $fullW && is_file(uploads_dir() . '/' . $v)) {
            $set[$w] = str_replace([' ', ','], ['%20', '%2C'], upload_url($v)) . ' ' . $w . 'w';
        }
    }
    return $set;
}

function cover_srcset(array $row): string
{
    $full = (string)($row['cover_path'] ?? '');
    $thumb = (string)($row['cover_thumb'] ?? '');
    $w = (int)($row['cover_w'] ?? 0);
    if ($full === '' || $thumb === '' || $full === $thumb || $w <= 640) {
        return '';
    }
    $enc = static fn(string $u): string => str_replace([' ', ','], ['%20', '%2C'], $u);
    $set = variant_srcset($full, $w, (string)pathinfo($full, PATHINFO_EXTENSION));
    $set += [640 => $enc(upload_url($thumb)) . ' 640w', $w => $enc(upload_url($full)) . ' ' . $w . 'w'];
    ksort($set);
    return implode(', ', $set);
}

function cover_img(array $row, string $size = 'thumb', string $alt = '', string $class = '', bool $eager = false): string
{
    $rel = $size === 'full' ? ($row['cover_path'] ?? null) : ($row['cover_thumb'] ?? null);
    if ($rel) {
        $dim = '';
        if ($size === 'full' && !empty($row['cover_w']) && !empty($row['cover_h'])) {
            $dim = ' width="' . (int)$row['cover_w'] . '" height="' . (int)$row['cover_h'] . '"';
        }
        $load = $eager ? 'loading="eager" fetchpriority="high" decoding="sync"' : 'loading="lazy" decoding="async"';
        $set = $size === 'full' ? cover_srcset($row) : '';
        $set = $set !== '' ? ' srcset="' . e($set) . '" sizes="' . COVER_SIZES . '"' : '';
        $tag = '<img class="' . e($class) . '" src="' . e(upload_url($rel)) . '"' . $set . ' alt="' . e($alt) . '" ' . $load . $dim . '>';
        $avif = $size === 'full' ? variant_srcset((string)$rel, (int)($row['cover_w'] ?? 0), 'avif') : [];
        return $avif ? '<picture><source type="image/avif" srcset="' . e(implode(', ', $avif)) . '" sizes="' . COVER_SIZES . '">' . $tag . '</picture>' : $tag;
    }
    return '<span class="ph ' . e($class) . '" aria-hidden="true"></span>';
}

function cover_url(array $row, string $size = 'full'): string
{
    $rel = $size === 'full' ? ($row['cover_path'] ?? null) : ($row['cover_thumb'] ?? null);
    return $rel ? upload_url($rel) : '';
}

function social_links(): array
{
    $defs = [
        'x'         => ['إكس', 'x'],
        'instagram' => ['إنستغرام', 'instagram'],
        'youtube'   => ['يوتيوب', 'youtube'],
        'facebook'  => ['فيسبوك', 'facebook'],
        'telegram'  => ['تيليجرام', 'telegram'],
        'whatsapp'  => ['واتساب', 'whatsapp'],
        'tiktok'    => ['تيك توك', 'tiktok'],
        'snapchat'  => ['سناب شات', 'snapchat'],
        'linkedin'  => ['لينكدإن', 'linkedin'],
    ];
    $out = [];
    foreach ($defs as $k => [$label, $ic]) {
        $v = trim((string)setting('social_' . $k, ''));
        if ($v !== '' && preg_match('~^https?://~i', $v)) {
            $out[] = ['label' => $label, 'icon' => $ic, 'url' => $v];
        }
    }
    return apply_filters('social_links', $out);
}