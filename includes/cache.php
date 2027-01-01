<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/cache.php
 *  Description : التخزين المؤقت
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

function cache_dir(): string
{
    return APP_ROOT . '/cache';
}

function cache_ready(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    $dir = cache_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return $ok = false;
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
    return $ok = true;
}

/** Redis اختياري: يُفعَّل عند وجود امتداد redis وإعداد cache_driver=redis في config.php */
function cache_redis(): ?Redis
{
    static $r = null, $tried = false;
    if ($tried) {
        return $r;
    }
    $tried = true;
    $driver = (string)cfg('cache_driver', 'file');
    if ($driver !== 'redis' || !class_exists('Redis')) {
        return null;
    }
    try {
        $redis = new Redis();
        $host = (string)cfg('redis_host', '127.0.0.1');
        $port = (int)cfg('redis_port', 6379);
        $timeout = (float)cfg('redis_timeout', 1.5);
        if (!$redis->connect($host, $port, $timeout)) {
            return null;
        }
        $pass = cfg('redis_pass');
        if (is_string($pass) && $pass !== '') {
            $redis->auth($pass);
        }
        $db = (int)cfg('redis_db', 0);
        if ($db > 0) {
            $redis->select($db);
        }
        $prefix = (string)cfg('redis_prefix', 'np:');
        $redis->setOption(Redis::OPT_PREFIX, $prefix);
        $r = $redis;
    } catch (Throwable $e) {
        error_log('cache_redis: ' . $e->getMessage());
        $r = null;
    }
    return $r;
}

function cache_file(string $key): string
{
    return cache_dir() . '/' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $key) . '.json';
}

function cache_get(string $key, int $ttl = 120)
{
    $redis = cache_redis();
    if ($redis) {
        try {
            $raw = $redis->get('c:' . $key);
            if ($raw === false || $raw === null) {
                return null;
            }
            $data = json_decode((string)$raw, true);
            return json_last_error() === JSON_ERROR_NONE ? $data : null;
        } catch (Throwable $e) {
            // سقوط إلى الملفات
        }
    }
    if (!cache_ready()) {
        return null;
    }
    $f = cache_file($key);
    if (!is_file($f) || (time() - (int)@filemtime($f)) > $ttl) {
        return null;
    }
    $raw = @file_get_contents($f);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    return json_last_error() === JSON_ERROR_NONE ? $data : null;
}

function cache_set(string $key, $data, int $ttl = 300): void
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return;
    }
    $redis = cache_redis();
    if ($redis) {
        try {
            $redis->setex('c:' . $key, max(10, $ttl), $json);
            return;
        } catch (Throwable $e) {
            // سقوط إلى الملفات
        }
    }
    if (!cache_ready()) {
        return;
    }
    @file_put_contents(cache_file($key), $json, LOCK_EX);
}

function cache_remember(string $key, int $ttl, callable $fn)
{
    $hit = cache_get($key, $ttl);
    if ($hit !== null) {
        return $hit;
    }
    // قفل يمنع تزامن إعادة البناء عند انتهاء الكاش (Cache Stampede)
    $lock = cache_ready() ? @fopen(cache_file($key) . '.lock', 'c') : false;
    try {
        if ($lock && flock($lock, LOCK_EX)) {
            $hit = cache_get($key, $ttl);
            if ($hit !== null) {
                return $hit;
            }
        }
        $val = $fn();
        cache_set($key, $val, $ttl);
        return $val;
    } finally {
        if ($lock) {
            fclose($lock);
        }
    }
}

/** حذف مفاتيح Redis المطابقة للبادئة مع معالجة OPT_PREFIX وحلقات SCAN الفارغة */
function cache_redis_delete_pattern(Redis $redis, string $pattern): void
{
    $pfx = (string)cfg('redis_prefix', 'np:');
    $pfxLen = strlen($pfx);
    $it = null;
    do {
        $keys = $redis->scan($it, $pfx . $pattern, 200);
        if (is_array($keys) && $keys) {
            $clean = [];
            foreach ($keys as $k) {
                $clean[] = ($pfx !== '' && strpos($k, $pfx) === 0) ? substr($k, $pfxLen) : $k;
            }
            $redis->del($clean);
        }
    } while ($it > 0);
}

/** إبطال مفاتيح تطابق بادئة (مثلاً home_ أو cat_12_). */
function cache_flush_prefix(string $prefix): void
{
    $redis = cache_redis();
    if ($redis) {
        try {
            cache_redis_delete_pattern($redis, 'c:' . $prefix . '*');
        } catch (Throwable $e) {
            // تجاهل
        }
    }
    if (!cache_ready()) {
        return;
    }
    $safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', $prefix);
    foreach (glob(cache_dir() . '/' . $safe . '*.json') ?: [] as $f) {
        @unlink($f);
    }
}

function cache_flush(): void
{
    $redis = cache_redis();
    if ($redis) {
        try {
            cache_redis_delete_pattern($redis, 'c:*');
        } catch (Throwable $e) {
            error_log('cache_flush redis: ' . $e->getMessage());
        }
    }
    $dir = cache_dir();
    if (!is_dir($dir)) {
        return;
    }
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob($dir . '/vote_*.cnt') ?: [] as $f) {
        if (time() - (int)@filemtime($f) > 86400) {
            @unlink($f);
        }
    }
}