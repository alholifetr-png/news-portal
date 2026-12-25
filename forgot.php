<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : forgot.php
 *  Description : طلب استعادة كلمة المرور
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    [$lim, $win] = rate_limit_for('forgot');
    rate_limit_guard('forgot', $lim, $win);
}

if ($u = current_user()) {
    redirect(home_for_user($u));
}

$sent = false;
$error = '';
$email = '';

if (is_post()) {
    csrf_guard();
    $email = mb_substr(post_str('email'), 0, 120);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'أدخل بريداً إلكترونياً صحيحاً.';
    } elseif (login_locked('forgot_' . strtolower($email))) {
        $error = 'محاولات كثيرة. انتظر 15 دقيقة ثم أعد المحاولة.';
    } else {
        record_failed_login('forgot_' . strtolower($email));
        $user = db_row('SELECT id, name, email FROM users WHERE email = ? AND is_active = 1', [$email]);
        $origin = trusted_origin();
        if ($user && $origin === null) {
            // لا نبني رابط الاستعادة من ترويسة Host أبداً (تسميم الرابط). يجب ضبط «رابط الموقع» في الإعدادات.
            error_log('forgot.php: site_url غير مضبوط؛ تم تعطيل إرسال روابط الاستعادة حمايةً من Host Header Poisoning.');
            $user = null;
        }
        if ($user) {
            db_delete('password_resets', 'user_id = ? OR expires_at < ?', [(int)$user['id'], now()]);
            $token = bin2hex(random_bytes(32));
            db_insert('password_resets', [
                'user_id' => (int)$user['id'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                'created_at' => now(),
            ]);
            $link = $origin . url('reset.php?token=' . $token);
            $site = (string)setting('site_name');
            $body = "مرحباً {$user['name']},\n\n"
                . "لإعادة تعيين كلمة المرور الخاصة بك في {$site} افتح الرابط التالي (صالح لمدة ساعة واحدة):\n\n"
                . "{$link}\n\n"
                . "إذا لم تطلب ذلك، تجاهل هذه الرسالة.\n";
            send_site_email((string)$user['email'], 'استعادة كلمة المرور - ' . $site, $body);
        }
        $sent = true;
    }
}
$siteName = (string)setting('site_name');
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php require APP_ROOT . '/includes/partials/theme_boot.php'; ?>
<title>استعادة كلمة المرور | <?= e($siteName) ?></title>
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
      <p>استعد الوصول إلى حسابك بأمان عبر بريدك الإلكتروني المسجل.</p>
    </div>
  </section>
  <section class="login-panel">
    <form class="login-card" method="post">
      <?= csrf_field() ?>
      <h1>استعادة كلمة المرور</h1>
      <p class="sub">أدخل بريدك الإلكتروني لإرسال رابط التعيين</p>
      <?php if ($error): ?><div class="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?php if ($sent): ?>
        <div class="alert alert-ok"><?= icon('check', 18) ?><span>إذا كان البريد مسجلاً لدينا، فقد أُرسل رابط استعادة كلمة المرور إليه (تحقق من البريد الوارد أو الرسائل غير المرغوبة).</span></div>
      <?php else: ?>
        <label for="email">البريد الإلكتروني</label>
        <div class="field"><?= icon('user', 18) ?><input id="email" name="email" type="email" value="<?= e($email) ?>" dir="ltr" required autofocus></div>
        <button class="submit" type="submit">إرسال رابط الاستعادة</button>
      <?php endif; ?>
      <a class="back" href="<?= e(url('login.php')) ?>">← العودة لتسجيل الدخول</a>
    </form>
  </section>
</div>
</body>
</html>