<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/view.php
 *  Description : مكوّنات العرض (بطاقات الأخبار، الإعلانات…)
 *  Version     : 1.8.5 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/**
 * هل الوضع الليلي مسموح؟ scope: site (الموقع العام وصفحات الدخول) | panel (لوحات التحكم).
 * أي قيمة أخرى (مثل التنصيب) تبقى مفعّلة دائماً.
 */
function night_mode_enabled(string $scope = 'site'): bool
{
    $key = ['site' => 'night_mode_site', 'panel' => 'night_mode_panel'][$scope] ?? null;
    if ($key === null) {
        return true;
    }
    try {
        return setting($key, '1') !== '0';
    } catch (Throwable $e) {
        return true;
    }
}

/* ---------- الشعار وخيارات الهيدر ---------- */

/** القيم المسموحة لكل خيار (الأولى هي الافتراضية). */
function logo_choices(): array
{
    return [
        'logo_display'  => ['both', 'logo', 'text'],
        'logo_size'     => ['md', 'sm', 'lg', 'xl'],
        'logo_backdrop' => ['none', 'card', 'glass'],
        'header_theme'  => ['green', 'light', 'dark'],
        'header_layout' => ['row', 'center'],
    ];
}

function logo_opt(string $key): string
{
    $allowed = logo_choices()[$key] ?? [''];
    $v = (string)setting($key, $allowed[0]);
    return in_array($v, $allowed, true) ? $v : $allowed[0];
}

/** ارتفاع الشعار بالبكسل حسب «حجم الشعار»: صغير 42 · متوسط 54 · كبير 66 · كبير جداً 78. */
function logo_height(): int
{
    return ['sm' => 42, 'md' => 54, 'lg' => 66, 'xl' => 78][logo_opt('logo_size')];
}

/** يحوّل قيمة محفوظة (رابط كامل / مسار نسبي / r2:) إلى رابط صالح للعرض. */
function logo_src(string $v): string
{
    $v = trim($v);
    if ($v === '') {
        return '';
    }
    if (preg_match('~^https?://~i', $v)) {
        return $v;
    }
    if (strncmp($v, 'r2:', 3) === 0) {
        return upload_url($v);
    }
    return url($v);
}

/**
 * وسم صورة الشعار فقط (دون غلاف).
 * $ctx: header (فاتح/غامق حسب نمط الهيدر والوضع الليلي بلا وميض) | footer | panel (خلفيات داكنة دائماً).
 */
function site_logo_html(int $size = 44, string $ctx = 'header'): string
{
    $main = logo_src((string)setting('site_logo', ''));
    $alt  = logo_src((string)setting('site_logo_dark', ''));
    if ($main === '' && $alt === '') {
        return brand_crest_svg($size);
    }
    $name = e((string)setting('site_name'));
    $attr = $ctx === 'header' ? ' decoding="sync" fetchpriority="high"' : ' loading="lazy" decoding="async"';
    $img = static fn(string $src, string $cls): string => '<img class="brand-logo-img ' . $cls . '" src="' . e($src) . '" alt="' . $name . '"' . $attr . '>';

    if ($main === '') {
        $main = $alt;
    }
    $card = logo_opt('logo_backdrop') === 'card'; // البطاقة البيضاء تتطلب الشعار الداكن/الملوّن دائماً
    if ($alt === '' || $card) {
        return $img($main, 'logo-main');
    }
    if ($ctx !== 'header') {
        return $img($alt, 'logo-alt-only'); // الذيل واللوحة داكنان دائماً
    }
    return '<span class="logo-pair">' . $img($main, 'logo-main') . $img($alt, 'logo-alt') . '</span>';
}

/**
 * غلاف الشعار الكامل (يحمل الحجم والخلفية) لاستعماله في الهيدر والذيل ولوحة التحكم.
 * $ctx: header | footer | panel
 */
function site_logo_wrap(string $ctx = 'header'): string
{
    if (logo_opt('logo_display') === 'text') {
        return '';
    }
    $h = logo_height();
    if ($ctx === 'footer') {
        $h = min(64, (int)round($h * 0.85));
    } elseif ($ctx === 'panel') {
        $h = max(34, min(52, (int)round($h * 0.7)));
    }
    $hm = max(34, (int)round($h * 0.78));
    $bd = logo_opt('logo_backdrop');
    $cls = 'brand-crest' . ($bd !== 'none' ? ' bd-' . $bd : '');
    return '<span class="' . $cls . '" style="--logo-h:' . $h . 'px;--logo-h-m:' . $hm . 'px">' . site_logo_html($h, $ctx) . '</span>';
}

