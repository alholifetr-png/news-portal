<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : register.php
 *  Description : إنشاء حساب عضو بالبريد الإلكتروني
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    [$lim, $win] = rate_limit_for('register');
    rate_limit_guard('register', $lim, $win);
}

if ($u = current_user()) {
    redirect(home_for_user($u));
}
$next = safe_next_path(get_str('next') ?: post_str('next'));

$blocker = members_register_blocker();
$error = '';
$done = '';
$name = '';
$email = '';

if (!$blocker && !is_post()) {
    $_SESSION['reg_t'] = time();
}

if ($blocker === null && is_post()) {
    csrf_guard();
    $name = mb_substr(post_str('name'), 0, 60);
    $email = strtolower(mb_substr(post_str('email'), 0, 190));
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    $started = (int)($_SESSION['reg_t'] ?? 0);

    if (post_str('website') !== '') {
        // فخ الروبوتات (حقل مخفي): نتظاهر بالنجاح دون إنشاء شيء
        $done = 'pending';
    } elseif (!turnstile_ok()) {
        $error = 'تعذّر التحقق من أنك لست روبوتاً. أعد المحاولة.';
    } elseif ($started === 0 || time() - $started < 3) {
        $error = 'أعد المحاولة بعد لحظات.';
        $_SESSION['reg_t'] = time() - 3;
    } elseif (member_recent_registrations() >= 5) {
        $error = 'تم تجاوز عدد محاولات التسجيل من هذا الجهاز. حاول لاحقاً.';
    } elseif (mb_strlen($name) < 2) {
        $error = 'الاسم مطلوب (حرفان على الأقل).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'أدخل بريداً إلكترونياً صحيحاً.';
    } elseif (strlen($p1) < 8 || strlen($p1) > 200) {
        $error = 'كلمة المرور يجب أن تكون بين 8 و200 حرف.';
    } elseif ($p1 !== $p2) {
        $error = 'كلمتا المرور غير متطابقتين.';
    } elseif (member_email_taken($email)) {
        $error = 'هذا البريد مسجّل من قبل. جرّب تسجيل الدخول أو استعادة كلمة المرور.';
    } else {
        $verify = members_verify_required();
        $uid = member_create($name, $email, $p1, !$verify);
        $row = db_row('SELECT * FROM users WHERE id = ?', [$uid]);
        log_activity('member.register', 'user', $uid, $email);
        if ($verify) {
            if (member_send_verification($row)) {
                $done = 'verify';
            } else {
                // تعذّر الإرسال: نحذف الحساب حتى لا يبقى عالقاً وغير قابل للتفعيل
                db_delete('email_verifications', 'user_id = ?', [$uid]);
                db_delete('users', 'id = ?', [$uid]);
                $error = 'تعذّر إرسال رسالة التأكيد إلى بريدك. تأكد من صحة البريد أو حاول لاحقاً.';
            }
        } else {
            unset($_SESSION['reg_t']);
            login_user($row);
            flash('success', 'مرحباً بك ' . $name . '! تم إنشاء حسابك بنجاح.');
            redirect($next !== '' ? $next : url(''));
        }
    }
}

auth_page_begin('إنشاء حساب', 'أنشئ حسابك المجاني للتعليق والرد على الأخبار والصور والفيديو ومشاركة رأيك.');
?>
    <?php if ($done === 'verify' || $done === 'pending'): ?>
    <div class="login-card">
      <h1>تحقق من بريدك</h1>
      <div class="alert alert-ok"><?= icon('check', 18) ?><span>تم إنشاء حسابك. أرسلنا رابط التأكيد إلى <b dir="ltr"><?= e($email) ?></b> — افتحه لتفعيل الحساب (تحقق من الرسائل غير المرغوبة أيضاً).</span></div>
      <a class="back" href="<?= e(url('login.php')) ?>">← الذهاب لتسجيل الدخول</a>
      <a class="back" href="<?= e(url('verify.php')) ?>">لم تصلك الرسالة؟ أعد الإرسال</a>
    </div>
    <?php elseif ($blocker): ?>
    <div class="login-card">
      <h1>إنشاء حساب</h1>
      <div class="alert"><?= icon('alert', 18) ?><span><?= e($blocker) ?></span></div>
      <a class="back" href="<?= e(url('')) ?>">← العودة إلى الموقع</a>
    </div>
    <?php else: ?>
    <form class="login-card" method="post" autocomplete="on">
      <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
      <h1>إنشاء حساب</h1>
      <p class="sub">سجّل بالبريد الإلكتروني للتعليق والمشاركة</p>
      <?php if ($error): ?><div class="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <label for="name">الاسم الظاهر مع تعليقاتك</label>
      <div class="field"><?= icon('user', 18) ?><input id="name" name="name" type="text" value="<?= e($name) ?>" maxlength="60" autocomplete="name" required autofocus></div>
      <label for="email">البريد الإلكتروني</label>
      <div class="field"><?= icon('mail', 18) ?><input id="email" name="email" type="email" value="<?= e($email) ?>" dir="ltr" maxlength="190" autocomplete="email" required></div>
      <label for="password">كلمة المرور <small>(8 أحرف على الأقل)</small></label>
      <div class="field"><?= icon('lock', 18) ?><input id="password" name="password" type="password" dir="ltr" minlength="8" autocomplete="new-password" required></div>
      <label for="password2">تأكيد كلمة المرور</label>
      <div class="field"><?= icon('lock', 18) ?><input id="password2" name="password2" type="password" dir="ltr" minlength="8" autocomplete="new-password" required></div>
      <div style="position:absolute;inset-inline-start:-9999px;height:0;overflow:hidden" aria-hidden="true"><label>لا تملأ هذا الحقل<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <?= turnstile_field() ?>
      <button class="submit" type="submit">إنشاء الحساب <?= icon('chevron-left', 18) ?></button>
      <?= google_button($next, 'التسجيل عبر جوجل') ?>
      <div class="login-links">
        <a href="<?= e(url('login.php' . ($next !== '' ? '?next=' . rawurlencode($next) : ''))) ?>">لدي حساب بالفعل</a>
        <a href="<?= e(url('')) ?>">← العودة إلى الموقع</a>
      </div>
    </form>
    <?php endif; ?>
<?php auth_page_end(); ?>
