<?php
/**
 * أدوات «المدير الذكي»:
 * - 12 أداة قراءة وتحليل فوري (ينفذها المساعد تلقائياً أثناء المحادثة)
 * - 10 أدوات تنفيذية محمية (تُعرض كبطاقة تأكيد ولا تُنفّذ إلا بضغطة زر مع فحص CSRF و can())
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/* ============================================================
 *  مخطط أدوات القراءة المتاحة للمستخدم الحالي حسب صلاحياته
 * ============================================================ */
function aic_read_tools_schema(array $user): array
{
    $tools = [
        'get_overview'          => 'نظرة عامة شاملة على أعداد الأخبار والوسائط والمشاهدات والمهام.',
        'search_news'           => 'البحث في الأخبار المحلية بالموقع. args: {q?, status?(draft|pending|published|archived|scheduled), category_id?, limit?(1..15)}',
        'get_news_detail'       => 'قراءة تفاصيل خبر محدد ونصه وملاحظات المراجعة. args: {news_id}',
        'get_top_news'          => 'الأخبار الأكثر قراءة. args: {days?(1|7|30), limit?(1..10)}',
        'get_categories_report' => 'تقرير أداء التصنيفات وعدد الأخبار والمشاهدات لكل تصنيف.',
        'get_reminders'         => 'عرض قائمة التذكيرات والمهام الحالية للمستخدم. args: {include_done?(bool)}',
        'fetch_ahli_news'       => 'جلب أخبار النادي الأهلي السعودي من الصحافة السعودية والصحافة العالمية ووسائل الإعلام. args: {region?(all|saudi|global|media), q?, limit?(1..20), refresh?(bool)}',
        'get_ahli_digest'       => 'تقرير موجز لأحدث أخبار الأهلي السعودي موزعة حسب الصحافة السعودية والعالمية ووسائل الإعلام. args: {hours?(48)}',
    ];

    if (can('news.view_all')) {
        $tools['get_writers_report'] = 'تقرير أداء الكتّاب والمحررين (الأخبار والمشاهدات والمتوسط). args: {days?(30)}';
    }
    if (can('comment.moderate')) {
        $tools['get_comments_queue'] = 'جلب التعليقات للمراجعة. args: {status?(pending|approved|rejected), limit?(1..15)}';
    }
    if ($user['role'] === 'admin') {
        $tools['get_security_report']   = 'تقرير الأمان والجاهزية، محاولات الدخول الفاشلة، وسجل النشاط الأخير.';
        $tools['get_newsletter_status'] = 'حالة النشرة البريدية وعدد المشتركين والحملات.';
    }
    return $tools;
}

/* ============================================================
 *  مخطط أدوات التنفيذ المتاحة حسب صلاحيات المستخدم
 * ============================================================ */
function aic_write_tools_schema(array $user): array
{
    $tools = [
        'create_reminder' => 'إنشاء تذكير مجدول. params: {title, note?, remind_at(YYYY-MM-DD HH:MM:SS), repeat_mode?(none|daily|weekly|monthly), role_target?(للمدير والمحرر فقط: null|editor|admin|staff)}',
    ];

    if (can('news.create')) {
        $tools['create_draft']         = 'إنشاء مسودة خبر جديدة. params: {title, summary?, body, category_id?, tags?(مفصولة بفاصلة عربية)}';
        $tools['draft_from_ahli_news'] = 'صياغة مسودة خبر عربي احترافي من أحد أخبار النادي الأهلي السعودي (مع الترجمة ونسبة المصدر). params: {ahli_id(رقم الخبر من fetch_ahli_news) أو title+source_name+url+summary}';
    }
    if (can('news.publish')) {
        $tools['publish_or_schedule_news'] = 'نشر خبر فوراً أو جدولته لوقت مستقبلي. params: {news_id, published_at?(اختياري للجدولة YYYY-MM-DD HH:MM:SS)}';
        $tools['return_news_to_author']    = 'إرجاع خبر للكاتب للتعديل مع ملاحظة. params: {news_id, note}';
        $tools['toggle_news_flags']        = 'تفعيل/إلغاء تمييز خبر أو جعله عاجلاً. params: {news_id, is_featured?(0|1), is_breaking?(0|1)}';
    }
    if (can('comment.moderate')) {
        $tools['moderate_comment'] = 'اعتماد أو رفض تعليق أو عدة تعليقات. params: {comment_ids:[id,...], decision:"approved"|"rejected"}';
    }
    if ($user['role'] === 'admin') {
        if (newsletter_enabled()) {
            $tools['prepare_newsletter'] = 'تجهيز حملة نشرة بريدية من آخر أخبار الأسبوع. params: {subject}';
        }
        $tools['flush_cache']     = 'تفريغ ذاكرة التخزين المؤقت (الكاش) للموقع. params: {}';
        $tools['create_category'] = 'إنشاء تصنيف جديد في الموقع. params: {name, description?, color?(#hex)}';
    }
    return $tools;
}

