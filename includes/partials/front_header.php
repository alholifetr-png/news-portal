<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/partials/front_header.php
 *  Description : قالب رأس الموقع
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)
/** @var string $page_title */
// ضغط صفحات الموقع (يتجاهله PHP إن كان الضغط غير متاح أو بدأ الإرسال)
if (!headers_sent() && extension_loaded('zlib')) {
    @ini_set('zlib.output_compression', '1');
}
$siteName = (string)setting('site_name');
$title = isset($page_title) && $page_title !== '' ? $page_title . ' | ' . $siteName : $siteName . ' - ' . setting('site_tagline');
$desc = $meta_desc ?? (string)setting('site_description');
$ogType = $meta_type ?? 'website';
$ogImage = $meta_image ?? '';
if ($ogImage === '') { // لا صورة غلاف: نستعمل شعار الموقع صورةً افتراضية للمشاركة
    $ogImage = logo_src((string)setting('site_logo', '')) ?: logo_src((string)setting('site_logo_dark', ''));
    $ogIsLogo = $ogImage !== '';
}
$ogIsLogo = $ogIsLogo ?? false;
$nav_active = $nav_active ?? '';
$ticker = [];
if (setting('ticker_enabled') === '1') {
    $ticker = cache_remember('ticker_news', 60, fn() => public_news(['breaking' => 1, 'since' => date('Y-m-d H:i:s', strtotime('-3 days')), 'limit' => 8]));
}
$socials = social_links();
$osId = trim((string)setting('onesignal_app_id', ''));
$title = (string)apply_filters('page_title', $title, (string)($page_title ?? ''));
$desc = (string)apply_filters('meta_description', $desc);
$curUrl = $meta_canonical ?? (string)($_SERVER['REQUEST_URI'] ?? '');
$themeColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string)setting('primary_color', '')) ? hex_mix((string)setting('primary_color'), '#000000', 0.54) : '#01321c';
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e(str_limit($desc, 200)) ?>">
<?php if (!empty($meta_noindex)): ?><meta name="robots" content="noindex,follow"><?php endif; ?>
<meta name="theme-color" content="<?= e($themeColor) ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="icon" type="image/svg+xml" href="<?= e(url('favicon.svg')) ?>">
<link rel="apple-touch-icon" href="<?= e(url('favicon.svg')) ?>">
<link rel="manifest" href="<?= e(url('manifest.php')) ?>">
<?php require APP_ROOT . '/includes/partials/theme_boot.php'; ?>
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:type" content="<?= e($ogType) ?>">
<meta property="og:title" content="<?= e($page_title ?? $siteName) ?>">
<meta property="og:description" content="<?= e(str_limit($desc, 200)) ?>">
<meta property="og:url" content="<?= e(abs_url($curUrl)) ?>">
<meta property="og:locale" content="ar_AR">
<meta name="twitter:title" content="<?= e($page_title ?? $siteName) ?>">
<meta name="twitter:description" content="<?= e(str_limit($desc, 200)) ?>">
<?php if ($ogImage): ?><meta property="og:image" content="<?= e(abs_url($ogImage)) ?>"><meta name="twitter:card" content="<?= $ogIsLogo ? 'summary' : 'summary_large_image' ?>"><meta name="twitter:image" content="<?= e(abs_url($ogImage)) ?>"><?php endif; ?>
<?php if ($ogType === 'article'): ?>
<?php if (!empty($meta_published)): ?><meta property="article:published_time" content="<?= e(date('c', strtotime((string)$meta_published))) ?>"><?php endif; ?>
<?php if (!empty($meta_modified)): ?><meta property="article:modified_time" content="<?= e(date('c', strtotime((string)$meta_modified))) ?>"><?php endif; ?>
<?php if (!empty($meta_section)): ?><meta property="article:section" content="<?= e((string)$meta_section) ?>"><?php endif; ?>
<?php foreach ((array)($meta_tags ?? []) as $__mt): ?><meta property="article:tag" content="<?= e((string)$__mt) ?>"><?php endforeach; ?>
<?php endif; ?>
<?php if (!empty($meta_canonical)): ?><link rel="canonical" href="<?= e(abs_url($meta_canonical)) ?>"><?php endif; ?>
<?php if (!empty($preload_image)): ?><link rel="preload" as="image" href="<?= e($preload_image) ?>"<?php if (!empty($preload_srcset)): ?> imagesrcset="<?= e($preload_srcset) ?>" imagesizes="<?= COVER_SIZES ?>"<?php endif; ?> fetchpriority="high"><?php endif; ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($siteName) ?>" href="<?= e(url('rss.php')) ?>">
<?php if (!empty($meta_rss)): ?><link rel="alternate" type="application/rss+xml" title="<?= e((string)($page_title ?? $siteName)) ?>" href="<?= e((string)$meta_rss) ?>"><?php endif; ?>
<link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(url('sitemap.php')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
<noscript><link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet"></noscript>
<?php foreach (front_css_files() as $__css): ?><link rel="stylesheet" href="<?= e(asset($__css)) ?>">
<?php endforeach; ?>
<?= theme_custom_head() ?>
<?php if (preg_match('/^[0-9a-f\-]{36}$/i', $osId)): ?>
<script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer></script>
<script>window.OneSignalDeferred=window.OneSignalDeferred||[];OneSignalDeferred.push(async function(OneSignal){await OneSignal.init({appId:<?= json_for_script($osId) ?>});});</script>
<?php endif; ?>
</head>
<body class="site">
<?php do_action('front_body_open'); ?>
<a class="skip" href="#main">تخطَّ إلى المحتوى</a>

<div class="topbar">
  <div class="container topbar-in">
    <div class="topbar-date"><?= icon('calendar', 15) ?><span><?= e(ar_full_date()) ?></span></div>
    <div class="topbar-end">
      <?php do_action('front_topbar'); ?>
      <?php if ($socials): ?>
        <ul class="social" aria-label="حسابات التواصل">
          <?php foreach ($socials as $s): ?>
            <li><a data-social="<?= e($s['icon']) ?>" href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($s['label']) ?>"><?= icon($s['icon'], 15) ?></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php $__cu = current_user(); $__nx = safe_next_path((string)strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?')); $__nq = $__nx !== '' ? '?next=' . rawurlencode($__nx) : ''; ?>
      <?php if ($__cu): ?>
        <a class="topbar-link topbar-user" href="<?= e(is_staff_role((string)$__cu['role']) ? home_for_user($__cu) : url('account.php')) ?>"><?= icon('user', 15) ?><span><?= e(mb_substr((string)$__cu['name'], 0, 18)) ?></span></a>
        <form class="topbar-logout" method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button class="topbar-link" type="submit" aria-label="تسجيل الخروج" title="تسجيل الخروج"><?= icon('logout', 15) ?></button></form>
      <?php else: ?>
        <a class="topbar-link topbar-user" href="<?= e(url('login.php' . $__nq)) ?>" rel="nofollow"><?= icon('user', 15) ?><span>دخول</span></a>
        <?php if (members_register_enabled()): ?><a class="topbar-link topbar-user topbar-cta" href="<?= e(url('register.php' . $__nq)) ?>" rel="nofollow"><span>إنشاء حساب</span></a><?php endif; ?>
      <?php endif; ?>
      <a class="topbar-link" href="<?= e(url('saved.php')) ?>"><?= icon('bookmark', 15) ?><span>المحفوظات</span></a>
      <a class="topbar-link" href="<?= e(url('rss.php')) ?>"><?= icon('rss', 15) ?><span>RSS</span></a>
      <button class="theme-toggle" type="button" data-theme-toggle aria-label="تبديل الوضع الليلي" title="الوضع الليلي / النهاري" aria-pressed="false">
        <span class="theme-ic-moon"><?= icon('moon', 15) ?></span>
        <span class="theme-ic-sun"><?= icon('sun', 15) ?></span>
      </button>
    </div>
  </div>
</div>

<header class="header" data-htheme="<?= e(logo_opt('header_theme')) ?>" data-hlayout="<?= e(logo_opt('header_layout')) ?>" data-logo="<?= e(logo_opt('logo_display')) ?>">
  <div class="container header-in">
    <button class="icon-btn nav-toggle" type="button" aria-label="القائمة" aria-expanded="false" data-nav-toggle><?= icon('menu', 24) ?></button>
    <a class="brand" href="<?= e(url('')) ?>" aria-label="<?= e($siteName) ?>">
      <?= site_logo_wrap('header') ?>
      <span class="<?= brand_text_class() ?>">
        <strong><?= e($siteName) ?></strong>
        <small><?= e(setting('site_tagline')) ?></small>
      </span>
    </a>
    <form class="search" action="<?= e(url('search.php')) ?>" method="get" role="search"<?= setting('live_search', '1') === '1' ? ' data-live="' . e(url('api/search.php')) . '"' : '' ?>>
      <input type="search" name="q" value="<?= e(get_str('q')) ?>" placeholder="ابحث في الأخبار..." aria-label="بحث" maxlength="80">
      <button type="submit" aria-label="بحث"><?= icon('search', 20) ?></button>
    </form>
  </div>
  <?php
    $__cats = nav_categories();
    $__after = (int)setting('nav_more_after', '7');
    $__inline = ($__after > 0 && count($__cats) > $__after + 1) ? array_slice($__cats, 0, $__after) : $__cats;
    $__more = array_slice($__cats, count($__inline));
  ?>
  <nav class="nav" id="site-nav" aria-label="القائمة الرئيسية">
    <div class="drawer-head"><span><?= e($siteName) ?></span><button type="button" class="drawer-close" data-nav-close aria-label="إغلاق القائمة"><?= icon('close', 22) ?></button></div>
    <div class="container nav-in<?= $__more ? ' has-more' : '' ?>">
      <a class="nav-link <?= $nav_active === 'home' ? 'is-active' : '' ?>" href="<?= e(url('')) ?>">الرئيسية</a>
      <?php foreach ($__inline as $c): $cu = category_url($c); ?>
        <a class="nav-link <?= $nav_active === 'cat:' . $c['id'] ? 'is-active' : '' ?>" href="<?= e($cu) ?>"<?= external_link_attrs($cu) ?>><?= e($c['name']) ?></a>
      <?php endforeach; ?>
      <?php if ($__more): $__moreActive = in_array($nav_active, array_map(fn($c) => 'cat:' . $c['id'], $__more), true); ?>
        <div class="nav-more<?= $__moreActive ? ' has-active' : '' ?>">
          <button class="nav-link nav-more-btn" type="button" aria-haspopup="true" aria-expanded="false" data-more-toggle>المزيد <?= icon('chevron-down', 14) ?></button>
          <div class="nav-more-menu" role="menu">
            <?php foreach ($__more as $c): $cu = category_url($c); ?>
              <a role="menuitem" class="nav-link <?= $nav_active === 'cat:' . $c['id'] ? 'is-active' : '' ?>" href="<?= e($cu) ?>"<?= external_link_attrs($cu) ?>><?= e($c['name']) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
      <a class="nav-link <?= $nav_active === 'gallery' ? 'is-active' : '' ?>" href="<?= e(url('gallery.php')) ?>"><?= icon('image', 17) ?> الصور</a>
<?php if (module_on('videos')): ?>      <a class="nav-link <?= $nav_active === 'videos' ? 'is-active' : '' ?>" href="<?= e(url('videos.php')) ?>"><?= icon('video', 17) ?> الفيديو</a><?php endif; ?>
<?php if (module_on('audios')): ?>      <a class="nav-link <?= $nav_active === 'audios' ? 'is-active' : '' ?>" href="<?= e(url('audios.php')) ?>"><?= icon('music', 17) ?> الصوتيات</a><?php endif; ?>
      <?php foreach (custom_menu('header_menu') as $__m): ?>
        <a class="nav-link" href="<?= e($__m['url']) ?>"<?= external_link_attrs($__m['url']) ?>><?= e($__m['label']) ?></a>
      <?php endforeach; ?>
      <?php foreach (ext_front_nav_items() as $__ni): ?>
        <a class="nav-link <?= $nav_active === ('ext:' . ($__ni['key'] ?? '')) ? 'is-active' : '' ?>" href="<?= e($__ni['url']) ?>"<?= external_link_attrs($__ni['url']) ?>><?= !empty($__ni['icon']) ? icon($__ni['icon'], 16) . ' ' : '' ?><?= e($__ni['label']) ?></a>
      <?php endforeach; ?>
    </div>
  </nav>
  <div class="drawer-backdrop" data-nav-close hidden></div>
</header>

<?php if ($__cats): ?>
<div class="m-cat-strip" aria-label="تصنيفات سريعة">
  <div class="container">
    <a class="m-cat-pill <?= $nav_active === 'home' ? 'is-active' : '' ?>" href="<?= e(url('')) ?>">الرئيسية</a>
    <?php foreach ($__cats as $c): $cu = category_url($c); ?>
      <a class="m-cat-pill <?= $nav_active === 'cat:' . $c['id'] ? 'is-active' : '' ?>" href="<?= e($cu) ?>"<?= external_link_attrs($cu) ?>><?= e($c['name']) ?></a>
    <?php endforeach; ?>
    <a class="m-cat-pill <?= $nav_active === 'gallery' ? 'is-active' : '' ?>" href="<?= e(url('gallery.php')) ?>">الصور</a>
<?php if (module_on('videos')): ?>    <a class="m-cat-pill <?= $nav_active === 'videos' ? 'is-active' : '' ?>" href="<?= e(url('videos.php')) ?>">الفيديو</a><?php endif; ?>
<?php if (module_on('audios')): ?>    <a class="m-cat-pill <?= $nav_active === 'audios' ? 'is-active' : '' ?>" href="<?= e(url('audios.php')) ?>">الصوتيات</a><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($ticker && setting('ticker_style', 'scroll') !== 'off'): $__rot = setting('ticker_style', 'scroll') === 'rotate'; ?>
<div class="ticker<?= $__rot ? ' ticker-rot' : '' ?>" role="region" aria-label="الأخبار العاجلة">
  <div class="container ticker-in">
    <span class="ticker-label"><?= icon('bolt', 16) ?> عاجل</span>
    <?php if ($__rot): ?>
    <div class="ticker-track rot" data-rot>
      <?php foreach ($ticker as $k => $t): ?><a class="rot-item<?= $k ? '' : ' is-on' ?>" href="<?= e(news_url($t)) ?>"<?= $k ? ' tabindex="-1" aria-hidden="true"' : '' ?>><?= e($t['title']) ?></a><?php endforeach; ?>
    </div>
    <div class="rot-ctl"><button type="button" data-rot-prev aria-label="السابق"><?= icon('chevron-right', 16) ?></button><button type="button" data-rot-next aria-label="التالي"><?= icon('chevron-left', 16) ?></button></div>
    <?php else: ?>
    <div class="ticker-track">
      <div class="ticker-move">
        <?php for ($k = 0; $k < 2; $k++): foreach ($ticker as $t): ?>
          <a href="<?= e(news_url($t)) ?>" <?= $k ? 'tabindex="-1" aria-hidden="true"' : '' ?>><?= e($t['title']) ?></a>
        <?php endforeach; endfor; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php do_action('front_after_header'); ?>
<main id="main">
<?php do_action('front_main_top'); ?>
<?php if ($__fl = pull_flashes()): ?><div class="container front-flashes"><?php foreach ($__fl as $__f): ?><div class="front-flash front-flash-<?= e($__f['t']) ?>" role="status"><?= icon($__f['t'] === 'error' ? 'alert' : 'check', 18) ?><span><?= e($__f['m']) ?></span></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($adH = ad_slot('header', 'container ad-header')): echo $adH; endif; ?>