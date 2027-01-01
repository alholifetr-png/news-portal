<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : wp_redirect.php
 *  Description : تحويل روابط WordPress القديمة
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/** يحوّل روابط WordPress القديمة (301) إلى المقال المستورد */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/wp_import.php';

$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$base = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
if ($base !== '' && strncmp($path, $base . '/', strlen($base) + 1) === 0) {
    $path = substr($path, strlen($base));
}
$p = (int)($_GET['p'] ?? 0);
$n = null;
if ((int)setting('schema_version', '1') >= 22) {
    $n = db_row("SELECT n.* FROM wp_redirects r JOIN news n ON n.id = r.news_id WHERE r.old_key = ? AND n.status = 'published' AND n.published_at <= ?",
        [wp_link_key($p > 0 ? 'p=' . $p : $path), now()]);
}
if ($n) {
    header('Location: ' . abs_url(news_url($n)), true, 301);
    exit;
}
http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo 'الصفحة غير موجودة';