/** صنف يجعل اسم الموقع مقروءاً للقارئات الشاشة فقط عند وضع «الشعار فقط». */
function brand_text_class(): string
{
    return logo_opt('logo_display') === 'logo' ? 'brand-text sr-only' : 'brand-text';
}

function hex_mix(string $hex, string $targetHex, float $weight): string
{
    $hex = ltrim($hex, '#');
    $targetHex = ltrim($targetHex, '#');
    if (strlen($hex) !== 6 || strlen($targetHex) !== 6) {
        return '#' . $hex;
    }
    $r1 = hexdec(substr($hex, 0, 2));
    $g1 = hexdec(substr($hex, 2, 2));
    $b1 = hexdec(substr($hex, 4, 2));
    $r2 = hexdec(substr($targetHex, 0, 2));
    $g2 = hexdec(substr($targetHex, 2, 2));
    $b2 = hexdec(substr($targetHex, 4, 2));

    $r = (int)round($r1 * (1 - $weight) + $r2 * $weight);
    $g = (int)round($g1 * (1 - $weight) + $g2 * $weight);
    $b = (int)round($b1 * (1 - $weight) + $b2 * $weight);
    return sprintf('#%02x%02x%02x', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
}

function theme_custom_head(): string
{
    $out = '';
    $prim = (string)setting('primary_color', '#006838');
    $acc  = (string)setting('accent_color', '#c8a24a');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $prim)) {
        $prim = '#006838';
    }
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $acc)) {
        $acc = '#c8a24a';
    }

    if (strcasecmp($prim, '#006838') !== 0 || strcasecmp($acc, '#c8a24a') !== 0) {
        $r = hexdec(substr($prim, 1, 2));
        $g = hexdec(substr($prim, 3, 2));
        $b = hexdec(substr($prim, 5, 2));
        $out .= '<style>:root{'
            . '--g-600:' . $prim . ';--accent:' . $prim . ';'
            . '--g-500:' . hex_mix($prim, '#ffffff', 0.16) . ';'
            . '--g-700:' . hex_mix($prim, '#000000', 0.18) . ';'
            . '--g-800:' . hex_mix($prim, '#000000', 0.35) . ';'
            . '--g-900:' . hex_mix($prim, '#000000', 0.54) . ';'
            . '--g-950:' . hex_mix($prim, '#000000', 0.72) . ';'
            . '--g-100:' . hex_mix($prim, '#ffffff', 0.86) . ';'
            . '--g-50:' . hex_mix($prim, '#ffffff', 0.94) . ';'
            . '--gold:' . $acc . ';'
            . '--gold-light:' . hex_mix($acc, '#ffffff', 0.36) . ';'
            . '--gold-dark:' . hex_mix($acc, '#000000', 0.25) . ';'
            . '}'
            . '[data-theme="dark"]{--g-50:rgba(' . $r . ',' . $g . ',' . $b . ',.14);--g-100:rgba(' . $r . ',' . $g . ',' . $b . ',.24);}'
            . "</style>\n";
    }

    if (is_file(APP_ROOT . '/assets/css/custom.css')) {
        $out .= '<link rel="stylesheet" href="' . e(asset('css/custom.css')) . '">' . "\n";
    }
    // أصول العميل والإضافات (custom/) تأتي أخيراً فتتغلّب على ما قبلها
    return $out . ext_head_html();
}

function category_tag(array $n): string
{
    if (empty($n['category_name'])) {
        return '';
    }
    $color = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)($n['category_color'] ?? '')) ? $n['category_color'] : '#006838';
    return '<span class="tag" style="--tag:' . e($color) . '">' . e($n['category_name']) . '</span>';
}

/** شارة «عاجل» النابضة: للأخبار المعلَّمة عاجلة والمنشورة خلال آخر 3 أيام (نفس نافذة الشريط العاجل). */
function breaking_badge(array $n): string
{
    if (empty($n['is_breaking']) || empty($n['published_at']) || strtotime((string)$n['published_at']) < strtotime('-3 days')) {
        return '';
    }
    return '<span class="badge-breaking" role="status"><i aria-hidden="true"></i>عاجل</span>';
}

