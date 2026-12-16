<?php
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

// تنزيل نسخة احتياطية
if (isset($_GET['dl'], $_GET['f'])) {
    $n = (string)$_GET['dl'];
    $f = (string)$_GET['f'];
    if (preg_match('/^backup-[0-9]{8}-[0-9]{6}-v[0-9.]+$/', $n) && in_array($f, ['code.zip', 'db.sql', 'db.sqlite'], true)) {
        $p = upd_backup_dir() . '/' . $n . '/' . $f;
        if (is_file($p)) {
            log_activity('backup.download', 'settings', null, $n . '/' . $f);
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $n . '-' . $f . '"');
            header('Content-Length: ' . filesize($p));
            readfile($p);
            exit;
        }
    }
    http_response_code(404);
    exit('غير موجود');
}

$action = panel_post_action();
if ($action === 'check') {
    $r = upd_check(true);
    flash($r['error'] ? 'error' : 'success', $r['error'] ?: ($r['available'] ? 'يتوفر إصدار جديد ' . $r['latest'] : 'أنت تستخدم أحدث إصدار.'));
    redirect(panel_url('update.php'));
}
if ($action === 'apply') {
    $res = upd_apply();
    if ($res['ok']) {
        log_activity('update.apply', 'settings', null, 'تحديث إلى ' . ($res['version'] ?? ''));
        // طلب جديد بالكود الجديد لإكمال ترقية قاعدة البيانات
        redirect(panel_url('update.php?finish=1'));
    }
    flash('error', 'فشل التحديث: ' . $res['message']);
    redirect(panel_url('update.php'));
}
if ($action === 'restore') {
    $res = upd_restore_code(post_str('name'));
    flash($res['ok'] ? 'success' : 'error', $res['message']);
    redirect(panel_url('update.php'));
}
if ($action === 'delete_backup') {
    $n = post_str('name');
    if (preg_match('/^backup-[0-9]{8}-[0-9]{6}-v[0-9.]+$/', $n)) {
        upd_rmtree(upd_backup_dir() . '/' . $n);
        flash('success', 'حُذفت النسخة الاحتياطية.');
    }
    redirect(panel_url('update.php'));
}
if ($action === 'backup_now') {
    try {
        $n = upd_backup();
        flash('success', 'أُنشئت نسخة احتياطية: ' . $n);
    } catch (Throwable $e) {
        flash('error', 'فشل النسخ الاحتياطي: ' . $e->getMessage());
    }
    redirect(panel_url('update.php'));
}
if (isset($_GET['finish'])) {
    $fin = upd_finish();
    flash($fin['ok'] ? 'success' : 'error', $fin['message']);
    redirect(panel_url('update.php'));
}

$info = upd_check(false);
$problems = upd_preflight();
$backups = upd_list_backups();
$ago = fn(int $t) => date('Y/m/d H:i', $t);
panel_begin('التحديثات', 'update');
?>
<section class="panel-card">
  <div class="card-head"><h3>إصدار النظام</h3></div>
  <p>الإصدار المثبَّت: <b dir="ltr"><?= e(APP_VERSION) ?></b>
    <?php if ($info['error'] === '' && $info['latest'] !== ''): ?> · آخر إصدار منشور: <b dir="ltr"><?= e($info['latest']) ?></b><?php endif; ?></p>
  <?php if ($info['error'] !== ''): ?>
    <p class="hint" style="color:#b7791f"><?= e($info['error']) ?></p>
  <?php elseif ($info['available']): ?>
    <div class="flash flash-info"><?= icon('download', 18) ?><span>يتوفر الإصدار <b dir="ltr"><?= e($info['latest']) ?></b>: <?= e($info['name']) ?></span></div>
    <?php if ($info['notes'] !== ''): ?>
      <div class="hint" style="white-space:pre-wrap;background:var(--g-50);padding:12px 14px;border-radius:10px;margin:10px 0;max-height:260px;overflow:auto"><?= e($info['notes']) ?></div>
    <?php endif; ?>
  <?php else: ?>
    <p class="hint">أنت تستخدم أحدث إصدار. آخر فحص: <?= e($ago((int)$info['checked_at'])) ?></p>
  <?php endif; ?>

  <?php if ($info['available'] && $problems): ?>
    <div class="flash flash-error"><?= icon('alert', 18) ?><span>لا يمكن التحديث الآلي الآن:<br><?= e(implode(' • ', $problems)) ?></span></div>
  <?php endif; ?>

  <div class="btn-row">
    <?php if ($info['available'] && !$problems): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="apply">
        <button class="btn btn-primary" type="submit" data-confirm="سيتم أخذ نسخة احتياطية (كود + قاعدة بيانات) ثم تثبيت الإصدار <?= e($info['latest']) ?>. سيتوقف الموقع دقائق قليلة. متابعة؟"><?= icon('download', 17) ?> نسخ احتياطي ثم تحديث إلى <?= e($info['latest']) ?></button></form>
    <?php endif; ?>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="check"><button class="btn btn-soft" type="submit">فحص التحديثات الآن</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="backup_now"><button class="btn btn-ghost" type="submit">نسخة احتياطية الآن</button></form>
  </div>
  <p class="hint" style="margin-top:12px">لا تمسّ التحديثات: ملف الإعدادات، مجلد uploads، قاعدة البيانات الحالية (تُرقّى فقط)، ملف <code dir="ltr">assets/css/custom.css</code>، وملف <code dir="ltr">.htaccess</code>. النسخة الاحتياطية تشمل الكود وقاعدة البيانات دون مجلد uploads.</p>
</section>

<section class="panel-card">
  <div class="card-head"><h3>النسخ الاحتياطية (آخر 3)</h3></div>
  <?php if (!$backups): ?><p class="hint">لا توجد نسخ بعد.</p><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>النسخة</th><th>التاريخ</th><th>الحجم</th><th>تنزيل</th><th></th></tr></thead><tbody>
    <?php foreach ($backups as $b): ?>
      <tr><td dir="ltr"><?= e($b['name']) ?></td><td><?= e($ago($b['time'])) ?></td><td><?= e(number_format($b['size'] / 1048576, 1)) ?> MB</td>
        <td><?php foreach ($b['files'] as $f): ?><a class="btn btn-soft btn-sm" href="<?= e(panel_url('update.php?dl=' . rawurlencode($b['name']) . '&f=' . $f)) ?>"><?= e($f) ?></a> <?php endforeach; ?></td>
        <td style="white-space:nowrap">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="btn btn-warn btn-sm" type="submit" data-confirm="استعادة ملفات الكود من هذه النسخة؟ (قاعدة البيانات لا تتغير)">استعادة الكود</button></form>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="btn btn-danger btn-sm" type="submit" data-confirm="حذف هذه النسخة؟">حذف</button></form>
        </td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</section>
<?php panel_end(); ?>
