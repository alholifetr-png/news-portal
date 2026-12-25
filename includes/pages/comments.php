<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/comments.php
 *  Description : صفحة إشراف التعليقات (قبول/رفض/حذف) للمدير والمحرر
 *  Version     : 2.0.7 (Hooks API 1)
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
if (!can('comment.moderate')) {
    deny();
}
$me = (int)$user['id'];

$action = panel_post_action();
if ($action !== '') {
    $ids = [];
    if (in_array($action, ['approve', 'reject', 'delete'], true)) {
        $ids = [post_int('id')];
    } elseif (in_array($action, ['bulk_approve', 'bulk_reject', 'bulk_delete'], true)) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $action = substr($action, 5);
    }
    $done = 0;
    foreach ($ids as $cid) {
        if ($cid <= 0) {
            continue;
        }
        if ($action === 'delete') {
            if (db_row('SELECT id FROM comments WHERE id = ?', [$cid])) {
                comment_delete_tree($cid);
                log_activity('comment.delete', 'comment', $cid);
                $done++;
            }
        } elseif ($action === 'approve' || $action === 'reject') {
            if (comment_set_status($cid, $action === 'approve' ? 'approved' : 'rejected', $me)) {
                log_activity($action === 'approve' ? 'comment.approve' : 'comment.reject', 'comment', $cid);
                $done++;
            }
        }
    }
    if ($done) {
        flash('success', ['approve' => 'تم قبول ', 'reject' => 'تم رفض ', 'delete' => 'تم حذف '][$action] . $done . ' تعليق.');
    } else {
        flash('error', 'لم يتم تنفيذ أي إجراء.');
    }
    panel_back('comments.php');
}

$status = get_str('status', 'pending');
if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) {
    $status = 'pending';
}
$type = get_str('type');
if (!isset(comment_types()[$type])) {
    $type = '';
}
$q = mb_substr(get_str('q'), 0, 60);

$w = [];
$p = [];
if ($status !== 'all') {
    $w[] = 'c.status = ?';
    $p[] = $status;
}
if ($type !== '') {
    $w[] = 'c.entity_type = ?';
    $p[] = $type;
}
if ($q !== '') {
    $like = '%' . like_escape($q) . '%';
    $w[] = "(c.body LIKE ? ESCAPE '!' OR u.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
    array_push($p, $like, $like, $like);
}
$where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
$from = ' FROM comments c LEFT JOIN users u ON u.id = c.user_id' . $where;
$total = (int)db_val('SELECT COUNT(*)' . $from, $p);
$pg = paginate($total, 20, get_int('page', 1));
$rows = db_all('SELECT c.*, u.name AS user_name, u.email AS user_email, u.role AS user_role' . $from . ' ORDER BY c.created_at DESC, c.id DESC LIMIT 20 OFFSET ' . $pg['offset'], $p);

$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach (db_all('SELECT status, COUNT(*) AS n FROM comments GROUP BY status') as $r) {
    $counts[$r['status']] = (int)$r['n'];
}
$tabs = ['pending' => 'بانتظار الموافقة', 'approved' => 'معتمدة', 'rejected' => 'مرفوضة', 'all' => 'الكل'];

panel_begin('التعليقات', 'comments');
?>
<div class="toolbar">
  <div class="tabs">
    <?php foreach ($tabs as $k => $lbl): $qs = $_GET; unset($qs['page']); $qs['status'] = $k; ?>
      <a class="tab <?= $status === $k ? 'is-active' : '' ?>" href="?<?= e(http_build_query($qs)) ?>"><?= e($lbl) ?><?= $k !== 'all' ? ' (' . (int)$counts[$k] . ')' : '' ?></a>
    <?php endforeach; ?>
  </div>
  <a class="btn btn-soft" href="<?= e(panel_url(PANEL === 'admin' ? 'settings.php?tab=members#members' : 'comments.php')) ?>"><?= icon('settings', 17) ?> <?= PANEL === 'admin' ? 'إعدادات التعليقات' : 'النمط: ' . e(['off' => 'نشر فوري', 'new' => 'موافقة الأعضاء الجدد', 'all' => 'موافقة على الكل'][comment_moderation_mode()]) ?></a>
</div>

