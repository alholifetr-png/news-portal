<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : ext.php
 *  Description : صفحات الموقع التي تسجّلها الإضافات
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

/* صفحة عامة تسجّلها إحدى الإضافات عبر register_front_page() */
$slug = get_str('p');
$page = $GLOBALS['__ext_pages']['front'][$slug] ?? null;
if (!$page) {
    render_404();
}
$o = $page['opts'];
$page_title = (string)($o['title'] ?? '');
$meta_desc = (string)($o['meta_desc'] ?? '');
$nav_active = 'ext:' . $slug;
$body = ext_run_page($page);
require ext_partial('front_header.php');
echo '<div class="container page-pad">' . $body . '</div>';
require ext_partial('front_footer.php');
