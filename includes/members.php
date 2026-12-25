<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/members.php
 *  Description : الأعضاء: التسجيل بالبريد، تأكيد البريد، قالب صفحات الحساب
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ============================================================
 *  الأعضاء (دور member): تسجيل بالبريد الإلكتروني + تأكيد البريد
 *  لا لوحة تحكم للأعضاء؛ يعلّقون ويردّون على الأخبار والصور والفيديو فقط.
 * ============================================================ */

function members_register_enabled(): bool
{
    return setting('members_register', '1') === '1';
}

function members_verify_required(): bool
{
    return setting('members_verify_email', '1') === '1';
}

/**
 * سبب عدم توفر التسجيل الآن (نص للعرض) أو null إن كان متاحاً.
 * تأكيد البريد يتطلب «رابط الموقع» مضبوطاً (لا نبني الروابط من ترويسة Host أبداً).
 */
function members_register_blocker(): ?string
{
    if (!members_register_enabled()) {
        return 'التسجيل في الموقع مغلق حالياً.';
    }
    if (members_verify_required() && trusted_origin() === null) {
        error_log('members: site_url غير مضبوط؛ تم إيقاف التسجيل مع تأكيد البريد حمايةً من Host Header Poisoning.');
        return 'التسجيل غير متاح مؤقتاً. يرجى المحاولة لاحقاً.';
    }
    return apply_filters('members_register_blocker', null);
}

/** هل حساب العضو بحاجة لتأكيد البريد قبل الدخول؟ */
function member_needs_verification(array $user): bool
{
    return !is_staff_role((string)($user['role'] ?? ''))
        && members_verify_required()
        && empty($user['email_verified_at']);
}

/** يولّد اسم مستخدم فريداً من البريد (الأعضاء يدخلون بالبريد، واسم المستخدم داخلي). */
function member_username_from_email(string $email): string
{
    $local = strtolower((string)strstr($email, '@', true));
    $base = trim((string)preg_replace('/[^a-z0-9_.\-]+/', '', $local), '._-');
    $base = substr($base, 0, 24);
    if (strlen($base) < 3) {
        $base = 'member' . $base;
    }
    $try = $base;
    for ($i = 0; $i < 8; $i++) {
        if ((int)db_val('SELECT COUNT(*) FROM users WHERE username = ?', [$try]) === 0) {
            return $try;
        }
        $try = $base . random_int(10, 99999);
    }
    return 'm' . bin2hex(random_bytes(6));
}

function member_email_taken(string $email): bool
{
    return (int)db_val('SELECT COUNT(*) FROM users WHERE LOWER(email) = ?', [strtolower($email)]) > 0;
}

/** عدد التسجيلات الناجحة من هذا العنوان خلال الساعة الأخيرة (حد ضد التسجيل الآلي). */
function member_recent_registrations(): int
{
    return (int)db_val(
        "SELECT COUNT(*) FROM activity_log WHERE action = 'member.register' AND ip = ? AND created_at >= ?",
        [client_ip(), date('Y-m-d H:i:s', time() - 3600)]
    );
}

function member_create(string $name, string $email, string $password, bool $verified): int
{
    $id = db_insert('users', [
        'name' => mb_substr($name, 0, 120),
        'username' => member_username_from_email($email),
        'email' => strtolower($email),
        'password_hash' => hash_password($password),
        'role' => 'member',
        'is_active' => 1,
        'created_at' => now(),
        'email_verified_at' => $verified ? now() : null,
    ]);
    do_action('member_registered', $id);
    return $id;
}

/** ينشئ رمز تأكيد جديداً ويرسل الرابط للبريد. يعيد true عند نجاح الإرسال. */
function member_send_verification(array $user): bool
{
    $origin = trusted_origin();
    if ($origin === null) {
        return false;
    }
    db_delete('email_verifications', 'user_id = ? OR expires_at < ?', [(int)$user['id'], now()]);
    $token = bin2hex(random_bytes(32));
    db_insert('email_verifications', [
        'user_id' => (int)$user['id'],
        'token_hash' => hash('sha256', $token),
        'expires_at' => date('Y-m-d H:i:s', time() + 2 * 86400),
        'created_at' => now(),
    ]);
    $link = $origin . url('verify.php?token=' . $token);
    $site = (string)setting('site_name');
    $body = "مرحباً {$user['name']},\n\n"
        . "شكراً لتسجيلك في {$site}. لتأكيد بريدك الإلكتروني وتفعيل حسابك افتح الرابط التالي (صالح لمدة يومين):\n\n"
        . "{$link}\n\n"
        . "إذا لم تنشئ هذا الحساب فتجاهل هذه الرسالة.\n";
    return send_site_email((string)$user['email'], 'تأكيد البريد الإلكتروني - ' . $site, $body);
}

/** يتحقق من رمز التأكيد ويفعّل الحساب. يعيد صف المستخدم أو null. */
function member_verify_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $row = db_row(
        'SELECT ev.id AS ev_id, u.* FROM email_verifications ev JOIN users u ON u.id = ev.user_id WHERE ev.token_hash = ? AND ev.expires_at >= ? AND u.is_active = 1',
        [hash('sha256', $token), now()]
    );
    if (!$row) {
        return null;
    }
    if (empty($row['email_verified_at'])) {
        db_update('users', ['email_verified_at' => now()], 'id = ?', [(int)$row['id']]);
        $row['email_verified_at'] = now();
    }
    db_delete('email_verifications', 'user_id = ?', [(int)$row['id']]);
    return $row;
}

/* ---------- قالب صفحات الحساب (نفس هوية صفحة الدخول) ---------- */

function auth_page_begin(string $title, string $artText): void
{
    $siteName = (string)setting('site_name');
    ?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php require APP_ROOT . '/includes/partials/theme_boot.php'; ?>
<title><?= e($title) ?> | <?= e($siteName) ?></title>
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
      <p><?= e($artText) ?></p>
    </div>
  </section>
  <section class="login-panel">
<?php
}

function auth_page_end(): void
{
    ?>
  </section>
</div>
</body>
</html>
<?php
}
