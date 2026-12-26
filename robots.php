<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : robots.php
 *  Description : robots.txt الديناميكي
 *  Version     : 2.0.9 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
$b = detect_base_path();
echo "User-agent: *\n";
foreach (['admin/', 'staff/', 'includes/', 'database/', 'cache/', 'api/', 'login.php', 'forgot.php', 'reset.php', 'logout.php', 'license.php'] as $p) {
    echo "Disallow: {$b}/{$p}\n";
}
echo "\nSitemap: " . abs_url(url('sitemap.php')) . "\n";
echo "Sitemap: " . abs_url(url('sitemap.php?type=news')) . "\n";
