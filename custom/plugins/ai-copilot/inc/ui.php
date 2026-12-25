<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/inc/ui.php
 *  Description : واجهة المدير الذكي، الدرج العائم، ودجت اللوحة، ومعالج AJAX
 *  Version     : 2.0.7 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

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

    echo '<button type="button" id="aic-fab" class="aic-fab" title="المدير الذكي" aria-label="فتح محادثة المدير الذكي">'
        . icon('sparkles', 24)
        . '</button>';

    echo '<aside id="aic-drawer" class="aic-drawer" hidden aria-label="محادثة المدير الذكي">'
        . '<div class="aic-drawer-head">'
        . '<strong>' . icon('sparkles', 18) . ' المدير الذكي</strong>'
        . '<div class="aic-drawer-acts">'
        . '<button type="button" class="ib" data-aic-reset-chat title="محادثة جديدة" aria-label="محادثة جديدة">' . icon('plus', 16) . '</button>'
        . '<a class="ib" href="' . e(ext_panel_url(AIC_SLUG)) . '" title="فتح الصفحة الكاملة" aria-label="فتح الصفحة الكاملة">' . icon('external', 16) . '</a>'
        . '<button type="button" class="ib" id="aic-drawer-close" title="إغلاق" aria-label="إغلاق">' . icon('close', 16) . '</button>'
        . '</div></div>';

    echo '<div class="aic-chat" data-aic-chat>'
        . '<div class="aic-messages" data-aic-messages>';
    if (!$history) {
        echo '<div class="aic-msg is-bot"><p>' . ($ready
            ? 'أهلاً بك! اسألني عن إحصائيات الموقع أو أخبار الأهلي أو اطلب إنشاء مسودة أو تذكير.'
            : 'أهلاً بك! فعّل الذكاء الاصطناعي وأدخل المفتاح من الإعدادات لتشغيل المحادثة.') . '</p></div>';
    } else {
        foreach ($history as $h) {
            $cls = $h['role'] === 'user' ? 'is-user' : 'is-bot';
            echo '<div class="aic-msg ' . $cls . '"><p>' . e((string)$h['content']) . '</p></div>';
        }
    }
    echo '</div>'
        . '<form class="aic-input-row" data-aic-chat-form>'
        . '<input class="in" type="text" placeholder="اكتب سؤالك أو طلبك للمساعد..." autocomplete="off"' . ($ready ? '' : ' disabled') . '>'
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

    echo '<section class="panel-card">'
        . '<div class="card-head"><h3>' . icon('sparkles', 18) . ' المدير الذكي</h3>'
        . '<a href="' . e(ext_panel_url(AIC_SLUG)) . '">مركز التحكم الكامل</a></div>';

    echo '<div class="aic-dash-metrics">'
        . '<span>مهام/تذكيرات مفتوحة: <b>' . number_format($openTasks) . '</b></span>'
        . ($seeAll ? '<span>بانتظار المراجعة: <b>' . number_format($pendNews) . '</b></span>' : '')
        . (can('comment.moderate') ? '<span>تعليقات معلّقة: <b>' . number_format($pendCmts) . '</b></span>' : '')
        . '<span>أخبار الأهلي المرصودة: <b>' . number_format($ahliTotal) . '</b></span>'
        . '</div>';

    if ($isAdmin) {
        $lastRep = db_row('SELECT title, body, report_date FROM ' . plugin_table(AIC_SLUG, 'reports') . ' ORDER BY id DESC LIMIT 1');
        if ($lastRep) {
            echo '<div class="aic-dash-rep"><strong>' . e((string)$lastRep['title']) . '</strong>'
                . '<p>' . e(str_limit((string)$lastRep['body'], 220)) . '</p>'
                . '<a href="' . e(ext_panel_url(AIC_SLUG) . '#reports') . '">قراءة التقرير كاملاً</a></div>';
        }
    }

    echo '<div class="btn-row" style="margin-top:14px">'
        . '<button type="button" class="btn btn-primary btn-sm" data-aic-open-drawer>' . icon('message', 15) . ' فتح المحادثة السريعة</button>'
        . '<a class="btn btn-soft btn-sm" href="' . e(ext_panel_url(AIC_SLUG) . '#ahli-radar') . '">' . icon('bolt', 15) . ' رادار الأهلي</a>';
    if ($isAdmin && aic_ready()) {
        echo '<button type="button" class="btn btn-gold btn-sm" id="aic-dash-brief">' . icon('sparkles', 15) . ' توليد تقرير تنفيذي الآن</button>';
    }
    echo '</div>';
    if ($isAdmin) {
        echo '<div id="aic-dash-brief-out" class="aic-out" hidden></div>';
    }
    echo '</section>';
});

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

        switch ($op) {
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

            case 'execute_action':
                $type = post_str('action_type');
                $params = json_decode((string)($_POST['params'] ?? '{}'), true);
                $res = aic_execute_confirmed_action($user, $type, is_array($params) ? $params : []);
                aic_json_out(['ok' => true] + $res);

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
                $sync = aic_ahli_sync_feeds($refresh, $region);
                $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => 24]);
                if (!$rows && !$refresh && $q === '') {
                    $sync = aic_ahli_sync_feeds(true, $region);
                    $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => 24]);
                }
                $digest = aic_ahli_digest(48);
                $items = [];
                foreach ($rows as $r) {
                    $dt = (string)($r['published_at'] ?: $r['fetched_at']);
                    $items[] = [
                        'id'             => (int)$r['id'],
                        'region'         => (string)$r['region'],
                        'region_label'   => aic_ahli_region_label((string)$r['region']),
                        'source_name'    => (string)$r['source_name'],
                        'title'          => (string)$r['title'],
                        'summary'        => $r['summary'] ? mb_substr((string)$r['summary'], 0, 260) : '',
                        'url'            => (string)$r['url'],
                        'date_label'     => ar_date($dt, true),
                        'time_ago'       => time_ago($dt),
                        'is_saved_draft' => (bool)(int)$r['is_saved_draft'],
                        'edit_url'       => !empty($r['news_id']) ? panel_url('news_edit.php?id=' . (int)$r['news_id']) : '',
                    ];
                }
                aic_json_out([
                    'ok'     => true,
                    'counts' => $digest['counts'],
                    'sync'   => $sync,
                    'items'  => $items,
                ]);

            case 'ahli_brief':
                $region = in_array(post_str('region', 'all'), ['all', 'saudi', 'global', 'media'], true)
                    ? post_str('region', 'all') : 'all';
                $brief = aic_ahli_ai_briefing($region);
                aic_json_out(['ok' => true, 'brief' => $brief]);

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
 *  صفحة المدير الذكي في لوحة التحكم (للمدير والفريق)
 * ============================================================ */
