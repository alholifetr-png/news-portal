<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
if (!is_role('admin')) {
    json_out(['ok' => false], 403);
}
$r = upd_check(false, 5);
json_out(['ok' => true, 'available' => $r['available'], 'current' => $r['current'], 'latest' => $r['latest']]);
