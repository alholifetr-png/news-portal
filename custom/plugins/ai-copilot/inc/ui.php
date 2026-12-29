<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/inc/ui.php
 *  Description : واجهة المدير الذكي بنظام التبويبات ومراقب النماذج والدرج العائم وAJAX
 *  Version     : 2.6.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/** رسم رسالة واحدة من سجل المحادثة مع أدواتها وأزرار تنفيذها المستعادة */
function aic_render_chat_msg_html(array $h): string
{
    $role = (string)($h['role'] ?? 'assistant');
    $cls = $role === 'user' ? 'is-user' : 'is-bot';
    $html = '<div class="aic-msg ' . $cls . '">'
        . ($role === 'user' ? '<p>' . e((string)$h['content']) . '</p>' : '<div class="aic-md">' . aic_md((string)$h['content']) . '</div>');

    if ($role !== 'user' && !empty($h['meta'])) {
        $meta = is_string($h['meta']) ? json_decode($h['meta'], true) : (is_array($h['meta']) ? $h['meta'] : null);
        if (is_array($meta)) {
            $footBits = [];
            if (!empty($meta['tools']) && is_array($meta['tools'])) {
                $footBits[] = 'الأدوات: ' . implode('، ', array_map('aic_tool_label', $meta['tools']));
            }
            if (!empty($meta['model']) && is_string($meta['model'])) {
                $footBits[] = 'النموذج: ' . $meta['model'];
            }
            if ($footBits) {
                $html .= '<span class="aic-tools-used">' . e(implode(' · ', $footBits)) . '</span>';
            }
            $pending = 0;
            foreach ((array)($meta['actions'] ?? []) as $act) {
                if (!is_array($act) || empty($act['type'])) {
                    continue;
                }
                $done = !empty($act['done']);
                $id = (string)($act['id'] ?? '');
                $pending += (!$done && $id !== '') ? 1 : 0;
                $html .= '<div class="aic-action-card' . ($done ? ' is-done' : '') . '">'
                    . '<div class="aic-action-head">'
                    . '<strong>' . e((string)($act['label'] ?? $act['type'])) . '</strong>';
                if ($done) {
                    $html .= '<span class="badge b-green">تم التنفيذ ✓</span>';
                } elseif ($id !== '') {
                    $html .= '<button type="button" class="btn btn-gold btn-sm" data-aic-action="' . e($id) . '">تأكيد وتنفيذ</button>';
                }
                $html .= '</div>';
                if (!empty($act['summary'])) {
                    $html .= '<div class="aic-action-summary">' . e((string)$act['summary']) . '</div>';
                }
                if (!empty($act['details'])) {
                    $html .= '<ul class="aic-action-details">';
                    foreach ((array)$act['details'] as $d) {
                        $html .= '<li>' . e((string)$d) . '</li>';
                    }
                    $html .= '</ul>';
                }
                if ($done) {
                    $r = (array)($act['result'] ?? []);
                    $html .= '<div class="aic-action-res">' . e((string)$r['message'] ?? '')
                        . (!empty($r['link']) ? ' <a href="' . e((string)$r['link']) . '">' . e((string)($r['link_label'] ?? 'فتح')) . '</a>' : '')
                        . '</div>';
                } else {
                    $html .= '<div class="aic-action-res" hidden></div>';
                }
                $html .= '</div>';
            }
            if ($pending > 1) {
                $html .= '<button type="button" class="btn btn-primary btn-sm aic-run-all" data-aic-run-all>تنفيذ كل الإجراءات</button>';
            }
            if (!empty($meta['follow_ups']) && is_array($meta['follow_ups'])) {
                $html .= '<div class="aic-followups">';
                foreach ($meta['follow_ups'] as $fu) {
                    $fuStr = trim((string)$fu);
                    if ($fuStr !== '') {
                        $html .= '<button type="button" class="aic-followup-chip" data-aic-pro-followup="' . e($fuStr) . '">' . e($fuStr) . '</button>';
                    }
                }
                $html .= '</div>';
            }
        }
    }

    $html .= '</div>';
    return $html;
}

/** Markdown مبسط وآمن: يُهرَّب النص أولاً ثم تُعزل الأكواد والروابط قبل تنسيق الخط العريض */
function aic_md(string $text): string
{
    $inline = static function (string $s): string {
        $s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $tokens = [];
        $s = (string)preg_replace_callback('/`([^`]+)`/u', static function ($m) use (&$tokens) {
            $key = "\x01CODE" . count($tokens) . "\x02";
            $tokens[$key] = '<code>' . $m[1] . '</code>';
            return $key;
        }, $s);
        $s = (string)preg_replace_callback('~\[([^\]]+)\]\((https?://[^\s)<>"\']+)\)~u', static function ($m) use (&$tokens) {
            $key = "\x01LINK" . count($tokens) . "\x02";
            $tokens[$key] = '<a href="' . $m[2] . '" target="_blank" rel="noopener noreferrer nofollow">' . $m[1] . '</a>';
            return $key;
        }, $s);
        $s = (string)preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
        return $tokens ? strtr($s, $tokens) : $s;
    };
    $out = '';
    $list = '';
    foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
        $line = trim($line);
        $tag = preg_match('/^[-*•]\s+(.*)$/u', $line, $m) ? 'ul' : (preg_match('/^\d+[.)]\s+(.*)$/u', $line, $m) ? 'ol' : '');
        if ($list !== '' && $list !== $tag) {
            $out .= "</{$list}>";
            $list = '';
        }
        if ($tag !== '') {
            if ($list === '') {
                $out .= "<{$tag}>";
                $list = $tag;
            }
            $out .= '<li>' . $inline($m[1]) . '</li>';
        } elseif ($line === '---' || $line === '***') {
            $out .= '<hr>';
        } elseif (preg_match('/^>\s+(.*)$/u', $line, $m)) {
            $out .= '<blockquote>' . $inline($m[1]) . '</blockquote>';
        } elseif (preg_match('/^#{1,4}\s+(.*)$/u', $line, $m)) {
            $out .= '<h4>' . $inline($m[1]) . '</h4>';
        } elseif ($line !== '') {
            $out .= '<p>' . $inline($line) . '</p>';
        }
    }
    return $out . ($list !== '' ? "</{$list}>" : '');
}

/** عرض شبكة صحة النماذج وسلسلة التبديل التلقائي */
function aic_render_ai_health_html(): string
{
    $snap = function_exists('ai_health_snapshot') ? ai_health_snapshot() : null;
    if (!$snap || empty($snap['rows'])) {
        return '<p class="muted-center">لم تُضبط أي مفاتيح API بعد.</p>';
    }
    $out = '<div class="aic-health-meta">'
        . '<span>البدائل الجاهزة الآن: <b>' . (int)$snap['ready_count'] . '</b></span>'
        . '<span>تبديل نماذج المزوّد: <b>' . ($snap['failover_on'] ? 'مفعّل' : 'مطفأ') . '</b></span>'
        . '<span>الانتقال بين المزودين: <b>' . ($snap['cross_provider'] ? 'مفعّل' : 'مطفأ') . '</b></span>'
        . '</div><div class="aic-health-grid">';

    foreach ($snap['rows'] as $row) {
        $st = (string)$row['status'];
        $cls = $st === 'ready' ? 'is-ready' : ($st === 'cooldown' ? 'is-cool' : 'is-off');
        $bCls = $st === 'ready' ? 'b-green' : ($st === 'cooldown' ? 'b-amber' : 'b-gray');
        $out .= '<div class="aic-health-card ' . $cls . '">'
            . '<div class="aic-hc-top">'
            . '<b>' . e((string)$row['label']) . '</b>'
            . '<span class="badge ' . $bCls . '">' . e((string)$row['status_ar']) . '</span>'
            . '</div>'
            . '<div class="aic-hc-model" dir="ltr">' . e((string)$row['model']) . (!empty($row['is_primary']) ? ' ★' : '') . '</div>'
            . ($row['keys'] > 0 ? '<small>مفاتيح محفوظة: ' . (int)$row['keys'] . '</small>' : '<small>أضف مفتاحاً من الإعدادات</small>')
            . (!empty($row['last_error']) ? '<p class="aic-hc-err">' . e((string)$row['last_error']) . '</p>' : '')
            . '</div>';
    }
    return $out . '</div>';
}

