<?php
/**
 * ==============================================================
 *  المساعد الذكي الشامل (AI Copilot Pro)
 *  Version     : 2.2.0
 *  تشغيل المهام الخلفية والمراقبة والتقارير اليومية عبر Cron (CLI فقط)
 *  مثال (كل 30 دقيقة): 0,30 * * * * php /path/to/news-portal/custom/plugins/ai-copilot/cron.php
 *  خيارات اختيارية: --report (توليد التقرير اليومي قسراً) | --force (تحديث كل المهام قسراً)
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

$args = $argv ?? [];
$forceReport = in_array('--report', $args, true);
$forceAll    = in_array('--force', $args, true);

$res = aic_run_scheduler($forceAll, $forceReport);
echo json_encode($res, JSON_UNESCAPED_UNICODE) . "\n";