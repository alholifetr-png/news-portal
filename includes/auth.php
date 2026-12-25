<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/auth.php
 *  Description : الجلسات والمصادقة والصلاحيات وCSRF وسجل النشاط
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ============================================================
 *  الجلسات، تسجيل الدخول، الصلاحيات، حماية CSRF، سجل النشاط
 * ============================================================ */

function start_secure_session(): void
{
    if (session_status() !== PHP_SESSION_NONE || PHP_SAPI === 'cli') {
        if (PHP_SAPI === 'cli' && !isset($_SESSION)) {
            $_SESSION = [];
        }
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    if (PHP_VERSION_ID < 80400) {
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
}
    session_name('NEWSROOMSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    $now = time();
    if (isset($_SESSION['last_seen']) && $now - (int)$_SESSION['last_seen'] > 8 * 3600) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    // حد أقصى مطلق لعمر جلسة الدخول (7 أيام) بغضّ النظر عن النشاط
    if (!empty($_SESSION['uid']) && isset($_SESSION['login_at']) && $now - (int)$_SESSION['login_at'] > 7 * 86400) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = $now;
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
    // سياسة محافظة لا تكسر السكربتات/الإعلانات الحالية: تمنع التضمين، حقن base، الإضافات، وإرسال النماذج لمواقع خارجية
    // CSP محافظة + ترقية الطلبات غير الآمنة؛ script/style مرنة لعدم كسر الإعلانات والقوالب
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'; upgrade-insecure-requests");
    // صفحات اللوحة والدخول والحساب لا تُخزَّن (متصفح/وكيل): تمنع عرضها من زر «رجوع» أو من جهاز مشترك بعد الخروج
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (defined('PANEL') || in_array($script, ['login.php', 'register.php', 'forgot.php', 'reset.php', 'verify.php', 'account.php', 'google.php'], true)) {
        header('Cache-Control: no-store, max-age=0');
    }
    if (is_https() && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=15552000');
    }
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && $t !== '' && hash_equals(csrf_token(), $t);
}

function csrf_guard(bool $json = false): void
{
    if (csrf_valid()) {
        return;
    }
    if ($json) {
        json_out(['ok' => false, 'error' => 'انتهت صلاحية الجلسة، حدّث الصفحة وحاول مرة أخرى.'], 419);
    }
    http_response_code(419);
    echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>انتهت الجلسة</title>'
        . '<body style="font-family:Tahoma,sans-serif;text-align:center;padding:70px;color:#10201a">'
        . '<h2>انتهت صلاحية الصفحة</h2><p>لأسباب أمنية لم يتم تنفيذ الطلب. ارجع للصفحة السابقة وحدّثها ثم أعد المحاولة.</p>'
        . '<p><a href="javascript:history.back()">العودة</a></p></body></html>';
    exit;
}

/* ---------- المستخدم الحالي ---------- */

function current_user(bool $refresh = false): ?array
{
    static $loaded = false, $user = null;
    if ($refresh) {
        $loaded = false;
    }
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    $user = null;
    $id = (int)($_SESSION['uid'] ?? 0);
    if ($id > 0) {
        $u = db_row('SELECT id, name, username, email, role, is_active, last_login_at, password_hash, avatar_path, job_title, bio FROM users WHERE id = ?', [$id]);
        if ($u) {
            $fp = password_fingerprint((string)$u['password_hash']);
            if (!isset($_SESSION['pwv'])) {
                $_SESSION['pwv'] = $fp; // جلسات ما قبل الترقية: تُربط عند أول طلب
            } elseif (!hash_equals((string)$_SESSION['pwv'], $fp)) {
                $u = null; // تغيّرت كلمة المرور → أبطل الجلسة
            }
        }
        if ($u && (int)$u['is_active'] === 1) {
            unset($u['password_hash']);
            $user = $u;
        } else {
            unset($_SESSION['uid'], $_SESSION['pwv'], $_SESSION['login_at']);
        }
    }
    return $user;
}

function login_user(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['login_at'] = time();
    $_SESSION['pwv'] = password_fingerprint((string)($u['password_hash'] ?? (string)db_val('SELECT password_hash FROM users WHERE id = ?', [(int)$u['id']])));
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    do_action('user_login', (int)$u['id']);
    // استخدام dbq لتفادي تفريغ كاش الموقع العام عند كل تسجيل دخول
    dbq('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), (int)$u['id']]);
    current_user(true);
}

function logout_user(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
        }
        session_destroy();
    }
}

/** أدوار الفريق (لها لوحة تحكم). الدور «member» عضو في الموقع العام فقط بلا لوحة. */
function is_staff_role(string $role): bool
{
    return in_array($role, ['admin', 'editor', 'reporter'], true);
}

function is_member_user(): bool
{
    $u = current_user();
    return $u !== null && !is_staff_role((string)$u['role']);
}

/** اسم لوحة الدور؛ نص فارغ للأعضاء (لا لوحة لهم). */
function panel_for_role(string $role): string
{
    if ($role === 'admin') {
        return 'admin';
    }
    return is_staff_role($role) ? 'staff' : '';
}

/** الوجهة بعد الدخول/لمن سبق دخوله: لوحة الفريق أو الصفحة الرئيسية للأعضاء. */
function home_for_user(array $u): string
{
    $p = panel_for_role((string)$u['role']);
    return $p === '' ? url('') : url($p . '/');
}

/** مسار داخلي آمن فقط (يبدأ بـ / ولا يحتوي // أو \\ أو أحرف تحكم) للعودة بعد الدخول. */
function safe_next_path(string $p): string
{
    $p = trim($p);
    if ($p === '' || $p[0] !== '/' || strpos($p, '//') === 0 || strpos($p, '\\') !== false || preg_match('/[\x00-\x1f\x7f]/', $p)) {
        return '';
    }
    return mb_substr($p, 0, 500);
}

function panel_url(string $file = ''): string
{
    return url((defined('PANEL') ? PANEL : 'admin') . '/' . ltrim($file, '/'));
}

function require_panel(string $panel): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['intended'] = (string)($_SERVER['REQUEST_URI'] ?? '');
        redirect('login.php');
    }
    if (panel_for_role($u['role']) !== $panel) {
        redirect(home_for_user($u));
    }
    return $u;
}

