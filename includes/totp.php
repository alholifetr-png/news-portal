<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/totp.php
 *  Description : المصادقة الثنائية TOTP (تطبيق المصادقة)
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/** توليد سر Base32 عشوائي (160 بت). */
function totp_generate_secret(int $bytes = 20): string
{
    return totp_base32_encode(random_bytes($bytes));
}

function totp_base32_encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0');
        }
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function totp_base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32) ?? '');
    $bits = '';
    for ($i = 0, $n = strlen($b32); $i < $n; $i++) {
        $v = strpos($alphabet, $b32[$i]);
        if ($v === false) {
            continue;
        }
        $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) === 8) {
            $out .= chr(bindec($chunk));
        }
    }
    return $out;
}

/** رمز TOTP لخطوة زمنية (افتراضي 30 ثانية، 6 أرقام). */
function totp_code(string $secret, ?int $time = null, int $period = 30, int $digits = 6): string
{
    $time = $time ?? time();
    $counter = intdiv($time, $period);
    $bin = totp_base32_decode($secret);
    $msg = pack('N*', 0, $counter); // 8 بايت big-endian
    $hash = hash_hmac('sha1', $msg, $bin, true);
    $offset = ord($hash[19]) & 0x0f;
    $val = (
        ((ord($hash[$offset]) & 0x7f) << 24) |
        ((ord($hash[$offset + 1]) & 0xff) << 16) |
        ((ord($hash[$offset + 2]) & 0xff) << 8) |
        (ord($hash[$offset + 3]) & 0xff)
    );
    $mod = 10 ** $digits;
    return str_pad((string)($val % $mod), $digits, '0', STR_PAD_LEFT);
}

/** التحقق مع نافذة ±1 خطوة لتقليل أخطاء الساعة. */
function totp_verify(string $secret, string $code, int $window = 1, int $period = 30): bool
{
    $code = preg_replace('/\D/', '', $code) ?? '';
    if (strlen($code) !== 6 || $secret === '') {
        return false;
    }
    $now = time();
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(totp_code($secret, $now + ($i * $period), $period), $code)) {
            return true;
        }
    }
    return false;
}

/** يتحقق من الرمز ويستهلكه: الرمز المقبول لا يُقبل مرة ثانية للمستخدم نفسه خلال مدة صلاحيته. */
function totp_consume(int $userId, string $secret, string $code): bool
{
    if (!totp_verify($secret, $code)) {
        return false;
    }
    $mark = hash('sha256', 'totp|' . $code . '|' . $userId);
    if (function_exists('rate_limit_hit') && !rate_limit_hit('totp_used', $mark, 1, 120)) {
        return false;
    }
    db_delete('login_codes', 'expires_at < ?', [now()]);
    if (db_val('SELECT COUNT(*) FROM login_codes WHERE user_id = ? AND code_hash = ?', [$userId, $mark])) {
        return false;
    }
    db_insert('login_codes', [
        'user_id' => $userId, 'code_hash' => $mark, 'attempts' => 5,
        'expires_at' => date('Y-m-d H:i:s', time() + 120), 'created_at' => now(),
    ]);
    return true;
}

/** رابط otpauth لتطبيقي Google Authenticator / Authy. */
function totp_otpauth_uri(string $secret, string $account, string $issuer): string
{
    $label = rawurlencode($issuer . ':' . $account);
    $q = http_build_query([
        'secret' => $secret,
        'issuer' => $issuer,
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);
    return 'otpauth://totp/' . $label . '?' . $q;
}

function user_totp_enabled(array $user): bool
{
    return !empty($user['totp_enabled']) && !empty($user['totp_secret']);
}

/** هل يجب طلب خطوة ثانية بعد كلمة المرور؟ */
function login_requires_second_factor(array $user): bool
{
    $mode = login_mode();
    if ($mode === 'totp_2fa' && is_staff_role((string)$user['role'])) {
        // إن لم يُفعّل المستخدم TOTP بعد، لا نمنع الدخول (يُطلب التفعيل من الملف الشخصي)
        return user_totp_enabled($user);
    }
    if ($mode === 'otp_2fa' && is_staff_role((string)$user['role'])) {
        return true;
    }
    // وضع password: TOTP اختياري إن فعّله المستخدم لنفسه
    return user_totp_enabled($user);
}
