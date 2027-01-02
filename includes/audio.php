<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/audio.php
 *  Description : دوال مكتبة الصوتيات: الرفع والفحص الأمني والاستعلامات والمشغّل
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ---------- الروابط ---------- */
function audio_url(array $a): string
{
    return url('audio.php?id=' . (int)$a['id']);
}

function audio_album_url(array $a): string
{
    return extra_url('audios/' . (int)$a['id'], 'audios.php?album=' . (int)$a['id']);
}

/* ---------- الرفع ---------- */
function save_uploaded_audio(array $f): array
{
    assert_uploaded($f);
    $max = max(1, (int)setting('max_audio_mb', 50)) * 1048576;
    if ((int)$f['size'] > $max) {
        throw new RuntimeException('حجم الملف الصوتي يتجاوز الحد المسموح (' . format_bytes($max) . ').');
    }
    $tmp = (string)$f['tmp_name'];
    $origName = (string)($f['name'] ?? '');
    $ext = strtolower((string)pathinfo($origName, PATHINFO_EXTENSION));
    $types = [
        'mp3' => ['audio/mpeg', ['audio/mpeg', 'audio/mp3']],
        'm4a' => ['audio/mp4', ['audio/mp4', 'audio/x-m4a', 'video/mp4']],
        'aac' => ['audio/aac', ['audio/aac', 'audio/x-aac', 'audio/x-hx-aac-adts']],
        'ogg' => ['audio/ogg', ['audio/ogg', 'application/ogg', 'audio/x-ogg']],
        'oga' => ['audio/ogg', ['audio/ogg', 'application/ogg']],
        'wav' => ['audio/wav', ['audio/wav', 'audio/x-wav', 'audio/vnd.wave']],
    ];
    if (!isset($types[$ext])) {
        throw new RuntimeException('صيغة الصوت غير مدعومة. المسموح: MP3 و M4A و AAC و OGG و WAV.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
    $ok = in_array($mime, $types[$ext][1], true);
    // بعض ملفات MP3 يصنّفها finfo كبيانات عامة: نتحقق من ترويستها يدوياً
    if (!$ok && $ext === 'mp3' && $mime === 'application/octet-stream') {
        $head = (string)file_get_contents($tmp, false, null, 0, 3);
        $ok = $head === 'ID3' || (strlen($head) >= 2 && $head[0] === "\xFF" && (ord($head[1]) & 0xE0) === 0xE0 && (ord($head[1]) & 0x06) !== 0);
    }
    if (!$ok) {
        throw new RuntimeException('محتوى الملف لا يطابق صيغة صوتية مدعومة.');
    }

    // فحص أمني شامل للملف الصوتي (البصمة الثنائية + حقن الشيفرات + ClamAV)
    if (function_exists('scan_uploaded_media')) {
        scan_uploaded_media($tmp, 'audio', $types[$ext][0], $origName);
    }

    $sub = 'audio/' . date('Y') . '/' . date('m');
    ensure_dir(uploads_dir() . '/' . $sub);
    $rel = $sub . '/' . random_name() . '.' . $ext;
    $dest = uploads_dir() . '/' . $rel;
    $moved = is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : @copy($tmp, $dest);
    if (!$moved) {
        throw new RuntimeException('تعذّر حفظ الملف الصوتي على السيرفر.');
    }
    @chmod($dest, 0644);
    $size = (int)filesize($dest);
    return ['path' => r2_offload($rel, $types[$ext][0]), 'size' => $size, 'mime' => $types[$ext][0]];
}

/** يقبل رابط ساوند كلاود أو رابطاً مباشراً لملف صوتي. يعيد [المصدر، الرابط] أو null. */
function parse_audio_url(string $url): ?array
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\x00-\x20\x7f"\'<>]/', $url) || !preg_match('~^https?://~i', $url)) {
        return null;
    }
    if (preg_match('~^https://(www\.|m\.|on\.)?soundcloud\.com/[^/?#]+/[^?#]+~i', $url)) {
        return ['soundcloud', $url];
    }
    if (preg_match('~\.(mp3|m4a|aac|ogg|oga|wav)$~i', (string)parse_url($url, PHP_URL_PATH))) {
        return ['url', $url];
    }
    return null;
}

/* ---------- الاستعلامات ---------- */
function latest_audios(int $n = 4, array $exclude = []): array
{
    if (!module_on('audios')) {
        return [];
    }
    if ((int)setting('schema_version', '1') < 16) {
        return [];
    }
    $w = "a.status = 'published' AND a.published_at <= ?";
    $p = [now()];
    if ($exclude) {
        $w .= ' AND a.id NOT IN (' . in_placeholders($exclude) . ')';
        array_push($p, ...array_map('intval', $exclude));
    }
    return db_all(audio_select_sql() . " WHERE {$w} ORDER BY a.published_at DESC, a.id DESC LIMIT " . max(1, $n), $p);
}

/** استعلام الصوتيات مع اسم الألبوم وغلافه (يُستخدم غلافه عندما لا يكون للملف غلاف). */
function audio_select_sql(): string
{
    return 'SELECT a.*, al.name AS album_name, al.cover_thumb AS album_cover FROM audios a LEFT JOIN audio_albums al ON al.id = a.album_id';
}

