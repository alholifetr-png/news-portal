<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/extend.php
 *  Description : طبقة الامتدادات: custom/ والإضافات وصفحاتها وأصولها
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ============================================================
 *  طبقة الامتدادات: مجلد custom/ + الإضافات (Plugins) + functions.php
 *
 *  القاعدة الذهبية: كل ما يخص العميل يعيش داخل custom/ (وجداول plg_* وإعدادات plg.*)
 *  والمحدّث لا يلمس custom/ أبداً، فتبقى تعديلاته بعد كل تحديث.
 * ============================================================ */

$GLOBALS['__plugins_loaded'] = [];

function custom_dir(): string
{
    return APP_ROOT . '/custom';
}

function plugins_dir(): string
{
    return custom_dir() . '/plugins';
}

function plugin_valid_slug(string $slug): bool
{
    return preg_match('/^[a-z0-9][a-z0-9_\-]{0,49}$/', $slug) === 1;
}

/* ---------- اكتشاف الإضافات ---------- */

function plugin_parse_header(string $file): array
{
    $src = (string)@file_get_contents($file, false, null, 0, 4096);
    $map = [
        'Plugin Name' => 'name', 'Description' => 'description', 'Version' => 'version', 'Author' => 'author',
        'Requires API' => 'requires_api', 'Requires Core' => 'requires_core', 'Plugin URI' => 'uri',
    ];
    $out = [];
    foreach ($map as $label => $key) {
        if (preg_match('/^[ \t\/*#@]*' . preg_quote($label, '/') . '[ \t]*:[ \t]*(.+)$/mi', $src, $m)) {
            $out[$key] = trim($m[1]);
        }
    }
    return $out;
}

/** @return array<string, array<string, mixed>> */
function plugin_discover(bool $refresh = false): array
{
    static $found = null;
    if ($found !== null && !$refresh) {
        return $found;
    }
    $found = [];
    foreach (glob(plugins_dir() . '/*/plugin.php') ?: [] as $file) {
        $slug = basename(dirname($file));
        if (!plugin_valid_slug($slug)) {
            continue;
        }
        $h = plugin_parse_header($file);
        $found[$slug] = [
            'slug'          => $slug,
            'file'          => $file,
            'name'          => $h['name'] ?? $slug,
            'description'   => $h['description'] ?? '',
            'version'       => $h['version'] ?? '0.0.0',
            'author'        => $h['author'] ?? '',
            'uri'           => $h['uri'] ?? '',
            'requires_api'  => (int)($h['requires_api'] ?? 1),
            'requires_core' => $h['requires_core'] ?? '',
        ];
    }
    ksort($found);
    return $found;
}