/**
 * بيانات BreadcrumbList المنظمة لمسار التصفح في نتائج البحث.
 * $items: [[الاسم, الرابط]، ...] بالترتيب من الرئيسية إلى الصفحة الحالية.
 */
function breadcrumb_jsonld(array $items): array
{
    $list = [];
    foreach (array_values($items) as $i => $it) {
        $name = trim((string)($it[0] ?? ''));
        if ($name === '') {
            continue;
        }
        $row = ['@type' => 'ListItem', 'position' => count($list) + 1, 'name' => $name];
        if (!empty($it[1])) {
            $row['item'] = abs_url((string)$it[1]);
        }
        $list[] = $row;
    }
    return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
}

function news_meta(array $n, bool $views = true): string
{
    $h = '<div class="meta"><span>' . icon('clock', 14) . e(time_ago($n['published_at'])) . '</span>';
    if ($views) {
        $h .= '<span>' . icon('eye', 14) . e(format_num($n['views'])) . '</span>';
    }
    return $h . '</div>';
}

function media_badges(array $n): string
{
    $h = '';
    if (!empty($n['video_id'])) { $h .= '<span title="فيديو">' . icon('video', 14) . '</span>'; }
    if (!empty($n['album_id'])) { $h .= '<span title="ألبوم صور">' . icon('image', 14) . '</span>'; }
    if (!empty($n['body_len'])) { $h .= '<span>' . max(1, (int)ceil($n['body_len'] / 1100)) . ' د قراءة</span>'; }
    return $h === '' ? '' : '<span class="media-badges">' . $h . '</span>';
}

function news_card(array $n, string $class = ''): string
{
    return apply_filters('html_news_card', news_card_core($n, $class), $n, $class);
}

function news_card_core(array $n, string $class = ''): string
{
    return '<article class="card-news ' . e($class) . '">'
        . '<a class="card-news-media" href="' . e(news_url($n)) . '" tabindex="-1" aria-hidden="true">'
        . cover_img($n, 'thumb', $n['title']) . category_tag($n) . breaking_badge($n) . media_badges($n) . '</a>'
        . '<button type="button" class="card-save" data-save="' . (int)$n['id'] . '" aria-pressed="false" aria-label="حفظ للقراءة لاحقاً" title="حفظ للقراءة لاحقاً">' . icon('bookmark', 16) . '</button>'
        . '<div class="card-news-body">'
        . '<h3><a href="' . e(news_url($n)) . '">' . e($n['title']) . '</a></h3>'
        . '<p class="excerpt">' . e(str_limit((string)($n['summary'] ?: $n['body']), 130)) . '</p>'
        . news_meta($n)
        . '</div></article>';
}

function news_overlay(array $n, string $class = '', string $size = 'thumb', bool $eager = false): string
{
    return apply_filters('html_news_overlay', news_overlay_core($n, $class, $size, $eager), $n, $class);
}

function news_overlay_core(array $n, string $class = '', string $size = 'thumb', bool $eager = false): string
{
    return '<article class="card-overlay ' . e($class) . '">'
        . '<a class="card-overlay-link" href="' . e(news_url($n)) . '">'
        . cover_img($n, $size, $n['title'], '', $eager)
        . '<span class="card-overlay-shade"></span>'
        . '<span class="card-overlay-body">' . category_tag($n) . breaking_badge($n)
        . '<h3>' . e($n['title']) . '</h3>'
        . (str_contains($class, 'is-main') && !empty($n['summary']) ? '<span class="hero-sum">' . e(str_limit((string)$n['summary'], 140)) . '</span>' : '')
        . '<span class="meta">' . icon('clock', 14) . e(time_ago($n['published_at'])) . '</span>'
        . '</span></a></article>';
}

function news_row(array $n, ?int $rank = null): string
{
    return apply_filters('html_news_row', news_row_core($n, $rank), $n, $rank);
}

