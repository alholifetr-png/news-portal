<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/index.php
 *  Description : صفحة لوحة المعلومات
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
$user = require_panel(PANEL);
$isAdmin = $user['role'] === 'admin';
$seeAll = can('news.view_all');
$uid = (int)$user['id'];

$scope = $seeAll ? '1=1' : 'author_id = ' . $uid;
$count = fn(string $extra) => (int)db_val("SELECT COUNT(*) FROM news WHERE {$scope} AND {$extra}");

$stats = [
    'published' => $count("status = 'published' AND published_at <= '" . now() . "'"),
    'pending' => $count("status = 'pending'"),
    'draft' => $count("status = 'draft'"),
    'views' => (int)db_val("SELECT COALESCE(SUM(views),0) FROM news WHERE {$scope}"),
];
$photos = (int)db_val('SELECT COUNT(*) FROM media WHERE is_cover = 0');
$videos = (int)db_val('SELECT COUNT(*) FROM videos');
$audios = (int)db_val('SELECT COUNT(*) FROM audios');

$attention = [];
if ($seeAll) {
    $attention = db_all(news_list_sql() . " WHERE n.status = 'pending' ORDER BY n.updated_at DESC LIMIT 6");
} else {
    $attention = db_all(news_list_sql() . " WHERE n.author_id = ? AND n.status = 'draft' AND n.reject_note IS NOT NULL AND n.reject_note <> '' ORDER BY n.updated_at DESC LIMIT 6", [$uid]);
}

$recent = db_all(news_list_sql() . ($seeAll ? '' : ' WHERE n.author_id = ' . $uid) . ' ORDER BY n.updated_at DESC LIMIT 8');
$top = db_all(news_list_sql() . " WHERE n.status = 'published'" . ($seeAll ? '' : ' AND n.author_id = ' . $uid) . ' ORDER BY n.views DESC LIMIT 5');

$days = [];
$viewDays = [];
for ($i = 13; $i >= 0; $i--) {
    $k = date('Y-m-d', strtotime("-{$i} day"));
    $days[$k] = 0;
    $viewDays[$k] = 0;
}
$rows = db_all("SELECT published_at FROM news WHERE {$scope} AND status = 'published' AND published_at >= ?", [date('Y-m-d 00:00:00', strtotime('-13 day'))]);
foreach ($rows as $r) {
    $d = substr((string)$r['published_at'], 0, 10);
    if (isset($days[$d])) {
        $days[$d]++;
    }
}
$maxDay = max(1, max($days));

if ($isAdmin) {
    foreach (db_all('SELECT stat_date, views FROM daily_stats WHERE stat_date >= ?', [date('Y-m-d', strtotime('-13 day'))]) as $vr) {
        if (isset($viewDays[$vr['stat_date']])) {
            $viewDays[$vr['stat_date']] = (int)$vr['views'];
        }
    }
}
$maxView = max(1, max($viewDays));

$weekTop = [];
if ($isAdmin && (int)setting('schema_version', '1') >= 12) {
    try {
        $weekTop = db_all('SELECT n.id, n.title, SUM(v.views) AS wv FROM news_views_daily v JOIN news n ON n.id = v.news_id WHERE v.stat_date >= ? GROUP BY n.id, n.title ORDER BY wv DESC LIMIT 8', [date('Y-m-d', strtotime('-6 day'))]);
    } catch (Throwable $e) {
        $weekTop = [];
    }
}
if (panel_post_action() === 'quick_draft') {
    if (!can('news.create')) {
        deny();
    }
    $qt = mb_substr(post_str('title'), 0, 255);
    $qb = trim(post_str('body'));
    if (mb_strlen($qt) < 5) {
        flash('error', 'اكتب عنواناً من 5 أحرف على الأقل.');
        redirect(panel_url('index.php'));
    }
    $qc = post_int('category_id');
    $qid = db_insert('news', [
        'title' => $qt, 'slug' => unique_slug('news', 'slug', $qt),
        'body' => $qb !== '' ? '<p>' . nl2br(e($qb)) . '</p>' : '<p></p>',
        'category_id' => ($qc && category_by_id($qc)) ? $qc : null,
        'status' => 'draft', 'author_id' => (int)$user['id'], 'created_at' => now(), 'updated_at' => now(),
    ]);
    log_activity('news.create', 'news', $qid, 'مسودة سريعة: ' . $qt);
    flash('success', 'حُفظت المسودة. أكمل التحرير والنشر من هنا.');
    redirect(panel_url('news_edit.php?id=' . $qid));
}
$qdCats = all_categories();
$activity = $isAdmin ? db_all('SELECT a.*, u.name AS uname FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8') : [];

