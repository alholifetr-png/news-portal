<?php
/**
 * محرك التذكيرات والأتمتة والتقرير التنفيذي اليومي + مزامنة رادار الأهلي السعودي:
 * - إرسال تذكيرات الفريق والمهام المتكررة (يومي/أسبوعي/شهري)
 * - مراقبة الأخبار المعلّقة، المسودات المعادة، وتراكم التعليقات
 * - رصد محاولات الدخول الفاشلة
 * - توليد التقرير التنفيذي اليومي وحفظه
 * - المزامنة الدورية لأخبار النادي الأهلي السعودي من الصحافة السعودية والعالمية ووسائل الإعلام
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/**
 * مؤقّت المهام الدورية. يُحفظ في ملفات .stamp لأن cache_flush() (تُستدعى مع كل حفظ)
 * تمسح ملفات *.json، فكانت كل المهام تُعاد بعد كل عملية حفظ وتعلّق الصفحة التالية.
 */
function aic_job_file(string $name): string
{
    return cache_dir() . '/aic_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $name) . '.stamp';
}

/** هل حان موعد المهمة؟ مع $claim تُحجز فوراً فلا ينفذها طلبان معاً. */
function aic_job_due(string $name, int $ttl, bool $claim = true): bool
{
    if (!cache_ready()) {
        return false;
    }
    $f = aic_job_file($name);
    clearstatcache(true, $f);
    if (!$claim) {
        return !is_file($f) || time() - (int)@filemtime($f) >= $ttl;
    }
    $h = @fopen($f, 'c+');
    if (!$h) {
        return false;
    }
    $due = false;
    if (flock($h, LOCK_EX | LOCK_NB)) {
        $st = fstat($h);
        if ($st['size'] === 0 || time() - $st['mtime'] >= $ttl) {
            ftruncate($h, 0);
            rewind($h);
            fwrite($h, (string)time());
            fflush($h);
            $due = true;
        }
        flock($h, LOCK_UN);
    }
    fclose($h);
    return $due;
}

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
    $ydayViews = (int)db_val('SELECT COALESCE(views,0) FROM daily_stats WHERE stat_date = ?', [$yday]);
    $avg7d = (int)round((float)db_val('SELECT COALESCE(AVG(views),0) FROM daily_stats WHERE stat_date >= ? AND stat_date < ?', [date('Y-m-d', strtotime('-8 day')), $yday]));
    $ydayPublished = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'published' AND published_at >= ? AND published_at < ?", [$yday . ' 00:00:00', $today . ' 00:00:00']);
    $pendingNews = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending'");
    $pendingCmts = comments_pending_count();
    $fails24h = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 86400)]);
    $topYday = db_all(
        'SELECT n.title, v.views FROM news_views_daily v JOIN news n ON n.id = v.news_id WHERE v.stat_date = ? ORDER BY v.views DESC LIMIT 3',
        [$yday]
    );

    $metrics = [
        'yesterday_views'     => $ydayViews,
        'avg_7d_views'        => $avg7d,
        'yesterday_published' => $ydayPublished,
        'pending_news'        => $pendingNews,
        'pending_comments'    => $pendingCmts,
        'failed_logins_24h'   => $fails24h,
        'top_yesterday'       => $topYday,
    ];

    $prompt = "اكتب تقريراً تنفيذياً يومياً موجزاً ومهنياً لمدير الموقع الإخباري بالعربية في 4 أقسام قصيرة:\n"
        . "1) ملخص الأداء والمشاهدات\n2) حالة غرفة الأخبار والتعليقات\n3) ملاحظات الأمان والمخاطر\n4) 3 توصيات عملية لليوم\n\n"
        . 'الأرقام الفعلية: ' . json_encode($metrics, JSON_UNESCAPED_UNICODE);

    $body = aic_call('أنت مدير تحرير وعمليات محترف. اكتب باختصار ووضوح دون حشو.', $prompt, 950, 0.3);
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
 * المنفّذ الدوري للخلفية (التذكيرات + المراقبة + التقرير اليومي + رادار الأهلي).
 */