function require_login_json(): array
{
    $u = current_user();
    if (!$u) {
        json_out(['ok' => false, 'error' => 'يجب تسجيل الدخول أولاً.'], 401);
    }
    return $u;
}

/** واجهات الفريق فقط (الرفع ومكتبة الوسائط): الأعضاء ممنوعون. */
function require_staff_json(): array
{
    $u = require_login_json();
    if (!is_staff_role((string)$u['role'])) {
        json_out(['ok' => false, 'error' => 'ليست لديك صلاحية.'], 403);
    }
    return $u;
}

/* ---------- الصلاحيات ---------- */

function is_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

function can(string $perm, ?array $row = null): bool
{
    // للإضافات: عدّل نتيجة الصلاحية أو أضف صلاحيات جديدة بأسماء مسبوقة باسم الإضافة (مثل 'myplugin.export')
    return (bool)apply_filters('can', can_core($perm, $row), $perm, $row, current_user());
}

function can_core(string $perm, ?array $row = null): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    $role = $u['role'];
    if ($role === 'admin') {
        return true;
    }
    $own = $row !== null
        && ((int)($row['author_id'] ?? $row['uploaded_by'] ?? $row['created_by'] ?? $row['user_id'] ?? 0)) === (int)$u['id'];

    // الأعضاء (بلا لوحة): التعليق وحذف تعليقاتهم فقط
    if (!is_staff_role((string)$role)) {
        return $perm === 'comment.post' || ($perm === 'comment.delete' && $own);
    }

    switch ($perm) {
        case 'news.create':
        case 'media.upload':
        case 'video.create':
            return true;
        case 'news.edit':
            return $role === 'editor' || ($own && in_array($row['status'] ?? '', ['draft', 'pending'], true));
        case 'news.delete':
            return $role === 'editor' || ($own && ($row['status'] ?? '') === 'draft');
        case 'news.publish':
        case 'video.publish':
        case 'albums.manage':
            return $role === 'editor';
        case 'media.edit':
        case 'media.delete':
            return $role === 'editor' || $own;
        case 'video.edit':
        case 'video.delete':
            // مثل الأخبار: المراسل لا يبدّل ولا يحذف محتوى منشوراً دون مراجعة
            return $role === 'editor' || ($own && ($row['status'] ?? '') !== 'published');
        case 'news.view_all':
            return $role === 'editor';
        case 'comment.post':
            return true;
        case 'comment.moderate':
            return $role === 'editor';
        case 'comment.delete':
            return $role === 'editor' || $own;
    }
    return false;
}

/* ---------- حماية تسجيل الدخول ---------- */

