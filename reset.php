<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : reset.php
 *  Description : تعيين كلمة مرور جديدة
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// رابط الصفحة يحمل رمز الاستعادة: لا نمرّره في ترويسة Referer لأي جهة
header('Referrer-Policy: no-referrer');

$token = get_str('token') ?: post_str('token');
$valid = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$row = $valid ? db_row('SELECT pr.*, u.username FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token_hash = ? AND pr.expires_at >= ? AND u.is_active = 1', [hash('sha256', $token), now()]) : null;

$error = '';
if (is_post()) {
    csrf_guard();
    if (!$row) {
        $error = 'الرابط غير صالح أو انتهت صلاحيته.';
    } else {
        $p1 = (string)($_POST['password'] ?? '');
        $p2 = (string)($_POST['password2'] ?? '');
        if (strlen($p1) < 8 || strlen($p1) > 200) {
            $error = 'كلمة المرور يجب أن تكون بين 8 و200 حرف.';
        } elseif ($p1 !== $p2) {
            $error = 'كلمتا المرور غير متطابقتين.';
        } else {
            db_update('users', ['password_hash' => hash_password($p1)], 'id = ?', [(int)$row['user_id']]);
            // استلام رابط الاستعادة على البريد يثبت ملكيته: نؤكّده إن لم يكن مؤكَّداً
            db_update('users', ['email_verified_at' => now()], 'id = ? AND email_verified_at IS NULL', [(int)$row['user_id']]);
            db_delete('password_resets', 'user_id = ?', [(int)$row['user_id']]);
            db_delete('login_codes', 'user_id = ?', [(int)$row['user_id']]);
            log_activity('profile.update', 'user', (int)$row['user_id'], 'استعادة كلمة المرور');
            flash('success', 'تم تعيين كلمة المرور الجديدة بنجاح. يمكنك الدخول الآن.');
            redirect('login.php');
        }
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
<title>تعيين كلمة مرور جديدة | <?= e($siteName) ?></title>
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
      <p>اختر كلمة مرور قوية مكونة من 8 أحرف على الأقل.</p>
    </div>
  </section>
  <section class="login-panel">
    <form class="login-card" method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <h1>كلمة مرور جديدة</h1>
      <p class="sub"><?= $row ? 'الحساب: ' . e($row['username']) : 'التحقق من الرابط' ?></p>
      <?php if ($error): ?><div class="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?php if (!$row): ?>
        <div class="alert"><?= icon('alert', 18) ?><span>رابط استعادة كلمة المرور غير صالح أو منتهي الصلاحية.</span></div>
        <a class="back" href="<?= e(url('forgot.php')) ?>">طلب رابط جديد</a>
      <?php else: ?>
        <label for="password">كلمة المرور الجديدة</label>
        <div class="field"><?= icon('lock', 18) ?><input id="password" name="password" type="password" dir="ltr" minlength="8" required autofocus></div>
        <label for="password2">تأكيد كلمة المرور</label>
        <div class="field"><?= icon('lock', 18) ?><input id="password2" name="password2" type="password" dir="ltr" minlength="8" required></div>
        <button class="submit" type="submit">حفظ كلمة المرور</button>
      <?php endif; ?>
    </form>
  </section>
</div>
</body>
</html>