function news_row_core(array $n, ?int $rank = null): string
{
    return '<article class="row-news">'
        . ($rank !== null ? '<span class="rank">' . $rank . '</span>' : '')
        . '<a class="row-news-media" href="' . e(news_url($n)) . '" tabindex="-1" aria-hidden="true">' . cover_img($n, 'thumb', $n['title']) . '</a>'
        . '<div><h4><a href="' . e(news_url($n)) . '">' . e($n['title']) . '</a></h4>'
        . '<div class="meta"><span>' . icon('clock', 13) . e(time_ago($n['published_at'])) . '</span>'
        . ($rank !== null ? '<span>' . icon('eye', 13) . e(format_num($n['views'])) . '</span>' : '') . '</div></div></article>';
}

function section_head(string $title, ?string $link = null, string $linkText = 'عرض الكل', ?string $color = null): string
{
    $style = $color && preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) ? ' style="--accent:' . e($color) . '"' : '';
    return '<div class="section-head"' . $style . '><h2><span class="bar"></span>' . e($title) . '</h2>'
        . ($link ? '<a class="more" href="' . e($link) . '">' . e($linkText) . icon('chevron-left', 16) . '</a>' : '') . '</div>';
}

function video_card(array $v): string
{
    return apply_filters('html_video_card', video_card_core($v), $v);
}

function video_card_core(array $v): string
{
    $thumb = video_thumb_url($v);
    return '<article class="card-video">'
        . '<a class="card-video-media" href="' . e(video_url($v)) . '">'
        . ($thumb ? '<img src="' . e($thumb) . '" alt="' . e($v['title']) . '" loading="lazy" decoding="async">' : '<span class="ph" aria-hidden="true"></span>')
        . '<span class="play">' . icon('play', 26) . '</span>'
        . (!empty($v['duration']) ? '<span class="dur">' . e($v['duration']) . '</span>' : '')
        . '</a><h3><a href="' . e(video_url($v)) . '">' . e($v['title']) . '</a></h3>'
        . '<div class="meta"><span>' . icon('clock', 14) . e(time_ago($v['published_at'] ?: $v['created_at'])) . '</span><span>' . icon('eye', 14) . e(format_num($v['views'])) . '</span></div></article>';
}

function photo_tile(array $m, string $class = ''): string
{
    $cap = trim((string)($m['caption'] ?: $m['title']));
    return '<a class="photo ' . e($class) . '" href="' . e(upload_url($m['path'])) . '" data-lightbox="gallery" data-caption="' . e($cap) . '" data-page="' . e(photo_url($m)) . '">'
        . '<img src="' . e(upload_url($m['thumb_path'])) . '" alt="' . e($m['alt'] ?: $m['title']) . '" loading="lazy" decoding="async">'
        . '<span class="photo-zoom">' . icon('maximize', 20) . '</span></a>';
}

/** بطاقة صورة تفتح صفحة الصورة (للتعليق والمشاركة) بدل العارض المنبثق. */
function photo_link_tile(array $m, string $class = ''): string
{
    return '<a class="photo ' . e($class) . '" href="' . e(photo_url($m)) . '" title="' . e((string)($m['title'] ?? '')) . '">'
        . '<img src="' . e(upload_url($m['thumb_path'])) . '" alt="' . e($m['alt'] ?: $m['title']) . '" loading="lazy" decoding="async">'
        . '<span class="photo-zoom">' . icon('message', 20) . '</span></a>';
}

/** أزرار المشاركة (واتساب، إكس، تيليجرام، فيسبوك، نسخ الرابط) — نفسها للأخبار والصور والفيديو. */
function share_buttons(string $url, string $text, string $ariaLabel = 'مشاركة'): string
{
    $h = '<div class="share" aria-label="' . e($ariaLabel) . '">'
        . '<span class="share-label">' . icon('share', 16) . ' شارك</span>'
        . '<a class="share-btn" target="_blank" rel="noopener noreferrer" aria-label="واتساب" href="https://wa.me/?text=' . e(rawurlencode($text . ' ' . $url)) . '">' . icon('whatsapp', 18) . '</a>'
        . '<a class="share-btn" target="_blank" rel="noopener noreferrer" aria-label="إكس" href="https://twitter.com/intent/tweet?text=' . e(rawurlencode($text)) . '&amp;url=' . e(rawurlencode($url)) . '">' . icon('x', 18) . '</a>'
        . '<a class="share-btn" target="_blank" rel="noopener noreferrer" aria-label="تيليجرام" href="https://t.me/share/url?url=' . e(rawurlencode($url)) . '&amp;text=' . e(rawurlencode($text)) . '">' . icon('telegram', 18) . '</a>'
        . '<a class="share-btn" target="_blank" rel="noopener noreferrer" aria-label="فيسبوك" href="https://www.facebook.com/sharer/sharer.php?u=' . e(rawurlencode($url)) . '">' . icon('facebook', 18) . '</a>'
        . '<button class="share-btn" type="button" aria-label="نسخ الرابط" data-copy="' . e($url) . '">' . icon('link', 18) . '</button>'
        . '<button class="share-btn share-native" type="button" hidden aria-label="مشاركة عبر التطبيقات" data-share-url="' . e($url) . '" data-share-title="' . e($text) . '">' . icon('send', 18) . '</button>'
        . '</div>';
    return (string)apply_filters('html_share_buttons', $h, $url, $text);
}

