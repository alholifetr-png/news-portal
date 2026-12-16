<?php
declare(strict_types=1);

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
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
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
        $u = db_row('SELECT id, name, username, email, role, is_active, last_login_at FROM users WHERE id = ?', [$id]);
        if ($u && (int)$u['is_active'] === 1) {
            $user = $u;
        } else {
            unset($_SESSION['uid']);
        }
    }
    return $user;
}

function login_user(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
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

function panel_for_role(string $role): string
{
    return $role === 'admin' ? 'admin' : 'staff';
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
        redirect(panel_for_role($u['role']) . '/');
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

/* ---------- الصلاحيات ---------- */

function is_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

function can(string $perm, ?array $row = null): bool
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
        && ((int)($row['author_id'] ?? $row['uploaded_by'] ?? $row['created_by'] ?? 0)) === (int)$u['id'];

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
        case 'video.edit':
        case 'video.delete':
            return $role === 'editor' || $own;
        case 'news.view_all':
            return $role === 'editor';
    }
    return false;
}

/* ---------- حماية تسجيل الدخول ---------- */

function login_locked(string $username): bool
{
    $since = date('Y-m-d H:i:s', time() - 900);
    $ip = client_ip();
    $byIp = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at >= ?', [$ip, $since]);
    if ($byIp >= 20) {
        return true;
    }
    $pair = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username = ? AND created_at >= ?', [$ip, $username, $since]);
    return $pair >= 5;
}

function record_failed_login(string $username): void
{
    db_insert('login_attempts', ['ip' => client_ip(), 'username' => mb_substr($username, 0, 60), 'created_at' => now()]);
    db_delete('login_attempts', 'created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
}

function clear_failed_logins(string $username): void
{
    db_delete('login_attempts', 'ip = ? AND username = ?', [client_ip(), mb_substr($username, 0, 60)]);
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
        'profile.update' => 'تحديث الملف الشخصي', 'settings.update' => 'تحديث الإعدادات', 'demo.delete' => 'حذف المحتوى التجريبي',
    ];
    return $map[$action] ?? $action;
}