<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/license.php
 *  Description : التحقق من ترخيص النطاق والمنتج عبر خادم مركزي وتوقيع Ed25519
 *  Version     : 2.0.9 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/* ============================================================
 *  ترميز Base64URL وتطبيع النطاق ومعرّف المنتج
 * ============================================================ */

function license_product_id(): string
{
    return defined('APP_PRODUCT_ID') ? strtolower((string)APP_PRODUCT_ID) : 'news-portal';
}

function license_b64u_encode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function license_b64u_decode(string $str): ?string
{
    $str = trim($str);
    if ($str === '') {
        return null;
    }
    $pad = (4 - (strlen($str) % 4)) % 4;
    $out = base64_decode(strtr($str, '-_', '+/') . str_repeat('=', $pad), true);
    return $out === false ? null : $out;
}

/**
 * تطبيع اسم النطاق: إزالة المنفذ و www. وتحويله لأحرف صغيرة.
 */
function license_normalize_domain(string $host): string
{
    $host = strtolower(trim($host));
    if ($host === '') {
        return '';
    }
    if (str_contains($host, '://')) {
        $parsed = parse_url($host, PHP_URL_HOST);
        $host = is_string($parsed) ? strtolower($parsed) : '';
    }
    $host = (string)preg_replace('/:\d+$/', '', $host);
    $host = rtrim($host, '.');
    if (str_starts_with($host, 'www.')) {
        $host = substr($host, 4);
    }
    return $host;
}

function license_current_domain(): string
{
    $raw = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? ''));
    return license_normalize_domain($raw);
}

function license_server_ip(): string
{
    $ip = (string)($_SERVER['SERVER_ADDR'] ?? '');
    if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
    }
    $host = license_current_domain();
    if ($host !== '') {
        $resolved = @gethostbyname($host);
        if ($resolved !== $host && filter_var($resolved, FILTER_VALIDATE_IP)) {
            return $resolved;
        }
    }
    return '';
}

function license_endpoint(): string
{
    $custom = trim((string)cfg('license_api_url', ''));
    if ($custom !== '' && preg_match('~^https?://~i', $custom)) {
        return $custom;
    }
    return defined('APP_LICENSE_API') ? (string)APP_LICENSE_API : 'https://api.alrase.site/license/verify';
}

function license_pubkey_bytes(): ?string
{
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        return null;
    }
    $pubStr = trim((string)cfg('license_pubkey', ''));
    if ($pubStr === '' && defined('APP_LICENSE_PUBKEY')) {
        $pubStr = trim((string)APP_LICENSE_PUBKEY);
    }
    if ($pubStr === '') {
        return null;
    }
    if (preg_match('/^[0-9a-fA-F]{64}$/', $pubStr)) {
        return hex2bin($pubStr) ?: null;
    }
    $raw = base64_decode($pubStr, true);
    if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        return $raw;
    }
    return null;
}

/* ============================================================
 *  التحقق المحلي من الرمز الموقّع (بدون شبكة)
 * ============================================================ */

/**
 * يفك التوكن ويتحقق من التوقيع الرقمي Ed25519 وتطابق معرّف المنتج.
 */
function license_parse_token(string $token): ?array
{
    $token = trim($token);
    if ($token === '' || substr_count($token, '.') !== 1) {
        return null;
    }
    $pub = license_pubkey_bytes();
    if ($pub === null) {
        return null;
    }
    [$payloadB64, $sigB64] = explode('.', $token, 2);
    $sig = license_b64u_decode($sigB64);
    $payloadRaw = license_b64u_decode($payloadB64);
    if ($sig === null || $payloadRaw === null || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
        return null;
    }
    if (!sodium_crypto_sign_verify_detached($sig, $payloadB64, $pub)) {
        return null;
    }
    $data = json_decode($payloadRaw, true);
    if (!is_array($data) || empty($data['domain']) || empty($data['expires_at'])) {
        return null;
    }
    if (strtolower((string)($data['product'] ?? '')) !== license_product_id()) {
        return null;
    }
    return $data;
}