function ad_slot(string $key, string $class = ''): string
{
    if (setting('ads_enabled') !== '1' || setting('ad_' . $key . '_on', '1') !== '1') {
        return '';
    }
    $code = trim((string)setting('ad_' . $key, ''));
    if ($code === '') {
        return '';
    }
    return apply_filters('html_ad_slot', '<div class="ad-slot ' . e($class) . '" aria-label="إعلان">' . $code . '</div>', $key, $class);
}

function author_card(array $n): string
{
    return apply_filters('html_author_card', author_card_core($n), $n);
}

function author_card_core(array $n): string
{
    if (empty($n['author_id']) || empty($n['author_name'])) {
        return '';
    }
    $u = ['id' => (int)$n['author_id'], 'name' => $n['author_name']];
    $role = $n['author_title'] ?: role_label((string)($n['author_role'] ?? 'reporter'));
    $bio = trim((string)($n['author_bio'] ?? ''));
    return '<aside class="author-box">'
        . '<span class="author-av">' . e(mb_substr((string)$n['author_name'], 0, 1)) . '</span>'
        . '<div class="author-info">'
        . '<div class="author-top"><a href="' . e(author_url($u)) . '">' . e($n['author_name']) . '</a><small>' . e($role) . '</small></div>'
        . ($bio !== '' ? '<p>' . e($bio) . '</p>' : '')
        . '<a class="author-more" href="' . e(author_url($u)) . '">عرض كل مقالات الكاتب ' . icon('chevron-left', 14) . '</a>'
        . '</div></aside>';
}

function empty_state(string $msg, string $ic = 'inbox'): string
{
    return '<div class="empty">' . icon($ic, 40) . '<p>' . e($msg) . '</p></div>';
}

function render_404(string $msg = 'الصفحة التي تبحث عنها غير موجودة أو تم نقلها.'): never
{
    http_response_code(404);
    $page_title = 'الصفحة غير موجودة';
    $nav_active = '';
    require ext_partial('front_header.php');
    echo '<div class="container page-pad"><div class="notfound"><div class="notfound-code">404</div><h1>عذراً، لم نجد ما تبحث عنه</h1><p>'
        . e($msg) . '</p><a class="btn btn-primary" href="' . e(url('')) . '">العودة للرئيسية</a></div></div>';
    require ext_partial('front_footer.php');
    exit;
}

function list_sort(): string
{
    $s = get_str('sort');
    return in_array($s, ['oldest', 'views'], true) ? $s : 'latest';
}

function sort_bar(): string
{
    $h = '<nav class="sort-bar" aria-label="ترتيب النتائج">';
    foreach (['latest' => 'الأحدث', 'views' => 'الأكثر قراءة', 'oldest' => 'الأقدم'] as $k => $label) {
        $q = array_diff_key($_GET, ['page' => 1, 'sort' => 1]) + ($k === 'latest' ? [] : ['sort' => $k]);
        $path = strtok((string)$_SERVER['REQUEST_URI'], '?');
        $h .= '<a href="' . e($path . ($q ? '?' . http_build_query($q) : '')) . '"' . (list_sort() === $k ? ' aria-current="true"' : '') . '>' . $label . '</a>';
    }
    return $h . '</nav>';
}

function avatar_html(int $uid, string $name): string
{
    $rel = 'avatars/' . $uid . '.jpg';
    $file = uploads_dir() . '/' . $rel;
    return is_file($file)
        ? '<img src="' . e(upload_url($rel) . '?v=' . filemtime($file)) . '" alt="' . e($name) . '">'
        : e(mb_substr($name, 0, 1));
}
