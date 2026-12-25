<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/activity.php
 *  Description : صفحة سجل النشاط
 *  Version     : 1.10.0 (Hooks API 1)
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

$uidF = get_int('user');
$w = $uidF ? ' WHERE a.user_id = ?' : '';
$p = $uidF ? [$uidF] : [];
$total = (int)db_val('SELECT COUNT(*) FROM activity_log a' . $w, $p);
$pg = paginate($total, 30, get_int('page', 1));
$rows = db_all('SELECT a.*, u.name AS uname FROM activity_log a LEFT JOIN users u ON u.id = a.user_id' . $w . ' ORDER BY a.id DESC LIMIT 30 OFFSET ' . $pg['offset'], $p);
$users = db_all('SELECT id, name FROM users ORDER BY name');

panel_begin('سجل النشاط', 'activity');
?>
<form class="filters" method="get">
  <select name="user" aria-label="المستخدم"><option value="0">كل المستخدمين</option>
    <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $uidF === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-soft" type="submit">تصفية</button>
</form>
<section class="panel-card flush">
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>التفاصيل</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
      <tr>
        <td class="nowrap"><?= e(ar_date($a['created_at'], true)) ?></td>
        <td><?= e($a['uname'] ?: 'النظام') ?></td>
        <td><span class="badge b-slate"><?= e(activity_label((string)$a['action'])) ?></span></td>
        <td><?= e(str_limit((string)$a['details'], 90)) ?></td>
        <td dir="ltr" class="muted" style="text-align:right"><?= e($a['ip']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted-center">لا يوجد نشاط مسجّل.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <div class="table-foot"><span><?= number_format($total) ?> سجل</span><?= pagination($pg) ?></div>
</section>
<?php panel_end(); ?>
