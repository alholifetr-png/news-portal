<?php
/** @var string $page_title */
$siteName = (string)setting('site_name');
$title = isset($page_title) && $page_title !== '' ? $page_title . ' | ' . $siteName : $siteName . ' - ' . setting('site_tagline');
$desc = $meta_desc ?? (string)setting('site_description');
$ogType = $meta_type ?? 'website';
$ogImage = $meta_image ?? '';
$nav_active = $nav_active ?? '';
$ticker = [];
if (setting('ticker_enabled') === '1') {
    $ticker = cache_remember('ticker_news', 60, fn() => public_news(['breaking' => 1, 'since' => date('Y-m-d H:i:s', strtotime('-3 days')), 'limit' => 8]));
}
$socials = social_links();
$osId = trim((string)setting('onesignal_app_id', ''));
$curUrl = $meta_canonical ?? (string)($_SERVER['REQUEST_URI'] ?? '');
$matchesOn = setting('matches_enabled', '0') === '1';
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e(str_limit($desc, 200)) ?>">
<meta name="theme-color" content="<?= e(theme_colors()['primary']) ?>">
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
<?php if ($ogImage): ?><meta property="og:image" content="<?= e(abs_url($ogImage)) ?>"><meta name="twitter:card" content="summary_large_image"><?php endif; ?>
<?php if (!empty($meta_canonical)): ?><link rel="canonical" href="<?= e(abs_url($meta_canonical)) ?>"><?php endif; ?>
<?php if (!empty($preload_image)): ?><link rel="preload" as="image" href="<?= e($preload_image) ?>" fetchpriority="high"><?php endif; ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($siteName) ?>" href="<?= e(url('rss.php')) ?>">
<link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(url('sitemap.php')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
<noscript><link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet"></noscript>
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/extras.css')) ?>">
<?= theme_style_tag() ?>
<?php if (is_file(APP_ROOT . '/assets/css/custom.css')): ?><link rel="stylesheet" href="<?= e(asset('css/custom.css')) ?>"><?php endif; ?>
<?php if (preg_match('/^[0-9a-f\-]{36}$/i', $osId)): ?>
<script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer></script>
<script>window.OneSignalDeferred=window.OneSignalDeferred||[];OneSignalDeferred.push(async function(OneSignal){await OneSignal.init({appId:<?= json_encode($osId) ?>});});</script>
<?php endif; ?>
</head>
<body class="site">
<a class="skip" href="#main">تخطَّ إلى المحتوى</a>

<div class="topbar">
  <div class="container topbar-in">
    <div class="topbar-date"><?= icon('calendar', 15) ?><span><?= e(ar_full_date()) ?></span></div>
    <div class="topbar-end">
      <?php if ($socials): ?>
        <ul class="social" aria-label="حسابات التواصل">
          <?php foreach ($socials as $s): ?>
            <li><a href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($s['label']) ?>"><?= icon($s['icon'], 16) ?></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <a class="topbar-link" href="<?= e(url('rss.php')) ?>"><?= icon('rss', 15) ?><span>RSS</span></a>
      <button class="theme-toggle" type="button" data-theme-toggle aria-label="تبديل الوضع الليلي" title="الوضع الليلي / النهاري" aria-pressed="false">
        <span class="theme-ic-moon"><?= icon('moon', 15) ?></span>
        <span class="theme-ic-sun"><?= icon('sun', 15) ?></span>
      </button>
    </div>
  </div>
</div>

<header class="header">
  <div class="container header-in">
    <button class="icon-btn nav-toggle" type="button" aria-label="القائمة" aria-expanded="false" data-nav-toggle><?= icon('menu', 24) ?></button>
    <a class="brand" href="<?= e(url('')) ?>" aria-label="<?= e($siteName) ?>">
      <span class="brand-crest"><?= brand_crest_svg(44) ?></span>
      <span class="brand-text">
        <strong><?= e($siteName) ?></strong>
        <small><?= e(setting('site_tagline')) ?></small>
      </span>
    </a>
    <form class="search" action="<?= e(url('search.php')) ?>" method="get" role="search">
      <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="ابحث في الأخبار..." aria-label="بحث" maxlength="80">
      <button type="submit" aria-label="بحث"><?= icon('search', 20) ?></button>
    </form>
  </div>
  <nav class="nav" id="site-nav" aria-label="القائمة الرئيسية">
    <div class="container nav-in">
      <a class="nav-link <?= $nav_active === 'home' ? 'is-active' : '' ?>" href="<?= e(url('')) ?>">الرئيسية</a>
      <?php if ($matchesOn): ?><a class="nav-link" href="<?= e(url('#matches-center')) ?>"><?= icon('bolt', 16) ?> المباريات</a><?php endif; ?>
      <?php foreach (nav_categories() as $c): ?>
        <a class="nav-link <?= $nav_active === 'cat:' . $c['id'] ? 'is-active' : '' ?>" href="<?= e(category_url($c)) ?>"><?= e($c['name']) ?></a>
      <?php endforeach; ?>
      <?php if (trim((string)setting('team_name', '')) !== ''): ?><a class="nav-link <?= $nav_active === 'squad' ? 'is-active' : '' ?>" href="<?= e(url('squad.php')) ?>"><?= icon('users', 16) ?> <?= e(setting('squad_title') ?: 'الفريق') ?></a><?php endif; ?>
      <?php if (trim((string)setting('trophies_text', '')) !== ''): ?><a class="nav-link <?= $nav_active === 'trophies' ? 'is-active' : '' ?>" href="<?= e(url('trophies.php')) ?>"><?= icon('star', 16) ?> البطولات</a><?php endif; ?>
      <a class="nav-link <?= $nav_active === 'gallery' ? 'is-active' : '' ?>" href="<?= e(url('gallery.php')) ?>"><?= icon('image', 17) ?> الصور</a>
      <a class="nav-link <?= $nav_active === 'videos' ? 'is-active' : '' ?>" href="<?= e(url('videos.php')) ?>"><?= icon('video', 17) ?> الفيديو</a>
    </div>
  </nav>
</header>

<?php if ($ticker): ?>
<div class="ticker" role="region" aria-label="الأخبار العاجلة">
  <div class="container ticker-in">
    <span class="ticker-label"><?= icon('bolt', 16) ?> عاجل</span>
    <div class="ticker-track">
      <div class="ticker-move">
        <?php for ($k = 0; $k < 2; $k++): foreach ($ticker as $t): ?>
          <a href="<?= e(news_url($t)) ?>" <?= $k ? 'tabindex="-1" aria-hidden="true"' : '' ?>><?= e($t['title']) ?></a>
        <?php endforeach; endfor; ?>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<main id="main">
<?php if ($adH = ad_slot('header', 'container ad-header')): echo $adH; endif; ?>