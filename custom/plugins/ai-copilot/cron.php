<?php
/**
 * ==============================================================
 *  المساعد الذكي الشامل (AI Copilot Pro)
 *  Version     : 2.0.8
 *  تشغيل المهام الخلفية والمراقبة والتقارير اليومية عبر Cron (CLI فقط)
 *  مثال (كل 30 دقيقة): 0,30 * * * * php /path/to/news-portal/custom/plugins/ai-copilot/cron.php
 * ==============================================================
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__, 3) . '/includes/bootstrap.php';

if (!function_exists('aic_run_scheduler')) {
    fwrite(STDERR, "Plugin ai-copilot is not active.\n");
    exit(1);
}

$forceReport = in_array('--report', $argv ?? [], true);
$res = aic_run_scheduler(true, $forceReport);
echo json_encode($res, JSON_UNESCAPED_UNICODE) . "\n";