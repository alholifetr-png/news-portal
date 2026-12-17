<?php
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
$user = require_panel(PANEL);

$page = (string)preg_replace('/[^A-Za-z0-9_\-]/', '', get_str('page'));
$hook = 'panel.addon_page:' . $page;
if ($page === '' || !has_action($hook)) {
    deny('صفحة الإضافة المطلوبة غير متاحة أو أن الإضافة معطّلة.');
}

$meta = apply_filters('panel.addon_meta:' . $page, [
    'title'  => 'إضافة مخصصة',
    'active' => 'addon:' . $page,
    'cap'    => '',
], $user);

if (!empty($meta['cap']) && !can((string)$meta['cap'])) {
    deny();
}

do_action('panel.addon_init:' . $page, $user);
panel_begin((string)($meta['title'] ?? 'إضافة'), (string)($meta['active'] ?? ('addon:' . $page)));
do_action($hook, $user);
panel_end();