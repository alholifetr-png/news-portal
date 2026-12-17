<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

$action = (string)preg_replace('/[^A-Za-z0-9_\-]/', '', get_str('action') ?: post_str('action'));
$hook = 'api.addon:' . $action;

if ($action === '' || !has_action($hook)) {
    json_out(['ok' => false, 'error' => 'الطلب غير موجود أو الإضافة معطّلة.'], 404);
}

do_action($hook);