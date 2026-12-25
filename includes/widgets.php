<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/widgets.php
 *  Description : مواضع الإضافات (Zones) والودجتات في الصفحة الرئيسية
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ============================================================
 *  مواضع الإضافات (Zones) والودجتات (Widgets)
 *
 *  الصفحة الرئيسية مقسَّمة إلى «مواضع» ثابتة الأسماء (ext_zones). تسجّل الإضافة ودجت عبر
 *  register_widget() دون أن تحدد مكانه بالضرورة؛ والمدير يختار الموضع والترتيب من
 *  لوحة التحكم ← الإضافات ← «مواضع الإضافات». الاختيار محفوظ في قاعدة البيانات
 *  (إعداد ext_widget_placement) فلا يضيع عند تحديث النظام أو الإضافة.
 *
 *  كل موضع هو أيضاً خطاف Action بنفس الاسم (do_action) فتبقى الإضافات التي تستمع له مباشرة تعمل.
 * ============================================================ */

/** @var array<string, array{render: callable, opts: array, owner: ?string}> */
$GLOBALS['__ext_widgets'] = [];

/**
 * المواضع المتاحة. المفتاح = اسم الخطاف. الحقول:
 *  label/hint: للعرض في اللوحة، area: full|main|side (لرسم الخريطة)،
 *  container: يُغلَّف بـ .container (للمواضع خارج عمود التخطيط)، widget: يضيف صنف .widget (الشريط الجانبي).
 */
function ext_zones(): array
{
    static $z = null;
    if ($z === null) {
        $z = (array)apply_filters('ext_zones', [
            'home_top'            => ['label' => 'أعلى الصفحة الرئيسية', 'hint' => 'قبل قسم الأخبار المميزة', 'area' => 'full', 'container' => true, 'widget' => false],
            'home_after_hero'     => ['label' => 'بعد الأخبار المميزة', 'hint' => 'مباشرةً تحت صور الواجهة الكبيرة', 'area' => 'full', 'container' => true, 'widget' => false],
            'home_main_top'       => ['label' => 'أعلى عمود الأخبار', 'hint' => 'قبل «آخر الأخبار»', 'area' => 'main', 'container' => false, 'widget' => false],
            'home_after_latest'   => ['label' => 'بعد «آخر الأخبار»', 'hint' => 'بين شبكة الأخبار وأقسام التصنيفات', 'area' => 'main', 'container' => false, 'widget' => false],
            'home_main_bottom'    => ['label' => 'أسفل عمود الأخبار', 'hint' => 'بعد أقسام التصنيفات', 'area' => 'main', 'container' => false, 'widget' => false],
            'home_sidebar_top'    => ['label' => 'أعلى الشريط الجانبي', 'hint' => 'فوق «الأكثر قراءة»', 'area' => 'side', 'container' => false, 'widget' => true],
            'home_sidebar_bottom' => ['label' => 'أسفل الشريط الجانبي', 'hint' => 'بعد «الوسوم الشائعة»', 'area' => 'side', 'container' => false, 'widget' => true],
            'home_after_layout'   => ['label' => 'بعد الأخبار والشريط الجانبي', 'hint' => 'عرض كامل قبل مكتبة الصور', 'area' => 'full', 'container' => true, 'widget' => false],
            'home_after_photos'   => ['label' => 'بعد مكتبة الصور', 'hint' => 'عرض كامل بعد معرض الصور', 'area' => 'full', 'container' => true, 'widget' => false],
            'home_bottom'         => ['label' => 'أسفل الصفحة الرئيسية', 'hint' => 'بعد مكتبة الفيديو وقبل الذيل', 'area' => 'full', 'container' => true, 'widget' => false],
        ]);
        foreach ($z as $k => $v) {
            if (!is_string($k) || !preg_match('/^[a-z][a-z0-9_]{1,59}$/', $k) || !is_array($v)) {
                unset($z[$k]);
                continue;
            }
            $z[$k] = $v + ['label' => $k, 'hint' => '', 'area' => 'full', 'container' => false, 'widget' => false];
        }
    }
    return $z;
}

/**
 * تسجيل ودجت.
 * $render(string $zone, array $ctx): يطبع HTML أو يعيده كنص.
 * $opts: title (اسم العرض في اللوحة), description, default_zone (موضع افتراضي قبل أن يختار المدير), default_order
 */
function register_widget(string $id, callable $render, array $opts = []): void
{
    if (!plugin_valid_slug($id)) {
        return;
    }
    $GLOBALS['__ext_widgets'][$id] = ['render' => $render, 'opts' => $opts, 'owner' => $GLOBALS['__hook_owner']];
}