/* ============================================================
 *  بيانات التهيئة لملفات الجافاسكربت + الزر العائم ودرج المحادثة
 * ============================================================ */
add_action('panel_footer', function (): void {
    $user = current_user();
    if (!$user || !is_staff_role((string)$user['role'])) {
        return;
    }

    $uid = (int)$user['id'];
    $ready = aic_ready();
    $cfg = [
        'endpoint'  => ext_panel_url(AIC_SLUG),
        'csrf'      => csrf_token(),
        'csrfField' => '_csrf',
        'canCreate' => can('news.create'),
        'ready'     => $ready,
        'editBase'  => panel_url('news_edit.php?id='),
    ];

    echo '<script>window.__aiCopilot=' . json_for_script($cfg) . ';</script>' . "\n";

    $sid = aic_chat_session_key($uid);
    $history = aic_chat_history($uid, $sid, 8);

    echo '<button type="button" id="aic-fab" class="aic-fab" title="المدير الذكي (Ctrl+K)" aria-label="فتح محادثة المدير الذكي">'
        . icon('sparkles', 24)
        . '</button>';

    echo '<aside id="aic-drawer" class="aic-drawer" hidden aria-label="محادثة المدير الذكي">'
        . '<div class="aic-drawer-head">'
        . '<strong>' . icon('sparkles', 18) . ' المدير الذكي</strong>'
        . '<div class="aic-drawer-acts">'
        . '<span class="aic-kbd" title="اختصار فتح/إغلاق سريع">Ctrl+K</span>'
        . '<button type="button" class="ib" data-aic-reset-chat title="محادثة جديدة" aria-label="محادثة جديدة">' . icon('plus', 16) . '</button>'
        . '<a class="ib" href="' . e(ext_panel_url(AIC_SLUG)) . '" title="فتح الصفحة الكاملة" aria-label="فتح الصفحة الكاملة">' . icon('external', 16) . '</a>'
        . '<button type="button" class="ib" id="aic-drawer-close" title="إغلاق (Esc)" aria-label="إغلاق">' . icon('close', 16) . '</button>'
        . '</div></div>';

    echo '<div class="aic-chat" data-aic-chat>'
        . '<div class="aic-messages" data-aic-messages>';
    if (!$history) {
        echo '<div class="aic-msg is-bot"><p>' . ($ready
            ? 'أهلاً بك! اسألني عن إحصائيات الموقع أو فجوات المحتوى أو أخبار الأهلي أو اطلب إنشاء مسودة أو تذكير.'
            : 'أهلاً بك! فعّل الذكاء الاصطناعي وأدخل المفتاح من الإعدادات لتشغيل المحادثة.') . '</p></div>';
    } else {
        foreach ($history as $h) {
            echo aic_render_chat_msg_html($h);
        }
    }
    echo '</div>'
        . '<form class="aic-input-row" data-aic-chat-form>'
        . '<textarea class="in" rows="1" maxlength="4000" placeholder="اكتب سؤالك أو طلبك للمساعد..." aria-label="رسالتك للمساعد"' . ($ready ? '' : ' disabled') . '></textarea>'
        . '<button class="btn btn-primary btn-sm" type="submit" aria-label="إرسال"' . ($ready ? '' : ' disabled') . '>' . icon('send', 16) . '</button>'
        . '</form>'
        . '</div></aside>';

    if (function_exists('aic_bg_due') && aic_bg_due()) {
        echo '<script>window.addEventListener("load",function(){var f=new FormData();f.append("_csrf",' . json_for_script(csrf_token()) . ');f.append("aic_ajax","1");f.append("op","bg_tick");fetch(' . json_for_script(ext_panel_url(AIC_SLUG)) . ',{method:"POST",body:f,credentials:"same-origin"}).catch(function(){});});</script>' . "\n";
    }
});

/* ============================================================
 *  ودجت لوحة المعلومات الرئيسية
 * ============================================================ */
