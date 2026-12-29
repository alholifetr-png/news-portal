<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/inc/scheduler.php
 *  Description : محرك التذكيرات والأتمتة والتقرير التنفيذي اليومي
 *  Version     : 2.6.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

function aic_next_repeat_time(string $currentDatetime, string $mode): ?string
{
    $ts = strtotime($currentDatetime) ?: time();
    $map = ['daily' => '+1 day', 'weekly' => '+7 days', 'monthly' => '+1 month'];
    if (!isset($map[$mode])) {
        return null;
    }
    while ($ts <= time()) {
        $ts = strtotime($map[$mode], $ts);
    }
    return date('Y-m-d H:i:s', $ts);
}

/**
 * توليد التقرير التنفيذي اليومي (مرة واحدة باليوم أو عند الطلب).
 */
function aic_generate_daily_report(bool $force = false): ?array
{
    $today = date('Y-m-d');
    $tRep = plugin_table(AIC_SLUG, 'reports');
    $existing = db_row("SELECT * FROM {$tRep} WHERE report_date = ? ORDER BY id DESC LIMIT 1", [$today]);
    if ($existing && !$force) {
        return $existing;
    }
    if (!aic_ready()) {
        return null;
    }

    $yday = date('Y-m-d', strtotime('-1 day'));
    $since7 = date('Y-m-d H:i:s', strtotime('-7 day'));
    $ydayViews = (int)db_val('SELECT COALESCE(views,0) FROM daily_stats WHERE stat_date = ?', [$yday]);
    $avg7d = (int)round((float)db_val('SELECT COALESCE(AVG(views),0) FROM daily_stats WHERE stat_date >= ? AND stat_date < ?', [date('Y-m-d', strtotime('-8 day')), $yday]));
    $ydayPublished = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'published' AND published_at >= ? AND published_at < ?", [$yday . ' 00:00:00', $today . ' 00:00:00']);
    $pendingNews = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending'");
    $pendingCmts = comments_pending_count();
    $fails24h = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 86400)]);
    $topYday = db_all(
        'SELECT n.id, n.title, v.views FROM news_views_daily v JOIN news n ON n.id = v.news_id WHERE v.stat_date = ? ORDER BY v.views DESC LIMIT 3',
        [$yday]
    );
    $topCats = db_all(
        "SELECT c.name, COUNT(n.id) AS cnt, COALESCE(SUM(n.views),0) AS views
         FROM categories c JOIN news n ON n.category_id = c.id
         WHERE n.status = 'published' AND n.published_at >= ?
         GROUP BY c.id, c.name ORDER BY views DESC LIMIT 3",
        [$since7]
    );
    $noCover7d = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'published' AND published_at >= ? AND (cover_id IS NULL OR cover_id = 0)", [$since7]);
    $noSummary7d = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'published' AND published_at >= ? AND (summary IS NULL OR summary = '')", [$since7]);
    $ahli24h = 0;
    try {
        $ahli24h = (int)db_val('SELECT COUNT(*) FROM ' . plugin_table(AIC_SLUG, 'ahli_news') . ' WHERE fetched_at >= ?', [date('Y-m-d H:i:s', time() - 86400)]);
    } catch (Throwable $e) {
    }
    $aiHealth = function_exists('ai_health_snapshot') ? ai_health_snapshot() : [];

    $metrics = [
        'yesterday_views'     => $ydayViews,
        'avg_7d_views'        => $avg7d,
        'yesterday_published' => $ydayPublished,
        'pending_news'        => $pendingNews,
        'pending_comments'    => $pendingCmts,
        'failed_logins_24h'   => $fails24h,
        'top_yesterday'       => $topYday,
        'top_categories_7d'   => $topCats,
        'missing_cover_7d'    => $noCover7d,
        'missing_summary_7d'  => $noSummary7d,
        'ahli_detected_24h'   => $ahli24h,
        'ai_usage_today'      => aic_usage_stats(),
        'ai_ready_models'     => (int)($aiHealth['ready_count'] ?? 0),
    ];

    $prompt = "اكتب تقريراً تنفيذياً يومياً موجزاً ومهنياً لمدير الموقع الإخباري بالعربية في 4 أقسام واضحة:\n"
        . "1) ملخص الأداء والمشاهدات (مع مقارنة الأمس بمتوسط 7 أيام وأبرز الأخبار والتصنيفات)\n"
        . "2) حالة غرفة الأخبار وجودة الـ SEO (المعلّق، التعليقات، النواقص من أغلفة وملخصات، ورادار الأهلي)\n"
        . "3) ملاحظات الأمان واستقرار النظام والذكاء الاصطناعي (بما فيها حالات التبديل التلقائي إن وُجدت)\n"
        . "4) 3 توصيات عملية محددة التنفيذ لليوم\n\n"
        . 'البيانات الفعلية: ' . json_encode($metrics, JSON_UNESCAPED_UNICODE);

    $body = aic_call('أنت مدير تحرير وعمليات محترف. التزم بالأرقام الفعلية واكتب باختصار ووضوح دون حشو أو اختلاق.', $prompt, 1100, 0.3, 45);
    $title = 'التقرير التنفيذي اليومي — ' . ar_date($today);

    $id = db_insert($tRep, [
        'report_date' => $today,
        'title'       => $title,
        'body'        => $body,
        'metrics'     => json_encode($metrics, JSON_UNESCAPED_UNICODE),
        'created_at'  => now(),
    ]);
    aic_log('daily_report', $title, mb_substr($body, 0, 500));

    if (function_exists('notify_panel')) {
        notify_panel('ai.report', $title, mb_substr($body, 0, 180), ext_panel_url(AIC_SLUG) . '#reports', null, 'admin');
    }

    return db_row("SELECT * FROM {$tRep} WHERE id = ?", [$id]);
}

