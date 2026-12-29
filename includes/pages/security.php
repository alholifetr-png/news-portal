<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/security.php
 *  Description : صفحة التدقيق الأمني
 *  Version     : 2.2.0 (Hooks API 1)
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
require_once dirname(__DIR__) . '/security_audit.php';
$user = require_panel(PANEL);
if ($user['role'] !== 'admin') {
    deny();
}

$results = null;
if (is_post()) {
    csrf_guard();
    if (post_str('action') === 'encrypt') {
        $left = audit_encrypt_secrets();
        log_activity('security.encrypt', 'settings', null, $left === 0 ? 'تم' : 'تعذّر');
        flash($left === 0 ? 'success' : 'error', $left === 0
            ? 'تم تشفير الأسرار المحفوظة.'
            : 'تعذّر التشفير. تأكد من تفعيل openssl وأن مجلد includes/ قابل للكتابة.');
        redirect(panel_url('security.php'));
    }
    session_write_close(); // الفحص يرسل طلبات للموقع نفسه
    $results = audit_run();
}
$plainCount = count(audit_plain_secrets()) + count(audit_totp_secrets(false));
$labels = ['pass' => ['ناجح', 'b-green'], 'warn' => ['تحذير', 'b-amber'], 'fail' => ['فشل', 'b-red']];

panel_begin('التدقيق الأمني', 'security');
?>
<section class="panel-card">
  <p>يفحص إعدادات هذا التركيب وبعض وسائل الحماية. نجاح كل البنود لا يعني أن الموقع آمن تماماً، ولا يغني عن اختبار اختراق مستقل.</p>
  <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="run"><button class="btn btn-primary" type="submit">تشغيل الفحص</button></form>
  <?php if ($plainCount > 0): ?>
  <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="encrypt"><button class="btn btn-soft" type="submit">تشفير الأسرار المحفوظة (<?= $plainCount ?>)</button></form>
  <p class="muted">بعد التشفير احتفظ بنسخة من <span dir="ltr">includes/secret.key.php</span> في مكان آمن. النسخ الاحتياطية لا تشمله، وعند فقده أو النقل دونه تُعاد كتابة كلمات المرور والمفاتيح. ولا تعمل هذه القيم مع إصدار أقدم من السكربت.</p>
  <?php endif; ?>
</section>
<?php if ($results !== null): $count = array_count_values(array_column($results, 2)); ?>
<section class="panel-card flush">
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>نقطة الفحص</th><th>النتيجة</th><th>التفاصيل</th></tr></thead>
    <tbody>
    <?php $group = ''; foreach ($results as [$g, $name, $state, $note]): ?>
      <?php if ($g !== $group): $group = $g; ?><tr><th colspan="3"><?= e($g) ?></th></tr><?php endif; ?>
      <tr><td><?= e($name) ?></td><td><span class="badge <?= $labels[$state][1] ?>"><?= $labels[$state][0] ?></span></td><td><?= e($note) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="table-foot"><span>ناجح <?= (int)($count['pass'] ?? 0) ?>، تحذير <?= (int)($count['warn'] ?? 0) ?>، فشل <?= (int)($count['fail'] ?? 0) ?></span></div>
</section>
<?php endif; ?>
<?php panel_end(); ?>