$dashAct = panel_post_action();
if ($dashAct === 'dash_publish' && can('news.publish')) {
    $nid = post_int('id');
    $n = db_row('SELECT * FROM news WHERE id = ?', [$nid]);
    if ($n && $n['status'] === 'pending') {
        db_update('news', ['status' => 'published', 'published_at' => $n['published_at'] ?: now(), 'updated_at' => now(), 'reject_note' => null], 'id = ?', [$nid]);
        log_activity('news.publish', 'news', $nid, (string)$n['title']);
        announce_news($nid);
        flash('success', 'تم نشر الخبر.');
    }
    redirect(panel_url('index.php'));
}
if (in_array($dashAct, ['dash_cmt_approve', 'dash_cmt_reject'], true) && can('comment.moderate')) {
    $cid = post_int('id');
    comment_set_status($cid, $dashAct === 'dash_cmt_approve' ? 'approved' : 'rejected', $uid);
    flash('success', $dashAct === 'dash_cmt_approve' ? 'اعتُمد التعليق.' : 'رُفض التعليق.');
    redirect(panel_url('index.php'));
}

$pendingComments = [];
if (can('comment.moderate')) {
    $pendingComments = db_all(
        "SELECT c.id, c.body, c.created_at, c.entity_type, c.entity_id, u.name AS uname FROM comments c LEFT JOIN users u ON u.id = c.user_id WHERE c.status = 'pending' ORDER BY c.id DESC LIMIT 3"
    );
}

/* نسبة تغيير المشاهدات مقارنة بالأسبوع السابق */
$viewsWow = null;
if ($isAdmin) {
    $thisWeek = (int)db_val('SELECT COALESCE(SUM(views),0) FROM daily_stats WHERE stat_date >= ?', [date('Y-m-d', strtotime('-6 day'))]);
    $prevWeek = (int)db_val('SELECT COALESCE(SUM(views),0) FROM daily_stats WHERE stat_date >= ? AND stat_date < ?', [date('Y-m-d', strtotime('-13 day')), date('Y-m-d', strtotime('-6 day'))]);
    if ($prevWeek > 0) {
        $viewsWow = (int)round((($thisWeek - $prevWeek) / $prevWeek) * 100);
    } elseif ($thisWeek > 0) {
        $viewsWow = 100;
    }
}

panel_begin('لوحة المعلومات', 'dashboard');
?>
<section class="dash-head">
  <div>
    <h2>أهلاً <?= e(explode(' ', trim((string)$user['name']))[0]) ?> 👋</h2>
    <p><?= $isAdmin ? 'نظرة شاملة على نشاط الموقع والفريق اليوم.' : ($seeAll ? 'إليك الأخبار التي تنتظر مراجعتك ونشاط الفريق.' : 'تابع أخبارك وحالتها وابدأ بكتابة خبر جديد.') ?></p>
  </div>
  <div class="dash-actions">
    <?php if (can('news.create')): ?><a class="btn btn-gold" href="<?= e(panel_url('news_edit.php')) ?>"><?= icon('plus', 18) ?> خبر جديد</a><?php endif; ?>
    <a class="btn btn-glass" href="<?= e(panel_url('media.php')) ?>"><?= icon('image', 17) ?> رفع صور</a>
    <a class="btn btn-glass" href="<?= e(panel_url('videos.php')) ?>"><?= icon('video', 17) ?> الفيديو</a>
    <a class="btn btn-glass" href="<?= e(panel_url('audios.php')) ?>"><?= icon('music', 17) ?> الصوتيات</a>
    <?php if ($isAdmin): ?><a class="btn btn-glass" href="<?= e(panel_url('settings.php')) ?>"><?= icon('settings', 17) ?> الإعدادات</a><?php endif; ?>
  </div>