/**
 * فحوصات محلية سريعة فقط (تذكيرات + مراقبة قاعدة البيانات) — بدون أي طلبات شبكة خارجية.
 */
function aic_run_local_checks(bool $force = false): int
{
    $lastTick = (int)aic_state_get('sched_tick', 0);
    if (!$force && (time() - $lastTick) < 1800) {
        return 0;
    }
    aic_state_set('sched_tick', time());

    $sent = 0;
    $now = now();
    $tTasks = plugin_table(AIC_SLUG, 'tasks');

    try {
        $due = db_all("SELECT * FROM {$tTasks} WHERE is_done = 0 AND notified = 0 AND remind_at <= ? LIMIT 40", [$now]);
        foreach ($due as $task) {
            $next = aic_next_repeat_time((string)$task['remind_at'], (string)$task['repeat_mode']);
            if ($next !== null) {
                db_update($tTasks, ['remind_at' => $next, 'notified' => 0], 'id = ?', [(int)$task['id']]);
            } else {
                db_update($tTasks, ['notified' => 1], 'id = ?', [(int)$task['id']]);
            }

            if (function_exists('notify_panel')) {
                $targetUser = empty($task['role_target']) ? (int)$task['user_id'] : null;
                $targetRole = !empty($task['role_target']) ? (string)$task['role_target'] : null;
                notify_panel(
                    'ai.task',
                    'تذكير: ' . $task['title'],
                    (string)($task['note'] ?? ''),
                    ext_panel_url(AIC_SLUG) . '#reminders',
                    $targetUser,
                    $targetRole
                );
            }
            $sent++;
        }
    } catch (Throwable $e) {
    }

    $lastWatch = (int)aic_state_get('watch_6h', 0);
    if ($force || (time() - $lastWatch) >= 21600) {
        aic_state_set('watch_6h', time());
        try {
            $hours = max(1, (int)plugin_option(AIC_SLUG, 'pending_hours', '4'));
            $cutoff = date('Y-m-d H:i:s', time() - $hours * 3600);
            $stalePending = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending' AND updated_at <= ?", [$cutoff]);
            if ($stalePending > 0 && function_exists('notify_panel')) {
                notify_panel('ai.reminder', "أخبار متأخرة عن المراجعة ({$stalePending})", "مضى أكثر من {$hours} ساعات دون قرار تحريري.", panel_url('news.php?status=pending'), null, 'editor');
                notify_panel('ai.reminder', "أخبار متأخرة عن المراجعة ({$stalePending})", "مضى أكثر من {$hours} ساعات دون قرار تحريري.", panel_url('news.php?status=pending'), null, 'admin');
                $sent++;
            }

            $returnedCutoff = date('Y-m-d H:i:s', time() - 86400);
            $returnedAuthors = db_all("SELECT author_id, COUNT(*) AS c FROM news WHERE status = 'draft' AND reject_note IS NOT NULL AND reject_note <> '' AND updated_at <= ? GROUP BY author_id", [$returnedCutoff]);
            foreach ($returnedAuthors as $ra) {
                if (!empty($ra['author_id']) && function_exists('notify_panel')) {
                    notify_panel('ai.reminder', 'تذكير: لديك ' . (int)$ra['c'] . ' خبر أُعيد للتعديل', 'راجع ملاحظات المحرر وأعد إرسالها.', panel_url('news.php?status=draft'), (int)$ra['author_id']);
                    $sent++;
                }
            }

            $pendCmts = comments_pending_count();
            if ($pendCmts >= 10 && function_exists('notify_panel')) {
                notify_panel('ai.reminder', "تراكم {$pendCmts} تعليقاً بانتظار الموافقة", 'استعمل المساعد الذكي أو صفحة التعليقات للمراجعة السريعة.', panel_url('comments.php?status=pending'), null, 'editor');
                $sent++;
            }

            $fails = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 3600)]);
            if ($fails >= 25 && function_exists('notify_panel')) {
                notify_panel('ai.security', "تحذير أمني: {$fails} محاولة دخول فاشلة خلال ساعة", 'راجع سجل النشاط فوراً.', panel_url('activity.php'), null, 'admin');
                aic_log('security', "ارتفاع محاولات الدخول الفاشلة ({$fails}/ساعة)", '', 'danger');
                $sent++;
            }
        } catch (Throwable $e) {
        }
    }

    return $sent;
}

