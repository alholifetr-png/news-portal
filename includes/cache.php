<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/cache.php
 *  Description : التخزين المؤقت
 *  Version     : 1.6.6 (Hooks API 1)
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

function cache_file(string $key): string
{
    return cache_dir() . '/' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $key) . '.json';
}

function cache_get(string $key, int $ttl = 120)
{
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

function cache_set(string $key, $data): void
{
    if (!cache_ready()) {
        return;
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json !== false) {
        @file_put_contents(cache_file($key), $json, LOCK_EX);
    }
}

function cache_remember(string $key, int $ttl, callable $fn)
{
    $hit = cache_get($key, $ttl);
    if ($hit !== null) {
        return $hit;
    }
    $val = $fn();
    cache_set($key, $val);
    return $val;
}

function cache_flush(): void
{
    $dir = cache_dir();
    if (!is_dir($dir)) {
        return;
    }
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
    // عدّادات التصويت المنتهية (أقدم من يوم)
    foreach (glob($dir . '/vote_*.cnt') ?: [] as $f) {
        if (time() - (int)@filemtime($f) > 86400) {
            @unlink($f);
        }
    }
}