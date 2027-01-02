<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/panel.php
 *  Description : هيكل لوحات التحكم والقائمة الجانبية
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/** مجموعات القائمة الجانبية بترتيب ظهورها. */
function panel_menu_groups(): array
{
    return ['main' => 'المحتوى', 'library' => 'الوسائط', 'engage' => 'التفاعل', 'admin' => 'الإدارة', 'system' => 'النظام', 'plugins' => 'الإضافات', 'account' => 'الحساب'];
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
    $m[] = ['audios.php', 'audios', 'مكتبة الصوتيات', 'music', 0, 'library'];
    if (can('albums.manage')) {
        $m[] = ['audio_albums.php', 'audio_albums', 'الألبومات الصوتية', 'folder', 0, 'library'];
    }
    if (can('comment.moderate')) {
        $m[] = ['comments.php', 'comments', 'التعليقات', 'message', comments_pending_count(), 'engage'];
    }
    if ($role === 'admin') {
        $updBadge = (function_exists('updater_has_available') && updater_has_available()) ? 1 : 0;
        $m[] = ['categories.php', 'categories', 'التصنيفات', 'tag', 0, 'main'];
        $m[] = ['import_wp.php', 'import_wp', 'استيراد WordPress', 'folder', 0, 'main'];
        $m[] = ['pages.php', 'pages', 'الصفحات والرسائل', 'mail', 0, 'main'];
        $m[] = ['users.php', 'users', 'المستخدمون', 'users', 0, 'admin'];
        if (newsletter_enabled()) {
            $m[] = ['subscribers.php', 'subscribers', 'مشتركو النشرة', 'mail', 0, 'engage'];
        }
        $m[] = ['activity.php', 'activity', 'سجل النشاط', 'activity', 0, 'admin'];
        $m[] = ['security.php', 'security', 'التدقيق الأمني', 'shield', 0, 'system'];
        $m[] = ['updates.php', 'updates', 'التحديثات والنسخ', 'download', $updBadge, 'system'];
        $m[] = ['settings.php', 'settings', 'إعدادات الموقع', 'settings', 0, 'system'];
        $licWarn = (!empty($GLOBALS['__license_status']['state']) && $GLOBALS['__license_status']['state'] !== 'valid') ? 1 : 0;
        $m[] = ['license.php', 'license', 'ترخيص النظام', 'shield', $licWarn, 'system'];
    }
    $m[] = ['profile.php', 'profile', 'ملفي الشخصي', 'user', 0, 'account'];
    if ($role === 'admin') {
        $m[] = ['plugins.php', 'plugins', 'الإضافات', 'layers', 0, 'system'];
    }
    foreach ($GLOBALS['__ext_pages']['panel'] as $slug => $pg) {
        if (!empty($pg['opts']['menu']) && ext_panel_page_allowed($pg, (string)$role, defined('PANEL') ? PANEL : 'admin')) {
            $m[] = ['ext.php?p=' . rawurlencode($slug), 'ext:' . $slug, (string)($pg['opts']['label'] ?? $pg['opts']['title'] ?? $slug), (string)($pg['opts']['icon'] ?? 'puzzle'), 0, (string)($pg['opts']['group'] ?? 'plugins')];
        }
    }
    $m = apply_filters('panel_menu', $m, $role);
    // مجموعة غير معروفة (من إضافة خارجية) تُدرج ضمن «الإضافات»
    $order = array_keys(panel_menu_groups());
    foreach ($m as &$it) {
        if (!in_array($it[5], $order, true)) {
            $it[5] = 'plugins';
        }
    }
    unset($it);
    usort($m, fn($a, $b) => array_search($a[5], $order, true) <=> array_search($b[5], $order, true));
    return $m;
}

function panel_begin(string $title, string $active = ''): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
        header('X-LiteSpeed-Cache-Control: no-cache');
    }

    $u = current_user();
    $panelName = PANEL === 'admin' ? 'لوحة المدير' : 'لوحة الفريق التحريري';
    $groups = panel_menu_groups();
    $menu = panel_menu();
    $updAvail = (PANEL === 'admin' && ($u['role'] ?? '') === 'admin' && function_exists('updater_has_available')) ? updater_has_available() : null;
    ?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta name="site-assets" content="<?= e(abs_url(url('assets/'))) ?>">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(url('')) ?>">