function aic_write_tool_allowed(array $user, string $type): bool
{
    return array_key_exists($type, aic_write_tools_schema($user));
}

/* ============================================================
 *  تنفيذ أدوات القراءة
 * ============================================================ */
function aic_run_read_tool(array $user, string $tool, array $args): array
{
    $uid = (int)$user['id'];
    $seeAll = can('news.view_all');

    switch ($tool) {
        case 'get_overview':
            $scope = $seeAll ? '1=1' : 'author_id = ' . $uid;
            $out = [
                'news' => [
                    'published' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$scope} AND status = 'published' AND published_at <= ?", [now()]),
                    'scheduled' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$scope} AND (status = 'scheduled' OR (status = 'published' AND published_at > ?))", [now()]),
                    'pending'   => (int)db_val("SELECT COUNT(*) FROM news WHERE {$scope} AND status = 'pending'"),
                    'draft'     => (int)db_val("SELECT COUNT(*) FROM news WHERE {$scope} AND status = 'draft'"),
                    'views_sum' => (int)db_val("SELECT COALESCE(SUM(views),0) FROM news WHERE {$scope}"),
                ],
                'my_open_tasks' => (int)db_val('SELECT COUNT(*) FROM ' . plugin_table(AIC_SLUG, 'tasks') . ' WHERE user_id = ? AND is_done = 0', [$uid]),
            ];
            if ($seeAll) {
                $out['media_photos'] = (int)db_val('SELECT COUNT(*) FROM media WHERE is_cover = 0');
                $out['videos'] = (int)db_val('SELECT COUNT(*) FROM videos');
                $out['views_today'] = (int)db_val('SELECT COALESCE(views,0) FROM daily_stats WHERE stat_date = ?', [date('Y-m-d')]);
                $out['views_7d'] = (int)db_val('SELECT COALESCE(SUM(views),0) FROM daily_stats WHERE stat_date >= ?', [date('Y-m-d', strtotime('-6 day'))]);
            }
            if (can('comment.moderate')) {
                $out['pending_comments'] = comments_pending_count();
            }
            try {
                $out['ahli_radar_total'] = (int)db_val('SELECT COUNT(*) FROM ' . plugin_table(AIC_SLUG, 'ahli_news'));
            } catch (Throwable $e) {
            }
            return $out;

        case 'fetch_ahli_news':
            $region = in_array((string)($args['region'] ?? 'all'), ['all', 'saudi', 'global', 'media'], true)
                ? (string)$args['region'] : 'all';
            $q = trim((string)($args['q'] ?? ''));
            $lim = max(1, min(20, (int)($args['limit'] ?? 12)));
            $refresh = !empty($args['refresh']);

            $sync = aic_ahli_sync_feeds($refresh, $region);
            $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => $lim]);
            if (!$rows && !$refresh) {
                $sync = aic_ahli_sync_feeds(true, $region);
                $rows = aic_ahli_query(['region' => $region, 'q' => $q, 'limit' => $lim]);
            }

            $items = [];
            foreach ($rows as $r) {
                $items[] = [
                    'id'           => (int)$r['id'],
                    'region'       => (string)$r['region'],
                    'region_label' => aic_ahli_region_label((string)$r['region']),
                    'lang'         => (string)$r['lang'],
                    'source_name'  => (string)$r['source_name'],
                    'title'        => (string)$r['title'],
                    'summary'      => $r['summary'] ? mb_substr((string)$r['summary'], 0, 260) : null,
                    'url'          => (string)$r['url'],
                    'published_at' => (string)$r['published_at'],
                    'is_drafted'   => (bool)(int)$r['is_saved_draft'],
                ];
            }
            return [
                'region' => $region,
                'count'  => count($items),
                'sync'   => $sync,
                'items'  => $items,
            ];

        case 'get_ahli_digest':
            $hours = max(6, min(168, (int)($args['hours'] ?? 48)));
            aic_ahli_sync_feeds(false, 'all');
            $digest = aic_ahli_digest($hours);
            if (($digest['counts']['total'] ?? 0) === 0) {
                aic_ahli_sync_feeds(true, 'all');
                $digest = aic_ahli_digest($hours);
            }
            return $digest;

        case 'search_news':
            $q = trim((string)($args['q'] ?? ''));
            $st = trim((string)($args['status'] ?? ''));
            $cid = (int)($args['category_id'] ?? 0);
            $lim = max(1, min(15, (int)($args['limit'] ?? 8)));
            $w = $seeAll ? [] : ['n.author_id = ?'];
            $p = $seeAll ? [] : [$uid];
            if ($st === 'scheduled') {
                $w[] = "(n.status = 'scheduled' OR (n.status = 'published' AND n.published_at > ?))";
                $p[] = now();
            } elseif (in_array($st, ['draft', 'pending', 'published', 'archived'], true)) {
                $w[] = 'n.status = ?';
                $p[] = $st;
            }
            if ($cid > 0) {
                $w[] = 'n.category_id = ?';
                $p[] = $cid;
            }
            if ($q !== '') {
                $lk = '%' . like_escape($q) . '%';
                $w[] = "(n.title LIKE ? ESCAPE '!' OR n.summary LIKE ? ESCAPE '!')";
                array_push($p, $lk, $lk);
            }
            $where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
            $rows = db_all(
                'SELECT n.id, n.title, n.status, n.views, n.is_featured, n.is_breaking, n.published_at, n.updated_at, c.name AS category, u.name AS author'
                . ' FROM news n LEFT JOIN categories c ON c.id = n.category_id LEFT JOIN users u ON u.id = n.author_id'
                . $where . ' ORDER BY n.updated_at DESC LIMIT ' . $lim,
                $p
            );
            return ['count' => count($rows), 'items' => $rows];

        case 'get_news_detail':
            $nid = (int)($args['news_id'] ?? 0);
            $n = db_row(
                'SELECT n.id, n.title, n.slug, n.summary, n.body, n.status, n.views, n.is_featured, n.is_breaking, n.reject_note, n.published_at, n.updated_at, c.name AS category, u.name AS author'
                . ' FROM news n LEFT JOIN categories c ON c.id = n.category_id LEFT JOIN users u ON u.id = n.author_id WHERE n.id = ?',
                [$nid]
            );
            if (!$n) {
                return ['error' => 'الخبر غير موجود'];
            }
            if (!$seeAll && (int)db_val('SELECT author_id FROM news WHERE id = ?', [$nid]) !== $uid) {
                return ['error' => 'غير مصرح بقراءة هذا الخبر'];
            }
            $n['body_plain'] = mb_substr(plain_text((string)$n['body']), 0, 2500);
            unset($n['body']);
            return $n;

        case 'get_top_news':
            $days = in_array((int)($args['days'] ?? 7), [1, 7, 30], true) ? (int)($args['days'] ?? 7) : 7;
            $lim = max(1, min(10, (int)($args['limit'] ?? 5)));
            $sinceDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));
            $scope = $seeAll ? '' : ' AND n.author_id = ' . $uid;
            $rows = [];
            try {
                $rows = db_all(
                    "SELECT n.id, n.title, SUM(v.views) AS period_views, n.views AS total_views
                     FROM news_views_daily v JOIN news n ON n.id = v.news_id
                     WHERE v.stat_date >= ?{$scope}
                     GROUP BY n.id, n.title, n.views ORDER BY period_views DESC LIMIT " . $lim,
                    [$sinceDate]
                );
            } catch (Throwable $e) {
            }
            if (!$rows) {
                $rows = db_all(
                    "SELECT n.id, n.title, n.views AS total_views, n.published_at
                     FROM news n WHERE n.status = 'published'{$scope} AND n.published_at >= ?
                     ORDER BY n.views DESC LIMIT " . $lim,
                    [date('Y-m-d 00:00:00', strtotime("-{$days} day"))]
                );
            }
            return ['days' => $days, 'items' => $rows];

        case 'get_writers_report':
            if (!$seeAll) {
                return ['error' => 'غير مصرح'];
            }
            $days = max(1, min(365, (int)($args['days'] ?? 30)));
            $since = date('Y-m-d 00:00:00', strtotime("-{$days} day"));
            $rows = db_all(
                "SELECT u.id, u.name, u.role,
                        COUNT(n.id) AS total_news,
                        SUM(CASE WHEN n.status = 'published' THEN 1 ELSE 0 END) AS published_count,
                        SUM(CASE WHEN n.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                        COALESCE(SUM(n.views), 0) AS total_views
                 FROM users u
                 LEFT JOIN news n ON n.author_id = u.id AND n.created_at >= ?
                 WHERE u.role <> 'member' AND u.is_active = 1
                 GROUP BY u.id, u.name, u.role
                 ORDER BY total_views DESC, published_count DESC LIMIT 20",
                [$since]
            );
            return ['days' => $days, 'writers' => $rows];

        case 'get_categories_report':
            $rows = db_all(
                "SELECT c.id, c.name, c.is_active,
                        COUNT(n.id) AS news_count,
                        COALESCE(SUM(n.views), 0) AS views_sum,
                        MAX(n.published_at) AS last_published
                 FROM categories c
                 LEFT JOIN news n ON n.category_id = c.id AND n.status = 'published'
                 GROUP BY c.id, c.name, c.is_active
                 ORDER BY views_sum DESC, news_count DESC"
            );
            return ['categories' => $rows];

        case 'get_comments_queue':
            if (!can('comment.moderate')) {
                return ['error' => 'غير مصرح'];
            }
            $st = in_array((string)($args['status'] ?? 'pending'), ['pending', 'approved', 'rejected'], true) ? (string)$args['status'] : 'pending';
            $lim = max(1, min(15, (int)($args['limit'] ?? 10)));
            $rows = db_all(
                'SELECT c.id, c.entity_type, c.entity_id, c.body, c.status, c.created_at, u.name AS author_name
                 FROM comments c LEFT JOIN users u ON u.id = c.user_id
                 WHERE c.status = ? ORDER BY c.id DESC LIMIT ' . $lim,
                [$st]
            );
            foreach ($rows as &$r) {
                $r['text'] = mb_substr(plain_text((string)$r['body']), 0, 180);
                $r['on_title'] = comment_entity_title((string)$r['entity_type'], (int)$r['entity_id']);
                unset($r['body']);
            }
            unset($r);
            return ['status' => $st, 'items' => $rows];

        case 'get_security_report':
            if ($user['role'] !== 'admin') {
                return ['error' => 'للمدير فقط'];
            }
            $checks = array_map(fn($c) => ['level' => $c[0], 'message' => strip_tags((string)$c[1])], admin_health_checks());
            $fails1h = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 3600)]);
            $fails24h = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 86400)]);
            $recentActs = db_all('SELECT a.action, a.details, a.ip, a.created_at, u.name AS user FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 12');
            return [
                'health_checks'     => $checks,
                'failed_logins_1h'  => $fails1h,
                'failed_logins_24h' => $fails24h,
                'recent_activity'   => $recentActs,
            ];

        case 'get_newsletter_status':
            if ($user['role'] !== 'admin') {
                return ['error' => 'للمدير فقط'];
            }
            return [
                'enabled'      => newsletter_enabled(),
                'counts'       => newsletter_counts(),
                'last_subject' => (string)setting('newsletter_subject', ''),
                'pending_send' => newsletter_remaining(),
            ];

        case 'get_reminders':
            $incDone = !empty($args['include_done']);
            $w = $incDone ? '' : ' AND is_done = 0';
            $rows = db_all(
                'SELECT id, title, note, remind_at, repeat_mode, is_done FROM ' . plugin_table(AIC_SLUG, 'tasks')
                . " WHERE (user_id = ? OR role_target = ? OR role_target = 'staff'){$w} ORDER BY is_done ASC, remind_at ASC LIMIT 20",
                [$uid, (string)$user['role']]
            );
            return ['reminders' => $rows];
    }

    return ['error' => 'أداة غير معروفة'];
}