/** اختيارات المدير المحفوظة: [id => ['zone' => string, 'order' => int]] (zone فارغ = مخفي). */
function ext_widget_saved_placements(): array
{
    $raw = json_decode((string)setting('ext_widget_placement', '{}'), true);
    $out = [];
    if (is_array($raw)) {
        foreach ($raw as $id => $p) {
            if (is_string($id) && is_array($p)) {
                $out[$id] = ['zone' => (string)($p['zone'] ?? ''), 'order' => (int)($p['order'] ?? 10)];
            }
        }
    }
    return $out;
}

/** الموضع الفعلي لودجت: ما اختاره المدير، وإلا الافتراضي الذي سجّلته الإضافة، وإلا مخفي. */
function ext_widget_placement(string $id): array
{
    $saved = ext_widget_saved_placements();
    $w = $GLOBALS['__ext_widgets'][$id] ?? null;
    if (isset($saved[$id])) {
        $p = $saved[$id];
        $p['source'] = 'admin';
    } else {
        $p = ['zone' => (string)($w['opts']['default_zone'] ?? ''), 'order' => (int)($w['opts']['default_order'] ?? 10), 'source' => 'default'];
    }
    if ($p['zone'] !== '' && !isset(ext_zones()[$p['zone']])) {
        $p['zone'] = '';
    }
    return $p;
}

/** يحفظ اختيارات المدير (يدمجها مع المحفوظ مسبقاً حتى لا تضيع اختيارات إضافات معطّلة حالياً). */
function ext_widget_save_placements(array $input): void
{
    $zones = ext_zones();
    $all = ext_widget_saved_placements();
    foreach ($input as $id => $p) {
        if (!is_string($id) || !plugin_valid_slug($id) || !is_array($p)) {
            continue;
        }
        $zone = (string)($p['zone'] ?? '');
        if ($zone !== '' && !isset($zones[$zone])) {
            $zone = '';
        }
        $all[$id] = ['zone' => $zone, 'order' => max(-999, min(999, (int)($p['order'] ?? 10)))];
    }
    set_setting('ext_widget_placement', (string)json_encode($all, JSON_UNESCAPED_UNICODE));
}

function ext_zones_debug(): bool
{
    static $v = null;
    if ($v === null) {
        $v = get_str('ext_zones') === '1' && function_exists('current_user') && (current_user()['role'] ?? '') === 'admin';
    }
    return $v;
}

/** يعيد HTML الودجتات المعيّنة لموضع (بترتيبها) مع عزل أي خطأ داخل الإضافة. */
function ext_render_widgets(string $zone, array $ctx = []): string
{
    $zones = ext_zones();
    if (!isset($zones[$zone]) || !$GLOBALS['__ext_widgets']) {
        return '';
    }
    $items = [];
    foreach ($GLOBALS['__ext_widgets'] as $id => $w) {
        $p = ext_widget_placement($id);
        if ($p['zone'] === $zone) {
            $items[] = [$p['order'], $id, $w];
        }
    }
    usort($items, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

    $cls = $zones[$zone]['widget'] ? ' widget' : '';
    $html = '';
    foreach ($items as [, $id, $w]) {
        $prev = $GLOBALS['__hook_owner'];
        $GLOBALS['__hook_owner'] = $w['owner'];
        $lvl = ob_get_level();
        ob_start();
        try {
            $ret = ($w['render'])($zone, $ctx);
            $out = (string)ob_get_clean();
            if (is_string($ret)) {
                $out .= $ret;
            }
        } catch (Throwable $e) {
            while (ob_get_level() > $lvl) {
                ob_end_clean();
            }
            hook_report_error('widget:' . $id, $w['owner'], $e);
            $out = '';
        } finally {
            $GLOBALS['__hook_owner'] = $prev;
        }
        if (trim($out) !== '') {
            $html .= '<div class="ext-widget ext-widget-' . e($id) . $cls . '">' . $out . '</div>';
        }
    }
    if ($html === '') {
        return '';
    }
    $wrap = 'ext-zone ext-zone-' . e($zone) . ($zones[$zone]['container'] ? ' container' : '');
    return '<div class="' . $wrap . '">' . $html . '</div>';
}

/**
 * نقطة موضع في القالب: تطلق الخطاف (للمتوافقية) ثم تعرض ودجتات هذا الموضع.
 * للمدير: أضف ?ext_zones=1 لرابط الصفحة الرئيسية لرؤية حدود كل موضع واسمه.
 */
function ext_zone(string $zone, ...$args): void
{
    do_action($zone, ...$args);
    $ctx = $args ? ['args' => $args] : [];
    echo ext_render_widgets($zone, $ctx);
    if (ext_zones_debug() && isset(ext_zones()[$zone])) {
        $z = ext_zones()[$zone];
        echo '<div class="ext-zone-debug' . ($z['container'] ? ' container' : '') . '" dir="rtl"><span>' . e($zone) . ' — ' . e((string)$z['label']) . '</span></div>';
    }
}