function license_domain_matches_payload(array $payload, string $curDomain): bool
{
    $cur = license_normalize_domain($curDomain);
    $lic = license_normalize_domain((string)($payload['domain'] ?? ''));
    if ($cur === '' || $lic === '') {
        return false;
    }
    if (hash_equals($lic, $cur)) {
        return true;
    }
    if (!empty($payload['allow_subdomains'])) {
        $reg = license_normalize_domain((string)($payload['registered_domain'] ?? $lic));
        if ($reg !== '' && substr_count($reg, '.') >= 1 && (hash_equals($reg, $cur) || str_ends_with($cur, '.' . $reg))) {
            return true;
        }
    }
    return false;
}

/**
 * يقيّم حالة الترخيص الحالية محلياً دون اتصال بالشبكة.
 * @return array{state:string,reason:string,payload:?array,needs_refresh:bool}
 */
function license_local_status(): array
{
    if (license_pubkey_bytes() === null) {
        return [
            'state'         => 'invalid',
            'reason'        => 'المفتاح العام للترخيص أو إضافة sodium غير متوفرة على الخادم.',
            'payload'       => null,
            'needs_refresh' => false,
        ];
    }

    $token = (string)setting('license_token', '');
    if ($token === '') {
        return [
            'state'         => 'invalid',
            'reason'        => 'لم يتم تفعيل ترخيص لهذا الموقع بعد.',
            'payload'       => null,
            'needs_refresh' => false,
        ];
    }

    $payload = license_parse_token($token);
    if ($payload === null) {
        return [
            'state'         => 'invalid',
            'reason'        => 'رمز الترخيص المحلي غير صالح أو يخص منتجاً آخر.',
            'payload'       => null,
            'needs_refresh' => false,
        ];
    }

    $curDomain = license_current_domain();
    if (!license_domain_matches_payload($payload, $curDomain)) {
        $regDomain = license_normalize_domain((string)($payload['registered_domain'] ?? $payload['domain']));
        return [
            'state'         => 'invalid',
            'reason'        => "هذا الترخيص مخصص للنطاق ({$regDomain}) ولا يعمل على النطاق الحالي ({$curDomain}).",
            'payload'       => $payload,
            'needs_refresh' => false,
        ];
    }

    $now = time();
    $issuedAt = (int)($payload['issued_at'] ?? 0);
    $refreshAfter = (int)($payload['refresh_after'] ?? ($issuedAt + 3 * 86400));
    $expiresAt = (int)$payload['expires_at'];
    $graceUntil = (int)($payload['grace_until'] ?? ($expiresAt + 3 * 86400));

    if ($issuedAt > $now + 86400) {
        return [
            'state'         => 'invalid',
            'reason'        => 'توقيت الخادم غير مضبوط بشكل صحيح.',
            'payload'       => $payload,
            'needs_refresh' => true,
        ];
    }

    if ($now <= $expiresAt) {
        return [
            'state'         => 'valid',
            'reason'        => '',
            'payload'       => $payload,
            'needs_refresh' => $now >= $refreshAfter,
        ];
    }

    if ($now <= $graceUntil) {
        return [
            'state'         => 'grace',
            'reason'        => 'انتهت مدة رمز التحقق المحلي وجارٍ التجديد من خادم الترخيص.',
            'payload'       => $payload,
            'needs_refresh' => true,
        ];
    }

    return [
        'state'         => 'invalid',
        'reason'        => 'انتهت صلاحية رمز الترخيص ولم يتمكن النظام من تجديده عبر خادم التراخيص.',
        'payload'       => $payload,
        'needs_refresh' => true,
    ];
}

/* ============================================================
 *  التواصل مع خادم الترخيص المركزي
 * ============================================================ */

/**
 * يتصل بخادم الترخيص للتحقق من المنتج والمفتاح والنطاق واستلام رمز تفعيل موقّع.
 * @return array{ok:bool,token?:string,payload?:array,error?:string,hard_fail?:bool}
 */
