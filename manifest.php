<?php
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
    'theme_color'      => theme_colors()['primary'],
    'background_color' => '#ffffff',
    'icons'            => [
        ['src' => url('favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);