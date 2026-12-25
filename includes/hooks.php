<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/hooks.php
 *  Description : نظام الخطافات (Actions/Filters) للإضافات
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ============================================================
 *  نظام الخطافات (Hooks) — الواجهة الثابتة للإضافات
 *  - الإجراءات (Actions): نقاط يُنفَّذ عندها كود إضافي.   add_action / do_action
 *  - المرشِّحات (Filters): نقاط تُعدَّل عندها قيمة.        add_filter / apply_filters
 *  أي استدعاء يفشل (Exception/Error) لا يوقف الموقع: يُسجَّل الخطأ ويُتجاوَز.
 *  الخطافات الموثّقة في docs/HOOKS.md لا تُحذف ولا يتغيّر توقيعها ضمن نفس APP_API_VERSION.
 * ============================================================ */

/** @var array<string, array<int, array<int, array{fn: callable, args: int, owner: ?string}>>> */
$GLOBALS['__hooks'] = [];
/** الإضافة التي تُحمَّل أو تُنفَّذ حالياً (لنسب الأخطاء القاتلة لها). */
$GLOBALS['__hook_owner'] = null;
$GLOBALS['__hook_errors'] = [];

function hook_register(string $tag, callable $fn, int $priority, int $args): void
{
    $GLOBALS['__hooks'][$tag][$priority][] = ['fn' => $fn, 'args' => max(0, $args), 'owner' => $GLOBALS['__hook_owner']];
}

function add_action(string $tag, callable $fn, int $priority = 10, int $acceptedArgs = 10): void
{
    hook_register($tag, $fn, $priority, $acceptedArgs);
}

function add_filter(string $tag, callable $fn, int $priority = 10, int $acceptedArgs = 10): void
{
    hook_register($tag, $fn, $priority, $acceptedArgs);
}

function has_hook(string $tag): bool
{
    return !empty($GLOBALS['__hooks'][$tag]);
}

function has_action(string $tag): bool
{
    return has_hook($tag);
}

function has_filter(string $tag): bool
{
    return has_hook($tag);
}

/** يزيل استدعاءً مسجَّلاً (يُقارَن بالمعرّف نفسه، يصلح لدوال مسمّاة). */
function remove_hook(string $tag, callable $fn, int $priority = 10): bool
{
    foreach ($GLOBALS['__hooks'][$tag][$priority] ?? [] as $i => $h) {
        if ($h['fn'] == $fn) {
            unset($GLOBALS['__hooks'][$tag][$priority][$i]);
            return true;
        }
    }
    return false;
}

function remove_action(string $tag, callable $fn, int $priority = 10): bool
{
    return remove_hook($tag, $fn, $priority);
}

function remove_filter(string $tag, callable $fn, int $priority = 10): bool
{
    return remove_hook($tag, $fn, $priority);
}

function hook_report_error(string $tag, ?string $owner, Throwable $e): void
{
    $msg = '[hook ' . $tag . ($owner ? ' / plugin ' . $owner : '') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    error_log($msg);
    $GLOBALS['__hook_errors'][] = $msg;
    if ($owner !== null && function_exists('plugin_record_error')) {
        plugin_record_error($owner, $msg);
    }
}

/** ينفّذ كل المستمعين على الوسم بالترتيب (الأولوية الأصغر أولاً). */
function do_action(string $tag, ...$args): void
{
    if (empty($GLOBALS['__hooks'][$tag])) {
        return;
    }
    $levels = $GLOBALS['__hooks'][$tag];
    ksort($levels);
    foreach ($levels as $list) {
        foreach ($list as $h) {
            $prev = $GLOBALS['__hook_owner'];
            $GLOBALS['__hook_owner'] = $h['owner'];
            try {
                ($h['fn'])(...array_slice($args, 0, $h['args']));
            } catch (Throwable $e) {
                hook_report_error($tag, $h['owner'], $e);
            } finally {
                $GLOBALS['__hook_owner'] = $prev;
            }
        }
    }
}

/** يمرّر القيمة عبر كل المرشِّحات؛ كل مرشِّح يستلم القيمة الحالية أولاً ثم بقية المعاملات. */
function apply_filters(string $tag, $value, ...$args)
{
    if (empty($GLOBALS['__hooks'][$tag])) {
        return $value;
    }
    $levels = $GLOBALS['__hooks'][$tag];
    ksort($levels);
    foreach ($levels as $list) {
        foreach ($list as $h) {
            $prev = $GLOBALS['__hook_owner'];
            $GLOBALS['__hook_owner'] = $h['owner'];
            try {
                $value = ($h['fn'])(...array_slice(array_merge([$value], $args), 0, max(1, $h['args'])));
            } catch (Throwable $e) {
                hook_report_error($tag, $h['owner'], $e);
            } finally {
                $GLOBALS['__hook_owner'] = $prev;
            }
        }
    }
    return $value;
}

/** يلتقط مخرجات إجراء كنص (مفيد للقوالب). */
function capture_action(string $tag, ...$args): string
{
    ob_start();
    try {
        do_action($tag, ...$args);
    } finally {
        $out = (string)ob_get_clean();
    }
    return $out;
}