function license_request_server(string $key, ?string $domain = null, int $timeout = 8): array
{
    $key = trim($key);
    if ($key === '') {
        return ['ok' => false, 'error' => 'مفتاح الترخيص مطلوب.', 'hard_fail' => false];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'إضافة cURL غير مفعّلة على السيرفر.', 'hard_fail' => false];
    }
    $domain = license_normalize_domain($domain ?? license_current_domain());
    if ($domain === '') {
        return ['ok' => false, 'error' => 'تعذّر تحديد نطاق الموقع الحالي.', 'hard_fail' => false];
    }

    $body = json_encode([
        'product'     => license_product_id(),
        'license_key' => $key,
        'domain'      => $domain,
        'raw_host'    => (string)($_SERVER['HTTP_HOST'] ?? $domain),
        'server_ip'   => license_server_ip(),
        'app_version' => defined('APP_VERSION') ? APP_VERSION : '2.0.9',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init(license_endpoint());
    $opts = [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'NewsPortal-License/' . (defined('APP_VERSION') ? APP_VERSION : '2.0.9'),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
    ];
    if (defined('CURLPROTO_HTTPS') && !defined('APP_TESTING')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($res === false) {
        return ['ok' => false, 'error' => 'تعذّر الاتصال بخادم الترخيص: ' . ($err ?: 'خطأ شبكة'), 'hard_fail' => false];
    }

    $json = json_decode((string)$res, true);
    if (!is_array($json)) {
        return ['ok' => false, 'error' => "استجابة غير صالحة من خادم الترخيص (HTTP {$code}).", 'hard_fail' => false];
    }

    if (empty($json['ok']) || empty($json['token'])) {
        $hard = !empty($json['revoke']) || in_array($code, [401, 403, 404, 422], true);
        return [
            'ok'        => false,
            'error'     => (string)($json['error'] ?? 'رفض خادم الترخيص التحقق من المفتاح.'),
            'hard_fail' => $hard,
        ];
    }

    $token = (string)$json['token'];
    $payload = license_parse_token($token);
    if ($payload === null) {
        return ['ok' => false, 'error' => 'توقيع رمز التفعيل المستلم غير صالح أو يخص منتجاً آخر.', 'hard_fail' => false];
    }
    if (!license_domain_matches_payload($payload, $domain)) {
        return ['ok' => false, 'error' => 'النطاق في رمز التفعيل لا يطابق النطاق المطلوب.', 'hard_fail' => true];
    }

    return ['ok' => true, 'token' => $token, 'payload' => $payload];
}

/**
 * تفعيل مفتاح ترخيص جديد وحفظه في قاعدة البيانات.
 * @return array{ok:bool,error?:string,payload?:array}
 */
function license_activate(string $key): array
{
    $key = trim($key);
    $res = license_request_server($key, null, 10);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => (string)$res['error']];
    }
    set_settings([
        'license_key'          => $key,
        'license_token'        => (string)$res['token'],
        'license_last_checked' => (string)time(),
        'license_last_error'   => '',
    ]);
    return ['ok' => true, 'payload' => $res['payload']];
}

/**
 * تجديد صامت للترخيص (يُستعمل تلقائياً عند حلول موعد التجديد أو من لوحة المدير).
 */
function license_refresh(bool $force = false): array
{
    $key = trim((string)setting('license_key', ''));
    if ($key === '') {
        return ['ok' => false, 'error' => 'لا يوجد مفتاح ترخيص محفوظ.'];
    }
    $lastAttempt = (int)setting('license_last_attempt', '0');
    if (!$force && (time() - $lastAttempt) < 900) {
        return ['ok' => false, 'error' => 'بانتظار مهلة إعادة المحاولة.'];
    }
    set_setting('license_last_attempt', (string)time());

    $res = license_request_server($key, null, $force ? 10 : 4);
    if ($res['ok']) {
        set_settings([
            'license_token'        => (string)$res['token'],
            'license_last_checked' => (string)time(),
            'license_last_error'   => '',
        ]);
        return ['ok' => true, 'payload' => $res['payload']];
    }

    if (!empty($res['hard_fail'])) {
        set_settings([
            'license_token'      => '',
            'license_last_error' => (string)$res['error'],
        ]);
    } else {
        set_setting('license_last_error', (string)$res['error']);
    }
    return ['ok' => false, 'error' => (string)$res['error']];
}

