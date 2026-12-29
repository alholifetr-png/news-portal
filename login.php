<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : login.php
 *  Description : تسجيل الدخول (الفريق والأعضاء)
 *  Version     : 2.2.3 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if ($u = current_user()) {
    redirect(home_for_user($u));
}
// العودة بعد الدخول (مسار داخلي آمن فقط)
if (!is_post() && ($nx = safe_next_path(get_str('next'))) !== '') {
    $_SESSION['intended'] = $nx;
}

$error = '';
$needVerify = false;
$username = '';
$otpUid = (int)($_SESSION['otp_uid'] ?? 0);
if ($otpUid && (time() - (int)($_SESSION['otp_time'] ?? 0)) > 900) {
    unset($_SESSION['otp_uid'], $_SESSION['otp_time'], $_SESSION['otp_method']);
    $otpUid = 0;
}
$otpUser = $otpUid ? db_row('SELECT * FROM users WHERE id = ? AND is_active = 1', [$otpUid]) : null;

function finish_login(array $user): never
{
    unset($_SESSION['otp_uid'], $_SESSION['otp_time'], $_SESSION['otp_method']);
    login_user($user);
    log_activity('login', 'user', (int)$user['id']);
    $to = (string)($_SESSION['intended'] ?? '');
    unset($_SESSION['intended']);
    $panel = panel_for_role($user['role']);
    if ($panel === '') {
        // عضو: يعود للصفحة التي جاء منها أو للرئيسية (لا لوحة له)
        $next = safe_next_path($to);
        redirect($next !== '' ? $next : url(''));
    }
    if ($to !== '' && $to[0] === '/' && strpos($to, '//') !== 0 && strpos($to, '/' . $panel . '/') !== false) {
        redirect($to);
    }
    redirect($panel . '/');
}

