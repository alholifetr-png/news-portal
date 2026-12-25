<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : verify.php
 *  Description : تأكيد البريد الإلكتروني للأعضاء وإعادة إرسال الرابط
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$token = get_str('token');
if ($token !== '') {
    $row = member_verify_token($token);
    if ($row) {
        log_activity('member.verify', 'user', (int)$row['id'], (string)$row['email']);
        flash('success', 'تم تأكيد بريدك الإلكتروني بنجاح. يمكنك تسجيل الدخول الآن.');
        redirect('login.php');
    }
}

$state = $token !== '' ? 'invalid' : 'form';
$error = '';
$email = '';

if (is_post()) {
    csrf_guard();
    $email = mb_substr(post_str('email'), 0, 190);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'أدخل بريداً إلكترونياً صحيحاً.';
        $state = 'form';
    } elseif (login_locked('verify_' . strtolower($email))) {
        $error = 'محاولات كثيرة. انتظر 15 دقيقة ثم أعد المحاولة.';
        $state = 'form';
    } else {
        record_failed_login('verify_' . strtolower($email));
        $user = db_row('SELECT * FROM users WHERE LOWER(email) = ? AND is_active = 1', [strtolower($email)]);
        if ($user && member_needs_verification($user) && trusted_origin() !== null) {
            member_send_verification($user);
        }
        // رد موحّد دائماً حتى لا يُكشف إن كان البريد مسجلاً
        $state = 'sent';
    }
}

auth_page_begin('تأكيد البريد الإلكتروني', 'فعّل حسابك لتتمكن من التعليق والمشاركة في الموقع.');
?>
    <form class="login-card" method="post">
      <?= csrf_field() ?>
      <h1>تأكيد البريد الإلكتروني</h1>
      <?php if ($state === 'invalid'): ?>
        <div class="alert"><?= icon('alert', 18) ?><span>رابط التأكيد غير صالح أو منتهي الصلاحية. اطلب رابطاً جديداً أدناه.</span></div>
      <?php endif; ?>
      <?php if ($error): ?><div class="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?php if ($state === 'sent'): ?>
        <div class="alert alert-ok"><?= icon('check', 18) ?><span>إن كان البريد مسجلاً وغير مؤكَّد فقد أُرسل إليه رابط تأكيد جديد (تحقق من الرسائل غير المرغوبة أيضاً).</span></div>
      <?php else: ?>
        <p class="sub">أدخل بريدك لإعادة إرسال رابط التأكيد</p>
        <label for="email">البريد الإلكتروني</label>
        <div class="field"><?= icon('mail', 18) ?><input id="email" name="email" type="email" value="<?= e($email) ?>" dir="ltr" required autofocus></div>
        <button class="submit" type="submit">إرسال رابط التأكيد</button>
      <?php endif; ?>
      <a class="back" href="<?= e(url('login.php')) ?>">← العودة لتسجيل الدخول</a>
    </form>
<?php auth_page_end(); ?>
