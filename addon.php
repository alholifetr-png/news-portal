<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$page = (string)preg_replace('/[^A-Za-z0-9_\-]/', '', get_str('page'));
$hook = 'front.addon_page:' . $page;
if ($page === '' || !has_action($hook)) {
    render_404('الصفحة المطلوبة غير موجودة.');
}

do_action('front.addon_init:' . $page);
$meta = apply_filters('front.addon_meta:' . $page, [
    'title'  => 'صفحة إضافية',
    'desc'   => '',
    'active' => 'addon:' . $page,
]);

$page_title = (string)($meta['title'] ?? '');
$meta_desc = (string)($meta['desc'] ?? '');
$nav_active = (string)($meta['active'] ?? '');

require APP_ROOT . '/includes/partials/front_header.php';
do_action($hook);
require APP_ROOT . '/includes/partials/front_footer.php';