<link rel="icon" type="image/svg+xml" href="<?= e(url('favicon.svg')) ?>">
<?php $themeScope = 'panel'; require APP_ROOT . '/includes/partials/theme_boot.php'; ?>
<title><?= e($title) ?> | <?= e($panelName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/panel.css')) ?>">
<?= theme_custom_head() ?>
</head>
<body class="panel panel-<?= e(PANEL) ?>">
<script>try{if(localStorage.getItem('np-side')==='mini')document.body.classList.add('side-mini')}catch(e){}</script>
<div class="shell">
  <aside class="side" id="side">
    <div class="side-brand" data-logo="<?= e(logo_opt('logo_display')) ?>">
      <?= site_logo_wrap('panel') ?>
      <div class="<?= logo_opt('logo_display') === 'logo' ? 'sr-only' : '' ?>"><strong><?= e(setting('site_name')) ?></strong><small><?= e($panelName) ?> · v<?= e(APP_VERSION) ?></small></div>
    </div>
    <?php if (can('news.create')): ?>
      <a class="side-cta<?= $active === 'news_new' ? ' is-active' : '' ?>" href="<?= e(panel_url('news_edit.php')) ?>" title="خبر جديد"><?= icon('plus', 19) ?><span>خبر جديد</span></a>
    <?php endif; ?>
    <nav class="side-nav" aria-label="القائمة">
      <?php $lastG = ''; foreach ($menu as [$file, $key, $label, $ic, $badge, $g]): if ($key === 'news_new') { continue; } ?>
        <?php if ($g !== $lastG): $lastG = $g; ?><div class="side-group"><?= e($groups[$g]) ?></div><?php endif; ?>
        <a class="side-link <?= $active === $key ? 'is-active' : '' ?>" href="<?= e(panel_url($key === 'news' && $badge ? 'news.php?status=pending' : $file)) ?>" title="<?= e($label) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
          <?= icon($ic, 19) ?><span><?= e($label) ?></span>
          <?php if ($badge): ?><em class="badge-count"><?= (int)$badge ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <a class="side-link" href="<?= e(url('')) ?>" target="_blank" rel="noopener" title="معاينة الموقع"><?= icon('external', 19) ?><span>معاينة الموقع</span></a>
      <button class="side-link side-collapse" type="button" data-side-mini title="طي / توسيع القائمة"><?= icon('menu', 19) ?><span>طي القائمة</span></button>
    </div>
  </aside>
  <div class="side-backdrop" data-side-close></div>

  <div class="main">
    <header class="topbar-p">
      <button class="burger" type="button" aria-label="القائمة" data-side-open><?= icon('menu', 24) ?></button>
      <div class="page-head">
        <?php $crumb = ''; foreach ($menu as $it) { if ($it[1] === $active) { $crumb = $groups[$it[5]]; break; } } ?>
        <?php if ($crumb !== ''): ?><nav class="crumbs" aria-label="مسار التنقل"><a href="<?= e(panel_url('index.php')) ?>">الرئيسية</a><i aria-hidden="true">‹</i><span><?= e($crumb) ?></span></nav><?php endif; ?>
        <h1><?= e($title) ?></h1>
      </div>
      <div class="top-user">
        <?php
          $__notifCount = function_exists('panel_notifications_count') ? panel_notifications_count() : 0;
        ?>
        <div class="notif-wrap" data-notif-wrap>
          <button class="notif-btn" type="button" data-notif-toggle aria-expanded="false" aria-haspopup="true" title="الإشعارات">
            <?= icon('bell', 18) ?>
            <span class="notif-dot" data-notif-count <?= $__notifCount ? '' : 'hidden' ?>><?= $__notifCount > 99 ? '99+' : (int)$__notifCount ?></span>
          </button>
          <div class="notif-panel" data-notif-panel hidden>
            <div class="notif-head">
              <strong>الإشعارات</strong>
              <button type="button" class="link-btn" data-notif-read-all>تعليم الكل كمقروء</button>
            </div>
            <div class="notif-list" data-notif-list>
              <p class="notif-empty">لا إشعارات جديدة</p>
            </div>
          </div>
        </div>
        <button class="pal-btn" type="button" data-palette-open title="بحث وانتقال سريع (Ctrl+K)"><?= icon('search', 16) ?><kbd>Ctrl K</kbd></button>
        <button class="theme-toggle" type="button" data-theme-toggle aria-label="تبديل الوضع الليلي" title="الوضع الليلي / النهاري" aria-pressed="false">
          <span class="theme-ic-moon"><?= icon('moon', 18) ?></span>
          <span class="theme-ic-sun"><?= icon('sun', 18) ?></span>
        </button>
        <details class="user-menu">
          <summary class="user-chip" aria-label="قائمة الحساب">
            <?= avatar_html((string)$u['name'], $u['avatar_path'] ?? null, 'avatar') ?>
            <span class="user-info"><b><?= e($u['name']) ?></b><small><?= e(role_label($u['role'])) ?></small></span>
          </summary>
          <div class="user-drop">
            <a class="menu-item" href="<?= e(panel_url('profile.php')) ?>"><?= icon('user', 16) ?> ملفي الشخصي</a>
            <a class="menu-item" href="<?= e(url('')) ?>" target="_blank" rel="noopener"><?= icon('external', 16) ?> معاينة الموقع</a>
            <form method="post" action="<?= e(url('logout.php')) ?>">
              <?= csrf_field() ?>
              <button class="menu-item danger" type="submit"><?= icon('logout', 16) ?> تسجيل الخروج</button>
            </form>
          </div>
        </details>
      </div>
    </header>
    <div class="content">
      <?php if ($updAvail && $active !== 'updates'): ?>
        <div class="flash flash-warn" role="status">
          <?= icon('bolt', 18) ?>
          <span>يتوفر تحديث جديد للنظام: <strong><?= e($updAvail['tag']) ?></strong> (الإصدار الحالي: v<?= e(APP_VERSION) ?>).</span>
          <a class="btn btn-primary" style="padding:6px 14px;font-size:12.5px" href="<?= e(panel_url('updates.php')) ?>">تحديث الآن</a>
        </div>
      <?php endif; ?>
<?php if (PANEL === 'admin' && ($u['role'] ?? '') === 'admin' && $active !== 'license' && !empty($GLOBALS['__license_status']['state']) && $GLOBALS['__license_status']['state'] === 'grace'): ?>
        <div class="flash flash-warn" role="status">
          <?= icon('alert', 18) ?>
          <span><strong>تنبيه الترخيص:</strong> <?= e((string)$GLOBALS['__license_status']['reason']) ?></span>
          <a class="btn btn-primary" style="padding:6px 14px;font-size:12.5px" href="<?= e(panel_url('license.php')) ?>">فحص الترخيص</a>
        </div>
      <?php endif; ?>
      <?php foreach (pull_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['t']) ?>" role="status"><?= icon($f['t'] === 'success' ? 'check' : ($f['t'] === 'error' ? 'alert' : 'info'), 18) ?><span><?= e($f['m']) ?></span><button type="button" aria-label="إغلاق" data-flash-close>&times;</button></div>
      <?php endforeach; ?>
      <?php do_action('panel_notices'); ?>
<?php
}