/** هل حان وقت تشغيل مهام الشبكة الخلفية (رادار الأهلي أو التقرير اليومي)؟ */
function aic_bg_due(): bool
{
    if (plugin_option(AIC_SLUG, 'auto_daily_report', '1') === '1' && aic_ready()) {
        if ((string)aic_state_get('daily_rep_date', '') !== date('Y-m-d')) {
            return true;
        }
    }
    if (plugin_option(AIC_SLUG, 'ahli_auto_sync', '1') === '1' && function_exists('aic_ahli_sync_feeds')) {
        $intervalMin = max(10, min(720, (int)plugin_option(AIC_SLUG, 'ahli_sync_minutes', '60')));
        if ((time() - (int)aic_state_get('ahli_sync_all', 0)) >= ($intervalMin * 60)) {
            return true;
        }
    }
    return false;
}

/** تشغيل المهام الشبكية في الخلفية (عبر AJAX بعد تحميل الصفحة أو عبر Cron) دون حجز قفل الجلسة */
function aic_run_background_tasks(bool $force = false, bool $forceReport = false): array
{
    $lock = @fopen(aic_state_dir() . '/bg.lock', 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return ['skipped' => true, 'dispatched' => 0];
    }

    $sent = 0;
    try {
        if (plugin_option(AIC_SLUG, 'ahli_auto_sync', '1') === '1' && function_exists('aic_ahli_sync_feeds')) {
            try {
                $ahliRes = aic_ahli_sync_feeds($force, 'all');
                $sent += (int)($ahliRes['inserted'] ?? 0);
            } catch (Throwable $e) {
                error_log('ai-copilot ahli sync: ' . $e->getMessage());
            }
        }

        if ($forceReport || (plugin_option(AIC_SLUG, 'auto_daily_report', '1') === '1' && (string)aic_state_get('daily_rep_date', '') !== date('Y-m-d'))) {
            aic_state_set('daily_rep_date', date('Y-m-d'));
            try {
                if (aic_generate_daily_report($forceReport)) {
                    $sent++;
                }
            } catch (Throwable $e) {
                error_log('ai-copilot daily report: ' . $e->getMessage());
            }
        }
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    return ['skipped' => false, 'dispatched' => $sent];
}

/** يُستدعى من cron.php (CLI) لتنفيذ كل المهام المحلية والخارجية معاً */
function aic_run_scheduler(bool $force = false, bool $forceReport = false): array
{
    $local = aic_run_local_checks($force);
    $bg = aic_run_background_tasks($force, $forceReport);
    return ['skipped' => false, 'dispatched' => $local + (int)($bg['dispatched'] ?? 0)];
}

add_action('panel_notices', function (): void {
    $u = current_user();
    if ($u && is_staff_role((string)$u['role'])) {
        aic_run_local_checks(false);
    }
});

/**
 * جدولة احتياطية دون Cron: أي زيارة للموقع تشغّل المهام المستحقة بعد إرسال الصفحة للزائر.
 * تعمل فقط على الخوادم التي تدعم إنهاء الاستجابة مبكراً (PHP-FPM / LiteSpeed) كي لا يتأخر الزائر.
 */
if (PHP_SAPI !== 'cli') {
    register_shutdown_function(static function (): void {
        $finish = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request'
            : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : null);
        try {
            if ($finish === null || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !aic_bg_due()) {
                return;
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $finish();
            aic_run_background_tasks(false, false);
        } catch (Throwable $e) {
            error_log('ai-copilot web scheduler: ' . $e->getMessage());
        }
    });
}