<form class="filters" method="get">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="input-ic"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="ابحث في نص التعليق أو اسم/بريد العضو..."></div>
  <select name="type" aria-label="النوع">
    <option value="">كل الأنواع</option>
    <?php foreach (comment_types() as $k => $t): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($t['label']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-soft" type="submit">تصفية</button>
</form>

<form method="post" id="bulk-form">
<?= csrf_field() ?><?= back_field() ?>
<section class="panel-card flush">
<?php if ($rows): ?>
  <div class="bulk-bar" style="display:flex;gap:8px;align-items:center;padding:12px 16px;border-bottom:1px solid var(--line);flex-wrap:wrap">
    <label class="chk"><input type="checkbox" id="chk-all"><span>تحديد الكل</span></label>
    <button class="btn btn-sm btn-primary" type="submit" name="action" value="bulk_approve"><?= icon('check', 15) ?> قبول المحدد</button>
    <button class="btn btn-sm btn-warn" type="submit" name="action" value="bulk_reject"><?= icon('close', 15) ?> رفض المحدد</button>
    <button class="btn btn-sm btn-danger" type="submit" name="action" value="bulk_delete" data-confirm="حذف التعليقات المحددة (مع ردودها) نهائياً؟"><?= icon('trash', 15) ?> حذف المحدد</button>
  </div>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th style="width:36px"></th><th>العضو</th><th>التعليق</th><th>على</th><th>الحالة</th><th>الوقت</th><th class="t-end">إجراءات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): $eu = comment_entity_url((string)$c['entity_type'], (int)$c['entity_id']); ?>
      <tr>
        <td><input type="checkbox" name="ids[]" value="<?= (int)$c['id'] ?>" class="chk-row" aria-label="تحديد"></td>
        <td class="t-main"><span class="avatar"><?= e(mb_substr((string)($c['user_name'] ?? '؟'), 0, 1)) ?></span><div><b><?= e($c['user_name'] ?? 'محذوف') ?></b><small class="t-sub" dir="ltr" style="text-align:right"><?= e($c['user_email'] ?? '') ?></small></div></td>
        <td style="max-width:420px"><div class="cmt-body" style="max-height:140px;overflow:auto"><?= $c['body'] ?></div><?php if ($c['parent_id']): ?><small class="muted"><?= icon('reply', 12) ?> رد على تعليق</small><?php endif; ?></td>
        <td><small class="muted"><?= e(comment_types()[$c['entity_type']]['one'] ?? '') ?></small><br>
          <?php if ($eu): ?><a href="<?= e($eu . '#comment-' . (int)$c['id']) ?>" target="_blank" rel="noopener"><?= e(str_limit(comment_entity_title((string)$c['entity_type'], (int)$c['entity_id']), 50)) ?></a><?php else: ?><span class="muted">(محذوف)</span><?php endif; ?></td>
        <td><span class="badge <?= e(comment_status_class((string)$c['status'])) ?>"><?= e(comment_status_label((string)$c['status'])) ?></span></td>
        <td class="nowrap"><?= e(time_ago($c['created_at'])) ?></td>
        <td class="t-end"><div class="row-actions">
          <?php if ($c['status'] !== 'approved'): ?><button class="ib ok" type="submit" name="action" value="approve" onclick="this.form.querySelector('[name=id]').value=<?= (int)$c['id'] ?>" title="قبول"><?= icon('check', 17) ?></button><?php endif; ?>
          <?php if ($c['status'] !== 'rejected'): ?><button class="ib" type="submit" name="action" value="reject" onclick="this.form.querySelector('[name=id]').value=<?= (int)$c['id'] ?>" title="رفض/إخفاء"><?= icon('close', 17) ?></button><?php endif; ?>
          <button class="ib danger" type="submit" name="action" value="delete" onclick="this.form.querySelector('[name=id]').value=<?= (int)$c['id'] ?>" data-confirm="حذف التعليق (مع ردوده) نهائياً؟" title="حذف"><?= icon('trash', 17) ?></button>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <input type="hidden" name="id" value="0">
  <div class="table-foot"><span><?= number_format($total) ?> تعليق</span><?= pagination($pg) ?></div>
<?php else: ?>
  <div class="empty-p"><?= icon('message', 44) ?><p><?= $status === 'pending' ? 'لا توجد تعليقات بانتظار الموافقة.' : 'لا توجد تعليقات مطابقة.' ?></p></div>
<?php endif; ?>
</section>
</form>
<script>
(function(){
  var all=document.getElementById('chk-all');
  if(all){all.addEventListener('change',function(){document.querySelectorAll('.chk-row').forEach(function(c){c.checked=all.checked;});});}
})();
</script>
<?php panel_end(); ?>