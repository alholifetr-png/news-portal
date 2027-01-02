<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : manifest.php
 *  Description : ملف PWA manifest
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/manifest+json; charset=utf-8');
echo json_encode([
    'name'             => (string)setting('site_name'),
    'short_name'       => mb_substr((string)setting('site_name'), 0, 12),
    'description'      => (string)setting('site_description'),
    'start_url'        => url(''),
    'scope'            => url(''),
    'display'          => 'standalone',
    'dir'              => 'rtl',
    'lang'             => 'ar',
    'theme_color'      => preg_match('/^#[0-9a-fA-F]{6}$/', (string)setting('primary_color', '')) ? hex_mix((string)setting('primary_color'), '#000000', 0.54) : '#01321c',
    'background_color' => '#011d10',
    'shortcuts'        => [
        ['name' => 'المحفوظات', 'url' => url('saved.php')],
        ['name' => 'الصور', 'url' => url('gallery.php')],
        ...(module_on('videos') ? [['name' => 'الفيديو', 'url' => url('videos.php')]] : []),
        ...(module_on('audios') ? [['name' => 'الصوتيات', 'url' => url('audios.php')]] : []),
    ],
    'icons'            => [
        ['src' => url('favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);