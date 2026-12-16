<?php
declare(strict_types=1);

/* ============================================================
 *  إطار لوحة التحكم المشترك (المدير + الموظفون)
 * ============================================================ */

/** 1 إن وُجد تحديث في الكاش (دون اتصال بالشبكة). */
function upd_badge(): int
{
    $c = upd_cached();
    return ($c && !empty($c['available']) && ($c['current'] ?? '') === APP_VERSION) ? 1 : 0;
}

/** شريط إشعار التحديث (للمدير فقط) + سكربت يحدّث الكاش القديم بالخلفية. */
function upd_banner_html(): string
{
    if (PANEL !== 'admin' || !is_role('admin')) {
        return '';
    }
    $c = upd_cached();
    $stale = !upd_cache_fresh($c);
    $html = '';
    if ($c && !empty($c['available']) && ($c['current'] ?? '') === APP_VERSION) {
        $html .= '<div class="flash flash-info" id="upd-banner" role="status">' . icon('download', 18)
            . '<span>يتوفر تحديث جديد <b dir="ltr">' . e($c['latest']) . '</b> (إصدارك الحالي <b dir="ltr">' . e(APP_VERSION) . '</b>). '
            . '<a href="' . e(panel_url('update.php')) . '" style="font-weight:800;text-decoration:underline">عرض التحديث وتثبيته</a></span></div>';
    } elseif ($stale && upd_api_url() !== '') {
        $html .= '<div id="upd-slot"></div><script>(function(){try{if(sessionStorage.getItem("upd_chk"))return;sessionStorage.setItem("upd_chk","1")}catch(e){}'
            . 'fetch(' . json_encode(url('api/update_check.php')) . ',{credentials:"same-origin"}).then(function(r){return r.json()}).then(function(d){'
            . 'if(!d||!d.available)return;var s=document.getElementById("upd-slot");if(!s)return;'
            . 'var b=document.createElement("div");b.className="flash flash-info";b.setAttribute("role","status");'
            . 'var t=document.createElement("span");t.textContent="يتوفر تحديث جديد "+d.latest+" (إصدارك الحالي "+d.current+"). ";'
            . 'var a=document.createElement("a");a.href=' . json_encode(panel_url('update.php')) . ';a.textContent="عرض التحديث وتثبيته";a.style.cssText="font-weight:800;text-decoration:underline";'
            . 't.appendChild(a);b.appendChild(t);s.appendChild(b)}).catch(function(){})})();</script>';
    }
    return $html;
}

function panel_menu(): array
{
    $u = current_user();
    $role = $u['role'] ?? 'reporter';
    $pending = 0;
    if (in_array($role, ['admin', 'editor'], true)) {
        $pending = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending'");
    }
    $m = [
        ['index.php', 'dashboard', 'لوحة المعلومات', 'dashboard', 0, 'main'],
        ['news.php', 'news', $role === 'reporter' ? 'أخباري' : 'الأخبار', 'news', $pending, 'main'],
        ['news_edit.php', 'news_new', 'خبر جديد', 'plus', 0, 'main'],
        ['media.php', 'media', 'مكتبة الصور', 'image', 0, 'library'],
    ];
    if (can('albums.manage')) {
        $m[] = ['albums.php', 'albums', 'ألبومات الصور', 'album', 0, 'library'];
    }
    $m[] = ['videos.php', 'videos', 'مكتبة الفيديو', 'video', 0, 'library'];
    if (can('albums.manage')) {
        $m[] = ['video_albums.php', 'video_albums', 'ألبومات الفيديو', 'folder', 0, 'library'];
    }
    if ($role === 'admin') {
        $m[] = ['categories.php', 'categories', 'التصنيفات', 'tag', 0, 'admin'];
        $m[] = ['users.php', 'users', 'المستخدمون', 'users', 0, 'admin'];
        $m[] = ['activity.php', 'activity', 'سجل النشاط', 'activity', 0, 'admin'];
        $m[] = ['settings.php', 'settings', 'إعدادات الموقع', 'settings', 0, 'admin'];
        $m[] = ['update.php', 'update', 'التحديثات', 'download', upd_badge(), 'admin'];
    }
    $m[] = ['profile.php', 'profile', 'ملفي الشخصي', 'user', 0, 'account'];
    return $m;
}