/** مجلدات داخل custom/plugins/ لا تُعرض كإضافات، مع السبب (للتشخيص في صفحة الإضافات). @return array<string,string> */
function plugin_discover_problems(): array
{
    $out = [];
    foreach (glob(plugins_dir() . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $slug = basename($dir);
        if (!plugin_valid_slug($slug)) {
            $out[$slug] = 'اسم المجلد غير صالح (أحرف لاتينية صغيرة وأرقام و - و _ فقط)';
        } elseif (!is_file($dir . '/plugin.php')) {
            $out[$slug] = 'لا يحوي الملف plugin.php مباشرة داخله (ربما بمجلد إضافي بداخله)';
        }
    }
    return $out;
}

/** يعيد null إن كانت الإضافة متوافقة، وإلا سبب عدم التوافق. */
function plugin_incompat_reason(array $meta): ?string
{
    $api = (int)$meta['requires_api'];
    if ($api > APP_API_VERSION) {
        return "تتطلب واجهة إضافات أحدث (API {$api}) والنظام الحالي API " . APP_API_VERSION . '.';
    }
    if ($api < APP_API_MIN) {
        return "مكتوبة لواجهة قديمة (API {$api}) لم تعد مدعومة (الحد الأدنى API " . APP_API_MIN . '). حدّث الإضافة.';
    }
    if ($meta['requires_core'] !== '' && version_compare(APP_VERSION, (string)$meta['requires_core'], '<')) {
        return 'تتطلب إصدار النظام ' . $meta['requires_core'] . ' أو أحدث.';
    }
    return null;
}

/* ---------- الحالة (مفعّلة/معطّلة/أخطاء) ---------- */

function plugin_active_list(): array
{
    $raw = json_decode((string)setting('active_plugins', '[]'), true);
    if (!is_array($raw)) {
        return [];
    }
    return array_values(array_filter($raw, fn($s) => is_string($s) && plugin_valid_slug($s)));
}

function plugin_is_active(string $slug): bool
{
    return in_array($slug, plugin_active_list(), true);
}

function plugin_set_active_list(array $list): void
{
    set_setting('active_plugins', (string)json_encode(array_values(array_unique($list))));
}

function plugin_enable(string $slug): ?string
{
    $all = plugin_discover();
    if (!isset($all[$slug])) {
        return 'الإضافة غير موجودة.';
    }
    if ($why = plugin_incompat_reason($all[$slug])) {
        return $why;
    }
    $list = plugin_active_list();
    $list[] = $slug;
    plugin_set_active_list($list);
    plugin_clear_error($slug);
    do_action('plugin_enabled', $slug);
    return null;
}

function plugin_disable(string $slug): void
{
    plugin_set_active_list(array_diff(plugin_active_list(), [$slug]));
    do_action('plugin_disabled', $slug);
}

function plugin_error_info(string $slug): ?array
{
    $raw = setting('plg.' . $slug . '._error', '');
    $d = $raw !== '' ? json_decode((string)$raw, true) : null;
    return is_array($d) ? $d : null;
}

function plugin_record_error(string $slug, string $msg): void
{
    static $seen = [];
    $msg = mb_substr($msg, 0, 400);
    if (isset($seen[$slug]) || $slug === 'functions.php') {
        return;
    }
    $seen[$slug] = true;
    try {
        $cur = plugin_error_info($slug);
        if (!$cur || ($cur['msg'] ?? '') !== $msg) {
            set_setting('plg.' . $slug . '._error', (string)json_encode(['msg' => $msg, 'at' => now()], JSON_UNESCAPED_UNICODE));
        }
    } catch (Throwable $e) {
    }
}

function plugin_clear_error(string $slug): void
{
    try {
        db_delete('settings', 'skey = ?', ['plg.' . $slug . '._error']);
        settings_all(true);
    } catch (Throwable $e) {
    }
}

/** تعطيل تلقائي لإضافة سبّبت خطأ قاتلاً أو فشلت عند التحميل، حتى لا يتعطل الموقع. */
function plugin_auto_disable(string $slug, string $msg): void
{
    if ($slug === 'functions.php') {
        return;
    }
    plugin_record_error($slug, 'عُطّلت تلقائياً: ' . $msg);
    try {
        plugin_set_active_list(array_diff(plugin_active_list(), [$slug]));
    } catch (Throwable $e) {
    }
}

/* ---------- إعدادات الإضافة وترحيلات قاعدة البيانات ---------- */

function plugin_option_key(string $slug, string $key): string
{
    $k = 'plg.' . $slug . '.' . preg_replace('/[^a-z0-9_.\-]/i', '_', $key);
    return substr($k, 0, 100);
}

function plugin_option(string $slug, string $key, $default = null)
{
    $all = settings_all();
    $k = plugin_option_key($slug, $key);
    return array_key_exists($k, $all) ? $all[$k] : $default;
}

function plugin_option_set(string $slug, string $key, string $value): void
{
    set_setting(plugin_option_key($slug, $key), $value);
}

function plugin_table(string $slug, string $name): string
{
    return 'plg_' . preg_replace('/[^a-z0-9]/', '_', strtolower($slug)) . '_' . preg_replace('/[^a-z0-9]/', '_', strtolower($name));
}

/**
 * ترحيلات هيكل قاعدة بيانات الإضافة: [رقم => function(PDO $pdo, bool $sqlite)].
 * تُنفَّذ مرة واحدة لكل رقم بالترتيب، ويُحفظ آخر رقم منفَّذ.
 */
function plugin_migrate(string $slug, array $steps): void
{
    ksort($steps);
    $cur = (int)plugin_option($slug, '_db_version', '0');
    foreach ($steps as $ver => $fn) {
        if ((int)$ver <= $cur || !is_callable($fn)) {
            continue;
        }
        $fn(db(), db_driver() === 'sqlite');
        plugin_option_set($slug, '_db_version', (string)(int)$ver);
        $cur = (int)$ver;
    }
}

/* ---------- تسجيل الصفحات ---------- */

$GLOBALS['__ext_pages'] = ['front' => [], 'panel' => []];

/**
 * صفحة عامة على الرابط ext.php?p=<slug>
 * $opts: title, nav (bool يضيفها لقائمة الموقع), nav_label, meta_desc
 */
function register_front_page(string $slug, callable $render, array $opts = []): void
{
    if (!plugin_valid_slug($slug)) {
        return;
    }
    $GLOBALS['__ext_pages']['front'][$slug] = ['render' => $render, 'opts' => $opts, 'owner' => $GLOBALS['__hook_owner']];
}

/**
 * صفحة في لوحة التحكم على الرابط admin/ext.php?p=<slug>
 * $opts: title, menu(bool), label, icon, roles(array), panel('admin'|'staff'|'both'), group
 */
function register_panel_page(string $slug, callable $render, array $opts = []): void
{
    if (!plugin_valid_slug($slug)) {
        return;
    }
    $GLOBALS['__ext_pages']['panel'][$slug] = ['render' => $render, 'opts' => $opts, 'owner' => $GLOBALS['__hook_owner']];
}

function ext_front_url(string $slug): string
{
    return pretty_urls() ? url('p/' . rawurlencode($slug)) : url('ext.php?p=' . rawurlencode($slug));
}

/** عناصر إضافية في قائمة الموقع الرئيسية: صفحات الإضافات (nav=true) + مرشّح front_nav_items. */
function ext_front_nav_items(): array
{
    $items = [];
    foreach ($GLOBALS['__ext_pages']['front'] as $slug => $pg) {
        if (!empty($pg['opts']['nav'])) {
            $items[] = ['key' => $slug, 'label' => (string)($pg['opts']['nav_label'] ?? $pg['opts']['title'] ?? $slug), 'url' => ext_front_url($slug), 'icon' => (string)($pg['opts']['icon'] ?? '')];
        }
    }
    $items = (array)apply_filters('front_nav_items', $items);
    return array_values(array_filter($items, fn($i) => is_array($i) && !empty($i['url']) && !empty($i['label'])));
}

function ext_panel_url(string $slug): string
{
    return panel_url('ext.php?p=' . rawurlencode($slug));
}

function ext_panel_page_allowed(array $page, string $role, string $panel): bool
{
    $o = $page['opts'];
    $target = (string)($o['panel'] ?? 'admin');
    if ($target !== 'both' && $target !== $panel) {
        return false;
    }
    $roles = (array)($o['roles'] ?? ['admin']);
    return in_array($role, $roles, true);
}

/** تشغيل دالة عرض صفحة مع نسبة أي خطأ قاتل لصاحبها. */
function ext_run_page(array $page, ...$args): string
{
    $prev = $GLOBALS['__hook_owner'];
    $GLOBALS['__hook_owner'] = $page['owner'];
    ob_start();
    try {
        $ret = ($page['render'])(...$args);
        $out = (string)ob_get_clean();
        if (is_string($ret)) {
            $out .= $ret;
        }
        return $out;
    } catch (Throwable $e) {
        ob_end_clean();
        hook_report_error('page', $page['owner'], $e);
        return '<div class="flash flash-error"><span>تعذّر عرض هذه الصفحة بسبب خطأ في الإضافة.</span></div>';
    } finally {
        $GLOBALS['__hook_owner'] = $prev;
    }
}

/* ---------- الأصول (CSS/JS) ---------- */

$GLOBALS['__ext_assets'] = [];

/** تسجيل ملف CSS/JS. $scope: front | panel | all.  $type: style | script */
function enqueue_asset(string $type, string $handle, string $url, string $scope = 'front', bool $inFooter = true): void
{
    $GLOBALS['__ext_assets'][$type . ':' . $handle] = ['type' => $type, 'url' => $url, 'scope' => $scope, 'footer' => $inFooter];
}

function enqueue_style(string $handle, string $url, string $scope = 'front'): void
{
    enqueue_asset('style', $handle, $url, $scope);
}

function enqueue_script(string $handle, string $url, string $scope = 'front', bool $inFooter = true): void
{
    enqueue_asset('script', $handle, $url, $scope, $inFooter);
}

function custom_asset_url(string $rel): string
{
    $rel = ltrim($rel, '/');
    $f = custom_dir() . '/' . $rel;
    return url('custom/' . $rel) . (is_file($f) ? '?v=' . filemtime($f) : '');
}

function plugin_asset_url(string $slug, string $rel): string
{
    return custom_asset_url('plugins/' . $slug . '/assets/' . ltrim($rel, '/'));
}

function ext_scope(): string
{
    return defined('PANEL') ? 'panel' : 'front';
}

/** يُضاف داخل <head> بعد كل أوراق النمط الأساسية (فتتغلّب عليها). */
function ext_head_html(): string
{
    $scope = ext_scope();
    $out = '';
    $auto = $scope === 'panel' ? 'admin' : 'custom';
    if (is_file(custom_dir() . '/assets/' . $auto . '.css')) {
        $out .= '<link rel="stylesheet" href="' . e(custom_asset_url('assets/' . $auto . '.css')) . '">' . "\n";
    }
    foreach ($GLOBALS['__ext_assets'] as $a) {
        if ($a['type'] === 'style' && ($a['scope'] === $scope || $a['scope'] === 'all')) {
            $out .= '<link rel="stylesheet" href="' . e($a['url']) . '">' . "\n";
        } elseif ($a['type'] === 'script' && !$a['footer'] && ($a['scope'] === $scope || $a['scope'] === 'all')) {
            $out .= '<script src="' . e($a['url']) . '" defer></script>' . "\n";
        }
    }
    return $out . capture_action($scope . '_head');
}

/** يُضاف قبل </body>. */
function ext_footer_html(): string
{
    $scope = ext_scope();
    $out = capture_action($scope . '_footer');
    $auto = $scope === 'panel' ? 'admin' : 'custom';
    if (is_file(custom_dir() . '/assets/' . $auto . '.js')) {
        $out .= '<script src="' . e(custom_asset_url('assets/' . $auto . '.js')) . '" defer></script>' . "\n";
    }
    foreach ($GLOBALS['__ext_assets'] as $a) {
        if ($a['type'] === 'script' && $a['footer'] && ($a['scope'] === $scope || $a['scope'] === 'all')) {
            $out .= '<script src="' . e($a['url']) . '" defer></script>' . "\n";
        }
    }
    return $out;
}

/* ---------- تجاوز القوالب الجزئية (آخر حل) ---------- */

/** يعيد مسار القالب الجزئي: نسخة العميل في custom/views/partials/ إن وُجدت وإلا الأصلية. */
function ext_partial(string $name): string
{
    $name = basename($name);
    $custom = custom_dir() . '/views/partials/' . $name;
    if (is_file($custom) && !ext_safe_mode()) {
        return $custom;
    }
    return APP_ROOT . '/includes/partials/' . $name;
}

function ext_view_overrides(): array
{
    $out = [];
    foreach (glob(custom_dir() . '/views/partials/*.php') ?: [] as $f) {
        $out[] = basename($f);
    }
    return $out;
}

/* ---------- الوضع الآمن ---------- */

function ext_safe_mode(): bool
{
    static $v = null;
    if ($v === null) {
        $v = cfg('plugins_disabled', false) === true || is_file(custom_dir() . '/DISABLE_PLUGINS');
    }
    return $v;
}

/* ---------- نموذج إعدادات جاهز للإضافات ---------- */

/**
 * يعرض ويحفظ نموذج إعدادات لإضافة (داخل صفحة لوحة).
 * $fields: مفتاح => ['label'=>..., 'type'=>text|textarea|number|checkbox|select|color, 'default'=>..., 'options'=>[قيمة=>نص], 'help'=>...]
 */
function ext_settings_form(string $slug, array $fields, string $title = 'الإعدادات'): string
{
    if (is_post() && post_str('action') === 'save_plugin_settings' && post_str('plugin') === $slug) {
        csrf_guard();
        foreach ($fields as $k => $f) {
            $t = (string)($f['type'] ?? 'text');
            if ($t === 'checkbox') {
                $v = isset($_POST['f_' . $k]) ? '1' : '0';
            } else {
                $v = post_str('f_' . $k);
                if ($t === 'select' && !array_key_exists($v, (array)($f['options'] ?? []))) {
                    $v = (string)($f['default'] ?? '');
                }
                if ($t === 'color' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) {
                    $v = (string)($f['default'] ?? '#000000');
                }
                if ($t === 'number') {
                    $v = (string)(is_numeric($v) ? $v + 0 : ($f['default'] ?? 0));
                }
                $v = mb_substr($v, 0, 4000);
            }
            plugin_option_set($slug, (string)$k, $v);
        }
        flash('success', 'تم حفظ الإعدادات.');
        redirect_self();
    }
    $h = '<form method="post" class="panel-card"><div class="side-title">' . e($title) . '</div>' . csrf_field()
        . '<input type="hidden" name="action" value="save_plugin_settings"><input type="hidden" name="plugin" value="' . e($slug) . '">';
    foreach ($fields as $k => $f) {
        $t = (string)($f['type'] ?? 'text');
        $val = (string)plugin_option($slug, (string)$k, (string)($f['default'] ?? ''));
        $id = 'f_' . $k;
        $h .= '<div style="margin-bottom:14px">';
        if ($t === 'checkbox') {
            $h .= '<label><input type="checkbox" name="' . e($id) . '" value="1"' . ($val === '1' ? ' checked' : '') . '> ' . e((string)($f['label'] ?? $k)) . '</label>';
        } else {
            $h .= '<label class="lbl" for="' . e($id) . '">' . e((string)($f['label'] ?? $k)) . '</label>';
            if ($t === 'textarea') {
                $h .= '<textarea class="in" id="' . e($id) . '" name="' . e($id) . '" rows="4">' . e($val) . '</textarea>';
            } elseif ($t === 'select') {
                $h .= '<select class="in" id="' . e($id) . '" name="' . e($id) . '">';
                foreach ((array)($f['options'] ?? []) as $ov => $ol) {
                    $h .= '<option value="' . e((string)$ov) . '"' . ((string)$ov === $val ? ' selected' : '') . '>' . e((string)$ol) . '</option>';
                }
                $h .= '</select>';
            } else {
                $h .= '<input class="in" id="' . e($id) . '" name="' . e($id) . '" type="' . e(in_array($t, ['number', 'color'], true) ? $t : 'text') . '" value="' . e($val) . '">';
            }
        }
        if (!empty($f['help'])) {
            $h .= '<small class="muted">' . e((string)$f['help']) . '</small>';
        }
        $h .= '</div>';
    }
    return $h . '<button class="btn btn-primary" type="submit">حفظ</button></form>';
}

/* ---------- الإقلاع ---------- */

function ext_load_file(string $file, string $owner): void
{
    $prev = $GLOBALS['__hook_owner'];
    $GLOBALS['__hook_owner'] = $owner;
    try {
        (static function (string $__f): void {
            require $__f;
        })($file);
    } finally {
        $GLOBALS['__hook_owner'] = $prev;
    }
}

function ext_boot(): void
{
    static $booted = false;
    if ($booted || defined('APP_INSTALLING') || !is_file(APP_ROOT . '/includes/config.php')) {
        return;
    }
    $booted = true;

    // شبكة أمان: خطأ قاتل داخل إضافة → تعطيلها تلقائياً ليعمل الموقع في الطلب التالي
    register_shutdown_function(static function (): void {
        $err = error_get_last();
        $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
        $owner = $GLOBALS['__hook_owner'] ?? null;
        if ($err && in_array($err['type'], $fatal, true) && is_string($owner) && $owner !== '') {
            try {
                plugin_auto_disable($owner, 'خطأ قاتل: ' . $err['message'] . ' @ ' . basename((string)$err['file']) . ':' . $err['line']);
            } catch (Throwable $e) {
            }
        }
    });

    if (!ext_safe_mode()) {
        $fn = custom_dir() . '/functions.php';
        if (is_file($fn)) {
            try {
                ext_load_file($fn, 'functions.php');
            } catch (Throwable $e) {
                hook_report_error('functions.php', null, $e);
            }
        }

        $all = plugin_discover();
        foreach (plugin_active_list() as $slug) {
            if (!isset($all[$slug])) {
                continue;
            }
            $meta = $all[$slug];
            if ($why = plugin_incompat_reason($meta)) {
                plugin_auto_disable($slug, $why);
                continue;
            }
            try {
                ext_load_file($meta['file'], $slug);
                $GLOBALS['__plugins_loaded'][$slug] = true;
            } catch (Throwable $e) {
                hook_report_error('load', $slug, $e);
                plugin_auto_disable($slug, get_class($e) . ': ' . $e->getMessage());
            }
        }
    }

    do_action('plugins_loaded');

    // أول طلب بعد تحديث النظام: أخبر الإضافات لتُرحّل بياناتها إن لزم
    $prevVer = (string)setting('core_version', '');
    if ($prevVer !== APP_VERSION) {
        try {
            set_setting('core_version', APP_VERSION);
        } catch (Throwable $e) {
        }
        if ($prevVer !== '') {
            do_action('core_updated', $prevVer, APP_VERSION);
        }
    }
    do_action('init');
}