if (is_post()) {
    csrf_guard();
    $step = post_str('step', 'password');
    if ($step !== 'cancel') {
        [$rlLimit, $rlWindow] = rate_limit_for('login');
        rate_limit_guard('login', $rlLimit, $rlWindow);
    }

    if ($step === 'cancel') {
        unset($_SESSION['otp_uid'], $_SESSION['otp_time'], $_SESSION['otp_method']);
        redirect('login.php');
    }

    if ($step === 'code' && $otpUser) {
        $key = 'otp_' . $otpUser['id'];
        $method = (string)($_SESSION['otp_method'] ?? (user_totp_enabled($otpUser) ? 'totp' : 'email'));
        if (login_locked($key)) {
            $error = 'محاولات كثيرة فاشلة. انتظر 15 دقيقة ثم حاول مجدداً.';
        } elseif ($method === 'totp') {
            $code = preg_replace('/\D/', '', post_str('code')) ?? '';
            $secret = totp_secret_read((int)$otpUser['id'], $otpUser['totp_secret'] ?? '');
            if ($secret !== '' && totp_consume((int)$otpUser['id'], $secret, $code)) {
                clear_failed_logins($key);
                unset($_SESSION['otp_method']);
                finish_login($otpUser);
            } else {
                record_failed_login($key);
                $error = 'رمز تطبيق المصادقة غير صحيح.';
            }
        } elseif (post_str('resend') !== '') {
            record_failed_login($key);
            $error = issue_login_code($otpUser) ? '' : 'تعذّر إرسال الرمز. تحقق من إعدادات البريد.';
            if ($error === '') {
                flash('success', 'أُرسل رمز جديد إلى بريدك.');
                redirect('login.php');
            }
        } elseif (verify_login_code((int)$otpUser['id'], preg_replace('/\D/', '', post_str('code')) ?? '')) {
            clear_failed_logins($key);
            unset($_SESSION['otp_method']);
            finish_login($otpUser);
        } else {
            record_failed_login($key);
            $error = 'الرمز غير صحيح أو منتهي الصلاحية.';
        }
    } else {
        $username = mb_substr(post_str('username'), 0, 190);
        $password = (string)($_POST['password'] ?? '');

        $user = db_row(
            'SELECT * FROM users WHERE (LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?)) AND is_active = 1',
            [$username, $username]
        );
        // عدّاد واحد للحساب سواء أُدخل اسم المستخدم أو البريد (يمنع مضاعفة عدد المحاولات)
        $lockName = $user ? (string)$user['username'] : $username;

        if (login_locked($lockName)) {
            $error = 'محاولات كثيرة فاشلة. انتظر 15 دقيقة ثم حاول مجدداً.';
        } else {
            if ($user) {
                $ok = password_verify($password, (string)$user['password_hash']);
            } else {
                dummy_password_verify($password);
                $ok = false;
            }
            if ($ok && member_needs_verification($user)) {
                // كلمة المرور صحيحة لكن البريد غير مؤكَّد بعد
                $error = 'لم يتم تأكيد بريدك الإلكتروني بعد. افتح رابط التأكيد المرسل إلى بريدك أو اطلب رابطاً جديداً.';
                $needVerify = true;
            } elseif ($ok) {
                clear_failed_logins($lockName);
                if (password_needs_upgrade((string)$user['password_hash'])) {
                    $user['password_hash'] = hash_password($password);
                    db_update('users', ['password_hash' => $user['password_hash']], 'id = ?', [(int)$user['id']]);
                }
                if (login_requires_second_factor($user)) {
                    session_regenerate_id(true);
                    $_SESSION['otp_uid'] = (int)$user['id'];
                    $_SESSION['otp_time'] = time();
                    if (user_totp_enabled($user)) {
                        $_SESSION['otp_method'] = 'totp';
                        redirect('login.php');
                    }
                    // بريد OTP
                    if (issue_login_code($user)) {
                        $_SESSION['otp_method'] = 'email';
                        redirect('login.php');
                    }
                    unset($_SESSION['otp_uid'], $_SESSION['otp_time'], $_SESSION['otp_method']);
                    $error = 'تعذّر إرسال رمز التحقق إلى بريدك. تحقق من إعدادات البريد أو اطلب من المدير تعطيل التحقق بخطوتين.';
                } else {
                    finish_login($user);
                }
            } else {
                record_failed_login($lockName);
                $error = 'اسم المستخدم أو كلمة المرور غير صحيحة.';
            }
        }
    }
    $otpUid = (int)($_SESSION['otp_uid'] ?? 0);
    $otpUser = $otpUid ? db_row('SELECT * FROM users WHERE id = ? AND is_active = 1', [$otpUid]) : null;
}
$siteName = (string)setting('site_name');
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php require APP_ROOT . '/includes/partials/theme_boot.php'; ?>
<title>تسجيل الدخول | <?= e($siteName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/login.css')) ?>">
</head>
<body class="login-body">
<div class="login-shell">
  <section class="login-art" aria-hidden="true">
    <div class="art-inner">
      <div class="art-crest"><?= brand_crest_svg(64) ?></div>
      <h2><?= e($siteName) ?></h2>
      <p>منصة متكاملة لإدارة الأخبار والصور والفيديو بكفاءة واحترافية.</p>
      <ul>
        <li><?= icon('news', 18) ?> إدارة الأخبار والتصنيفات</li>
        <li><?= icon('image', 18) ?> مكتبة صور وألبومات</li>
        <li><?= icon('video', 18) ?> مكتبة فيديو متكاملة</li>
        <li><?= icon('shield', 18) ?> صلاحيات وسير عمل للمراجعة</li>
        <li><?= icon('message', 18) ?> تعليقات وردود الأعضاء على المحتوى</li>
      </ul>
    </div>
  </section>
  <section class="login-panel">
    <button class="theme-toggle" type="button" data-theme-toggle aria-label="تبديل الوضع الليلي" title="الوضع الليلي / النهاري" aria-pressed="false">
      <span class="theme-ic-moon"><?= icon('moon', 18) ?></span>
      <span class="theme-ic-sun"><?= icon('sun', 18) ?></span>
    </button>
    <?php if ($otpUser):
      $otpMethod = (string)($_SESSION['otp_method'] ?? (user_totp_enabled($otpUser) ? 'totp' : 'email'));
    ?>
    <form class="login-card" method="post" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="step" value="code">
      <h1>رمز التحقق</h1>
      <?php if ($otpMethod === 'totp'): ?>
      <p class="sub">افتح تطبيق المصادقة (Google Authenticator أو مشابه) وأدخل الرمز المكوّن من 6 أرقام.</p>
      <?php else: ?>
      <p class="sub">أرسلنا رمزاً من 6 أرقام إلى <span dir="ltr"><?= e(preg_replace('/(?<=.).(?=[^@]*@)/', '*', (string)$otpUser['email'])) ?></span></p>
      <?php endif; ?>
      <?php if ($error): ?><div class="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?php foreach (pull_flashes() as $f): ?><div class="alert alert-ok"><?= icon('check', 18) ?><span><?= e($f['m']) ?></span></div><?php endforeach; ?>
      <label for="code">الرمز</label>
      <div class="field"><?= icon('shield', 18) ?><input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" dir="ltr" autocomplete="one-time-code" required autofocus></div>
      <button class="submit" type="submit">تأكيد <?= icon('chevron-left', 18) ?></button>
      <div class="login-links">
        <?php if ($otpMethod !== 'totp'): ?><button class="link-btn" type="submit" name="resend" value="1" formnovalidate>إعادة إرسال الرمز</button><?php endif; ?>
        <button class="link-btn" type="submit" name="step" value="cancel" formnovalidate>← رجوع</button>
      </div>
    </form>
    <?php else: ?>
    <form class="login-card" method="post" autocomplete="on">
      <?= csrf_field() ?>
      <h1>تسجيل الدخول</h1>
      <p class="sub">أدخل بياناتك لتسجيل الدخول</p>
      <?php if ($error): ?><div class="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?php foreach (pull_flashes() as $f): ?><div class="alert alert-ok"><?= icon('check', 18) ?><span><?= e($f['m']) ?></span></div><?php endforeach; ?>
      <label for="username">اسم المستخدم أو البريد</label>
      <div class="field"><?= icon('user', 18) ?><input id="username" name="username" type="text" value="<?= e($username) ?>" dir="ltr" maxlength="190" autocomplete="username" required autofocus></div>
      <label for="password">كلمة المرور</label>
      <div class="field"><?= icon('lock', 18) ?><input id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required></div>
      <button class="submit" type="submit">دخول <?= icon('chevron-left', 18) ?></button>
      <?= google_button(safe_next_path((string)($_SESSION['intended'] ?? ''))) ?>
      <?php if ($needVerify): ?><a class="back" href="<?= e(url('verify.php')) ?>"><?= icon('mail', 15) ?> إعادة إرسال رابط التأكيد</a><?php endif; ?>
      <div class="login-links">
        <a href="<?= e(url('forgot.php')) ?>">نسيت كلمة المرور؟</a>
        <?php if (members_register_enabled()): ?><a href="<?= e(url('register.php' . (!empty($_SESSION['intended']) && safe_next_path((string)$_SESSION['intended']) !== '' ? '?next=' . rawurlencode((string)$_SESSION['intended']) : ''))) ?>">إنشاء حساب جديد</a><?php endif; ?>
        <a href="<?= e(url('')) ?>">← العودة إلى الموقع</a>
      </div>
    </form>
    <?php endif; ?>
  </section>
</div>
</body>
</html>