add_action('dashboard_widgets', function (array $user): void {
    $uid = (int)$user['id'];
    $isAdmin = ($user['role'] ?? '') === 'admin';
    $seeAll = can('news.view_all');
    $openTasks = (int)db_val(
        'SELECT COUNT(*) FROM ' . plugin_table(AIC_SLUG, 'tasks')
        . " WHERE is_done = 0 AND (user_id = ? OR role_target = ? OR role_target = 'staff')",
        [$uid, (string)$user['role']]
    );
    $pendNews = $seeAll ? (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending'") : 0;
    $pendCmts = can('comment.moderate') ? comments_pending_count() : 0;
    $ahliTotal = 0;
    try {
        $ahliTotal = (int)db_val('SELECT COUNT(*) FROM ' . plugin_table(AIC_SLUG, 'ahli_news'));
    } catch (Throwable $e) {
    }
    $usage = aic_usage_stats();
    $snap = function_exists('ai_health_snapshot') ? ai_health_snapshot() : ['ready_count' => 0];

    echo '<section class="panel-card">'
        . '<div class="card-head"><h3>' . icon('sparkles', 18) . ' المدير الذكي</h3>'
        . '<a href="' . e(ext_panel_url(AIC_SLUG)) . '">مركز التحكم الكامل</a></div>';

    echo '<div class="aic-dash-metrics">'
        . '<span>مهام/تذكيرات مفتوحة: <b>' . number_format($openTasks) . '</b></span>'
        . ($seeAll ? '<span>بانتظار المراجعة: <b>' . number_format($pendNews) . '</b></span>' : '')
        . (can('comment.moderate') ? '<span>تعليقات معلّقة: <b>' . number_format($pendCmts) . '</b></span>' : '')
        . '<span>أخبار الأهلي المرصودة: <b>' . number_format($ahliTotal) . '</b></span>'
        . '<span>النماذج الجاهزة: <b>' . number_format((int)$snap['ready_count']) . '</b></span>'
        . '<span>طلبات AI اليوم: <b>' . number_format($usage['calls']) . ' (' . (int)$usage['success_rate'] . '%)</b>'
        . ($usage['failovers'] > 0 ? ' · تبديل تلقائي: <b>' . (int)$usage['failovers'] . '</b>' : '') . '</span>'
        . '</div>';

    if ($isAdmin) {
        $lastRep = db_row('SELECT title, body, report_date FROM ' . plugin_table(AIC_SLUG, 'reports') . ' ORDER BY id DESC LIMIT 1');
        if ($lastRep) {
            echo '<div class="aic-dash-rep"><strong>' . e((string)$lastRep['title']) . '</strong>'
                . '<p>' . e(aic_plain_excerpt((string)$lastRep['body'], 220)) . '</p>'
                . '<a href="' . e(ext_panel_url(AIC_SLUG) . '#reports') . '">قراءة التقرير كاملاً</a></div>';
        }
    }

    echo '<div class="btn-row aic-mt-3">'
        . '<button type="button" class="btn btn-primary btn-sm" data-aic-open-drawer>' . icon('message', 15) . ' فتح المحادثة السريعة</button>'
        . '<a class="btn btn-soft btn-sm" href="' . e(ext_panel_url(AIC_SLUG) . '#ahli-radar') . '">' . icon('bolt', 15) . ' رادار الأهلي</a>'
        . '<a class="btn btn-ghost btn-sm" href="' . e(ext_panel_url(AIC_SLUG) . '#aic-sec-ops') . '">' . icon('activity', 15) . ' غرفة العمليات</a>';
    if ($isAdmin && aic_ready()) {
        echo '<button type="button" class="btn btn-gold btn-sm" id="aic-dash-brief">' . icon('sparkles', 15) . ' توليد تقرير تنفيذي الآن</button>';
    }
    echo '</div>';
    if ($isAdmin) {
        echo '<div id="aic-dash-brief-out" class="aic-out" hidden></div>';
    }
    echo '</section>';
});

/** تنسيق صفوف أخبار الأهلي لردود AJAX */
function aic_format_ahli_items_for_ui(array $rows): array
{
    $items = [];
    foreach ($rows as $r) {
        $dt = (string)($r['published_at'] ?: $r['fetched_at']);
        $topic = aic_ahli_classify_topic((string)$r['title'], (string)($r['summary'] ?? ''));
        $items[] = [
            'id'             => (int)$r['id'],
            'region'         => (string)$r['region'],
            'region_label'   => aic_ahli_region_label((string)$r['region']),
            'topic_key'      => $topic['key'],
            'topic_label'    => $topic['label'],
            'source_name'    => (string)$r['source_name'],
            'title'          => (string)$r['title'],
            'summary'        => $r['summary'] ? mb_substr((string)$r['summary'], 0, 260) : '',
            'url'            => (string)$r['url'],
            'image_url'      => (string)($r['image_url'] ?? ''),
            'date_label'     => ar_date($dt, true),
            'time_ago'       => time_ago($dt),
            'is_saved_draft' => (bool)(int)$r['is_saved_draft'],
            'edit_url'       => !empty($r['news_id']) ? panel_url('news_edit.php?id=' . (int)$r['news_id']) : '',
        ];
    }
    return $items;
}

/** حدّ طلبات الذكاء الاصطناعي لكل مستخدم حتى لا يستنزف حسابٌ واحد رصيد المفاتيح. */
function aic_ai_rate_guard(int $uid): void
{
    if (!ai_counter_hit('aic_u' . $uid, 120, 3600)) {
        aic_json_out(['ok' => false, 'error' => 'تجاوزت حد طلبات الذكاء الاصطناعي لهذه الساعة. حاول لاحقاً.'], 429);
    }
}

/* ============================================================
 *  معالج طلبات AJAX للمساعد والمحرر ورادار الأهلي والتذكيرات
 * ============================================================ */
function aic_handle_panel_ajax(array $user): never
{
    csrf_guard(true);
    $uid = (int)$user['id'];
    $op = post_str('op');

    try {
        if ($op === 'bg_tick') {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $res = function_exists('aic_run_background_tasks') ? aic_run_background_tasks(false, false) : ['skipped' => true];
            aic_json_out(['ok' => true] + $res);
        }

        $edRes = aic_handle_editor_ajax($user, $op);
        if ($edRes !== null) {
            aic_json_out($edRes);
        }

        if (in_array($op, ['chat', 'weekly_digest', 'ahli_brief', 'ahli_roundup', 'ahli_draft'], true)) {
            aic_ai_rate_guard($uid);
        }

        switch ($op) {
            case 'test_ai':
                if (($user['role'] ?? '') !== 'admin') {
                    aic_json_out(['ok' => false, 'error' => 'للمدير فقط.'], 403);
                }
                $res = aic_test_connection();
                aic_json_out(['ok' => true, 'health_html' => aic_render_ai_health_html()] + $res);

            case 'test_all_ai':
                if (($user['role'] ?? '') !== 'admin') {
                    aic_json_out(['ok' => false, 'error' => 'للمدير فقط.'], 403);
                }
                $results = ai_test_all_providers();
                if (!$results) {
                    aic_json_out(['ok' => false, 'error' => 'لا توجد مفاتيح API محفوظة لأي مزوّد.'], 422);
                }
                $lines = [];
                foreach ($results as $tr) {
                    $lbl = ai_provider_label((string)$tr['provider']) . ' (' . $tr['model'] . ')';
                    $lines[] = !empty($tr['ok'])
                        ? $lbl . ': متصل ✓ (' . (int)$tr['ms'] . ' مللي ثانية)'
                        : $lbl . ': فشل — ' . (string)$tr['error'];
                }
                aic_json_out([
                    'ok'          => true,
                    'message'     => implode("\n", $lines),
                    'results'     => $results,
                    'health_html' => aic_render_ai_health_html(),
                ]);

            case 'reset_ai_health':
                if (($user['role'] ?? '') !== 'admin') {
                    aic_json_out(['ok' => false, 'error' => 'للمدير فقط.'], 403);
                }
                ai_health_reset();
                aic_json_out([
                    'ok'          => true,
                    'message'     => 'تم تصفير حالة التهدئة؛ جميع النماذج المضبوطة جاهزة الآن.',
                    'health_html' => aic_render_ai_health_html(),
                ]);

            case 'chat':
                $msg = mb_substr(trim(post_str('message')), 0, 4000);
                if ($msg === '') {
                    aic_json_out(['ok' => false, 'error' => 'اكتب رسالتك أولاً.'], 422);
                }
                $res = aic_agent_converse($user, $msg);
                aic_json_out(['ok' => true] + $res);

            case 'chat_reset':
                aic_chat_reset($uid);
                aic_json_out(['ok' => true]);

            case 'chat_switch':
                $sid = post_str('sid');
                if (!aic_chat_switch($uid, $sid)) {
                    aic_json_out(['ok' => false, 'error' => 'تعذّر العثور على الجلسة المطلوبة.'], 404);
                }
                aic_json_out(['ok' => true]);

            case 'chat_export':
                $sid = aic_chat_session_key($uid);
                $rows = aic_chat_history($uid, $sid, 30);
                if (!$rows) {
                    aic_json_out(['ok' => false, 'error' => 'لا توجد رسائل لتصديرها في هذه المحادثة.'], 422);
                }
                $lines = ['# سجل محادثة المدير الذكي — ' . setting('site_name'), 'تاريخ التصدير: ' . now(), ''];
                foreach ($rows as $r) {
                    $who = $r['role'] === 'user' ? 'المستخدم' : 'المدير الذكي';
                    $lines[] = "## {$who} ({$r['created_at']})";
                    $lines[] = (string)$r['content'];
                    $lines[] = '';
                }
                aic_json_out([
                    'ok'       => true,
                    'text'     => implode("\n", $lines),
                    'filename' => 'copilot-chat-' . date('Ymd-His') . '.md',
                ]);

            case 'execute_action':
                $res = aic_confirm_action($user, post_str('action_id'));
                aic_json_out(['ok' => true] + $res);

            case 'content_gaps':
                aic_json_out(['ok' => true, 'data' => aic_analyze_content_gaps_data($user)]);

            case 'weekly_digest':
                $res = aic_create_weekly_digest_draft($user, 7);
                aic_json_out(['ok' => true] + $res);

            case 'logs_fetch':
                if (!can('comment.moderate') && ($user['role'] ?? '') !== 'admin') {
                    aic_json_out(['ok' => false, 'error' => 'غير مصرح.'], 403);
                }
                $kind = trim(post_str('kind'));
                $w = $kind !== '' && $kind !== 'all' ? ' WHERE kind = ?' : '';
                $p = $kind !== '' && $kind !== 'all' ? [$kind] : [];
                $rows = db_all(
                    'SELECT id, kind, severity, summary, details, created_at FROM ' . plugin_table(AIC_SLUG, 'logs')
                    . $w . ' ORDER BY id DESC LIMIT 25',
                    $p
                );
                foreach ($rows as &$lr) {
                    $lr['date_label'] = ar_date((string)$lr['created_at'], true);
                    $lr['time_ago'] = time_ago((string)$lr['created_at']);
                }
                unset($lr);
                aic_json_out(['ok' => true, 'items' => $rows]);

            case 'daily_report':
                if (($user['role'] ?? '') !== 'admin') {
                    aic_json_out(['ok' => false, 'error' => 'التقرير التنفيذي للمدير فقط.'], 403);
                }
                if (!aic_ready()) {
                    aic_json_out(['ok' => false, 'error' => 'الذكاء الاصطناعي غير مفعّل. فعّله وأضف المفتاح من الإعدادات.'], 422);
                }
                $rep = aic_generate_daily_report(true);
                if (!$rep) {
                    aic_json_out(['ok' => false, 'error' => 'تعذّر توليد التقرير التنفيذي.'], 500);
                }
                aic_json_out([
                    'ok'          => true,
                    'title'       => (string)$rep['title'],
                    'body'        => (string)$rep['body'],
                    'report_date' => (string)$rep['report_date'],
                ]);

            case 'reminder_add':
                $title = mb_substr(trim(post_str('title')), 0, 200);
                if (mb_strlen($title) < 2) {
                    aic_json_out(['ok' => false, 'error' => 'عنوان التذكير مطلوب.'], 422);
                }
                $note = mb_substr(trim(post_str('note')), 0, 500);
                $atRaw = trim(post_str('remind_at'));
                $ts = $atRaw !== '' ? strtotime($atRaw) : false;
                $remindAt = $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s', time() + 3600);
                $rep = in_array(post_str('repeat_mode', 'none'), ['none', 'daily', 'weekly', 'monthly'], true)
                    ? post_str('repeat_mode', 'none') : 'none';
                $roleTarget = null;
                $rt = post_str('role_target');
                if ($rt !== '' && in_array($user['role'], ['admin', 'editor'], true) && in_array($rt, ['admin', 'editor', 'reporter', 'staff'], true)) {
                    $roleTarget = $rt;
                }
                $id = db_insert(plugin_table(AIC_SLUG, 'tasks'), [
                    'user_id'     => $uid,
                    'role_target' => $roleTarget,
                    'title'       => $title,
                    'note'        => $note !== '' ? $note : null,
                    'repeat_mode' => $rep,
                    'remind_at'   => $remindAt,
                    'notified'    => 0,
                    'is_done'     => 0,
                    'created_at'  => now(),
                ]);
                aic_json_out(['ok' => true, 'id' => $id, 'remind_at' => ar_date($remindAt, true)]);

            case 'reminder_toggle':
                $tid = post_int('id');
                $tTasks = plugin_table(AIC_SLUG, 'tasks');
                $task = db_row(
                    "SELECT * FROM {$tTasks} WHERE id = ? AND (user_id = ? OR role_target = ? OR role_target = 'staff')",
                    [$tid, $uid, (string)$user['role']]
                );
                if (!$task) {
                    aic_json_out(['ok' => false, 'error' => 'التذكير غير موجود.'], 404);
                }
                $done = (int)$task['is_done'] ? 0 : 1;
                db_update($tTasks, ['is_done' => $done], 'id = ?', [$tid]);
                aic_json_out(['ok' => true, 'is_done' => (bool)$done]);

            case 'reminder_delete':
                $tid = post_int('id');
                $tTasks = plugin_table(AIC_SLUG, 'tasks');
                $task = db_row("SELECT * FROM {$tTasks} WHERE id = ?", [$tid]);
                if (!$task || ((int)$task['user_id'] !== $uid && ($user['role'] ?? '') !== 'admin')) {
                    aic_json_out(['ok' => false, 'error' => 'غير مصرح بحذف هذا التذكير.'], 403);
                }
                db_delete($tTasks, 'id = ?', [$tid]);
                aic_json_out(['ok' => true]);

            case 'ahli_fetch':
                $region = in_array(post_str('region', 'all'), ['all', 'saudi', 'global', 'media'], true)
                    ? post_str('region', 'all') : 'all';
                $q = trim(post_str('q'));
                $refresh = post_str('refresh') === '1';
                $offset = max(0, post_int('offset'));
                // «عرض المزيد» يقرأ من القاعدة فقط دون مزامنة
                $sync = $offset > 0 ? ['skipped' => true] : aic_ahli_sync_feeds($refresh, $region);
                $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => 24, 'offset' => $offset]);
                if (!$rows && !$refresh && $q === '' && $offset === 0) {
                    $sync = aic_ahli_sync_feeds(true, $region);
                    $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => 24]);
                }
                $digest = aic_ahli_digest(48);
                aic_json_out([
                    'ok'     => true,
                    'counts' => $digest['counts'],
                    'sync'   => $sync,
                    'health' => aic_ahli_health_html(),
                    'items'  => aic_format_ahli_items_for_ui($rows),
                ]);

            case 'ahli_clean':
                if (!can('news.publish')) {
                    aic_json_out(['ok' => false, 'error' => 'تنظيف الرادار للمدير والمحرر فقط.'], 403);
                }
                $region = in_array(post_str('region', 'all'), ['all', 'saudi', 'global', 'media'], true)
                    ? post_str('region', 'all') : 'all';
                $q = trim(post_str('q'));
                $removed = aic_ahli_purge_non_saudi(true);
                $oldCleared = 0;
                try {
                    $tAhli = plugin_table(AIC_SLUG, 'ahli_news');
                    $oldCleared = (int)db_val("SELECT COUNT(*) FROM {$tAhli} WHERE is_saved_draft = 0 AND COALESCE(published_at, fetched_at) < ?", [date('Y-m-d H:i:s', strtotime('-14 day'))]);
                    if ($oldCleared > 0) {
                        db_delete($tAhli, 'is_saved_draft = 0 AND COALESCE(published_at, fetched_at) < ?', [date('Y-m-d H:i:s', strtotime('-14 day'))]);
                    }
                } catch (Throwable $e) {
                }
                $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => 24]);
                $digest = aic_ahli_digest(48);
                $totalCleaned = $removed + $oldCleared;
                aic_json_out([
                    'ok'      => true,
                    'removed' => $totalCleaned,
                    'message' => $totalCleaned > 0
                        ? "تم تنظيف {$totalCleaned} خبراً غير مطابق أو قديماً من الرادار."
                        : 'الرادار نظيف بالفعل؛ جميع الأخبار تخص النادي الأهلي السعودي.',
                    'counts'  => $digest['counts'],
                    'items'   => aic_format_ahli_items_for_ui($rows),
                ]);

            case 'ahli_brief':
                $region = in_array(post_str('region', 'all'), ['all', 'saudi', 'global', 'media'], true)
                    ? post_str('region', 'all') : 'all';
                $brief = aic_ahli_ai_briefing($region);
                aic_json_out(['ok' => true, 'brief' => $brief]);

            case 'ahli_roundup':
                $region = in_array(post_str('region', 'all'), ['all', 'saudi', 'global', 'media'], true)
                    ? post_str('region', 'all') : 'all';
                $res = aic_ahli_create_roundup_draft($user, ['region' => $region, 'limit' => 6]);
                aic_json_out(['ok' => true] + $res);

            case 'ahli_draft':
                $res = aic_ahli_create_draft($user, ['ahli_id' => post_int('ahli_id')]);
                aic_json_out(['ok' => true] + $res);
        }

        aic_json_out(['ok' => false, 'error' => 'عملية غير معروفة.'], 400);
    } catch (Throwable $e) {
        aic_json_out(['ok' => false, 'error' => $e->getMessage()], 422);
    }
}

