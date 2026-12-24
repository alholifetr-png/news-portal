<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/subscribers.php
 *  Description : صفحة مشتركي النشرة البريدية وإرسال الحملات
 *  Version     : 1.8.7 (Hooks API 1)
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
if ($user['role'] !== 'admin') {
    deny();
}
if (!newsletter_enabled()) {
    flash('error', 'فعّل النشرة البريدية أولاً من الإعدادات.');
    redirect(panel_url('settings.php?tab=newsletter'));
}

$action = panel_post_action();

if ($action === 'export_csv') {
    $rows = db_all("SELECT email, status, created_at, confirmed_at FROM subscribers ORDER BY id DESC LIMIT 20000");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscribers.csv"');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'status', 'created_at', 'confirmed_at']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['email'], $r['status'], $r['created_at'], $r['confirmed_at'] ?? '']);
    }
    fclose($out);
    exit;
}
if ($action === 'delete') {
    db_delete('subscribers', 'id = ?', [post_int('id')]);
    log_activity('newsletter.delete', 'subscriber', post_int('id'), 'حذف مشترك');
    flash('success', 'تم حذف المشترك.');
    panel_back('subscribers.php');
}
if ($action === 'export') {
    log_activity('newsletter.export', 'subscriber', null, 'تصدير المشتركين');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscribers-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['email', 'status', 'created_at', 'confirmed_at']);
    foreach (db_all("SELECT email, status, created_at, confirmed_at FROM subscribers ORDER BY id ASC") as $r) {
        // نمنع حقن الصيغ عند فتح الملف في Excel
        $em = preg_match('/^[=+\-@]/', (string)$r['email']) ? "'" . $r['email'] : $r['email'];
        fputcsv($o, [$em, $r['status'], $r['created_at'], $r['confirmed_at']]);
    }
    exit;
}
if ($action === 'start') {
    $cid = newsletter_start_campaign(post_str('subject'));
    if ($cid) {
        log_activity('newsletter.start', 'subscriber', null, 'بدء حملة: ' . setting('newsletter_subject'));
        flash('success', 'جُهّزت الحملة من آخر أخبار 7 أيام. اضغط «إرسال الدفعة التالية» لبدء الإرسال.');
    } else {
        flash('error', 'لا توجد أخبار منشورة خلال آخر 7 أيام لإرسالها.');
    }
    panel_back('subscribers.php');
}
if ($action === 'send') {
    [$sent, $fail, $left] = newsletter_send_batch();
    log_activity('newsletter.send', 'subscriber', null, "أُرسل {$sent}، فشل {$fail}، متبقٍّ {$left}");
    flash($fail && !$sent ? 'error' : 'success', "أُرسلت الدفعة: {$sent} ناجحة" . ($fail ? "، {$fail} فاشلة" : '') . ($left ? "، المتبقي {$left} مشترك — أعد الضغط لمتابعة الإرسال." : '. اكتملت الحملة.'));
    panel_back('subscribers.php');
}

$q = trim(get_str('q'));
$where = '1=1';
$params = [];
if ($q !== '') {
    $where = "email LIKE ? ESCAPE '!'";
    $params[] = '%' . like_escape($q) . '%';
}
$total = (int)db_val("SELECT COUNT(*) FROM subscribers WHERE {$where}", $params);
$pg = paginate($total, 30, get_int('page', 1));
$rows = db_all("SELECT * FROM subscribers WHERE {$where} ORDER BY id DESC LIMIT 30 OFFSET " . (int)$pg['offset'], $params);
$counts = newsletter_counts();
$remaining = newsletter_remaining();
$cid = (int)setting('newsletter_campaign', '0');
$stLbl = ['active' => ['مفعّل', 'b-green'], 'pending' => ['بانتظار التأكيد', ''], 'unsub' => ['ملغى', 'b-red']];

panel_begin('مشتركو النشرة', 'subscribers');
?>
<section class="stats">
  <?= stat_card('مشترك مفعّل', $counts['active'], 'check', 'green') ?>
  <?= stat_card('بانتظار التأكيد', $counts['pending'], 'clock', 'amber') ?>
  <?= stat_card('ألغوا الاشتراك', $counts['unsub'], 'undo', 'slate') ?>
</section>

<section class="panel-card">
  <div class="card-head"><h3>إرسال النشرة</h3><form method="post" class="inline" style="margin-inline-start:auto"><?= csrf_field() ?><input type="hidden" name="action" value="export_csv"><button class="btn btn-soft" type="submit">تصدير CSV</button></form></div>
  <p class="hint">تُرسل آخر أخبار 7 أيام (حتى 8 أخبار) على دفعات من <?= (int)setting('newsletter_batch', '40') ?> بريداً لتفادي انتهاء مهلة السيرفر. كل مشترك يستلم الحملة مرة واحدة فقط.</p>
  <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="start">
    <div class="form-grid">
      <div class="span-2"><label class="lbl">عنوان الرسالة</label><input class="in" name="subject" maxlength="150" value="<?= e('أهم أخبار ' . setting('site_name') . ' — ' . date('Y/m/d')) ?>"></div>
    </div>
    <div class="btn-row"><button class="btn btn-soft" type="submit" data-confirm="بدء حملة جديدة سيستبدل الحملة الحالية. متابعة؟">تجهيز حملة جديدة</button></div>
  </form>
  <?php if ($cid): ?>
    <p style="margin-top:14px">الحملة الحالية: «<?= e(setting('newsletter_subject')) ?>» — المتبقي للإرسال: <strong><?= number_format($remaining) ?></strong> مشترك.</p>
    <?php if ($remaining): ?>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="send"><button class="btn btn-primary" type="submit" data-confirm="إرسال الدفعة التالية الآن؟"><?= icon('send', 17) ?> إرسال الدفعة التالية</button></form>
    <?php endif; ?>
  <?php endif; ?>
</section>

<section class="panel-card">
  <div class="card-head"><h3>المشتركون</h3>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="export"><button class="btn btn-ghost" type="submit"><?= icon('download', 16) ?> تصدير CSV</button></form>
  </div>
  <form class="filters" method="get"><div class="input-ic"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="ابحث بالبريد..." maxlength="80"></div><button class="btn btn-soft" type="submit">بحث</button></form>
  <?php if ($rows): ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>البريد</th><th>الحالة</th><th>تاريخ الاشتراك</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): [$sl, $sc] = $stLbl[$r['status']] ?? [$r['status'], '']; ?>
      <tr>
        <td dir="ltr"><?= e($r['email']) ?></td>
        <td><span class="badge <?= e($sc) ?>"><?= e($sl) ?></span></td>
        <td><?= e(ar_date($r['created_at'])) ?></td>
        <td><form method="post" class="inline"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="ib danger" type="submit" title="حذف" data-confirm="حذف هذا المشترك نهائياً؟"><?= icon('trash', 17) ?></button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= pagination($pg, ['q']) ?>
  <?php else: ?>
    <?= empty_state('لا يوجد مشتركون بعد.') ?>
  <?php endif; ?>
</section>
<?php panel_end(); ?>