function panel_end(): void
{
    ?>
    </div>

    <footer class="panel-footer" aria-label="حقوق التصميم والملكية والدعم">
      <div class="pf-brand">
        <span class="pf-mark"><?= icon('shield', 20) ?></span>
        <div>
          <p class="pf-name"><?= e(defined('APP_NAME') ? APP_NAME : 'برمجة مؤسسية خاصة') ?> <span class="pf-ver" dir="ltr">v<?= e(APP_VERSION) ?></span></p>
          <p class="pf-sub">© <?= date('Y') ?> <span dir="ltr">alrase.site</span> · جميع الحقوق محفوظة · هندسة وتطوير خضر الحليفي</p>
        </div>
      </div>
      <nav class="pf-nav" aria-label="روابط الملكية والدعم">
        <button type="button" data-credit-open><?= icon('info', 15) ?> حقوق التصميم والملكية</button>
        <a href="https://alrase.site" target="_blank" rel="noopener noreferrer"><?= icon('globe', 15) ?> الموقع الرسمي</a>
        <a class="pf-support" href="https://alrase.site/dev" target="_blank" rel="noopener noreferrer"><?= icon('send', 15) ?> مركز الدعم الفني</a>
      </nav>
    </footer>
  </div>
</div>

<nav class="dock" aria-label="تنقل سريع">
  <a href="<?= e(panel_url('index.php')) ?>"><?= icon('dashboard', 21) ?><span>الرئيسية</span></a>
  <a href="<?= e(panel_url('news.php')) ?>"><?= icon('news', 21) ?><span>الأخبار</span></a>
  <?php if (can('news.create')): ?><a class="dock-new" href="<?= e(panel_url('news_edit.php')) ?>"><?= icon('plus', 22) ?><span>جديد</span></a><?php endif; ?>
  <a href="<?= e(panel_url('media.php')) ?>"><?= icon('image', 21) ?><span>الصور</span></a>
  <button type="button" data-side-open><?= icon('menu', 21) ?><span>القائمة</span></button>
</nav>

<?php
$__sup = defined('APP_NAME') ? APP_NAME : 'News Portal';
$__isAdm = (current_user()['role'] ?? '') === 'admin';
?>
<dialog class="modal legal" id="credit-modal" aria-labelledby="legal-title">
  <header class="legal-hero">
    <button type="button" class="legal-x" data-modal-close aria-label="إغلاق"><?= icon('close', 18) ?></button>
    <span class="legal-mark"><?= icon('shield', 28) ?></span>
    <div>
      <h3 id="legal-title">الملكية الفكرية والدعم</h3>
      <p><?= e($__sup) ?> · <span dir="ltr">v<?= e(APP_VERSION) ?></span> · برمجة خاصة</p>
    </div>
  </header>
  <div class="legal-body">
    <dl class="legal-grid">
      <div><dt>الجهة المالكة والمستفيدة</dt><dd dir="ltr">alrase.site</dd></div>
      <div><dt>هندسة وتطوير البرمجيات</dt><dd>خضر الحليفي</dd></div>
      <div><dt>نوع الترخيص</dt><dd>خاص وحصري</dd></div>
      <div><dt>الإصدار المثبّت</dt><dd dir="ltr"><?= e(APP_VERSION) ?></dd></div>
    </dl>

    <section class="legal-sec">
      <h4>شروط الملكية</h4>
      <p>صُمّم هذا النظام وبُني برمجةً خاصة حصرية لصالح <strong dir="ltr">alrase.site</strong>. جميع الحقوق البرمجية والتصميمية محفوظة.</p>
      <ul>
        <li><?= icon('close', 14) ?> لا يُسمح بنسخ الشيفرة المصدرية أو توزيعها خارج النطاق المرخّص له.</li>
        <li><?= icon('close', 14) ?> لا يُسمح بإعادة بيع النظام دون موافقة خطية مسبقة.</li>
      </ul>
    </section>

    <section class="legal-support">
      <div>
        <h4>الدعم الفني والتطوير</h4>
        <a href="https://alrase.site/dev" target="_blank" rel="noopener noreferrer" dir="ltr">alrase.site/dev</a>
        <?php if ($__isAdm): ?><p>انسخ بيانات النظام وأرفقها مع طلب الدعم.</p><?php endif; ?>
      </div>
      <?php if ($__isAdm): ?>
        <button type="button" class="btn btn-ghost btn-sm" data-copy="<?= e($__sup . ' v' . APP_VERSION . ' | PHP ' . PHP_VERSION . ' | DB ' . db_driver() . ' (schema ' . setting('schema_version', '1') . ')') ?>"><?= icon('copy', 15) ?> <span class="cp-a">نسخ بيانات النظام</span><span class="cp-b">تم النسخ</span></button>
      <?php endif; ?>
    </section>
  </div>
  <footer class="legal-foot">
    <span>© <?= date('Y') ?> <span dir="ltr">alrase.site</span></span>
    <div>
      <button class="btn btn-ghost" type="button" data-modal-close>إغلاق</button>
      <a class="btn btn-primary" href="https://alrase.site/dev" target="_blank" rel="noopener noreferrer"><?= icon('send', 16) ?> فتح مركز الدعم</a>
    </div>
  </footer>
</dialog>

<?php
$__pal = array_values(array_filter([
    can('news.create') ? ['t' => 'خبر جديد', 'u' => panel_url('news_edit.php'), 'k' => 'إجراء'] : null,
    ['t' => 'عرض الموقع', 'u' => url(''), 'k' => 'إجراء'],
    ['t' => 'ملفي الشخصي', 'u' => panel_url('profile.php'), 'k' => 'انتقال'],
]));
if ((current_user()['role'] ?? '') === 'admin') {
    foreach (settings_tabs() as $__tk => [$__tl, $__ti]) {
        $__pal[] = [
            't' => 'إعدادات: ' . $__tl,
            'u' => panel_url('settings.php') . ($__tk === 'general' ? '' : '?tab=' . $__tk),
            'k' => 'إعدادات',
        ];
    }
}
?>
<?php
foreach (panel_menu() as [$__f, $__k, $__l]) {
    if (!in_array($__k, ['news_new', 'profile'], true)) {
        $__pal[] = ['t' => $__l, 'u' => panel_url($__f), 'k' => 'انتقال'];
    }
}
?>
<script>window.__newsUrl=<?= json_for_script(panel_url('news.php')) ?>;window.__panelSearchUrl=<?= json_for_script(url('api/panel_search.php')) ?>;window.__palette=<?= json_for_script($__pal) ?>;</script>
<script src="<?= e(asset('js/panel.js')) ?>" defer></script>
<?= ext_footer_html() ?>
</body>
</html>
<?php
}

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