/* ============================================================
 *  صفحة المدير الذكي في لوحة التحكم (بنظام التبويبات)
 * ============================================================ */
register_panel_page(AIC_SLUG, function (array $user): void {
    if (is_post() && post_str('aic_ajax') === '1') {
        aic_handle_panel_ajax($user);
    }

    $uid = (int)$user['id'];
    $isAdmin = ($user['role'] ?? '') === 'admin';
    $seeAll = can('news.view_all');
    $ready = aic_ready();
    $canVision = can('news.create') && can('media.upload');
    $canLogs = $isAdmin || can('comment.moderate');

    $settingsHtml = '';
    if ($isAdmin) {
        $settingsHtml = ext_settings_form(AIC_SLUG, [
            'auto_mod'               => ['label' => 'فحص التعليقات الجديدة تلقائياً بالذكاء الاصطناعي', 'type' => 'checkbox', 'default' => '1'],
            'auto_reject_spam'       => ['label' => 'رفض التعليقات المصنفة SPAM أو مسيئة تلقائياً', 'type' => 'checkbox', 'default' => '0'],
            'auto_approve_clean'     => ['label' => 'اعتماد التعليقات النظيفة (OK) تلقائياً', 'type' => 'checkbox', 'default' => '0'],
            'auto_social_on_publish' => ['label' => 'توليد منشور تواصل وإرسال إشعار عند نشر أي خبر', 'type' => 'checkbox', 'default' => '0'],
            'auto_daily_report'      => ['label' => 'توليد التقرير التنفيذي اليومي تلقائياً', 'type' => 'checkbox', 'default' => '1'],
            'pending_hours'          => ['label' => 'التنبيه عن الأخبار المعلّقة بعد (ساعات)', 'type' => 'number', 'default' => '4'],
            'ahli_auto_sync'         => ['label' => 'مزامنة رادار أخبار الأهلي تلقائياً في الخلفية', 'type' => 'checkbox', 'default' => '1'],
            'ahli_sync_minutes'      => ['label' => 'فاصل مزامنة رادار الأهلي (بالدقائق)', 'type' => 'number', 'default' => '60'],
            'ahli_notify_new'        => ['label' => 'إرسال إشعار عند رصد أخبار جديدة للأهلي', 'type' => 'checkbox', 'default' => '0'],
            'ahli_extra_feeds'       => ['label' => 'مصادر RSS إضافية لرادار الأهلي (رابط أو region|lang|URL في كل سطر)', 'type' => 'textarea', 'default' => ''],
            'editorial_tone'         => ['label' => 'نبرة التحرير الافتراضية (saudi_formal أو analytical أو fast_news أو sports)', 'type' => 'text', 'default' => 'saudi_formal'],
            'vision_model'           => ['label' => 'نموذج الرؤية البصرية المخصص (اختياري — اتركه فارغاً للافتراضي)', 'type' => 'text', 'default' => ''],
            'persona_note'           => ['label' => 'توجيه إضافي لأسلوب المساعد الذكي', 'type' => 'textarea', 'default' => ''],
        ], 'إعدادات المدير الذكي');
    }

    $sid = aic_chat_session_key($uid);
    $history = aic_chat_history($uid, $sid, 15);
    $sessions = aic_chat_list_sessions($uid, 8);

    $tTasks = plugin_table(AIC_SLUG, 'tasks');
    $tasks = db_all(
        "SELECT * FROM {$tTasks} WHERE (user_id = ? OR role_target = ? OR role_target = 'staff') ORDER BY is_done ASC, remind_at ASC LIMIT 30",
        [$uid, (string)$user['role']]
    );
    $openTasksCount = count(array_filter($tasks, fn($t) => !(int)$t['is_done']));

    $digest = aic_ahli_digest(48);
    $ahliItems = aic_ahli_query(['region' => 'all', 'limit' => 12]);
    $reports = $isAdmin ? db_all('SELECT * FROM ' . plugin_table(AIC_SLUG, 'reports') . ' ORDER BY id DESC LIMIT 10') : [];
    $logs = $canLogs ? db_all('SELECT * FROM ' . plugin_table(AIC_SLUG, 'logs') . ' ORDER BY id DESC LIMIT 20') : [];

    $todayPub = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'published' AND published_at >= ?", [date('Y-m-d 00:00:00')]);
    $pendNews = $seeAll ? (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending'") : 0;
    $pendCmts = can('comment.moderate') ? comments_pending_count() : 0;
    $usage = aic_usage_stats();
    $snap = function_exists('ai_health_snapshot') ? ai_health_snapshot() : ['ready_count' => 0];
    $lastAhliSync = aic_ahli_last_sync();
    $modelLabel = $ready
        ? ($usage['last_provider'] . ' • ' . $usage['last_model'] . ($snap['ready_count'] > 1 ? ' (+' . ((int)$snap['ready_count'] - 1) . ' بديل)' : ''))
        : 'غير مفعّل';
    ?>
    <div class="aic-page">
      <?php if (!$ready): ?>
        <div class="flash flash-warn"><?= icon('alert', 18) ?><span>الذكاء الاصطناعي غير مفعّل حالياً. <?= $isAdmin ? 'فعّله وأدخل مفتاح API من <a href="' . e(panel_url('settings.php?tab=ai')) . '">إعدادات الذكاء الاصطناعي</a>.' : 'اطلب من المدير تفعيله من الإعدادات.' ?></span></div>
      <?php endif; ?>

      <div class="aic-kpi-grid">
        <div class="aic-kpi">
          <small>منشور اليوم</small>
          <b><?= number_format($todayPub) ?></b>
          <span><?= $seeAll ? 'معلّق للمراجعة: ' . number_format($pendNews) : 'نشاط اليوم' ?></span>
        </div>
        <div class="aic-kpi">
          <small>رقابة التعليقات</small>
          <b><?= number_format($pendCmts) ?></b>
          <span>بانتظار الاعتماد أو المراجعة</span>
        </div>
        <div class="aic-kpi">
          <small>رادار الأهلي</small>
          <b><?= number_format((int)($digest['counts']['total'] ?? 0)) ?></b>
          <span><?= $lastAhliSync ? 'آخر تحديث: ' . e(time_ago(date('Y-m-d H:i:s', $lastAhliSync))) : 'مزامنة تلقائية' ?></span>
        </div>
        <div class="aic-kpi">
          <small>أداء المساعد اليوم</small>
          <b><?= number_format($usage['calls']) ?> طلب</b>
          <span>النجاح: <?= (int)$usage['success_rate'] ?>% | السرعة: <?= e((string)$usage['avg_sec']) ?>ث | تبديل: <?= (int)$usage['failovers'] ?></span>
        </div>
      </div>

      <nav class="aic-tabs-bar" role="tablist" aria-label="أقسام المدير الذكي">
        <button type="button" class="aic-tab-btn is-active" role="tab" aria-selected="true" data-aic-tab="chat">
          <?= icon('sparkles', 15) ?> المساعد والعمليات
        </button>
        <button type="button" class="aic-tab-btn" role="tab" aria-selected="false" data-aic-tab="radar">
          <?= icon('bolt', 15) ?> رادار الأهلي
          <span class="aic-tab-badge"><?= (int)($digest['counts']['total'] ?? 0) ?></span>
        </button>
        <?php if ($canVision): ?>
          <button type="button" class="aic-tab-btn" role="tab" aria-selected="false" data-aic-tab="vision">
            <?= icon('image', 15) ?> صياغة من صور
          </button>
        <?php endif; ?>
        <button type="button" class="aic-tab-btn" role="tab" aria-selected="false" data-aic-tab="tasks">
          <?= icon('clock', 15) ?> التذكيرات والتقارير
          <?php if ($openTasksCount > 0): ?><span class="aic-tab-badge"><?= $openTasksCount ?></span><?php endif; ?>
        </button>
        <?php if ($canLogs || $isAdmin): ?>
          <button type="button" class="aic-tab-btn" role="tab" aria-selected="false" data-aic-tab="admin">
            <?= icon('shield', 15) ?> الرقابة والإعدادات
          </button>
        <?php endif; ?>
      </nav>

      <!-- التبويب 1: المساعد التنفيذي وغرفة العمليات -->
      <div class="aic-tab-panel" data-aic-tab-panel="chat">
        <section class="panel-card" id="aic-sec-chat">
          <div class="card-head">
            <h3><?= icon('sparkles', 18) ?> المساعد التنفيذي الذكي</h3>
            <div class="aic-chat-tools-bar">
              <span class="aic-model-pill<?= $ready ? '' : ' is-off' ?>"><?= e($modelLabel) ?></span>
              <?php if ($sessions): ?>
                <select class="in in-sm" id="aic-session-select" aria-label="جلسات المحادثة">
                  <?php
                  $hasCurrent = false;
                  foreach ($sessions as $s):
                      $sel = (string)$s['session_key'] === $sid;
                      if ($sel) {
                          $hasCurrent = true;
                      }
                  ?>
                    <option value="<?= e((string)$s['session_key']) ?>"<?= $sel ? ' selected' : '' ?>><?= e((string)$s['title']) ?> (<?= (int)$s['msg_count'] ?>)</option>
                  <?php endforeach; ?>
                  <?php if (!$hasCurrent): ?>
                    <option value="<?= e($sid) ?>" selected>جلسة جديدة حالية</option>
                  <?php endif; ?>
                </select>
              <?php endif; ?>
              <button type="button" class="btn btn-soft btn-sm" id="aic-chat-export" title="تصدير المحادثة">تصدير</button>
              <button type="button" class="btn btn-ghost btn-sm" data-aic-reset-chat><?= icon('plus', 15) ?> محادثة جديدة</button>
            </div>
          </div>
          <div class="aic-quick-prompts">
            <button type="button" class="btn btn-gold btn-sm" data-aic-prompt="ما أولويات عملي الآن؟ رتّبها وجهّز ما يمكن تنفيذه من إجراءات">أولويات اليوم</button>
            <button type="button" class="btn btn-gold btn-sm" data-aic-prompt="قيّم الموقع واسرد نقاط القوة والضعف واقتراحات التطوير، ثم ضع خطة عمل لتطويره">خطة تطوير الموقع</button>
            <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="أعطني نظرة عامة على حالة الموقع والأخبار اليوم مع أهم التوصيات">ملخص الموقع اليوم</button>
            <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="حلل فجوات المحتوى والـ SEO في الموقع خلال آخر 14 يوماً واقترح خطة تغطية">فجوات المحتوى وSEO</button>
            <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="اعرض لي التقويم التحريري للأخبار المجدولة والمهام القادمة">التقويم التحريري</button>
            <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="ما الأخبار الأكثر قراءة هذا الأسبوع؟">الأكثر قراءة</button>
            <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="أعطني موجزاً لأحدث أخبار الأهلي السعودي">موجز أخبار الأهلي</button>
            <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="افحص حالة نماذج الذكاء الاصطناعي وسلسلة التبديل التلقائي وإحصائيات اليوم">حالة نماذج AI</button>
            <?php if (can('comment.moderate')): ?>
              <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="راجع التعليقات المعلّقة واقترح القرار المناسب">مراجعة التعليقات</button>
            <?php endif; ?>
          </div>
          <div class="aic-chat" data-aic-chat>
            <div class="aic-messages" data-aic-messages>
              <?php if (!$history): ?>
                <div class="aic-msg is-bot"><p>مرحباً <?= e((string)$user['name']) ?>! أستطيع تشغيل عدة أدوات تحليلية في وقت واحد مع التبديل التلقائي بين النماذج والمزودين لضمان عدم التوقف: فحص فجوات المحتوى، قراءة الأداء، رصد أخبار الأهلي، تحسين الـ SEO، واقتراح إجراءات تنفيذية بضغطة زر.</p></div>
              <?php else: foreach ($history as $h): ?>
                <?= aic_render_chat_msg_html($h) ?>
              <?php endforeach; endif; ?>
            </div>
            <form class="aic-input-row" data-aic-chat-form>
              <textarea class="in" rows="2" maxlength="4000" aria-label="رسالتك للمساعد" placeholder="اكتب طلبك… (Enter للإرسال، Shift+Enter لسطر جديد)"<?= $ready ? '' : ' disabled' ?>></textarea>
              <button class="btn btn-primary" type="submit"<?= $ready ? '' : ' disabled' ?>><?= icon('send', 16) ?> إرسال</button>
            </form>
          </div>
        </section>

        <section class="panel-card" id="aic-sec-ops">
          <div class="card-head">
            <h3><?= icon('activity', 18) ?> غرفة العمليات والإنتاجية السريعة</h3>
            <?php if ($isAdmin): ?>
              <button type="button" class="btn btn-soft btn-sm" id="aic-test-ai"<?= $ready ? '' : ' disabled' ?>>اختبار اتصال المزوّد</button>
            <?php endif; ?>
          </div>
          <?php if ($isAdmin): ?>
            <div id="aic-test-ai-out" class="aic-out" hidden></div>
          <?php endif; ?>
          <div class="aic-ops-grid">
            <div class="aic-op-box">
              <h4>فحص فجوات المحتوى والـ SEO</h4>
              <p class="hint">يكتشف التصنيفات المهملة، والأخبار المنشورة دون غلاف أو ملخص خلال آخر 14 يوماً.</p>
              <button type="button" class="btn btn-soft btn-sm" id="aic-btn-gaps"><?= icon('search', 15) ?> فحص فجوات المحتوى الآن</button>
              <div id="aic-gaps-out" class="aic-out" hidden></div>
            </div>
            <?php if (can('news.create')): ?>
            <div class="aic-op-box">
              <h4>توليد مسودة «حصاد الأسبوع»</h4>
              <p class="hint">يجمع أهم 5 أخبار منشورة هذا الأسبوع ويصيغها في مسودة مترابطة بروابط داخلية جاهزة للنشر.</p>
              <button type="button" class="btn btn-gold btn-sm" id="aic-btn-weekly-digest"<?= $ready ? '' : ' disabled' ?>><?= icon('sparkles', 15) ?> توليد مسودة حصاد الأسبوع</button>
              <div id="aic-weekly-out" class="aic-out" hidden></div>
            </div>
            <?php endif; ?>
          </div>
        </section>

        <section class="panel-card" id="aic-sec-failover">
          <div class="card-head">
            <h3><?= icon('shield', 18) ?> مراقب النماذج والتبديل التلقائي</h3>
            <?php if ($isAdmin): ?>
              <div class="btn-row">
                <button type="button" class="btn btn-soft btn-sm" id="aic-test-all-ai"<?= $ready ? '' : ' disabled' ?>><?= icon('activity', 15) ?> اختبار كل المزودين</button>
                <button type="button" class="btn btn-ghost btn-sm" id="aic-reset-health"><?= icon('history', 15) ?> تصفير التهدئة</button>
                <a class="btn btn-ghost btn-sm" href="<?= e(panel_url('settings.php?tab=ai')) ?>"><?= icon('settings', 15) ?> إعدادات النماذج</a>
              </div>
            <?php endif; ?>
          </div>
          <div id="aic-failover-msg" class="aic-out" hidden></div>
          <div id="aic-failover-health"><?= aic_render_ai_health_html() ?></div>
        </section>
      </div>

      <!-- التبويب 2: رادار أخبار الأهلي السعودي -->
      <div class="aic-tab-panel" data-aic-tab-panel="radar" hidden>
        <section class="panel-card" id="ahli-radar">
          <div class="card-head">
            <h3><?= icon('bolt', 18) ?> رادار أخبار النادي الأهلي السعودي</h3>
            <div class="aic-ahli-stats">
              <span class="badge b-green">السعودية: <b id="aic-cnt-saudi"><?= (int)($digest['counts']['saudi'] ?? 0) ?></b></span>
              <span class="badge b-blue">العالمية: <b id="aic-cnt-global"><?= (int)($digest['counts']['global'] ?? 0) ?></b></span>
              <span class="badge b-amber">الإعلام: <b id="aic-cnt-media"><?= (int)($digest['counts']['media'] ?? 0) ?></b></span>
            </div>
          </div>
          <div class="aic-out" id="aic-ahli-health"><?= aic_ahli_health_html() ?></div>
          <div class="aic-ahli-bar">
            <div class="aic-ahli-tabs">
              <button type="button" class="btn btn-primary btn-sm is-active" data-ahli-region="all">الكل</button>
              <button type="button" class="btn btn-soft btn-sm" data-ahli-region="saudi">الصحافة السعودية</button>
              <button type="button" class="btn btn-soft btn-sm" data-ahli-region="global">الصحافة العالمية</button>
              <button type="button" class="btn btn-soft btn-sm" data-ahli-region="media">وسائل الإعلام</button>
            </div>
            <div class="aic-ahli-controls">
              <input class="in in-sm" id="aic-ahli-q" type="search" placeholder="ابحث في أخبار الأهلي...">
              <button type="button" class="btn btn-soft btn-sm" id="aic-ahli-refresh">تحديث</button>
              <?php if (can('news.publish')): ?>
              <button type="button" class="btn btn-ghost btn-sm" id="aic-ahli-clean">تنظيف</button>
              <?php endif; ?>
              <button type="button" class="btn btn-gold btn-sm" id="aic-ahli-brief"<?= $ready ? '' : ' disabled' ?>>نشرة موجزة بالذكاء</button>
              <?php if (can('news.create')): ?>
                <button type="button" class="btn btn-primary btn-sm" id="aic-ahli-roundup"<?= $ready ? '' : ' disabled' ?>>صياغة نشرة مجمّعة</button>
              <?php endif; ?>
            </div>
          </div>
          <div id="aic-ahli-brief-out" class="aic-out" hidden></div>
          <div id="aic-ahli-list" class="aic-ahli-grid">
            <?php if (!$ahliItems): ?>
              <div data-ahli-empty="1" class="aic-empty-full">جاري جلب أحدث أخبار النادي الأهلي السعودي...</div>
            <?php else: foreach ($ahliItems as $it):
                $reg = (string)$it['region'];
                $bCls = ['saudi' => 'b-green', 'global' => 'b-blue', 'media' => 'b-amber'][$reg] ?? 'b-gray';
                $dt = (string)($it['published_at'] ?: $it['fetched_at']);
                $topic = aic_ahli_classify_topic((string)$it['title'], (string)($it['summary'] ?? ''));
            ?>
              <article class="aic-ahli-card" data-ahli-id="<?= (int)$it['id'] ?>">
                <?php if (!empty($it['image_url'])): ?>
                  <div class="aic-ahli-thumb">
                    <img src="<?= e((string)$it['image_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.parentElement.remove()">
                  </div>
                <?php endif; ?>
                <div class="aic-ahli-meta">
                  <span class="badge <?= $bCls ?>"><?= e(aic_ahli_region_label($reg)) ?></span>
                  <span class="aic-topic-badge"><?= e($topic['label']) ?></span>
                  <span class="aic-ahli-src"><?= e((string)$it['source_name']) ?></span>
                  <small title="<?= e(ar_date($dt, true)) ?>"><?= e(time_ago($dt)) ?></small>
                </div>
                <h4 class="aic-ahli-title"><a href="<?= e((string)$it['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e((string)$it['title']) ?></a></h4>
                <?php if (!empty($it['summary'])): ?><p class="aic-ahli-sum"><?= e(mb_substr((string)$it['summary'], 0, 260)) ?></p><?php endif; ?>
                <div class="aic-ahli-acts">
                  <a class="btn btn-ghost btn-sm" href="<?= e((string)$it['url']) ?>" target="_blank" rel="noopener noreferrer nofollow">فتح المصدر</a>
                  <?php if (can('news.create')): ?>
                    <?php if (!empty($it['is_saved_draft']) && !empty($it['news_id'])): ?>
                      <a class="btn btn-soft btn-sm" href="<?= e(panel_url('news_edit.php?id=' . (int)$it['news_id'])) ?>">فتح المسودة</a>
                    <?php else: ?>
                      <button type="button" class="btn btn-primary btn-sm" data-ahli-draft="<?= (int)$it['id'] ?>"<?= $ready ? '' : ' disabled' ?>>صياغة مسودة خبر</button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </article>
            <?php endforeach; endif; ?>
          </div>
        </section>
      </div>

      <!-- التبويب 3: استوديو الرؤية البصرية -->
      <?php if ($canVision): ?>
      <div class="aic-tab-panel" data-aic-tab-panel="vision" hidden>
        <section class="panel-card" id="aic-sec-vision">
          <div class="card-head"><h3><?= icon('image', 18) ?> صياغة خبر من صور ونقاط (Vision AI)</h3></div>
          <form id="aic-page-vision-form">
            <label class="lbl" for="aic-page-vis-files">أرفق حتى 3 صور (الصورة الأولى ستكون الغلاف)</label>
            <div class="aic-dropzone" data-aic-dropzone data-aic-preview="#aic-page-vis-preview">
              <strong>اسحب الصور هنا أو اضغط لاختيارها من جهازك</strong>
              <small>يدعم الصياغة بالذكاء الاصطناعي واللصق المباشر من الحافظة (Ctrl+V)</small>
              <input id="aic-page-vis-files" type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>
            </div>
            <div id="aic-page-vis-preview" class="aic-vis-preview"></div>
            <label class="lbl aic-mt-2" for="aic-page-vis-points">النقاط أو التفاصيل الأساسية</label>
            <textarea class="in" id="aic-page-vis-points" rows="4" placeholder="• النقطة الأولى&#10;• النقطة الثانية" required></textarea>
            <div class="btn-row aic-mt-3">
              <button type="submit" class="btn btn-gold"<?= $ready ? '' : ' disabled' ?>><?= icon('sparkles', 16) ?> تحليل الصور وحفظ مسودة خبر</button>
            </div>
          </form>
          <div id="aic-page-vis-out" class="aic-out" hidden></div>
        </section>
      </div>
      <?php endif; ?>

      <!-- التبويب 4: التذكيرات والتقارير -->
      <div class="aic-tab-panel" data-aic-tab-panel="tasks" hidden>
        <div class="grid-2">
          <section class="panel-card" id="reminders">
            <div class="card-head"><h3><?= icon('clock', 18) ?> التذكيرات والمهام المجدولة</h3></div>
            <form id="aic-rem-form" class="aic-rem-form">
              <input class="in" name="title" placeholder="عنوان التذكير أو المهمة..." maxlength="200" required>
              <div class="aic-rem-row">
                <input class="in" type="datetime-local" name="remind_at" aria-label="موعد التذكير">
                <select class="in" name="repeat_mode" aria-label="التكرار">
                  <option value="none">مرة واحدة</option>
                  <option value="daily">يومياً</option>
                  <option value="weekly">أسبوعياً</option>
                  <option value="monthly">شهرياً</option>
                </select>
                <?php if (in_array($user['role'], ['admin', 'editor'], true)): ?>
                  <select class="in" name="role_target" aria-label="الموجّه إليه">
                    <option value="">لي فقط</option>
                    <option value="staff">لكل الفريق</option>
                    <option value="editor">للمحررين</option>
                    <option value="reporter">للمراسلين</option>
                    <option value="admin">للمدراء</option>
                  </select>
                <?php endif; ?>
              </div>
              <input class="in" name="note" placeholder="ملاحظة إضافية (اختياري)" maxlength="500">
              <button type="submit" class="btn btn-primary btn-sm"><?= icon('plus', 15) ?> إضافة تذكير</button>
            </form>
            <ul id="aic-tasks" class="aic-tasks">
              <?php if (!$tasks): ?>
                <li data-empty class="muted-center">لا توجد تذكيرات مجدولة حالياً.</li>
              <?php else: foreach ($tasks as $t): ?>
                <li class="<?= (int)$t['is_done'] ? 'is-done' : '' ?>" data-task-id="<?= (int)$t['id'] ?>">
                  <button type="button" class="ib" data-task-toggle title="تبديل الإنجاز">✓</button>
                  <div class="aic-task-txt">
                    <b><?= e((string)$t['title']) ?></b>
                    <small><?= e(ar_date((string)$t['remind_at'], true)) ?><?= $t['note'] ? ' — ' . e((string)$t['note']) : '' ?></small>
                  </div>
                  <button type="button" class="ib danger" data-task-del title="حذف">✕</button>
                </li>
              <?php endforeach; endif; ?>
            </ul>
          </section>

          <?php if ($isAdmin): ?>
          <section class="panel-card" id="reports">
            <div class="card-head">
              <h3><?= icon('activity', 18) ?> التقارير التنفيذية اليومية</h3>
              <button type="button" class="btn btn-gold btn-sm" id="aic-gen-report"<?= $ready ? '' : ' disabled' ?>><?= icon('sparkles', 15) ?> توليد تقرير الآن</button>
            </div>
            <div id="aic-reports-list" class="aic-reports">
              <?php if (!$reports): ?>
                <p class="muted-center">لا توجد تقارير محفوظة بعد.</p>
              <?php else: foreach ($reports as $i => $rep): ?>
                <details class="aic-rep-item"<?= $i === 0 ? ' open' : '' ?>>
                  <summary><b><?= e((string)$rep['title']) ?></b><small><?= e(ar_date((string)$rep['created_at'], true)) ?></small></summary>
                  <div class="aic-rep-body aic-md"><?= aic_md((string)$rep['body']) ?></div>
                  <div class="aic-rep-actions">
                    <button type="button" class="btn btn-soft btn-sm" data-aic-print-report>طباعة / PDF</button>
                  </div>
                </details>
              <?php endforeach; endif; ?>
            </div>
          </section>
          <?php endif; ?>
        </div>
      </div>

      <!-- التبويب 5: الرقابة والإعدادات -->
      <?php if ($canLogs || $isAdmin): ?>
      <div class="aic-tab-panel" data-aic-tab-panel="admin" hidden>
        <?php if ($canLogs): ?>
        <section class="panel-card" id="aic-sec-logs">
          <div class="card-head">
            <h3><?= icon('shield', 18) ?> سجل عمليات المساعد والرقابة الذكية</h3>
            <div class="aic-ahli-tabs">
              <button type="button" class="btn btn-primary btn-sm is-active" data-aic-log-kind="all">الكل</button>
              <button type="button" class="btn btn-soft btn-sm" data-aic-log-kind="ai_failover">التبديل التلقائي</button>
              <button type="button" class="btn btn-soft btn-sm" data-aic-log-kind="comment_mod">التعليقات</button>
              <button type="button" class="btn btn-soft btn-sm" data-aic-log-kind="ahli_radar">رادار الأهلي</button>
              <button type="button" class="btn btn-soft btn-sm" data-aic-log-kind="security">الأمان</button>
              <button type="button" class="btn btn-soft btn-sm" data-aic-log-kind="daily_report">التقارير</button>
            </div>
          </div>
          <div id="aic-logs-list" class="aic-logs-list">
            <?php if (!$logs): ?>
              <p class="muted-center">لا توجد سجلات مسجلة بعد.</p>
            <?php else: foreach ($logs as $lg):
                $sev = (string)($lg['severity'] ?? 'info');
                $sevCls = $sev === 'danger' ? 'aic-sev-danger' : ($sev === 'warn' ? 'aic-sev-warn' : '');
            ?>
              <div class="aic-log-row <?= $sevCls ?>">
                <div class="aic-log-head">
                  <span class="aic-topic-badge"><?= e((string)$lg['kind']) ?></span>
                  <b><?= e((string)$lg['summary']) ?></b>
                  <small title="<?= e(ar_date((string)$lg['created_at'], true)) ?>"><?= e(time_ago((string)$lg['created_at'])) ?></small>
                </div>
                <?php if (!empty($lg['details'])): ?>
                  <p><?= e(str_limit((string)$lg['details'], 220)) ?></p>
                <?php endif; ?>
              </div>
            <?php endforeach; endif; ?>
          </div>
        </section>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
          <?= $settingsHtml ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php if ($isAdmin): ?>
    <script>
    (function(){
      var cfg=window.__aiCopilot||{};
      var msgBox=document.getElementById('aic-failover-msg');
      var hBox=document.getElementById('aic-failover-health');
      function callOp(op,btn){
        if(!cfg.endpoint)return;
        if(btn)btn.disabled=true;
        if(msgBox){msgBox.hidden=false;msgBox.textContent='جاري التنفيذ...';}
        var fd=new FormData();
        fd.append(cfg.csrfField||'_csrf',cfg.csrf||'');
        fd.append('aic_ajax','1');
        fd.append('op',op);
        fetch(cfg.endpoint,{method:'POST',body:fd,credentials:'same-origin'})
          .then(function(r){return r.json();})
          .then(function(j){
            if(msgBox){
              msgBox.hidden=false;
              msgBox.textContent=j.ok?(j.message||'تم بنجاح'):(j.error||'فشلت العملية');
              msgBox.style.whiteSpace='pre-line';
            }
            if(hBox&&j.health_html)hBox.innerHTML=j.health_html;
          })
          .catch(function(){if(msgBox){msgBox.hidden=false;msgBox.textContent='تعذّر الاتصال بالخادم.';}})
          .finally(function(){if(btn)btn.disabled=false;});
      }
      var bAll=document.getElementById('aic-test-all-ai');
      var bRes=document.getElementById('aic-reset-health');
      if(bAll)bAll.addEventListener('click',function(){callOp('test_all_ai',bAll);});
      if(bRes)bRes.addEventListener('click',function(){callOp('reset_ai_health',bRes);});
    })();
    </script>
    <?php endif; ?>
    <?php
}, [
    'title' => 'المدير الذكي',
    'label' => 'المدير الذكي',
    'menu'  => true,
    'icon'  => 'sparkles',
    'roles' => ['admin', 'editor', 'reporter'],
    'panel' => 'both',
    'group' => 'main',
]);