</section>

<section class="stats">
  <?= stat_card('خبر منشور', $stats['published'], 'check', 'green', panel_url('news.php?status=published')) ?>
  <?= stat_card($seeAll ? 'بانتظار المراجعة' : 'قيد المراجعة', $stats['pending'], 'clock', 'amber', panel_url('news.php?status=pending')) ?>
  <?= stat_card('مسودات', $stats['draft'], 'edit', 'slate', panel_url('news.php?status=draft')) ?>
  <?= stat_card('إجمالي المشاهدات', $stats['views'], 'eye', 'gold') ?>
  <?= stat_card('صورة في المكتبة', $photos, 'image', 'blue', panel_url('media.php')) ?>
  <?= stat_card('فيديو', $videos, 'video', 'purple', panel_url('videos.php')) ?>
  <?= stat_card('مقطع صوتي', $audios, 'music', 'blue', panel_url('audios.php')) ?>
  <?php if (can('comment.moderate')): ?><?= stat_card('تعليقات بانتظار الموافقة', comments_pending_count(), 'message', 'amber', panel_url('comments.php')) ?><?php endif; ?>
  <?php do_action('dashboard_stats', $user); ?>
</section>

<div class="dash-grid">
<div class="dash-col">
  <section class="panel-card">
    <div class="card-head"><h3><?= $seeAll ? 'تحتاج مراجعتك' : 'أخبار أُعيدت للتعديل' ?></h3></div>
    <?php if ($attention): ?>
      <ul class="plain-list dash-attn">
        <?php foreach ($attention as $n): ?>
          <li>
            <div class="dash-attn-main">
              <a href="<?= e(panel_url('news_edit.php?id=' . (int)$n['id'])) ?>"><b><?= e($n['title']) ?></b><small><?= e($n['author_name']) ?> · <?= e(time_ago($n['updated_at'])) ?><?= !$seeAll && $n['reject_note'] ? ' · ملاحظة: ' . e(str_limit((string)$n['reject_note'], 60)) : '' ?></small></a>
            </div>
            <?php if ($seeAll && can('news.publish') && ($n['status'] ?? '') === 'pending'): ?>
            <div class="dash-attn-acts">
              <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="<?= e(news_url($n)) ?>"><?= icon('eye', 14) ?> معاينة</a>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="dash_publish"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                <button class="btn btn-primary btn-sm" type="submit"><?= icon('check', 14) ?> نشر</button>
              </form>
            </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted-center"><?= icon('check', 28) ?><br>لا شيء ينتظر إجراءً الآن.</p>
    <?php endif; ?>
  </section>
  <section class="panel-card">
    <div class="card-head"><h3><?= $isAdmin ? 'المشاهدات اليومية (14 يوماً)' : 'الأخبار المنشورة خلال 14 يوماً' ?></h3>
      <?php if ($isAdmin && $viewsWow !== null): ?>
        <span class="wow-pill <?= $viewsWow >= 0 ? 'up' : 'down' ?>" title="مقارنة بمجموع مشاهدات الأسبوع السابق"><?= $viewsWow >= 0 ? '+' : '' ?><?= (int)$viewsWow ?>%</span>
      <?php endif; ?>
    </div>
    <?php $chart = $isAdmin ? $viewDays : $days; $maxV = $isAdmin ? $maxView : $maxDay; ?>
    <div class="bars" role="img" aria-label="مخطط النشاط اليومي">
      <?php foreach ($chart as $d => $c): ?>
        <div class="bar-col" data-tip="<?= e(ar_date($d)) ?>: <?= number_format($c) ?>" title="<?= e(ar_date($d)) ?>: <?= number_format($c) ?>">
          <span class="bar-val"><?= $c ? e(format_num($c)) : '' ?></span>
          <span class="bar-fill" style="height:<?= (int)round($c / $maxV * 100) ?>%"></span>
          <span class="bar-lbl"><?= (int)date('j', strtotime($d)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>آخر النشاط على الأخبار</h3><a href="<?= e(panel_url('news.php')) ?>">عرض الكل</a></div>
    <?php if ($recent): ?>
    <table class="table table-compact">
      <tbody>
      <?php foreach ($recent as $n): $ds = news_display_status($n); ?>
        <tr>
          <td><a class="t-title" href="<?= e(panel_url('news_edit.php?id=' . (int)$n['id'])) ?>"><?= e(str_limit((string)$n['title'], 70)) ?></a><small class="t-sub"><?= e($n['author_name']) ?> · <?= e(time_ago($n['updated_at'])) ?></small></td>
          <td class="t-end"><?= status_badge($ds) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?><p class="muted-center">لا توجد أخبار بعد. ابدأ بإضافة أول خبر.</p><?php endif; ?>
  </section>

<?php if ($isAdmin): $wmax = max(1, (int)($weekTop[0]['wv'] ?? 1)); ?>
<section class="panel-card">
  <div class="card-head"><h3>الأكثر قراءة خلال 7 أيام</h3></div>
  <?php if ($weekTop): ?>
    <ol class="week-top">
      <?php foreach ($weekTop as $i => $w): ?>
        <li><a href="<?= e(panel_url('news_edit.php?id=' . (int)$w['id'])) ?>"><span class="wt-n"><?= $i + 1 ?></span><span class="wt-t"><?= e($w['title']) ?></span><span class="wt-b"><i style="width:<?= (int)round((int)$w['wv'] / $wmax * 100) ?>%"></i></span><b><?= e(number_format((int)$w['wv'])) ?></b></a></li>
      <?php endforeach; ?>
    </ol>
  <?php else: ?>
    <p class="muted-center">ستظهر هنا الأخبار الأكثر قراءة بعد تسجيل المشاهدات.</p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php do_action('dashboard_widgets', $user); ?>
</div>
<div class="dash-col">
<?php if (!empty($pendingComments)): ?>
<section class="panel-card">
  <div class="card-head"><h3>تعليقات بانتظار الموافقة</h3><a href="<?= e(panel_url('comments.php?status=pending')) ?>">عرض الكل</a></div>
  <ul class="plain-list dash-attn">
    <?php foreach ($pendingComments as $pc): ?>
      <li>
        <div class="dash-attn-main">
          <b><?= e($pc['uname'] ?: 'زائر') ?></b>
          <small><?= e(str_limit(plain_text((string)$pc['body']), 90)) ?> · <?= e(time_ago($pc['created_at'])) ?></small>
        </div>
        <div class="dash-attn-acts">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="dash_cmt_approve"><input type="hidden" name="id" value="<?= (int)$pc['id'] ?>">
            <button class="btn btn-primary btn-sm" type="submit">قبول</button></form>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="dash_cmt_reject"><input type="hidden" name="id" value="<?= (int)$pc['id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit">رفض</button></form>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if (can('news.create')): ?>
<section class="panel-card quick-draft">
  <div class="card-head"><h3>مسودة سريعة</h3><small class="muted">فكرة؟ احفظها الآن وأكملها لاحقاً</small></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="quick_draft">
    <div class="qd-row">
      <input class="in" name="title" maxlength="255" placeholder="عنوان الخبر..." aria-label="عنوان المسودة" required>
      <select class="in" name="category_id" aria-label="التصنيف"><option value="0">التصنيف (اختياري)</option><?php foreach ($qdCats as $qc): ?><option value="<?= (int)$qc['id'] ?>"><?= e($qc['name']) ?></option><?php endforeach; ?></select>
    </div>
    <textarea class="in" name="body" rows="3" placeholder="ملاحظات أو بداية النص (اختياري)" aria-label="نص المسودة"></textarea>
    <div class="btn-row"><button class="btn btn-primary" type="submit"><?= icon('plus', 17) ?> حفظ كمسودة وفتحها</button></div>
  </form>
</section>
<?php endif; ?>

<?php if ($isAdmin): $health = admin_health_checks(); if ($health):
  $lv = ['danger' => 0, 'warn' => 0, 'info' => 0]; foreach ($health as $h) { $lv[$h[0]]++; }
  $lblMap = ['danger' => 'مهم', 'warn' => 'تنبيه', 'info' => 'تحسين'];
  usort($health, fn($a, $b) => array_search($a[0], ['danger', 'warn', 'info']) <=> array_search($b[0], ['danger', 'warn', 'info']));
?>
<section class="panel-card health" aria-label="الأمان والجاهزية">
  <details <?= $lv['danger'] ? 'open' : '' ?>>
    <summary class="health-head">
      <span class="health-title"><?= icon('shield', 20) ?> الأمان والجاهزية</span>
      <span class="health-counts">
        <?php if ($lv['danger']): ?><em class="hc hc-danger"><?= (int)$lv['danger'] ?> مهم</em><?php endif; ?>
        <?php if ($lv['warn']): ?><em class="hc hc-warn"><?= (int)$lv['warn'] ?> تنبيه</em><?php endif; ?>
        <?php if ($lv['info']): ?><em class="hc hc-info"><?= (int)$lv['info'] ?> تحسين</em><?php endif; ?>
      </span>
    </summary>
    <ul class="health-list">
      <?php foreach ($health as [$lvl, $msg, $link]): ?>
        <li class="health-item health-<?= e($lvl) ?>"><span class="health-ic"><?= icon($lvl === 'info' ? 'info' : 'alert', 17) ?></span><span class="health-msg"><b><?= e($lblMap[$lvl]) ?>:</b> <?= $msg /* نصوص ثابتة داخلية */ ?></span><?php if ($link): ?><a class="health-fix" href="<?= e($link) ?>">إصلاح</a><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </details>
</section>
<?php endif; endif; ?>

  <section class="panel-card">
    <div class="card-head"><h3>الأكثر مشاهدة</h3></div>
    <?php if ($top): ?>
      <ol class="top-list">
        <?php foreach ($top as $i => $n): ?>
          <li><span class="top-n"><?= $i + 1 ?></span><a href="<?= e(news_url($n)) ?>" target="_blank" rel="noopener"><?= e(str_limit((string)$n['title'], 62)) ?></a><span class="top-v"><?= icon('eye', 14) ?> <?= e(format_num($n['views'])) ?></span></li>
        <?php endforeach; ?>
      </ol>
    <?php else: ?><p class="muted-center">لا توجد بيانات مشاهدات بعد.</p><?php endif; ?>
  </section>
<?php if ($isAdmin && $activity): ?>
<section class="panel-card">
  <div class="card-head"><h3>آخر نشاط الفريق</h3><a href="<?= e(panel_url('activity.php')) ?>">السجل الكامل</a></div>
  <ul class="timeline">
    <?php foreach ($activity as $a): ?>
      <li><span class="dot"></span><div><b><?= e($a['uname'] ?: 'النظام') ?></b> — <?= e(activity_label((string)$a['action'])) ?><?= $a['details'] ? ': ' . e(str_limit((string)$a['details'], 70)) : '' ?><small><?= e(time_ago($a['created_at'])) ?></small></div></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
</div>
</div>
<?php panel_end(); ?>