function lock_key(string $k): string
{
    return mb_strlen($k) <= 60 ? $k : mb_substr($k, 0, 24) . '#' . substr(hash('sha256', $k), 0, 20);
}

function login_locked(string $username): bool
{
    $username = lock_key($username);
    $since = date('Y-m-d H:i:s', time() - 900);
    $ip = client_ip();
    $byIp = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at >= ?', [$ip, $since]);
    if ($byIp >= 20) {
        return true;
    }
    $pair = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username = ? AND created_at >= ?', [$ip, $username, $since]);
    if ($pair >= 5) {
        return true;
    }
    // حد إجمالي للحساب الواحد عبر كل العناوين: يحدّ من التخمين الموزَّع (عدة عناوين IP على نفس الحساب)
    // وكذلك من إغراق بريد واحد برسائل الاستعادة/التأكيد. العتبة مرتفعة كي لا يسهل تعطيل دخول المدير بالتخريب.
    $all = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND created_at >= ?', [$username, $since]);
    return $all >= 40;
}

function record_failed_login(string $username): void
{
    db_insert('login_attempts', ['ip' => client_ip(), 'username' => lock_key($username), 'created_at' => now()]);
    db_delete('login_attempts', 'created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
}

function clear_failed_logins(string $username): void
{
    db_delete('login_attempts', 'ip = ? AND username = ?', [client_ip(), lock_key($username)]);
}

/* ---------- سجل النشاط ---------- */

function log_activity(string $action, ?string $entity = null, ?int $entityId = null, string $details = ''): void
{
    try {
        $u = current_user();
        db_insert('activity_log', [
            'user_id'    => $u['id'] ?? null,
            'action'     => $action,
            'entity'     => $entity,
            'entity_id'  => $entityId,
            'details'    => mb_substr($details, 0, 500),
            'ip'         => client_ip(),
            'created_at' => now(),
        ]);
    } catch (Throwable $e) {
        error_log('activity log failed: ' . $e->getMessage());
    }
    // خطاف عام لكل أحداث النظام: 'activity' ثم الخاص بالحدث مثل 'activity.news.publish'
    do_action('activity', $action, $entity, $entityId, $details);
    do_action('activity.' . $action, $entity, $entityId, $details);
}

function activity_label(string $action): string
{
    $map = [
        'login' => 'تسجيل دخول', 'logout' => 'تسجيل خروج',
        'news.create' => 'إنشاء خبر', 'news.update' => 'تعديل خبر', 'news.publish' => 'نشر خبر',
        'news.unpublish' => 'إلغاء نشر خبر', 'news.submit' => 'إرسال خبر للمراجعة', 'news.return' => 'إرجاع خبر للتعديل',
        'news.archive' => 'أرشفة خبر', 'news.delete' => 'حذف خبر', 'news.feature' => 'تغيير تمييز خبر',
        'media.upload' => 'رفع صورة', 'media.update' => 'تعديل صورة', 'media.delete' => 'حذف صورة',
        'album.create' => 'إنشاء ألبوم', 'album.update' => 'تعديل ألبوم', 'album.delete' => 'حذف ألبوم',
        'video.create' => 'إضافة فيديو', 'video.update' => 'تعديل فيديو', 'video.delete' => 'حذف فيديو',
        'category.create' => 'إضافة تصنيف', 'category.update' => 'تعديل تصنيف', 'category.delete' => 'حذف تصنيف',
        'user.create' => 'إضافة مستخدم', 'user.update' => 'تعديل مستخدم', 'user.delete' => 'حذف مستخدم',
        'plugin.enable' => 'تفعيل إضافة', 'plugin.disable' => 'تعطيل إضافة', 'plugin.upload' => 'رفع إضافة', 'plugin.remove' => 'حذف إضافة', 'plugin.placement' => 'تغيير مواضع الإضافات', 'system.update' => 'تحديث النظام',
        'profile.update' => 'تحديث الملف الشخصي', 'settings.update' => 'تحديث الإعدادات', 'demo.delete' => 'حذف المحتوى التجريبي', 'db.backup' => 'تنزيل نسخة قاعدة البيانات',
        'member.register' => 'تسجيل عضو جديد', 'member.verify' => 'تأكيد بريد عضو',
        'comment.create' => 'إضافة تعليق', 'comment.approve' => 'قبول تعليق', 'comment.reject' => 'رفض تعليق', 'comment.delete' => 'حذف تعليق',
    ];
    $map = apply_filters('activity_labels', $map);
    return $map[$action] ?? $action;
}