/* ============================================================
 *  تنفيذ أدوات الكتابة (بعد تأكيد المستخدم + التحقق من الصلاحيات)
 * ============================================================ */
function aic_execute_confirmed_action(array $user, string $type, array $params): array
{
    $uid = (int)$user['id'];
    if (!aic_write_tool_allowed($user, $type)) {
        throw new RuntimeException('ليست لديك صلاحية تنفيذ هذا الإجراء.');
    }

    switch ($type) {
        case 'draft_from_ahli_news':
            return aic_ahli_create_draft($user, $params);

        case 'create_draft':
            $title = mb_substr(trim((string)($params['title'] ?? '')), 0, 255);
            if (mb_strlen($title) < 5) {
                throw new RuntimeException('العنوان قصير جداً (5 أحرف على الأقل).');
            }
            $summary = mb_substr(trim((string)($params['summary'] ?? '')), 0, 600);
            $rawBody = trim((string)($params['body'] ?? ''));
            $paras = array_filter(array_map('trim', preg_split("/\n{2,}/", $rawBody) ?: []));
            $html = '';
            foreach ($paras as $p) {
                $html .= '<p>' . nl2br(e($p)) . '</p>';
            }
            $catId = (int)($params['category_id'] ?? 0);
            if ($catId && !category_by_id($catId)) {
                $catId = 0;
            }
            $nid = db_insert('news', [
                'title'       => $title,
                'slug'        => unique_slug('news', 'slug', $title),
                'summary'     => $summary !== '' ? $summary : null,
                'body'        => clean_html($html !== '' ? $html : '<p></p>'),
                'category_id' => $catId ?: null,
                'status'      => 'draft',
                'author_id'   => $uid,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
            if (!empty($params['tags'])) {
                sync_news_tags($nid, (string)$params['tags']);
            }
            log_activity('news.create', 'news', $nid, 'بواسطة المدير الذكي: ' . $title);
            return ['message' => 'تم إنشاء مسودة الخبر بنجاح.', 'link' => panel_url('news_edit.php?id=' . $nid), 'link_label' => 'فتح في المحرر'];

        case 'publish_or_schedule_news':
            $nid = (int)($params['news_id'] ?? 0);
            $n = db_row('SELECT * FROM news WHERE id = ?', [$nid]);
            if (!$n) {
                throw new RuntimeException('الخبر غير موجود.');
            }
            $atRaw = trim((string)($params['published_at'] ?? ''));
            $ts = $atRaw !== '' ? strtotime($atRaw) : false;
            $pubAt = $ts ? date('Y-m-d H:i:s', $ts) : ($n['published_at'] ?: now());
            $isFuture = strtotime($pubAt) > time();
            $upd = ['status' => 'published', 'published_at' => $pubAt, 'reject_note' => null, 'updated_at' => now()];
            if ($isFuture && function_exists('schema_col_exists') && schema_col_exists('news', 'scheduled_at')) {
                $upd['status'] = 'scheduled';
                $upd['scheduled_at'] = $pubAt;
            }
            db_update('news', $upd, 'id = ?', [$nid]);
            log_activity('news.publish', 'news', $nid, ($isFuture ? 'جدولة عبر المساعد: ' : 'نشر عبر المساعد: ') . $n['title']);
            return [
                'message'    => $isFuture ? "تمت جدولة الخبر #{$nid} للنشر في " . ar_date($pubAt, true) : "تم نشر الخبر #{$nid} بنجاح.",
                'link'       => news_url($n),
                'link_label' => 'معاينة الخبر',
            ];

        case 'return_news_to_author':
            $nid = (int)($params['news_id'] ?? 0);
            $n = db_row('SELECT * FROM news WHERE id = ?', [$nid]);
            if (!$n) {
                throw new RuntimeException('الخبر غير موجود.');
            }
            $note = mb_substr(trim((string)($params['note'] ?? '')), 0, 500) ?: 'يرجى مراجعة الصياغة وتدقيق التفاصيل.';
            db_update('news', ['status' => 'draft', 'reject_note' => $note, 'updated_at' => now()], 'id = ?', [$nid]);
            if (function_exists('notify_panel') && !empty($n['author_id'])) {
                notify_panel('news.return', 'أُعيد خبرك للتعديل: ' . mb_substr((string)$n['title'], 0, 70), $note, panel_url('news_edit.php?id=' . $nid), (int)$n['author_id'], null, 'news', $nid);
            }
            log_activity('news.return', 'news', $nid, $note);
            return ['message' => "أُعيد الخبر #{$nid} للكاتب مع الملاحظة."];

        case 'toggle_news_flags':
            $nid = (int)($params['news_id'] ?? 0);
            $n = db_row('SELECT * FROM news WHERE id = ?', [$nid]);
            if (!$n) {
                throw new RuntimeException('الخبر غير موجود.');
            }
            $upd = ['updated_at' => now()];
            if (isset($params['is_featured'])) {
                $upd['is_featured'] = (int)(bool)$params['is_featured'];
            }
            if (isset($params['is_breaking'])) {
                $upd['is_breaking'] = (int)(bool)$params['is_breaking'];
            }
            db_update('news', $upd, 'id = ?', [$nid]);
            log_activity('news.feature', 'news', $nid, 'تحديث شارات الخبر عبر المساعد');
            return ['message' => "تم تحديث حالة التمييز/العاجل للخبر #{$nid}."];

        case 'moderate_comment':
            $ids = (array)($params['comment_ids'] ?? []);
            if (empty($ids) && !empty($params['comment_id'])) {
                $ids = [(int)$params['comment_id']];
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($x) => $x > 0)));
            $decision = ((string)($params['decision'] ?? 'approved')) === 'rejected' ? 'rejected' : 'approved';
            if (!$ids) {
                throw new RuntimeException('لم تُحدد أي تعليقات.');
            }
            $done = 0;
            foreach (array_slice($ids, 0, 30) as $cid) {
                if (comment_set_status($cid, $decision, $uid)) {
                    log_activity($decision === 'approved' ? 'comment.approve' : 'comment.reject', 'comment', $cid, 'عبر المساعد الذكي');
                    $done++;
                }
            }
            return ['message' => ($decision === 'approved' ? 'تم اعتماد ' : 'تم رفض ') . $done . ' تعليق.'];

        case 'create_reminder':
            $title = mb_substr(trim((string)($params['title'] ?? '')), 0, 200);
            if (mb_strlen($title) < 2) {
                throw new RuntimeException('عنوان التذكير مطلوب.');
            }
            $note = mb_substr(trim((string)($params['note'] ?? '')), 0, 500);
            $atRaw = trim((string)($params['remind_at'] ?? ''));
            $ts = $atRaw !== '' ? strtotime($atRaw) : false;
            $remindAt = $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s', time() + 3600);
            $rep = in_array((string)($params['repeat_mode'] ?? 'none'), ['none', 'daily', 'weekly', 'monthly'], true)
                ? (string)$params['repeat_mode'] : 'none';
            $roleTarget = null;
            if (!empty($params['role_target']) && in_array($user['role'], ['admin', 'editor'], true)) {
                $rt = (string)$params['role_target'];
                if (in_array($rt, ['admin', 'editor', 'reporter', 'staff'], true)) {
                    $roleTarget = $rt;
                }
            }
            db_insert(plugin_table(AIC_SLUG, 'tasks'), [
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
            return ['message' => 'تمت جدولة التذكير لـ ' . ar_date($remindAt, true)];

        case 'prepare_newsletter':
            $subj = mb_substr(trim((string)($params['subject'] ?? '')), 0, 150) ?: ('أهم أخبار ' . setting('site_name'));
            $cid = newsletter_start_campaign($subj);
            if (!$cid) {
                throw new RuntimeException('لا توجد أخبار منشورة خلال آخر 7 أيام لتجهيز النشرة.');
            }
            log_activity('newsletter.start', 'subscriber', null, 'تجهيز حملة عبر المساعد: ' . $subj);
            return [
                'message'    => 'تم تجهيز حملة النشرة البريدية بعنوان «' . $subj . '». افتح صفحة المشتركين لبدء الإرسال.',
                'link'       => panel_url('subscribers.php'),
                'link_label' => 'إدارة وإرسال الحملة',
            ];

        case 'flush_cache':
            cache_flush();
            log_activity('settings.update', 'system', null, 'تفريغ الكاش بواسطة المساعد الذكي');
            return ['message' => 'تم تفريغ ذاكرة التخزين المؤقت (الكاش) للموقع بالكامل.'];

        case 'create_category':
            $name = mb_substr(trim((string)($params['name'] ?? '')), 0, 120);
            if (mb_strlen($name) < 2) {
                throw new RuntimeException('اسم التصنيف مطلوب.');
            }
            $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($params['color'] ?? '')) ? (string)$params['color'] : '#006838';
            $desc = mb_substr(trim((string)($params['description'] ?? '')), 0, 250) ?: null;
            $cid = db_insert('categories', [
                'name'        => $name,
                'slug'        => unique_slug('categories', 'slug', $name),
                'description' => $desc,
                'color'       => $color,
                'sort_order'  => (int)db_val('SELECT COUNT(*) FROM categories') + 1,
                'is_active'   => 1,
                'created_at'  => now(),
            ]);
            log_activity('category.create', 'category', $cid, 'عبر المساعد الذكي: ' . $name);
            return ['message' => 'تم إنشاء التصنيف «' . $name . '».', 'link' => panel_url('categories.php'), 'link_label' => 'عرض التصنيفات'];
    }

    throw new RuntimeException('الإجراء غير معروف.');
}

/* وصف حقيقي للإجراء يولّده الخادم (لا النموذج) ليراه المستخدم قبل التأكيد */
function aic_describe_action(string $type, array $params): string
{
    $names = [
        'create_reminder' => 'إنشاء تذكير', 'create_draft' => 'إنشاء مسودة خبر',
        'publish_or_schedule_news' => 'نشر أو جدولة خبر', 'return_news_to_author' => 'إرجاع خبر للكاتب',
        'toggle_news_flags' => 'تغيير تمييز/عاجل لخبر', 'moderate_comment' => 'اعتماد أو رفض تعليقات',
        'prepare_newsletter' => 'تجهيز حملة نشرة بريدية', 'flush_cache' => 'تفريغ الكاش', 'create_category' => 'إنشاء تصنيف',
        'draft_from_ahli_news' => 'صياغة مسودة من رادار الأهلي',
    ];
    $lines = [$names[$type] ?? $type];
    if (!empty($params['news_id'])) {
        $title = (string)db_val('SELECT title FROM news WHERE id = ?', [(int)$params['news_id']]);
        $lines[] = 'الخبر #' . (int)$params['news_id'] . ': ' . ($title !== '' ? $title : 'غير موجود');
    }
    if (!empty($params['ahli_id'])) {
        $title = (string)db_val('SELECT title FROM ' . plugin_table(AIC_SLUG, 'ahli_news') . ' WHERE id = ?', [(int)$params['ahli_id']]);
        $lines[] = 'خبر الرادار #' . (int)$params['ahli_id'] . ': ' . ($title !== '' ? $title : 'غير موجود');
    }
    foreach ($params as $k => $v) {
        if ($k === 'news_id') {
            continue;
        }
        $v = is_scalar($v) ? (string)$v : (string)json_encode($v, JSON_UNESCAPED_UNICODE);
        $lines[] = $k . ': ' . str_limit($v, 160);
    }
    return implode("\n", $lines);
}
