<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/rate_limit.php
 *  Description : تحديد معدل الطلبات
 *  Version     : 2.2.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/**
 * حد معدّل الطلبات المبني على ملفات داخل cache/rl/ (خفيف ولا يحتاج Redis).
 * المفتاح = نوع العملية + معرّف (IP أو user_id).
 * يُرجع true إن كان الطلب مسموحاً، وfalse إن تجاوز الحد.
 */
function rate_limit_dir(): string
{
    $d = cache_dir() . '/rl';
    if (cache_ready() && !is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    return $d;
}

function rate_limit_key(string $bucket, string $id): string
{
    return preg_replace('/[^A-Za-z0-9_\-.]/', '_', $bucket) . '_' . substr(hash('sha256', $id), 0, 24);
}

/**
 * @param string $bucket اسم المجموعة (api_search, comment, upload, subscribe, …)
 * @param string $id    معرّف الطالب (IP أو user:123)
 * @param int    $limit أقصى عدد طلبات في النافذة
 * @param int    $windowSeconds طول النافذة بالثواني
 */
function rate_limit_hit(string $bucket, string $id, int $limit, int $windowSeconds): bool
{
    if ($limit < 1 || $windowSeconds < 1) {
        return true;
    }
    $dir = rate_limit_dir();
    if (!is_dir($dir)) {
        return true; // لا نمنع إن تعذّر التخزين
    }
    $f = $dir . '/' . rate_limit_key($bucket, $id) . '.json';
    // قفل حصري على القراءة والكتابة معاً: الطلبات المتزامنة لا تتجاوز الحد
    $h = @fopen($f, 'c+');
    if (!$h) {
        return true;
    }
    flock($h, LOCK_EX);
    $now = time();
    $d = json_decode((string)stream_get_contents($h), true);
    if (!is_array($d) || (int)($d['t'] ?? 0) + $windowSeconds < $now) {
        $d = ['t' => $now, 'n' => 0];
    }
    $allowed = (int)$d['n'] < $limit;
    if ($allowed) {
        $d['n'] = (int)$d['n'] + 1;
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, (string)json_encode($d));
    }
    flock($h, LOCK_UN);
    fclose($h);
    return $allowed;
}

/** عدد الطلبات المتبقية في النافذة الحالية (للتوضيح في الردود). */
function rate_limit_remaining(string $bucket, string $id, int $limit, int $windowSeconds): int
{
    $dir = rate_limit_dir();
    $f = $dir . '/' . rate_limit_key($bucket, $id) . '.json';
    if (!is_file($f)) {
        return $limit;
    }
    $d = json_decode((string)@file_get_contents($f), true);
    $now = time();
    if (!is_array($d) || (int)($d['t'] ?? 0) + $windowSeconds < $now) {
        return $limit;
    }
    return max(0, $limit - (int)($d['n'] ?? 0));
}

/** تنظيف دوري لملفات الحدود المنتهية. */
function rate_limit_gc(): void
{
    if (random_int(1, 40) !== 1) {
        return;
    }
    $dir = rate_limit_dir();
    if (!is_dir($dir)) {
        return;
    }
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        if (time() - (int)@filemtime($f) > 172800) {
            @unlink($f);
        }
    }
}

/**
 * يفرض الحد ويرد بـ 429 JSON إن تجاوز. للاستخدام في واجهات API.
 * @return void يخرج من السكربت عند التجاوز
 */
function rate_limit_guard(string $bucket, int $limit, int $windowSeconds, ?string $id = null): void
{
    rate_limit_gc();
    $id = $id ?? client_ip();
    if (rate_limit_hit($bucket, $id, $limit, $windowSeconds)) {
        return;
    }
    header('Retry-After: ' . $windowSeconds);
    // متصفح يطلب صفحة: رسالة مقروءة بدل JSON خام
    if (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') !== false) {
        http_response_code(429);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>طلبات كثيرة</title></head>'
            . '<body style="font-family:system-ui,sans-serif;text-align:center;padding:60px 20px">'
            . '<h1>طلبات كثيرة</h1><p>تجاوزت الحد المسموح. انتظر قليلاً ثم حاول مجدداً.</p></body></html>';
        exit;
    }
    if (function_exists('json_out')) {
        json_out([
            'ok'    => false,
            'error' => 'تجاوزت الحد المسموح من الطلبات. حاول بعد قليل.',
            'retry_after' => $windowSeconds,
        ], 429);
    }
    http_response_code(429);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Too Many Requests';
    exit;
}

/** حدود افتراضية قابلة للتجاوز عبر الإعدادات. */
function rate_limit_defaults(): array
{
    return [
        'api_search'   => [30, 60],   // 30 طلب بحث / دقيقة
        'api_breaking' => [60, 60],
        'comment'      => [8, 300],   // 8 تعليقات / 5 دقائق
        'upload'       => [20, 600],  // 20 رفع / 10 دقائق
        'subscribe'    => [5, 3600],
        'forgot'       => [5, 900],
        'register'     => [8, 3600],
        'login'        => [30, 300],  // 30 محاولة دخول / 5 دقائق لكل IP
        'panel_search' => [40, 60],
    ];
}

function rate_limit_for(string $bucket): array
{
    $defs = rate_limit_defaults();
    $pair = $defs[$bucket] ?? [30, 60];
    $limit = max(1, (int)setting('rl_' . $bucket . '_limit', (string)$pair[0]));
    $win = max(10, (int)setting('rl_' . $bucket . '_window', (string)$pair[1]));
    return [$limit, $win];
}
