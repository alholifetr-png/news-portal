<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/license.php
 *  Description : صفحة إدارة الترخيص في لوحة المدير
 *  Version     : 2.0.9 (Hooks API 1)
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

$action = panel_post_action();
if ($action === 'refresh') {
    $res = license_refresh(true);
    if ($res['ok']) {
        log_activity('license.refresh', 'system', null, 'تجديد التحقق من الترخيص');
        flash('success', 'تم التحقق من الترخيص وتجديد صلاحيته بنجاح.');
    } else {
        flash('error', (string)($res['error'] ?? 'فشل التحقق من الترخيص.'));
    }
    redirect(panel_url('license.php'));
}

if ($action === 'activate') {
    $key = trim(post_str('license_key'));
    if ($key === '') {
        flash('error', 'أدخل مفتاح الترخيص أولاً.');
    } else {
        $res = license_activate($key);
        if ($res['ok']) {
            log_activity('license.activate', 'system', null, 'تحديث وتفعيل مفتاح الترخيص');
            flash('success', 'تم تفعيل الترخيص بنجاح.');
        } else {
            flash('error', (string)($res['error'] ?? 'فشل تفعيل الترخيص.'));
        }
    }
    redirect(panel_url('license.php'));
}

$st = license_local_status();
$p = $st['payload'];
$savedKey = (string)setting('license_key', '');
$lastErr = (string)setting('license_last_error', '');
$lastChk = (int)setting('license_last_checked', '0');

$badgeMap = [
    'valid'   => ['فعّال', 'b-green'],
    'grace'   => ['فترة سماح', 'b-amber'],
    'invalid' => ['غير فعّال', 'b-red'],
];
[$stLabel, $stClass] = $badgeMap[$st['state']] ?? ['غير معروف', 'b-gray'];

panel_begin('ترخيص النظام', 'license');
?>
<div class="grid-2">
  <section class="panel-card">
    <div class="card-head">
      <h3>حالة الترخيص</h3>
      <span class="badge <?= e($stClass) ?>"><?= e($stLabel) ?></span>
    </div>

    <?php if ($st['reason'] !== ''): ?>
      <div class="flash flash-<?= $st['state'] === 'grace' ? 'warn' : 'error' ?>" style="margin-bottom:14px">
        <?= icon('alert', 18) ?><span><?= e($st['reason']) ?></span>
      </div>
    <?php endif; ?>

    <?php if ($lastErr !== '' && $st['state'] !== 'invalid'): ?>
      <div class="flash flash-warn" style="margin-bottom:14px">
        <?= icon('info', 18) ?><span>آخر ملاحظة اتصال: <?= e($lastErr) ?></span>
      </div>
    <?php endif; ?>

    <ul class="timeline">
      <li><span class="dot"></span><div><b>النطاق الحالي:</b> <span dir="ltr"><?= e(license_current_domain() ?: '—') ?></span></div></li>
      <li><span class="dot"></span><div><b>النطاق المرخّص:</b> <span dir="ltr"><?= e((string)($p['domain'] ?? '—')) ?></span></div></li>
      <li><span class="dot"></span><div><b>المفتاح المحفوظ:</b> <span dir="ltr"><?= $savedKey !== '' ? e(license_mask_key($savedKey)) : 'غير مدخل' ?></span></div></li>
      <li><span class="dot"></span><div><b>IP الخادم:</b> <span dir="ltr"><?= e(license_server_ip() ?: 'غير متاح') ?></span></div></li>
      <li><span class="dot"></span><div><b>انتهاء الرمز المحلي:</b> <?= !empty($p['expires_at']) ? e(ar_date((int)$p['expires_at'], true)) : '—' ?></div></li>
      <li><span class="dot"></span><div><b>آخر اتصال بالخادم:</b> <?= $lastChk > 0 ? e(ar_date($lastChk, true)) : 'لم يتم بعد' ?></div></li>
    </ul>

    <?php if ($savedKey !== ''): ?>
      <form method="post" style="margin-top:16px">
        <?= csrf_field() ?><input type="hidden" name="action" value="refresh">
        <button class="btn btn-soft" type="submit"><?= icon('history', 17) ?> التحقق وتجديد الترخيص الآن</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>تفعيل أو تغيير مفتاح الترخيص</h3></div>
    <p class="hint" style="margin-bottom:14px">أدخل مفتاح الترخيص الصادر لك من <strong dir="ltr">alrase.site</strong> والمربوط بهذا النطاق. إذا نقلت الموقع إلى نطاق جديد فتواصل مع الدعم لنقل الترخيص أولاً.</p>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="action" value="activate">
      <label class="lbl" for="lic-key">مفتاح الترخيص</label>
      <input class="in" id="lic-key" name="license_key" dir="ltr" placeholder="NP-XXXX-XXXX-XXXX-XXXX" value="<?= e($savedKey) ?>" required>
      <div class="btn-row" style="margin-top:16px">
        <button class="btn btn-primary" type="submit"><?= icon('shield', 17) ?> تفعيل وحفظ</button>
      </div>
    </form>
  </section>
</div>
<?php panel_end(); ?>