register_panel_page(AIC_SLUG, function (array $user): void {
    if (is_post() && post_str('aic_ajax') === '1') {
        aic_handle_panel_ajax($user);
    }

    $uid = (int)$user['id'];
    $isAdmin = ($user['role'] ?? '') === 'admin';
    $ready = aic_ready();

    // معالجة نموذج إعدادات الإضافة للمدير قبل الطباعة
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
            'ahli_extra_feeds'       => ['label' => 'مصادر RSS إضافية لرادار الأهلي (رابط في كل سطر)', 'type' => 'textarea', 'default' => ''],
            'persona_note'           => ['label' => 'توجيه إضافي لأسلوب المساعد الذكي', 'type' => 'textarea', 'default' => ''],
        ], 'إعدادات المدير الذكي');
    }

    $sid = aic_chat_session_key($uid);
    $history = aic_chat_history($uid, $sid, 12);

    $tTasks = plugin_table(AIC_SLUG, 'tasks');
    $tasks = db_all(
        "SELECT * FROM {$tTasks} WHERE (user_id = ? OR role_target = ? OR role_target = 'staff') ORDER BY is_done ASC, remind_at ASC LIMIT 30",
        [$uid, (string)$user['role']]
    );

    $digest = aic_ahli_digest(48);
    $ahliItems = aic_ahli_query(['region' => 'all', 'limit' => 12]);
    $reports = $isAdmin ? db_all('SELECT * FROM ' . plugin_table(AIC_SLUG, 'reports') . ' ORDER BY id DESC LIMIT 10') : [];
    ?>
    <div class="aic-page">
      <?php if (!$ready): ?>
        <div class="flash flash-warn"><?= icon('alert', 18) ?><span>الذكاء الاصطناعي غير مفعّل حالياً. <?= $isAdmin ? 'فعّله وأدخل مفتاح API من <a href="' . e(panel_url('settings.php?tab=ai')) . '">إعدادات الذكاء الاصطناعي</a>.' : 'اطلب من المدير تفعيله من الإعدادات.' ?></span></div>
      <?php endif; ?>

      <section class="panel-card">
        <div class="card-head">
          <h3><?= icon('sparkles', 18) ?> المساعد التنفيذي الذكي</h3>
          <button type="button" class="btn btn-ghost btn-sm" data-aic-reset-chat><?= icon('plus', 15) ?> محادثة جديدة</button>
        </div>
        <div class="aic-quick-prompts">
          <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="أعطني نظرة عامة على حالة الموقع والأخبار اليوم">ملخص الموقع اليوم</button>
          <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="ما الأخبار الأكثر قراءة هذا الأسبوع؟">الأكثر قراءة</button>
          <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="أعطني موجزاً لأحدث أخبار الأهلي السعودي">موجز أخبار الأهلي</button>
          <?php if (can('comment.moderate')): ?>
            <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="راجع التعليقات المعلّقة واقترح القرار المناسب">مراجعة التعليقات</button>
          <?php endif; ?>
        </div>
        <div class="aic-chat" data-aic-chat>
          <div class="aic-messages" data-aic-messages>
            <?php if (!$history): ?>
              <div class="aic-msg is-bot"><p>مرحباً <?= e((string)$user['name']) ?>! أستطيع قراءة إحصائيات الموقع، تحليل المحتوى، رصد أخبار الأهلي، واقتراح إجراءات تنفيذية لتأكيدها بضغطة زر.</p></div>
            <?php else: foreach ($history as $h): ?>
              <div class="aic-msg <?= $h['role'] === 'user' ? 'is-user' : 'is-bot' ?>"><p><?= e((string)$h['content']) ?></p></div>
            <?php endforeach; endif; ?>
          </div>
          <form class="aic-input-row" data-aic-chat-form>
            <input class="in" type="text" placeholder="اكتب طلبك هنا..." autocomplete="off"<?= $ready ? '' : ' disabled' ?>>
            <button class="btn btn-primary" type="submit"<?= $ready ? '' : ' disabled' ?>><?= icon('send', 16) ?> إرسال</button>
          </form>
        </div>
      </section>

      <?php if (can('news.create') && can('media.upload')): ?>
      <section class="panel-card">
        <div class="card-head"><h3><?= icon('image', 18) ?> صياغة خبر من صور ونقاط (Vision AI)</h3></div>
        <form id="aic-page-vision-form">
          <label class="lbl" for="aic-page-vis-files">أرفق حتى 3 صور (الصورة الأولى ستكون الغلاف)</label>
          <input class="in" id="aic-page-vis-files" type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>
          <div id="aic-page-vis-preview" class="aic-vis-preview"></div>
          <label class="lbl" for="aic-page-vis-points">النقاط أو التفاصيل الأساسية</label>
          <textarea class="in" id="aic-page-vis-points" rows="4" placeholder="• النقطة الأولى&#10;• النقطة الثانية" required></textarea>
          <div class="btn-row" style="margin-top:12px">
            <button type="submit" class="btn btn-gold"<?= $ready ? '' : ' disabled' ?>><?= icon('sparkles', 16) ?> تحليل الصور وحفظ مسودة خبر</button>
          </div>
        </form>
        <div id="aic-page-vis-out" class="aic-out" hidden></div>
      </section>
      <?php endif; ?>

      <section class="panel-card" id="ahli-radar">
        <div class="card-head">
          <h3><?= icon('bolt', 18) ?> رادار أخبار النادي الأهلي السعودي</h3>
          <div class="aic-ahli-stats">
            <span class="badge b-green">السعودية: <b id="aic-cnt-saudi"><?= (int)($digest['counts']['saudi'] ?? 0) ?></b></span>
            <span class="badge b-blue">العالمية: <b id="aic-cnt-global"><?= (int)($digest['counts']['global'] ?? 0) ?></b></span>
            <span class="badge b-amber">الإعلام: <b id="aic-cnt-media"><?= (int)($digest['counts']['media'] ?? 0) ?></b></span>
          </div>
        </div>
        <div class="aic-ahli-bar">
          <div class="aic-ahli-tabs">
            <button type="button" class="btn btn-primary btn-sm is-active" data-ahli-region="all">الكل</button>
            <button type="button" class="btn btn-soft btn-sm" data-ahli-region="saudi">الصحافة السعودية</button>
            <button type="button" class="btn btn-soft btn-sm" data-ahli-region="global">الصحافة العالمية</button>
            <button type="button" class="btn btn-soft btn-sm" data-ahli-region="media">وسائل الإعلام</button>
          </div>
          <div class="aic-ahli-controls">
            <input class="in in-sm" id="aic-ahli-q" type="search" placeholder="ابحث في أخبار الأهلي...">
            <button type="button" class="btn btn-soft btn-sm" id="aic-ahli-refresh">تحديث المصادر الآن</button>
            <button type="button" class="btn btn-gold btn-sm" id="aic-ahli-brief"<?= $ready ? '' : ' disabled' ?>>نشرة موجزة بالذكاء</button>
          </div>
        </div>
        <div id="aic-ahli-brief-out" class="aic-out" hidden></div>
        <div id="aic-ahli-list" class="aic-ahli-grid">
          <?php if (!$ahliItems): ?>
            <div data-ahli-empty="1" class="muted-center" style="grid-column:1/-1;padding:24px">جاري جلب أحدث أخبار النادي الأهلي السعودي...</div>
          <?php else: foreach ($ahliItems as $it):
              $reg = (string)$it['region'];
              $bCls = ['saudi' => 'b-green', 'global' => 'b-blue', 'media' => 'b-amber'][$reg] ?? 'b-gray';
              $dt = (string)($it['published_at'] ?: $it['fetched_at']);
          ?>
            <article class="aic-ahli-card" data-ahli-id="<?= (int)$it['id'] ?>">
              <div class="aic-ahli-meta">
                <span class="badge <?= $bCls ?>"><?= e(aic_ahli_region_label($reg)) ?></span>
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
                <div class="aic-rep-body" style="white-space:pre-line"><?= e((string)$rep['body']) ?></div>
              </details>
            <?php endforeach; endif; ?>
          </div>
        </section>
        <?php endif; ?>
      </div>

      <?php if ($isAdmin): ?>
        <?= $settingsHtml ?>
      <?php endif; ?>
    </div>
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