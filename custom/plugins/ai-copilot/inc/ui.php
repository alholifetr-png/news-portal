<?php
/**
 * واجهات المدير الذكي:
 * - ودجت لوحة المعلومات (dashboard_widgets)
 * - بطاقة «صياغة خبر من صور ونقاط» + «رادار أخبار الأهلي السعودي»
 * - نقطة AJAX كاملة + صفحة «المدير الذكي»
 * - الزر والدرج العائم في جميع صفحات اللوحة
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/* ============================================================
 *  1) ودجت لوحة المعلومات
 * ============================================================ */
add_action('dashboard_widgets', function (array $user): void {
    $uid = (int)$user['id'];
    $tTasks = plugin_table(AIC_SLUG, 'tasks');
    $tRep = plugin_table(AIC_SLUG, 'reports');
    $tAhli = plugin_table(AIC_SLUG, 'ahli_news');

    $openTasks = 0;
    $lastReport = null;
    $ahliCount48h = 0;
    try {
        $openTasks = (int)db_val(
            "SELECT COUNT(*) FROM {$tTasks} WHERE is_done = 0 AND (user_id = ? OR role_target = ? OR role_target = 'staff')",
            [$uid, (string)$user['role']]
        );
        if ($user['role'] === 'admin') {
            $lastReport = db_row("SELECT id, title, body, report_date FROM {$tRep} ORDER BY id DESC LIMIT 1");
        }
        $ahliCount48h = (int)db_val(
            "SELECT COUNT(*) FROM {$tAhli} WHERE COALESCE(published_at, fetched_at) >= ?",
            [date('Y-m-d H:i:s', time() - 172800)]
        );
    } catch (Throwable $e) {
    }

    $pendingNews = can('news.view_all') ? (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending'") : 0;
    $pendingCmts = can('comment.moderate') ? comments_pending_count() : 0;

    echo '<section class="panel-card aic-dash">'
        . '<div class="card-head"><h3>' . icon('sparkles', 18) . ' موجز المدير الذكي</h3>'
        . '<a href="' . e(ext_panel_url(AIC_SLUG)) . '">مركز القيادة الذكي</a></div>'
        . '<div class="aic-dash-metrics">'
        . '<span>مهامك وتذكيراتك: <b>' . $openTasks . '</b></span>'
        . '<span>أخبار الأهلي (48س): <b>' . $ahliCount48h . '</b></span>';
    if (can('news.view_all')) {
        echo '<span>أخبار للمراجعة: <b>' . $pendingNews . '</b></span>';
    }
    if (can('comment.moderate')) {
        echo '<span>تعليقات معلّقة: <b>' . $pendingCmts . '</b></span>';
    }
    echo '</div>';

    if ($lastReport) {
        echo '<div class="aic-dash-rep"><strong>' . e($lastReport['title']) . '</strong>'
            . '<p>' . e(str_limit((string)$lastReport['body'], 260)) . ' <a href="' . e(ext_panel_url(AIC_SLUG) . '#reports') . '">قراءة التقرير الكامل</a></p></div>';
    }

    echo '<div class="btn-row" style="margin-top:12px">'
        . '<button type="button" class="btn btn-gold btn-sm" id="aic-dash-brief"' . (aic_ready() ? '' : ' disabled') . '>' . icon('sparkles', 15) . ' توليد تقرير تنفيذي الآن</button>'
        . '<a class="btn btn-soft btn-sm" href="' . e(ext_panel_url(AIC_SLUG) . '#ahli-radar') . '">' . icon('globe', 15) . ' رادار الأهلي السعودي</a>'
        . '<a class="btn btn-soft btn-sm" href="' . e(ext_panel_url(AIC_SLUG) . '#compose-media') . '">' . icon('image', 15) . ' خبر من صور ونقاط</a>'
        . '<button type="button" class="btn btn-ghost btn-sm" data-aic-open-drawer>' . icon('message', 15) . ' محادثة</button>'
        . '</div>'
        . '<div id="aic-dash-brief-out" class="aic-out" hidden></div>'
        . '</section>';
});

/* ============================================================
 *  2) صفحة «المدير الذكي» ونقطة المعالجة AJAX
 * ============================================================ */
register_panel_page(AIC_SLUG, function (array $user): void {
    $uid = (int)$user['id'];
    $tTasks = plugin_table(AIC_SLUG, 'tasks');
    $tLogs = plugin_table(AIC_SLUG, 'logs');
    $tRep = plugin_table(AIC_SLUG, 'reports');

    // التقاط تجاوز حد post_max_size قبل قراءة $_POST
    if (is_post() && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        aic_json_out([
            'ok'    => false,
            'error' => 'حجم الصور المرفوعة أكبر من حد السيرفر (post_max_size = ' . ini_get('post_max_size') . '). صغّر الصور أو قلّل عددها.',
        ], 413);
    }

    /* ---------- معالجة طلبات AJAX (JSON) ---------- */
    if (is_post() && post_str('aic_ajax') === '1') {
        csrf_guard(true);
        $op = post_str('op');

        if ($op === 'ahli_fetch') {
            $region = in_array(post_str('region', 'all'), ['all', 'saudi', 'global', 'media'], true)
                ? post_str('region', 'all') : 'all';
            $q = mb_substr(post_str('q'), 0, 100);
            $refresh = post_str('refresh') === '1';

            try {
                $sync = $refresh ? aic_ahli_sync_feeds(true, $region) : aic_ahli_sync_feeds(false, 'all');
                $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => 24]);
                $digest = aic_ahli_digest(48);

                $formatted = [];
                foreach ($rows as $r) {
                    $pub = (string)($r['published_at'] ?: $r['fetched_at']);
                    $formatted[] = [
                        'id'             => (int)$r['id'],
                        'region'         => (string)$r['region'],
                        'region_label'   => aic_ahli_region_label((string)$r['region']),
                        'lang'           => (string)$r['lang'],
                        'source_name'    => (string)$r['source_name'],
                        'title'          => (string)$r['title'],
                        'summary'        => $r['summary'] ? str_limit((string)$r['summary'], 220) : '',
                        'url'            => (string)$r['url'],
                        'time_ago'       => time_ago($pub),
                        'date_label'     => ar_date($pub, true),
                        'is_saved_draft' => (int)$r['is_saved_draft'],
                        'news_id'        => (int)($r['news_id'] ?? 0),
                        'edit_url'       => !empty($r['news_id']) ? panel_url('news_edit.php?id=' . (int)$r['news_id']) : '',
                    ];
                }

                aic_json_out([
                    'ok'     => true,
                    'items'  => $formatted,
                    'counts' => $digest['counts'] ?? [],
                    'sync'   => $sync,
                ]);
            } catch (Throwable $e) {
                aic_json_out(['ok' => false, 'error' => $e->getMessage() ?: 'تعذّر جلب أخبار الأهلي.'], 422);
            }
        }

        if ($op === 'reminder_add') {
            $title = mb_substr(post_str('title'), 0, 200);
            $note = mb_substr(post_str('note'), 0, 500);
            $atRaw = post_str('remind_at');
            $ts = $atRaw !== '' ? strtotime($atRaw) : false;
            if (mb_strlen($title) < 2) {
                aic_json_out(['ok' => false, 'error' => 'اكتب عنوان التذكير (حرفان على الأقل).'], 422);
            }
            $rep = in_array(post_str('repeat_mode', 'none'), ['none', 'daily', 'weekly', 'monthly'], true)
                ? post_str('repeat_mode', 'none') : 'none';
            $rt = null;
            if (post_str('role_target') !== '' && in_array($user['role'], ['admin', 'editor'], true)) {
                $cand = post_str('role_target');
                if (in_array($cand, ['admin', 'editor', 'reporter', 'staff'], true)) {
                    $rt = $cand;
                }
            }
            $remindAt = $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s', time() + 3600);
            $id = db_insert($tTasks, [
                'user_id'     => $uid,
                'role_target' => $rt,
                'title'       => $title,
                'note'        => $note !== '' ? $note : null,
                'repeat_mode' => $rep,
                'remind_at'   => $remindAt,
                'notified'    => 0,
                'is_done'     => 0,
                'created_at'  => now(),
            ]);
            aic_json_out(['ok' => true, 'id' => $id, 'remind_at' => ar_date($remindAt, true), 'repeat_mode' => $rep, 'role_target' => $rt]);
        }

        if ($op === 'reminder_toggle') {
            $id = post_int('id');
            $row = db_row("SELECT * FROM {$tTasks} WHERE id = ? AND (user_id = ? OR role_target = ? OR role_target = 'staff')", [$id, $uid, (string)$user['role']]);
            if (!$row) {
                aic_json_out(['ok' => false, 'error' => 'المهمة غير موجودة.'], 404);
            }
            $done = (int)$row['is_done'] ? 0 : 1;
            db_update($tTasks, ['is_done' => $done], 'id = ?', [$id]);
            aic_json_out(['ok' => true, 'is_done' => $done]);
        }

        if ($op === 'reminder_delete') {
            $id = post_int('id');
            $where = $user['role'] === 'admin' ? 'id = ?' : 'id = ? AND user_id = ?';
            $params = $user['role'] === 'admin' ? [$id] : [$id, $uid];
            db_delete($tTasks, $where, $params);
            aic_json_out(['ok' => true]);
        }

        if ($op === 'chat_reset') {
            aic_chat_reset($uid);
            aic_json_out(['ok' => true]);
        }

        if ($op === 'execute_action') {
            try {
                $type = post_str('action_type');
                $params = json_decode((string)($_POST['params'] ?? '{}'), true);
                $res = aic_execute_confirmed_action($user, $type, is_array($params) ? $params : []);
                aic_json_out(['ok' => true] + $res);
            } catch (Throwable $e) {
                aic_json_out(['ok' => false, 'error' => $e->getMessage() ?: 'تعذّر تنفيذ الإجراء.'], 422);
            }
        }

        if (!aic_ready()) {
            aic_json_out(['ok' => false, 'error' => 'الذكاء الاصطناعي غير مفعّل من إعدادات الموقع.'], 403);
        }
        if (!rate_limit_hit('ai_copilot', 'user:' . $uid, 80, 3600)) {
            aic_json_out(['ok' => false, 'error' => 'تجاوزت الحد الساعي لطلبات المساعد (80 طلباً/ساعة).'], 429);
        }

        try {
            if ($op === 'ahli_brief') {
                $region = in_array(post_str('region', 'all'), ['all', 'saudi', 'global', 'media'], true)
                    ? post_str('region', 'all') : 'all';
                $text = aic_ahli_ai_briefing($region, 18);
                aic_json_out(['ok' => true, 'brief' => $text]);
            }

            if ($op === 'ahli_draft') {
                $ahliId = post_int('ahli_id');
                if ($ahliId <= 0) {
                    aic_json_out(['ok' => false, 'error' => 'معرّف الخبر غير صالح.'], 422);
                }
                $res = aic_ahli_create_draft($user, ['ahli_id' => $ahliId]);
                aic_json_out(['ok' => true] + $res);
            }

            $edRes = aic_handle_editor_ajax($user, $op);
            if ($edRes !== null) {
                aic_json_out($edRes);
            }

            if ($op === 'daily_report') {
                $rep = aic_generate_daily_report(true);
                aic_json_out(['ok' => true, 'title' => $rep['title'] ?? 'التقرير التنفيذي', 'body' => $rep['body'] ?? '']);
            }

            if ($op === 'chat') {
                $msg = mb_substr(post_str('message'), 0, 2000);
                if ($msg === '') {
                    aic_json_out(['ok' => false, 'error' => 'اكتب رسالتك أولاً.'], 422);
                }
                $ans = aic_agent_converse($user, $msg);
                aic_json_out(['ok' => true] + $ans);
            }

            aic_json_out(['ok' => false, 'error' => 'عملية غير معروفة (' . $op . ').'], 400);
        } catch (Throwable $e) {
            $msg = trim($e->getMessage());
            if ($msg === '') {
                $msg = 'خطأ داخلي (' . get_class($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . ')';
            }
            aic_json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    /* ---------- عرض صفحة المساعد الكاملة ---------- */
    $sid = aic_chat_session_key($uid);
    $history = aic_chat_history($uid, $sid, 12);
    $tasks = db_all(
        "SELECT * FROM {$tTasks} WHERE user_id = ? OR role_target = ? OR role_target = 'staff' ORDER BY is_done ASC, remind_at ASC LIMIT 60",
        [$uid, (string)$user['role']]
    );
    $reports = $user['role'] === 'admin' ? db_all("SELECT * FROM {$tRep} ORDER BY id DESC LIMIT 7") : [];
    $logs = in_array($user['role'], ['admin', 'editor'], true) ? db_all("SELECT * FROM {$tLogs} ORDER BY id DESC LIMIT 30") : [];
    $repLbl = ['none' => '', 'daily' => 'يومي', 'weekly' => 'أسبوعي', 'monthly' => 'شهري'];

    $ahliItems = [];
    $ahliCounts = ['saudi' => 0, 'global' => 0, 'media' => 0, 'total' => 0];
    try {
        $ahliItems = aic_ahli_query(['region' => 'all', 'limit' => 18]);
        $ahliDigest = aic_ahli_digest(48);
        $ahliCounts = $ahliDigest['counts'] ?? $ahliCounts;
    } catch (Throwable $e) {
    }
    $badgeClass = ['saudi' => 'b-green', 'global' => 'b-blue', 'media' => 'b-amber'];
    ?>
    <div class="aic-page">
      <!-- رادار أخبار النادي الأهلي السعودي -->
      <section class="panel-card" id="ahli-radar">
        <div class="card-head">
          <h3><?= icon('globe', 19) ?> رادار أخبار النادي الأهلي السعودي</h3>
          <div class="aic-ahli-stats" id="aic-ahli-stats">
            <span class="badge b-green">السعودية: <b id="aic-cnt-saudi"><?= (int)$ahliCounts['saudi'] ?></b></span>
            <span class="badge b-blue">العالمية: <b id="aic-cnt-global"><?= (int)$ahliCounts['global'] ?></b></span>
            <span class="badge b-amber">الإعلام: <b id="aic-cnt-media"><?= (int)$ahliCounts['media'] ?></b></span>
          </div>
        </div>
        <p class="hint" style="margin-bottom:12px">متابعة آلية لأحدث أخبار النادي الأهلي السعودي من الصحف السعودية، الصحافة العالمية، ووسائل الإعلام الرياضية — مع إمكانية التلخيص أو تحويل أي خبر إلى مسودة عربية جاهزة.</p>

        <div class="aic-ahli-bar">
          <div class="aic-ahli-tabs" role="tablist" aria-label="تصفية المصادر">
            <button type="button" class="btn btn-primary btn-sm aic-tab is-active" data-ahli-region="all">الكل</button>
            <button type="button" class="btn btn-soft btn-sm aic-tab" data-ahli-region="saudi">الصحافة السعودية</button>
            <button type="button" class="btn btn-soft btn-sm aic-tab" data-ahli-region="global">الصحافة العالمية</button>
            <button type="button" class="btn btn-soft btn-sm aic-tab" data-ahli-region="media">وسائل الإعلام</button>
          </div>
          <div class="aic-ahli-controls">
            <input type="search" class="in in-sm" id="aic-ahli-q" placeholder="بحث (محرز، يايسله، صفقة، إصابة...)">
            <button type="button" class="btn btn-soft btn-sm" id="aic-ahli-refresh"><?= icon('undo', 14) ?> تحديث المصادر الآن</button>
            <button type="button" class="btn btn-gold btn-sm" id="aic-ahli-brief"<?= aic_ready() ? '' : ' disabled' ?>><?= icon('sparkles', 14) ?> ملخص ذكي شامل</button>
          </div>
        </div>

        <div id="aic-ahli-brief-out" class="aic-out" hidden></div>

        <div id="aic-ahli-list" class="aic-ahli-grid">
          <?php if ($ahliItems): foreach ($ahliItems as $item):
              $reg = (string)$item['region'];
              $pub = (string)($item['published_at'] ?: $item['fetched_at']);
              $bCls = $badgeClass[$reg] ?? 'b-gray';
              ?>
              <article class="aic-ahli-card" data-ahli-id="<?= (int)$item['id'] ?>">
                <div class="aic-ahli-meta">
                  <span class="badge <?= e($bCls) ?>"><?= e(aic_ahli_region_label($reg)) ?></span>
                  <span class="aic-ahli-src"><?= e($item['source_name']) ?></span>
                  <small title="<?= e(ar_date($pub, true)) ?>"><?= e(time_ago($pub)) ?></small>
                </div>
                <h4 class="aic-ahli-title">
                  <a href="<?= e($item['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($item['title']) ?></a>
                </h4>
                <?php if (!empty($item['summary'])): ?>
                  <p class="aic-ahli-sum"><?= e(str_limit((string)$item['summary'], 200)) ?></p>
                <?php endif; ?>
                <div class="aic-ahli-acts">
                  <a class="btn btn-ghost btn-sm" href="<?= e($item['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= icon('external', 14) ?> فتح المصدر</a>
                  <?php if (can('news.create')): ?>
                    <?php if ((int)$item['is_saved_draft'] && !empty($item['news_id'])): ?>
                      <a class="btn btn-soft btn-sm" href="<?= e(panel_url('news_edit.php?id=' . (int)$item['news_id'])) ?>"><?= icon('edit', 14) ?> فتح المسودة</a>
                    <?php else: ?>
                      <button type="button" class="btn btn-primary btn-sm" data-ahli-draft="<?= (int)$item['id'] ?>"<?= aic_ready() ? '' : ' disabled' ?>><?= icon('sparkles', 14) ?> صياغة مسودة خبر</button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </article>
          <?php endforeach; else: ?>
            <div class="muted-center" data-ahli-empty="1" style="grid-column:1/-1;padding:24px">جاري انتظار جلب أحدث أخبار الأهلي السعودي من المصادر السعودية والعالمية...</div>
          <?php endif; ?>
        </div>
      </section>

      <?php if (can('news.create') && can('media.upload')): ?>
      <section class="panel-card" id="compose-media">
        <div class="card-head">
          <h3><?= icon('image', 19) ?> صياغة خبر من صور ونقاط (بالرؤية البصرية)</h3>
          <span class="badge b-green">حتى 3 صور</span>
        </div>
        <p class="hint" style="margin-bottom:12px">أرفق من 1 إلى 3 صور واكتب النقاط الأساسية؛ سيقرأ المساعد الصور بصرياً، يرفعها للمكتبة، يضع الأولى غلافاً، يوزّع البقية داخل الخبر، ويجهّز لك مسودة كاملة.</p>
        <form id="aic-page-vision-form" class="aic-vision-page-form" enctype="multipart/form-data">
          <div class="form-grid">
            <div>
              <label class="lbl">الصور المرفقة (1 إلى 3 صور)</label>
              <input class="in" type="file" id="aic-page-vis-files" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>
              <div id="aic-page-vis-preview" class="aic-vis-preview"></div>
            </div>
            <div>
              <label class="lbl">النقاط أو المعلومات الأساسية</label>
              <textarea class="in" id="aic-page-vis-points" rows="5" placeholder="• النقطة الأولى&#10;• النقطة الثانية&#10;• النقطة الثالثة" required></textarea>
            </div>
          </div>
          <div class="btn-row" style="margin-top:12px">
            <button type="submit" class="btn btn-primary"<?= aic_ready() ? '' : ' disabled' ?>><?= icon('sparkles', 17) ?> تحليل الصور وإنشاء مسودة الخبر</button>
          </div>
          <div id="aic-page-vis-out" class="aic-out" hidden></div>
        </form>
      </section>
      <?php endif; ?>

      <section class="panel-card">
        <div class="card-head">
          <h3><?= icon('sparkles', 19) ?> المدير الذكي — غرفة القيادة والمحادثة</h3>
          <div style="display:flex;gap:8px;align-items:center">
            <?php if (!aic_ready()): ?><span class="badge b-amber">AI غير مفعّل</span><?php else: ?><span class="badge b-green"><?= e(ai_provider()) ?> · <?= e(ai_model()) ?></span><?php endif; ?>
            <button type="button" class="btn btn-ghost btn-sm" data-aic-reset-chat title="بدء محادثة جديدة"><?= icon('undo', 14) ?> محادثة جديدة</button>
          </div>
        </div>

        <div class="aic-quick-prompts">
          <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="اجلب أحدث أخبار النادي الأهلي السعودي اليوم من الصحافة السعودية والصحافة العالمية ووسائل الإعلام، وصنّفها لي مع ذكر المصادر.">أخبار الأهلي السعودي اليوم</button>
          <button type="button" class="btn btn-soft btn-sm" data-aic-prompt="أعطني تقريراً شاملاً عن وضع الموقع اليوم: الأخبار، المشاهدات، والمهام العاجلة.">تقرير الحالة الآن</button>
          <?php if (can('news.view_all')): ?><button type="button" class="btn btn-soft btn-sm" data-aic-prompt="قيّم أداء الكتّاب والتصنيفات خلال آخر 30 يوماً وما التصنيفات التي تحتاج تنشيطاً؟">تحليل الكتّاب والتصنيفات</button><?php endif; ?>
          <?php if (can('comment.moderate')): ?><button type="button" class="btn btn-soft btn-sm" data-aic-prompt="افحص التعليقات المعلّقة حالياً وأخبرني أيها يستحق القبول وأيها يبدو سبام مع أزرار تنفيذ.">فحص التعليقات المعلّقة</button><?php endif; ?>
          <?php if (can('news.create')): ?><button type="button" class="btn btn-soft btn-sm" data-aic-prompt="اقترح 3 أفكار أخبار مهمة لليوم وجهّز لي مسودة لأقوى فكرة.">توليد مسودة خبر</button><?php endif; ?>
          <?php if ($user['role'] === 'admin'): ?><button type="button" class="btn btn-soft btn-sm" data-aic-prompt="راجع حالة الأمان والجاهزية ومحاولات الدخول الفاشلة وآخر النشاط وأخبرني بأي مخاطر.">فحص الأمان والسجلات</button><?php endif; ?>
        </div>

        <div class="aic-chat" data-aic-chat>
          <div class="aic-messages" data-aic-messages>
            <?php if (!$history): ?>
              <div class="aic-msg is-bot"><p>مرحباً <?= e(explode(' ', trim((string)$user['name']))[0]) ?>! أنا مديرك الذكي. أستطيع جلب أخبار النادي الأهلي السعودي من الصحافة السعودية والعالمية ووسائل الإعلام وتحويلها لمسودات، والبحث في أخبارك، وتحليل الأداء، ومراجعة التعليقات، وفحص الأمان. ماذا نبدأ به اليوم؟</p></div>
            <?php else: ?>
              <?php foreach ($history as $hm): ?>
                <div class="aic-msg <?= $hm['role'] === 'user' ? 'is-user' : 'is-bot' ?>"><p><?= e($hm['content']) ?></p></div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <form class="aic-input-row" data-aic-chat-form>
            <input class="in" type="text" maxlength="2000" placeholder="اطلب أي مهمة إدارية أو تحريرية أو اسأل عن أخبار الأهلي..." required>
            <button class="btn btn-primary" type="submit"><?= icon('send', 16) ?> إرسال</button>
          </form>
        </div>
      </section>

      <div class="grid-2" id="reminders">
        <section class="panel-card">
          <div class="card-head"><h3><?= icon('bell', 18) ?> التذكيرات والمهام المجدولة</h3></div>
          <form id="aic-rem-form" class="aic-rem-form">
            <input class="in" name="title" maxlength="200" placeholder="عنوان المهمة أو التذكير..." required>
            <div class="aic-rem-row">
              <input class="in" type="datetime-local" name="remind_at" value="<?= e(date('Y-m-d\TH:i', time() + 3600)) ?>">
              <select class="in" name="repeat_mode" aria-label="التكرار">
                <option value="none">مرة واحدة</option>
                <option value="daily">يومي</option>
                <option value="weekly">أسبوعي</option>
                <option value="monthly">شهري</option>
              </select>
            </div>
            <div class="aic-rem-row">
              <input class="in" name="note" maxlength="500" placeholder="ملاحظات إضافية (اختياري)">
              <?php if (in_array($user['role'], ['admin', 'editor'], true)): ?>
              <select class="in" name="role_target" aria-label="موجه إلى">
                <option value="">لي شخصياً</option>
                <option value="editor">لكل المحررين</option>
                <option value="reporter">لكل المراسلين</option>
                <option value="staff">لكامل الفريق</option>
                <option value="admin">للمدراء</option>
              </select>
              <?php endif; ?>
            </div>
            <button class="btn btn-primary" type="submit"><?= icon('plus', 16) ?> حفظ التذكير</button>
          </form>
          <ul class="aic-tasks" id="aic-tasks">
            <?php foreach ($tasks as $tk): ?>
              <li class="<?= (int)$tk['is_done'] ? 'is-done' : '' ?>" data-task-id="<?= (int)$tk['id'] ?>">
                <button type="button" class="ib <?= (int)$tk['is_done'] ? 'ok' : '' ?>" data-task-toggle title="تبديل الإنجاز"><?= icon('check', 15) ?></button>
                <div class="aic-task-txt">
                  <b><?= e($tk['title']) ?></b>
                  <small>
                    <?= e(ar_date($tk['remind_at'], true)) ?>
                    <?= !empty($repLbl[$tk['repeat_mode']]) ? ' · تكرار ' . e($repLbl[$tk['repeat_mode']]) : '' ?>
                    <?= !empty($tk['role_target']) ? ' · موجه لـ ' . e($tk['role_target']) : '' ?>
                    <?= $tk['note'] ? ' — ' . e($tk['note']) : '' ?>
                  </small>
                </div>
                <button type="button" class="ib danger" data-task-del title="حذف"><?= icon('trash', 15) ?></button>
              </li>
            <?php endforeach; ?>
            <?php if (!$tasks): ?><li class="muted-center" data-empty>لا توجد تذكيرات مسجلة.</li><?php endif; ?>
          </ul>
        </section>

        <?php if ($user['role'] === 'admin'): ?>
        <section class="panel-card" id="reports">
          <div class="card-head">
            <h3><?= icon('book', 18) ?> التقارير التنفيذية اليومية</h3>
            <button type="button" class="btn btn-gold btn-sm" id="aic-gen-report"<?= aic_ready() ? '' : ' disabled' ?>>توليد تقرير الآن</button>
          </div>
          <div id="aic-reports-list" class="aic-reports">
            <?php if ($reports): foreach ($reports as $rp): ?>
              <details class="aic-rep-item" <?= $rp === $reports[0] ? 'open' : '' ?>>
                <summary><b><?= e($rp['title']) ?></b><small><?= e(time_ago($rp['created_at'])) ?></small></summary>
                <div class="aic-rep-body"><?= nl2br(e($rp['body'])) ?></div>
              </details>
            <?php endforeach; else: ?>
              <p class="muted-center">ستُحفظ هنا التقارير التنفيذية اليومية تلقائياً أو عند الضغط على «توليد تقرير الآن».</p>
            <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>
      </div>

      <?php if ($logs !== [] || in_array($user['role'], ['admin', 'editor'], true)): ?>
      <section class="panel-card">
        <div class="card-head"><h3><?= icon('activity', 18) ?> سجل مراقبة المساعد والتنبيهات</h3></div>
        <?php if ($logs): ?>
          <ul class="timeline">
            <?php foreach ($logs as $lg): ?>
              <li><span class="dot"></span><div><b><?= e($lg['summary']) ?></b> <span class="badge b-<?= $lg['severity'] === 'danger' ? 'red' : ($lg['severity'] === 'warn' ? 'amber' : 'gray') ?>"><?= e($lg['kind']) ?></span><?= $lg['details'] ? '<p class="hint" style="margin-top:3px">' . e(str_limit((string)$lg['details'], 220)) . '</p>' : '' ?><small><?= e(time_ago($lg['created_at'])) ?></small></div></li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="muted-center">لا توجد سجلات مراقبة بعد.</p>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <?php if ($user['role'] === 'admin'): ?>
        <?= ext_settings_form(AIC_SLUG, [
            'auto_mod'               => ['label' => 'فحص تعليقات الأعضاء تلقائياً بالذكاء الاصطناعي', 'type' => 'checkbox', 'default' => '1'],
            'auto_approve_clean'     => ['label' => 'اعتماد التعليقات السليمة تلقائياً (دون انتظار الموافقة اليدوية)', 'type' => 'checkbox', 'default' => '0'],
            'auto_reject_spam'       => ['label' => 'رفض تعليقات السبام والإساءة الصريحة تلقائياً', 'type' => 'checkbox', 'default' => '0'],
            'auto_social_on_publish' => ['label' => 'توليد منشور تواصل اجتماعي في الإشعارات تلقائياً عند نشر خبر', 'type' => 'checkbox', 'default' => '0'],
            'auto_daily_report'      => ['label' => 'توليد تقرير تنفيذي يومي تلقائي للمدير', 'type' => 'checkbox', 'default' => '1'],
            'pending_hours'          => ['label' => 'التذكير بالأخبار المعلّقة بعد (ساعات)', 'type' => 'number', 'default' => '4'],
            'ahli_auto_sync'         => ['label' => 'تفعيل رادار أخبار الأهلي السعودي التلقائي في الخلفية', 'type' => 'checkbox', 'default' => '1'],
            'ahli_sync_minutes'      => ['label' => 'فاصل تحديث أخبار الأهلي التلقائي (بالدقائق)', 'type' => 'number', 'default' => '60'],
            'ahli_notify_new'        => ['label' => 'إشعار المحررين والمدراء عند رصد أخبار جديدة للأهلي', 'type' => 'checkbox', 'default' => '0'],
            'ahli_extra_feeds'       => ['label' => 'روابط RSS إضافية لوسائل الإعلام الرياضية (اختياري)', 'type' => 'textarea', 'help' => 'أدخل رابط RSS واحد في كل سطر لإضافته إلى مصادر رادار الأهلي السعودي.'],
            'persona_note'           => ['label' => 'توجيه خاص لأسلوب المساعد (اختياري)', 'type' => 'textarea', 'help' => 'مثال: ركّز على تغطية النادي الأهلي السعودي، وحافظ على نبرة رسمية في العناوين.'],
        ], 'إعدادات المدير الذكي') ?>
      <?php endif; ?>
    </div>
    <?php
}, [
    'title' => 'المدير الذكي',
    'label' => 'المساعد الذكي',
    'menu'  => true,
    'icon'  => 'sparkles',
    'roles' => ['admin', 'editor', 'reporter'],
    'panel' => 'both',
    'group' => 'main',
]);

/* ============================================================
 *  3) الزر العائم + تمرير إعدادات JS في جميع صفحات اللوحة
 * ============================================================ */
add_action('panel_footer', function (): void {
    $u = current_user();
    if (!$u || !is_staff_role((string)$u['role'])) {
        return;
    }

    $csrfField = 'csrf_token';
    if (function_exists('csrf_field')) {
        try {
            $rf = new ReflectionFunction('csrf_field');
            $rt = $rf->getReturnType();
            $isVoid = $rt instanceof ReflectionNamedType && $rt->getName() === 'void';
            ob_start();
            $ret = $isVoid ? null : csrf_field();
            if ($isVoid) {
                csrf_field();
            }
            $buf = (string)ob_get_clean();
            $html = trim($buf) !== '' ? $buf : (string)$ret;
            if (preg_match('/name=["\']([^"\']+)["\']/i', $html, $m)) {
                $csrfField = $m[1];
            }
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
        }
    }

    $cfg = [
        'endpoint'  => ext_panel_url(AIC_SLUG),
        'csrf'      => csrf_token(),
        'csrfField' => $csrfField,
        'ready'     => aic_ready(),
        'role'      => (string)$u['role'],
        'canCreate' => can('news.create'),
        'editBase'  => panel_url('news_edit.php?id='),
    ];
    echo '<script>window.__aiCopilot=' . json_for_script($cfg) . ';</script>';

    if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'ext.php' && get_str('p') === AIC_SLUG) {
        return;
    }
    ?>
    <button type="button" class="aic-fab" id="aic-fab" title="المدير الذكي" aria-label="فتح المدير الذكي">
      <?= icon('sparkles', 22) ?>
    </button>
    <aside class="aic-drawer" id="aic-drawer" hidden aria-label="المدير الذكي">
      <div class="aic-drawer-head">
        <strong><?= icon('sparkles', 17) ?> المدير الذكي</strong>
        <div class="aic-drawer-acts">
          <button type="button" class="ib" data-aic-reset-chat title="محادثة جديدة"><?= icon('undo', 15) ?></button>
          <a href="<?= e(ext_panel_url(AIC_SLUG)) ?>" class="ib" title="فتح مركز القيادة الكامل"><?= icon('external', 15) ?></a>
          <button type="button" class="ib" id="aic-drawer-close" aria-label="إغلاق"><?= icon('close', 16) ?></button>
        </div>
      </div>
      <div class="aic-chat" data-aic-chat>
        <div class="aic-messages" data-aic-messages>
          <div class="aic-msg is-bot"><p>مرحباً! أنا مديرك الذكي. اسألني عن أي شيء أو اطلب جلب أخبار الأهلي السعودي أو تنفيذ مهمة فوراً.</p></div>
        </div>
        <form class="aic-input-row" data-aic-chat-form>
          <input class="in" type="text" maxlength="2000" placeholder="اكتب أمرك أو سؤالك..." required>
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('send', 15) ?></button>
        </form>
      </div>
    </aside>
    <?php
});