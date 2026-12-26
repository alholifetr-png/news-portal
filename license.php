<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : license.php
 *  Description : صفحة تفعيل الترخيص (تُستخدم عند تعليق الترخيص أو تغيّر النطاق)
 *  Version     : 2.0.9 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$u = current_user();
$isAdmin = $u && ($u['role'] ?? '') === 'admin';
$st = license_local_status();

$error = '';
$okMsg = '';
$need2fa = false;

if (is_post()) {
    csrf_guard();
    $key = trim(post_str('license_key'));
    $act = post_str('action', 'activate');

    // يجب التحقق من هوية المدير حتى لا يتمكن أي زائر من تغيير مفتاح الترخيص
    $authedAdmin = $isAdmin;
    if (!$authedAdmin) {
        $adminUser = mb_substr(post_str('admin_user'), 0, 60);
        $adminPass = (string)($_POST['admin_pass'] ?? '');
        $row = db_row("SELECT * FROM users WHERE (username = ? OR email = ?) AND role = 'admin' AND is_active = 1", [$adminUser, $adminUser]);
        // نفس عدّاد صفحة الدخول: حدّ للحساب وحدّ لعنوان IP
        $lockKey = $row ? (string)$row['username'] : $adminUser;
        if (login_locked($lockKey)) {
            $error = 'محاولات كثيرة فاشلة. انتظر 15 دقيقة ثم أعد المحاولة.';
        } else {
            if ($row) {
                $passOk = password_verify($adminPass, (string)$row['password_hash']);
            } else {
                dummy_password_verify($adminPass);
                $passOk = false;
            }
            if (!$passOk) {
                record_failed_login($lockKey);
                $error = 'بيانات المدير غير صحيحة.';
            } elseif (login_requires_second_factor($row)) {
                // لا نفتح جلسة من هنا حتى لا يُتجاوز التحقق بخطوتين
                $error = 'هذا الحساب محمي بالتحقق بخطوتين. سجّل الدخول من صفحة تسجيل الدخول أولاً ثم ارجع إلى صفحة التفعيل.';
                $need2fa = true;
            } else {
                clear_failed_logins($lockKey);
                login_user($row);
                log_activity('login', 'user', (int)$row['id']);
                $authedAdmin = true;
                $isAdmin = true;
            }
        }
    }

    if ($authedAdmin && $error === '') {
        if ($act === 'refresh') {
            $res = license_refresh(true);
        } else {
            if ($key === '') {
                $error = 'أدخل مفتاح الترخيص.';
            } else {
                $res = license_activate($key);
            }
        }

        if ($error === '' && isset($res)) {
            if ($res['ok']) {
                log_activity('license.activate', 'system', null, 'تفعيل ترخيص النطاق: ' . license_current_domain());
                flash('success', 'تم تفعيل الترخيص بنجاح.');
                redirect(panel_url('index.php'));
            } else {
                $error = (string)($res['error'] ?? 'تعذّر التحقق من الترخيص.');
            }
        }
    }
    $st = license_local_status();
}

$curDomain = license_current_domain();
$savedKey = trim((string)setting('license_key', ''));

auth_page_begin('تفعيل الترخيص', 'تأكيد ترخيص النطاق لمتابعة تشغيل الموقع ولوحة التحكم.');
?>
    <form class="login-card" method="post" autocomplete="off">
      <?= csrf_field() ?>
      <h1>تفعيل الترخيص</h1>
      <p class="sub">النطاق الحالي: <strong dir="ltr"><?= e($curDomain ?: 'غير معروف') ?></strong></p>

      <?php if ($st['state'] === 'valid'): ?>
        <div class="alert alert-ok"><?= icon('check', 18) ?><span>الترخيص فعّال حتى <?= e(ar_date((int)$st['payload']['expires_at'], true)) ?>.</span></div>
      <?php elseif ($st['reason'] !== ''): ?>
        <div class="alert"><?= icon('alert', 18) ?><span><?= e($st['reason']) ?></span></div>
      <?php endif; ?>

      <?php if ($error): ?><div class="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?php if ($need2fa): ?><a class="back" href="<?= e(url('login.php')) ?>">الانتقال إلى تسجيل الدخول ←</a><?php endif; ?>
      <?php if ($okMsg): ?><div class="alert alert-ok"><?= icon('check', 18) ?><span><?= e($okMsg) ?></span></div><?php endif; ?>

      <?php if (!$isAdmin): ?>
        <label for="admin_user">اسم مستخدم المدير أو البريد</label>
        <div class="field"><?= icon('user', 18) ?><input id="admin_user" name="admin_user" type="text" dir="ltr" required autocomplete="username"></div>
        <label for="admin_pass">كلمة مرور المدير</label>
        <div class="field"><?= icon('lock', 18) ?><input id="admin_pass" name="admin_pass" type="password" dir="ltr" required autocomplete="current-password"></div>
      <?php endif; ?>

      <label for="license_key">مفتاح الترخيص (License Key)</label>
      <div class="field"><?= icon('shield', 18) ?><input id="license_key" name="license_key" type="text" dir="ltr" value="<?= e($savedKey !== '' && $isAdmin ? $savedKey : '') ?>" placeholder="XXXX-XXXX-XXXX-XXXX" required></div>

      <button class="submit" type="submit" name="action" value="activate">تفعيل الترخيص <?= icon('chevron-left', 18) ?></button>

      <?php if ($isAdmin && $savedKey !== ''): ?>
        <button class="back link-btn" type="submit" name="action" value="refresh" formnovalidate style="margin:14px auto 0">تجديد التحقق بالمفتاح المحفوظ</button>
      <?php endif; ?>

      <?php if ($st['state'] === 'valid' || $st['state'] === 'grace'): ?>
        <a class="back" href="<?= e(url($isAdmin ? 'admin/' : '')) ?>">← العودة إلى الموقع</a>
      <?php endif; ?>
    </form>
<?php auth_page_end(); ?>