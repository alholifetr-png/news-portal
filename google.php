<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : google.php
 *  Description : بدء وإكمال تسجيل الدخول بحساب جوجل
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

function google_fail(string $msg): never
{
    flash('error', $msg);
    redirect('login.php');
}

if ($u = current_user()) {
    redirect(home_for_user($u));
}
if (!google_enabled()) {
    google_fail('تسجيل الدخول بجوجل غير مفعّل.');
}

// 1) البداية: نحفظ state عشوائياً ونحوّل لجوجل
if (get_str('go') === '1') {
    $state = bin2hex(random_bytes(24));
    $_SESSION['g_state'] = $state;
    $_SESSION['g_time'] = time();
    $_SESSION['g_next'] = safe_next_path(get_str('next'));
    redirect(google_auth_url($state));
}

// 2) العودة من جوجل
$state = (string)($_SESSION['g_state'] ?? '');
$started = (int)($_SESSION['g_time'] ?? 0);
$next = (string)($_SESSION['g_next'] ?? '');
unset($_SESSION['g_state'], $_SESSION['g_time'], $_SESSION['g_next']);

if (get_str('error') !== '') {
    google_fail('تم إلغاء تسجيل الدخول بجوجل.');
}
$code = get_str('code');
if ($code === '' || $state === '' || !hash_equals($state, get_str('state')) || time() - $started > 600) {
    google_fail('انتهت صلاحية محاولة الدخول. حاول مرة أخرى.');
}

[$prof, $err] = google_fetch_profile($code);
if (!$prof) {
    google_fail($err);
}

$user = db_row('SELECT * FROM users WHERE google_id = ?', [$prof['sub']])
    ?: db_row('SELECT * FROM users WHERE LOWER(email) = ?', [$prof['email']]);

if ($user) {
    if (is_staff_role((string)$user['role'])) {
        google_fail('هذا البريد يخص حساباً في فريق التحرير؛ سجّل الدخول بالبريد وكلمة المرور.');
    }
    if (!(int)$user['is_active']) {
        google_fail('هذا الحساب معطّل.');
    }
    if (!empty($user['google_id']) && $user['google_id'] !== $prof['sub']) {
        google_fail('هذا البريد مربوط بحساب جوجل آخر.');
    }
    // ربط الحساب (البريد مؤكَّد من جوجل)
    $upd = ['google_id' => $prof['sub'], 'email_verified_at' => $user['email_verified_at'] ?: now()];
    // حماية من «الاختطاف المسبق»: قد يكون مهاجم سجّل ببريد الضحية قبل أن يملك الضحية الحساب (بريد غير مؤكَّد،
    // أو تأكيد البريد معطَّل فلا دليل على ملكيته). عند أول ربط بجوجل نُبطل كلمة المرور القديمة فلا يبقى للمهاجم مدخل؛
    // يستطيع صاحب البريد الحقيقي تعيين كلمة مرور جديدة من «نسيت كلمة المرور».
    if (empty($user['google_id']) && (empty($user['email_verified_at']) || !members_verify_required())) {
        $upd['password_hash'] = hash_password(bin2hex(random_bytes(24)));
        db_delete('email_verifications', 'user_id = ?', [(int)$user['id']]);
        db_delete('password_resets', 'user_id = ?', [(int)$user['id']]);
    }
    db_update('users', $upd, 'id = ?', [(int)$user['id']]);
} else {
    if (!members_register_enabled()) {
        google_fail('التسجيل في الموقع مغلق حالياً.');
    }
    $name = mb_substr($prof['name'] !== '' ? $prof['name'] : (string)strstr($prof['email'], '@', true), 0, 60);
    // كلمة مرور عشوائية لا يعرفها أحد؛ يمكن للعضو تعيين كلمة مرور لاحقاً من «نسيت كلمة المرور»
    $uid = member_create($name, $prof['email'], bin2hex(random_bytes(24)), true);
    db_update('users', ['google_id' => $prof['sub']], 'id = ?', [$uid]);
    log_activity('member.register', 'user', $uid, $prof['email'] . ' (google)');
    $user = ['id' => $uid];
}
$user = db_row('SELECT * FROM users WHERE id = ?', [(int)$user['id']]);
login_user($user);
log_activity('login', 'user', (int)$user['id'], 'google');
redirect($next !== '' ? $next : url(''));
