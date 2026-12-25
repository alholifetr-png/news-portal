<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/google.php
 *  Description : تسجيل الدخول/التسجيل بحساب جوجل (OAuth 2.0)
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/** مفعّل ومضبوط بالكامل (المعرّف والسر ورابط الموقع)؟ */
function google_enabled(): bool
{
    return setting('google_login', '0') === '1'
        && trim((string)setting('google_client_id', '')) !== ''
        && trim((string)setting('google_client_secret', '')) !== ''
        && trusted_origin() !== null;
}

/** عنوان إعادة التوجيه الذي يُسجَّل في Google Cloud Console (من «رابط الموقع» المضبوط لا من Host). */
function google_redirect_uri(): ?string
{
    $o = trusted_origin();
    return $o === null ? null : $o . url('google.php');
}

function google_auth_url(string $state): string
{
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => trim((string)setting('google_client_id')),
        'redirect_uri' => google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'prompt' => 'select_account',
    ], '', '&', PHP_QUERY_RFC3986);
}

/** زر «المتابعة عبر جوجل» (فارغ إن لم تُفعَّل الميزة). */
function google_button(string $next = '', string $label = 'المتابعة عبر جوجل'): string
{
    if (!google_enabled()) {
        return '';
    }
    $href = url('google.php?go=1' . ($next !== '' ? '&next=' . rawurlencode($next) : ''));
    return '<div class="g-or"><span>أو</span></div><a class="g-btn" href="' . e($href) . '" rel="nofollow">'
        . '<svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.6 5.9c4.4-4.1 7-10.1 7-17.6z"/><path fill="#FBBC05" d="M10.5 28.7c-.5-1.4-.8-3-.8-4.7s.3-3.2.8-4.7l-7.9-6.1C.9 16.4 0 20.1 0 24s.9 7.6 2.6 10.8l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.6-5.9c-2.1 1.4-4.9 2.3-8.3 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg>'
        . '<span>' . e($label) . '</span></a>';
}

function google_http_post(string $url, array $fields): ?array
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $j = is_string($res) ? json_decode($res, true) : null;
    return is_array($j) ? $j : null;
}

/**
 * يبادل رمز التفويض ويتحقق من هوية جوجل. يعيد [profile|null, خطأ].
 * profile: sub, email, name. يُقبل فقط بريد مؤكَّد من جوجل وجمهور (aud) مطابق لمعرّف العميل.
 */
function google_fetch_profile(string $code): array
{
    $tok = google_http_post('https://oauth2.googleapis.com/token', [
        'code' => $code,
        'client_id' => trim((string)setting('google_client_id')),
        'client_secret' => trim((string)setting('google_client_secret')),
        'redirect_uri' => (string)google_redirect_uri(),
        'grant_type' => 'authorization_code',
    ]);
    if (!$tok || empty($tok['id_token'])) {
        return [null, 'تعذّر التحقق من حساب جوجل. حاول مرة أخرى.'];
    }
    // الرمز وصلنا مباشرة من نقطة جوجل عبر TLS، فيكفي فك حمولته والتحقق من الحقول
    $parts = explode('.', (string)$tok['id_token']);
    $p = count($parts) === 3 ? json_decode((string)base64_decode(strtr($parts[1], '-_', '+/')), true) : null;
    if (!is_array($p)) {
        return [null, 'استجابة غير صالحة من جوجل.'];
    }
    $iss = (string)($p['iss'] ?? '');
    $ok = in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)
        && hash_equals(trim((string)setting('google_client_id')), (string)($p['aud'] ?? ''))
        && (int)($p['exp'] ?? 0) > time()
        && !empty($p['sub']) && !empty($p['email'])
        && filter_var($p['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
        && filter_var((string)$p['email'], FILTER_VALIDATE_EMAIL);
    if (!$ok) {
        return [null, 'تعذّر التحقق من بريد حساب جوجل (يجب أن يكون مؤكَّداً).'];
    }
    return [['sub' => (string)$p['sub'], 'email' => strtolower((string)$p['email']), 'name' => trim((string)($p['name'] ?? ''))], ''];
}