function panel_begin(string $title, string $active = ''): void
{
    $u = current_user();
    $panelName = PANEL === 'admin' ? 'لوحة المدير' : 'لوحة الفريق التحريري';
    $groups = ['main' => 'التحرير', 'library' => 'المكتبة', 'admin' => 'الإدارة', 'account' => 'الحساب'];
    $menu = panel_menu();
    ?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(url('')) ?>">
<?php require APP_ROOT . '/includes/partials/theme_boot.php'; ?>
<title><?= e($title) ?> | <?= e($panelName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/panel.css')) ?>">
<?= theme_style_tag() ?>
</head>
<body class="panel panel-<?= e(PANEL) ?>">
<div class="shell">
  <aside class="side" id="side">
    <div class="side-brand">
      <span class="brand-crest"><?= brand_crest_svg(38) ?></span>
      <div><strong><?= e(setting('site_name')) ?></strong><small><?= e($panelName) ?></small></div>
    </div>
    <nav class="side-nav" aria-label="القائمة">
      <?php $lastG = ''; foreach ($menu as [$file, $key, $label, $ic, $badge, $g]): ?>
        <?php if ($g !== $lastG): $lastG = $g; ?><div class="side-group"><?= e($groups[$g]) ?></div><?php endif; ?>
        <a class="side-link <?= $active === $key ? 'is-active' : '' ?>" href="<?= e(panel_url($key === 'news' && $badge ? 'news.php?status=pending' : $file)) ?>">
          <?= icon($ic, 19) ?><span><?= e($label) ?></span>
          <?php if ($badge): ?><em class="badge-count"><?= (int)$badge ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <a class="side-link" href="<?= e(url('')) ?>" target="_blank" rel="noopener"><?= icon('external', 19) ?><span>معاينة الموقع</span></a>
    </div>
  </aside>
  <div class="side-backdrop" data-side-close></div>

  <div class="main">
    <header class="topbar-p">
      <button class="burger" type="button" aria-label="القائمة" data-side-open><?= icon('menu', 24) ?></button>
      <h1><?= e($title) ?></h1>
      <div class="top-user">
        <button class="theme-toggle" type="button" data-theme-toggle aria-label="تبديل الوضع الليلي" title="الوضع الليلي / النهاري" aria-pressed="false">
          <span class="theme-ic-moon"><?= icon('moon', 18) ?></span>
          <span class="theme-ic-sun"><?= icon('sun', 18) ?></span>
        </button>
        <a class="user-chip" href="<?= e(panel_url('profile.php')) ?>">
          <span class="avatar"><?= e(mb_substr((string)$u['name'], 0, 1)) ?></span>
          <span class="user-info"><b><?= e($u['name']) ?></b><small><?= e(role_label($u['role'])) ?></small></span>
        </a>
        <form method="post" action="<?= e(url('logout.php')) ?>">
          <?= csrf_field() ?>
          <button class="logout" type="submit" title="تسجيل الخروج" aria-label="تسجيل الخروج"><?= icon('logout', 19) ?></button>
        </form>
      </div>
    </header>
    <div class="content">
      <?= upd_banner_html() ?>
      <?php foreach (pull_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['t']) ?>" role="status"><?= icon($f['t'] === 'success' ? 'check' : ($f['t'] === 'error' ? 'alert' : 'info'), 18) ?><span><?= e($f['m']) ?></span><button type="button" aria-label="إغلاق" data-flash-close>&times;</button></div>
      <?php endforeach; ?>
<?php
}

function panel_end(): void
{
    ?>
    </div>

    <footer class="panel-footer" aria-label="حول النظام">
      <div class="pf-info">
        <span class="pf-badge"><?= icon('shield', 14) ?> <?= e(APP_NAME) ?> · v<?= e(APP_VERSION) ?></span>
        <p class="pf-meta">تطوير: <strong>خضر الحليفي</strong> &nbsp;·&nbsp; <a href="<?= e(APP_HOME_URL) ?>" target="_blank" rel="noopener noreferrer" dir="ltr"><?= e(preg_replace('~^https?://~', '', APP_HOME_URL)) ?></a></p>
      </div>
      <div class="pf-actions">
        <button class="btn btn-soft pf-btn" type="button" onclick="document.getElementById('credit-modal').showModal()"><?= icon('info', 16) ?> حول النظام</button>
        <?php if (PANEL === 'admin'): ?><a class="btn btn-gold pf-btn" href="<?= e(panel_url('update.php')) ?>"><?= icon('download', 15) ?> التحديثات</a><?php endif; ?>
      </div>
    </footer>
  </div>
</div>

<dialog class="modal" id="credit-modal" onclick="if(event.target===this)this.close()">
  <div class="modal-body">
    <div class="modal-head">
      <h3>حول النظام</h3>
      <button type="button" class="ib" onclick="document.getElementById('credit-modal').close()" aria-label="إغلاق"><?= icon('close', 18) ?></button>
    </div>
    <div class="credit-box">
      <div class="credit-row"><span>النظام</span><strong><?= e(APP_NAME) ?></strong></div>
      <div class="credit-row"><span>الإصدار</span><strong dir="ltr"><?= e(APP_VERSION) ?></strong></div>
      <div class="credit-row"><span>المبرمج</span><strong>خضر الحليفي</strong></div>
      <div class="credit-row"><span>الموقع</span><a href="<?= e(APP_HOME_URL) ?>" target="_blank" rel="noopener noreferrer" dir="ltr"><?= e(preg_replace('~^https?://~', '', APP_HOME_URL)) ?></a></div>
    </div>
    <div class="modal-foot">
      <a class="btn btn-primary" href="<?= e(APP_HOME_URL) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external', 16) ?> زيارة الموقع</a>
      <button class="btn btn-ghost" type="button" onclick="document.getElementById('credit-modal').close()">إغلاق</button>
    </div>
  </div>
</dialog>

<script src="<?= e(asset('js/panel.js')) ?>" defer></script>
</body>
</html>
<?php
}

/* ---------- عناصر مساعدة للواجهة ---------- */

function status_badge(string $s): string
{
    return '<span class="badge ' . e(status_class($s)) . '">' . e(status_label($s)) . '</span>';
}

function page_actions(string $html): string
{
    return '<div class="page-actions">' . $html . '</div>';
}

function stat_card(string $label, $value, string $ic, string $tone = 'green', ?string $href = null): string
{
    $inner = '<span class="stat-ic">' . icon($ic, 24) . '</span><span class="stat-txt"><b>' . e(is_numeric($value) ? number_format((float)$value) : $value) . '</b><small>' . e($label) . '</small></span>';
    return $href
        ? '<a class="stat stat-' . e($tone) . '" href="' . e($href) . '">' . $inner . '</a>'
        : '<div class="stat stat-' . e($tone) . '">' . $inner . '</div>';
}

function panel_post_action(): string
{
    if (!is_post()) {
        return '';
    }
    csrf_guard();
    return post_str('action');
}

function panel_back(string $fallback): never
{
    $to = post_str('back');
    if ($to !== '' && $to[0] === '/' && strpos($to, '//') !== 0 && strpos($to, '/' . PANEL . '/') !== false) {
        redirect($to);
    }
    redirect(panel_url($fallback));
}

function back_field(): string
{
    return '<input type="hidden" name="back" value="' . e((string)($_SERVER['REQUEST_URI'] ?? '')) . '">';
}

function deny(string $msg = 'ليست لديك صلاحية لتنفيذ هذا الإجراء.'): never
{
    flash('error', $msg);
    redirect(panel_url('index.php'));
}

function unique_slug(string $table, string $column, string $base, ?int $ignoreId = null): string
{
    $slug = slugify($base);
    $try = $slug;
    $i = 2;
    while ((int)db_val("SELECT COUNT(*) FROM {$table} WHERE {$column} = ?" . ($ignoreId ? ' AND id <> ?' : ''), $ignoreId ? [$try, $ignoreId] : [$try]) > 0) {
        $try = $slug . '-' . $i++;
    }
    return $try;
}