function audio_albums_with_counts(bool $publicOnly = false): array
{
    $albums = db_all('SELECT * FROM audio_albums ORDER BY sort_order ASC, id DESC');
    if (!$albums) {
        return [];
    }
    $cond = $publicOnly ? "album_id IS NOT NULL AND status = 'published' AND published_at <= ?" : 'album_id IS NOT NULL';
    $rows = db_all("SELECT album_id, thumb_path FROM audios WHERE {$cond} ORDER BY id DESC", $publicOnly ? [now()] : []);
    $counts = [];
    $covers = [];
    foreach ($rows as $r) {
        $aid = (int)$r['album_id'];
        $counts[$aid] = ($counts[$aid] ?? 0) + 1;
        if (!isset($covers[$aid]) && !empty($r['thumb_path'])) {
            $covers[$aid] = upload_url($r['thumb_path']);
        }
    }
    foreach ($albums as &$a) {
        $aid = (int)$a['id'];
        $a['audios_count'] = $counts[$aid] ?? 0;
        $a['cover_url'] = !empty($a['cover_thumb']) ? upload_url($a['cover_thumb']) : ($covers[$aid] ?? '');
    }
    unset($a);
    return $albums;
}

/* ---------- العرض ---------- */
function audio_cover_url(array $a): string
{
    if (!empty($a['thumb_path'])) {
        return upload_url($a['thumb_path']);
    }
    return !empty($a['album_cover']) ? upload_url($a['album_cover']) : '';
}

/** رابط التشغيل المباشر (فارغ لساوند كلاود). */
function audio_src(array $a): string
{
    if (($a['source'] ?? '') === 'file' && !empty($a['file_path'])) {
        return upload_url($a['file_path']);
    }
    return ($a['source'] ?? '') === 'url' ? (string)($a['external_url'] ?? '') : '';
}

function audio_art_html(string $cover, string $alt = ''): string
{
    return $cover !== ''
        ? '<img src="' . e($cover) . '" alt="' . e($alt) . '" loading="lazy" decoding="async">'
        : '<span class="audio-ph" aria-hidden="true">' . icon('music', 38) . '</span>';
}

function audio_player_html(array $a): string
{
    if (($a['source'] ?? '') === 'soundcloud' && !empty($a['external_url'])) {
        $src = 'https://w.soundcloud.com/player/?url=' . rawurlencode((string)$a['external_url']) . '&show_comments=false';
        return '<div class="audio-embed"><iframe src="' . e($src) . '" title="' . e($a['title']) . '" loading="lazy" allow="autoplay"></iframe></div>';
    }
    $src = audio_src($a);
    if ($src === '') {
        return '';
    }
    return '<div class="audio-player"><div class="audio-art">' . audio_art_html(audio_cover_url($a), (string)$a['title']) . '</div>'
        . '<div class="audio-main"><strong>' . e($a['title']) . '</strong>'
        . (!empty($a['album_name']) ? '<small>' . e($a['album_name']) . '</small>' : '')
        . '<audio controls preload="metadata" src="' . e($src) . '"></audio></div></div>';
}

/** قائمة تشغيل: مشغّل واحد وتحته المقاطع، وينتقل تلقائياً للتالي. */
function audio_playlist_html(array $items): string
{
    $first = null;
    foreach ($items as $it) {
        if (audio_src($it) !== '') {
            $first = $it;
            break;
        }
    }
    $h = '<div class="audio-playlist" data-playlist>';
    if ($first) {
        $h .= '<div class="audio-player"><div class="audio-art" data-pl-art>' . audio_art_html(audio_cover_url($first), (string)$first['title']) . '</div>'
            . '<div class="audio-main"><strong data-pl-title>' . e($first['title']) . '</strong>'
            . '<audio controls preload="metadata" data-pl-audio src="' . e(audio_src($first)) . '"></audio></div></div>';
    }
    $h .= '<ol class="audio-tracks">';
    foreach ($items as $it) {
        $src = audio_src($it);
        $cover = audio_cover_url($it);
        $h .= '<li class="audio-track' . ($first && $it['id'] === $first['id'] ? ' is-on' : '') . '">'
            . ($src !== ''
                ? '<button type="button" class="audio-track-play" data-src="' . e($src) . '" data-title="' . e($it['title']) . '" data-cover="' . e($cover) . '" aria-label="تشغيل ' . e($it['title']) . '">' . icon('play', 18) . '</button>'
                : '<a class="audio-track-play" href="' . e(audio_url($it)) . '" aria-label="فتح ' . e($it['title']) . '">' . icon('external', 16) . '</a>')
            . '<span class="audio-track-art">' . audio_art_html($cover) . '</span>'
            . '<a class="audio-track-title" href="' . e(audio_url($it)) . '">' . e($it['title']) . '</a>'
            . (!empty($it['duration']) ? '<em>' . e($it['duration']) . '</em>' : '')
            . '</li>';
    }
    return $h . '</ol></div>';
}

function audio_card(array $a): string
{
    $html = '<article class="card-audio">'
        . '<a class="card-audio-media" href="' . e(audio_url($a)) . '">' . audio_art_html(audio_cover_url($a), (string)$a['title'])
        . '<span class="play">' . icon('play', 24) . '</span>'
        . (!empty($a['duration']) ? '<span class="dur">' . e($a['duration']) . '</span>' : '')
        . '</a><h3><a href="' . e(audio_url($a)) . '">' . e($a['title']) . '</a></h3>'
        . '<div class="meta"><span>' . icon('clock', 14) . e(time_ago($a['published_at'] ?: $a['created_at'])) . '</span><span>' . icon('eye', 14) . e(format_num($a['views'])) . '</span></div></article>';
    return apply_filters('html_audio_card', $html, $a);
}