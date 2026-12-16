<?php
declare(strict_types=1);

function category_tag(array $n): string
{
    if (empty($n['category_name'])) {
        return '';
    }
    $color = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)($n['category_color'] ?? '')) ? $n['category_color'] : '#006838';
    return '<span class="tag" style="--tag:' . e($color) . '">' . e($n['category_name']) . '</span>';
}

function news_meta(array $n, bool $views = true): string
{
    $h = '<div class="meta"><span>' . icon('clock', 14) . e(time_ago($n['published_at'])) . '</span>';
    if ($views) {
        $h .= '<span>' . icon('eye', 14) . e(format_num($n['views'])) . '</span>';
    }
    return $h . '</div>';
}

function news_card(array $n, string $class = ''): string
{
    return '<article class="card-news ' . e($class) . '">'
        . '<a class="card-news-media" href="' . e(news_url($n)) . '" tabindex="-1" aria-hidden="true">'
        . cover_img($n, 'thumb', $n['title']) . category_tag($n) . '</a>'
        . '<div class="card-news-body">'
        . '<h3><a href="' . e(news_url($n)) . '">' . e($n['title']) . '</a></h3>'
        . '<p class="excerpt">' . e(str_limit((string)($n['summary'] ?: $n['body']), 130)) . '</p>'
        . news_meta($n)
        . '</div></article>';
}

function news_overlay(array $n, string $class = '', string $size = 'thumb', bool $eager = false): string
{
    return '<article class="card-overlay ' . e($class) . '">'
        . '<a class="card-overlay-link" href="' . e(news_url($n)) . '">'
        . cover_img($n, $size, $n['title'], '', $eager)
        . '<span class="card-overlay-shade"></span>'
        . '<span class="card-overlay-body">' . category_tag($n)
        . '<h3>' . e($n['title']) . '</h3>'
        . '<span class="meta">' . icon('clock', 14) . e(time_ago($n['published_at'])) . '</span>'
        . '</span></a></article>';
}

function news_row(array $n, ?int $rank = null): string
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
    return '<a class="photo ' . e($class) . '" href="' . e(upload_url($m['path'])) . '" data-lightbox="gallery" data-caption="' . e($cap) . '">'
        . '<img src="' . e(upload_url($m['thumb_path'])) . '" alt="' . e($m['alt'] ?: $m['title']) . '" loading="lazy" decoding="async">'
        . '<span class="photo-zoom">' . icon('maximize', 20) . '</span></a>';
}

function ad_slot(string $key, string $class = ''): string
{
    if (setting('ads_enabled') !== '1') {
        return '';
    }
    $code = trim((string)setting('ad_' . $key, ''));
    if ($code === '') {
        return '';
    }
    return '<div class="ad-slot ' . e($class) . '" aria-label="إعلان">' . $code . '</div>';
}

function author_card(array $n): string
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

function cached_next_match(): ?array
{
    if (setting('matches_enabled', '0') !== '1') {
        return null;
    }
    $f = APP_ROOT . '/cache/goal_api_schedule.json';
    if (!is_file($f)) {
        return null;
    }
    $data = json_decode((string)@file_get_contents($f), true);
    foreach (($data['matches'] ?? []) as $m) {
        if (($m['bucket'] ?? '') === 'upcoming') {
            return $m;
        }
    }
    return null;
}

function next_match_widget(): string
{
    $m = cached_next_match();
    if (!$m) {
        return '';
    }
    $hLogo = !empty($m['home_logo']) ? '<img src="' . e($m['home_logo']) . '" alt="" loading="lazy" width="28" height="28">' : '<span>' . e(mb_substr((string)$m['home_name'], 0, 2)) . '</span>';
    $aLogo = !empty($m['away_logo']) ? '<img src="' . e($m['away_logo']) . '" alt="" loading="lazy" width="28" height="28">' : '<span>' . e(mb_substr((string)$m['away_name'], 0, 2)) . '</span>';
    return '<div class="widget mini-next-widget">'
        . '<div class="mini-next-head"><span>' . icon('bolt', 15) . ' المباراة القادمة</span><small>' . e($m['league']) . '</small></div>'
        . '<div class="mini-next-teams">'
        . '<div class="mini-nt"><span class="mini-nc">' . $hLogo . '</span><b>' . e($m['home_name']) . '</b></div>'
        . '<span class="mini-vs">VS</span>'
        . '<div class="mini-nt"><span class="mini-nc">' . $aLogo . '</span><b>' . e($m['away_name']) . '</b></div>'
        . '</div>'
        . '<div class="mini-next-foot"><span>' . icon('calendar', 14) . ' ' . e($m['date_ar']) . ' · ' . e($m['time_ar']) . '</span>'
        . '<a href="' . e(url('#matches-center')) . '">التفاصيل ' . icon('chevron-left', 13) . '</a></div>'
        . '</div>';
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
    require APP_ROOT . '/includes/partials/front_header.php';
    echo '<div class="container page-pad"><div class="notfound"><div class="notfound-code">404</div><h1>عذراً، لم نجد ما تبحث عنه</h1><p>'
        . e($msg) . '</p><a class="btn btn-primary" href="' . e(url('')) . '">العودة للرئيسية</a></div></div>';
    require APP_ROOT . '/includes/partials/front_footer.php';
    exit;
}