function license_mask_key(string $key): string
{
    $key = trim($key);
    if (strlen($key) <= 10) {
        return str_repeat('•', strlen($key));
    }
    return substr($key, 0, 6) . str_repeat('•', max(4, strlen($key) - 10)) . substr($key, -4);
}

/* ============================================================
 *  معلومات الخطة والمزايا (للتحكم الاختياري بالميزات حسب الباقة)
 * ============================================================ */

function license_plan(): string
{
    $st = $GLOBALS['__license_status'] ?? license_local_status();
    return (string)($st['payload']['plan'] ?? 'standard');
}

function license_has_feature(string $feature): bool
{
    $st = $GLOBALS['__license_status'] ?? license_local_status();
    $features = (array)($st['payload']['features'] ?? []);
    return in_array($feature, $features, true);
}

/* ============================================================
 *  حارس الترخيص عند إقلاع النظام (bootstrap.php)
 * ============================================================ */

function license_guard(): void
{
    if (PHP_SAPI === 'cli' || defined('APP_INSTALLING') || defined('APP_TESTING')) {
        return;
    }
    if (cfg('db') === null || !is_file(APP_ROOT . '/includes/config.php')) {
        return;
    }

    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $isPanelLic = defined('PANEL') && PANEL === 'admin' && $script === 'license.php';
    $allowedRoot = !defined('PANEL') && in_array($script, ['license.php', 'login.php', 'logout.php', 'forgot.php', 'reset.php', 'favicon.svg'], true);
    if ($allowedRoot || $isPanelLic) {
        return;
    }

    $st = license_local_status();

    if ($st['needs_refresh'] && trim((string)setting('license_key', '')) !== '') {
        if ($st['state'] !== 'valid' || defined('PANEL')) {
            $ref = license_refresh(false);
            if ($ref['ok']) {
                $st = license_local_status();
            }
        }
    }

    if ($st['state'] === 'valid' || $st['state'] === 'grace') {
        $GLOBALS['__license_status'] = $st;
        return;
    }

    $isJson = defined('JSON_REQUEST')
        || str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/api/')
        || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    if ($isJson) {
        json_out(['ok' => false, 'error' => 'ترخيص الموقع غير فعّال: ' . $st['reason']], 403);
    }

    $u = function_exists('current_user') ? current_user() : null;
    if ($u && ($u['role'] ?? '') === 'admin') {
        redirect(url('license.php'));
    }

    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $site = e((string)setting('site_name', 'الموقع'));
    $reason = e((string)$st['reason']);
    $licUrl = e(url('license.php'));
    echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>الترخيص غير فعّال | ' . $site . '</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f2f6f4;color:#0d1f16;font-family:Tahoma,sans-serif;text-align:center}'
        . '.box{max-width:480px;background:#fff;padding:34px 28px;border-radius:18px;box-shadow:0 16px 40px rgba(1,29,16,.1);border-top:4px solid #c8a24a}'
        . 'h1{margin:0 0 10px;font-size:22px;color:#01321c}p{margin:0 0 20px;color:#475c51;line-height:1.8;font-size:15px}'
        . 'a{display:inline-block;padding:11px 24px;border-radius:11px;background:#006838;color:#fff;text-decoration:none;font-weight:700}</style>'
        . '</head><body><div class="box"><h1>الموقع بانتظار تفعيل الترخيص</h1><p>' . $reason . '</p>'
        . '<a href="' . $licUrl . '">تفعيل الترخيص (للمدير)</a></div></body></html>';
    exit;
}