function admin_health_checks(): array
{
    $out = [];
    $add = function (string $lvl, string $msg, ?string $link = null) use (&$out) {
        $out[] = [$lvl, $msg, $link];
    };
    $settings = panel_url('settings.php');

    if (is_file(APP_ROOT . '/install/index.php')) {
        $add('danger', 'مجلد التنصيب <code dir="ltr">install/</code> ما زال موجوداً — احذفه من السيرفر بعد اكتمال التنصيب.');
    }
    if (cfg('debug', false) === true) {
        $add('danger', 'وضع التصحيح (<code dir="ltr">debug</code>) مفعّل في <code dir="ltr">includes/config.php</code> وقد يكشف تفاصيل داخلية للزوار — عطّله في الإنتاج.');
    }
    $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    if (!is_https() && !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
        $add('danger', 'الموقع يعمل دون HTTPS؛ كلمات المرور وجلسات الدخول تنتقل غير مشفّرة. فعّل شهادة SSL وحوّل الزيارات إليها.');
    }
    $cfgFile = APP_ROOT . '/includes/config.php';
    if (is_file($cfgFile) && is_writable($cfgFile) && DIRECTORY_SEPARATOR === '/') {
        $add('warn', 'ملف <code dir="ltr">includes/config.php</code> قابل للكتابة من الويب؛ الأفضل جعل صلاحيته 0640 أو 0444.');
    }
    if (db_driver() === 'sqlite') {
        $sp = (string)(cfg('db', [])['sqlite_path'] ?? '');
        if ($sp === '' || strpos(str_replace('\\', '/', (string)realpath($sp)), str_replace('\\', '/', (string)realpath(APP_ROOT))) === 0) {
            $add('warn', 'قاعدة SQLite داخل مجلد الويب؛ انقلها خارجه واضبط <code dir="ltr">sqlite_path</code> في config.php.');
        }
    }
    if (login_mode() === 'password') {
        $add('info', 'فعّل «كلمة المرور + رمز تحقق على البريد» لحماية حسابات الفريق (بعد اختبار البريد).', $settings . '?tab=members');
    }
    if (cfg('allow_unsigned_updates', false) === true) {
        $add('danger', 'التحديث دون توقيع مسموح (<code dir="ltr">allow_unsigned_updates</code>) — أوقفه كي لا تُقبل حزم غير موقّعة.');
    }
    if (setting('av_deep_scan', '1') === '0') {
        $add('warn', 'الفحص الأمني العميق للصور والفيديو والصوتيات معطّل — فعّله لحماية الرفوعات من ملفات Polyglot والشيفرات الخبيثة.', $settings . '?tab=members#av-scanner');
    }
    if (function_exists('media_clamav_enabled') && media_clamav_enabled() && function_exists('media_clamav_ping')) {
        $avPing = media_clamav_ping();
        if (empty($avPing['ok'])) {
            $add('warn', 'محرك ClamAV مفعّل لكنه غير متصل حالياً: ' . e((string)($avPing['msg'] ?? '')), $settings . '?tab=members#av-scanner');
        }
    }
    if (trim((string)setting('smtp_host', '')) !== '' && trim((string)setting('smtp_pass', '')) === '') {
        $add('warn', 'خادم SMTP مضبوط دون كلمة مرور؛ قد يفشل إرسال رموز التحقق وروابط الاستعادة.', $settings . '?tab=members');
    }

    foreach (['uploads' => 'الرفوعات', 'cache' => 'الكاش'] as $d => $lbl) {
        if (!is_dir(APP_ROOT . '/' . $d) || !is_writable(APP_ROOT . '/' . $d)) {
            $add('danger', 'مجلد ' . $lbl . ' <code dir="ltr">' . $d . '/</code> غير قابل للكتابة؛ لن تعمل الرفوعات/التخزين المؤقت.');
        }
    }
    foreach (['gd' => 'GD (معالجة الصور)', 'mbstring' => 'mbstring', 'fileinfo' => 'fileinfo'] as $ext => $lbl) {
        if (!extension_loaded($ext)) {
            $add('danger', 'إضافة PHP المطلوبة غير مفعّلة: ' . $lbl . '.');
        }
    }
    if (PHP_VERSION_ID < 80200) {
        $add('warn', 'إصدار PHP الحالي ' . PHP_VERSION . ' قديم؛ يُنصح بـ 8.2 فأحدث لأجل الأمان والأداء.');
    }
    if (trim((string)setting('site_url', '')) === '') {
        $add('warn', 'لم يُضبط «رابط الموقع الكامل»؛ يلزم لروابط RSS والسايت ماب واستعادة كلمة المرور.', $settings);
    }
    if (trim((string)setting('site_description', '')) === '') {
        $add('info', 'أضف «وصف الموقع» لتحسين ظهوره في محركات البحث.', $settings);
    }
    if (trim((string)setting('site_logo', '')) === '' && trim((string)setting('site_logo_dark', '')) === '') {
        $add('info', 'لم يُرفع شعار للموقع؛ يُستعمل الشعار الافتراضي في الهيدر ومشاركات التواصل.', $settings . '?tab=appearance#logo');
    }
    if ((int)db_val("SELECT COUNT(*) FROM news WHERE status = 'published'") === 0) {
        $add('info', 'لا توجد أخبار منشورة بعد — انشر أول خبر ليبدأ الموقع بالظهور.', panel_url('news_edit.php'));
    }
    if (setting('r2_enabled') !== '1') {
        $add('info', 'لم تُفعَّل نسخة احتياطية خارجية (Cloudflare R2)؛ احتفظ بنسخ احتياطية دورية خارج السيرفر.', $settings . '?tab=storage#r2');
    }
    $licSt = $GLOBALS['__license_status'] ?? null;
    if (is_array($licSt) && ($licSt['state'] ?? '') !== 'valid') {
        $add('warn', e((string)($licSt['reason'] ?? 'يرجى التحقق من حالة الترخيص.')), panel_url('license.php'));
    }
    return apply_filters('admin_health_checks', $out);
}

function panel_post_action(): string
{
    if (!is_post()) {
        return '';
    }
    csrf_guard();
    return post_str('action');
}

function settings_tabs(): array
{
    return (array)apply_filters('settings_tabs', [
        'general'     => ['عام', 'settings'],
        'appearance'  => ['الشعار والمظهر', 'image'],
        'home'        => ['الصفحة الرئيسية', 'grid'],
        'social'      => ['التواصل الاجتماعي', 'globe'],
        'ai'          => ['الذكاء الاصطناعي والصوت', 'sparkles'],
        'members'     => ['الأعضاء والبريد والأمان', 'users'],
        'newsletter'  => ['النشرة البريدية', 'send'],
        'alerts'      => ['تنبيهات العاجل', 'bolt'],
        'ads'         => ['الإعلانات', 'star'],
        'storage'     => ['التخزين السحابي', 'download'],
        'maintenance' => ['الصيانة والنسخ', 'archive'],
    ]);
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