function aic_run_scheduler(bool $force = false, bool $forceReport = false): array
{
    $due = aic_job_due('tick', 600);
    if (!$force && !$due) {
        return ['skipped' => true];
    }

    $sent = 0;
    $now = now();
    $tTasks = plugin_table(AIC_SLUG, 'tasks');

    // 1. التذكيرات المجدولة والمتكررة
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

    // 2. مراقبة التحرير والتعليقات والأمان (كل 6 ساعات)
    if (aic_job_due('watch', 21600)) {
        try {
            // أ) أخبار بانتظار المراجعة أكثر من المدة المضبوطة
            $hours = max(1, (int)plugin_option(AIC_SLUG, 'pending_hours', '4'));
            $cutoff = date('Y-m-d H:i:s', time() - $hours * 3600);
            $stalePending = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending' AND updated_at <= ?", [$cutoff]);
            if ($stalePending > 0 && function_exists('notify_panel')) {
                notify_panel('ai.reminder', "أخبار متأخرة عن المراجعة ({$stalePending})", "مضى أكثر من {$hours} ساعات دون قرار تحريري.", panel_url('news.php?status=pending'), null, 'editor');
                notify_panel('ai.reminder', "أخبار متأخرة عن المراجعة ({$stalePending})", "مضى أكثر من {$hours} ساعات دون قرار تحريري.", panel_url('news.php?status=pending'), null, 'admin');
                $sent++;
            }

            // ب) مسودات أُعيدت للمراسلين ولم تُعدّل منذ 24 ساعة
            $returnedCutoff = date('Y-m-d H:i:s', time() - 86400);
            $returnedAuthors = db_all("SELECT author_id, COUNT(*) AS c FROM news WHERE status = 'draft' AND reject_note IS NOT NULL AND reject_note <> '' AND updated_at <= ? GROUP BY author_id", [$returnedCutoff]);
            foreach ($returnedAuthors as $ra) {
                if (!empty($ra['author_id']) && function_exists('notify_panel')) {
                    notify_panel('ai.reminder', 'تذكير: لديك ' . (int)$ra['c'] . ' خبر أُعيد للتعديل', 'راجع ملاحظات المحرر وأعد إرسالها.', panel_url('news.php?status=draft'), (int)$ra['author_id']);
                    $sent++;
                }
            }

            // ج) تراكم التعليقات المعلّقة
            $pendCmts = comments_pending_count();
            if ($pendCmts >= 10 && function_exists('notify_panel')) {
                notify_panel('ai.reminder', "تراكم {$pendCmts} تعليقاً بانتظار الموافقة", 'استعمل المساعد الذكي أو صفحة التعليقات للمراجعة السريعة.', panel_url('comments.php?status=pending'), null, 'editor');
                $sent++;
            }

            // د) محاولات الدخول الفاشلة
            $fails = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 3600)]);
            if ($fails >= 25 && function_exists('notify_panel')) {
                notify_panel('ai.security', "تحذير أمني: {$fails} محاولة دخول فاشلة خلال ساعة", 'راجع سجل النشاط فوراً.', panel_url('activity.php'), null, 'admin');
                aic_log('security', "ارتفاع محاولات الدخول الفاشلة ({$fails}/ساعة)", '', 'danger');
                $sent++;
            }
        } catch (Throwable $e) {
        }
    }

    // 3. التقرير التنفيذي اليومي التلقائي (عند الفشل تُعاد المحاولة بعد ساعة)
    $autoReport = plugin_option(AIC_SLUG, 'auto_daily_report', '1') === '1'
        && aic_ready()
        && !db_val('SELECT id FROM ' . plugin_table(AIC_SLUG, 'reports') . ' WHERE report_date = ?', [date('Y-m-d')])
        && aic_job_due('daily_report', 3600);
    if ($forceReport || $autoReport) {
        try {
            if (aic_generate_daily_report($forceReport)) {
                $sent++;
            }
        } catch (Throwable $e) {
            error_log('ai-copilot daily report: ' . $e->getMessage());
        }
    }

    // 4. مزامنة رادار أخبار النادي الأهلي السعودي
    if (plugin_option(AIC_SLUG, 'ahli_auto_sync', '1') === '1' && function_exists('aic_ahli_sync_feeds')) {
        try {
            $ahliRes = aic_ahli_sync_feeds(false, 'all');
            $sent += (int)($ahliRes['inserted'] ?? 0);
        } catch (Throwable $e) {
            error_log('ai-copilot ahli sync: ' . $e->getMessage());
        }
    }

    return ['skipped' => false, 'dispatched' => $sent];
}

/**
 * تشغيل عمل بطيء بعد إرسال الرد: تُحرَّر الجلسة أولاً حتى لا تنتظر
 * بقية صفحات المستخدم (قفل ملف الجلسة) انتهاء هذا العمل.
 */
function aic_run_in_background(callable $job): never
{
    session_write_close();
    ignore_user_abort(true);
    @set_time_limit(240);
    $body = '{"ok":true}';
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen($body));
    echo $body;
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        flush();
    }
    try {
        $job();
    } catch (Throwable $e) {
        error_log('ai-copilot background: ' . $e->getMessage());
    }
    exit;
}
