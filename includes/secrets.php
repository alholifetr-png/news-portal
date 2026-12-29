<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/secrets.php
 *  Description : تشفير الإعدادات السرية
 *  Version     : 2.2.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/**
 * تشفير الإعدادات السرية في قاعدة البيانات (AES-256-GCM).
 * المفتاح: 'app_key' في config.php (32 محرفاً على الأقل) إن وُجد، وإلا يُولَّد في includes/secret.key.php.
 * ملف المفتاح لا يدخل النسخ الاحتياطية ولا يمسّه المحدّث.
 */
const SECRET_PREFIX = 'enc:v1:';

function secret_setting_keys(): array
{
    return ['smtp_pass', 'ai_api_key', 'ai_openai_key', 'ai_gemini_key', 'ai_groq_key', 'r2_secret_key', 'google_client_secret', 'github_token'];
}

function secret_key_file(): string
{
    return APP_ROOT . '/includes/secret.key.php';
}

/** مفتاح التشفير الثنائي، أو null إن تعذّر. لا يُنشأ ملف جديد إلا عند طلب التشفير. */
function secret_key(bool $create = false): ?string
{
    $cfg = (string)cfg('app_key', '');
    if (strlen($cfg) >= 32) {
        return hash('sha256', $cfg, true);
    }
    $file = secret_key_file();
    if (!is_file($file) && $create) {
        $fh = @fopen($file, 'x'); // يفشل إن سبقنا طلب آخر، فلا يُستبدل مفتاح موجود
        if ($fh) {
            $data = "<?php\nreturn '" . bin2hex(random_bytes(32)) . "';\n";
            $ok = fwrite($fh, $data) === strlen($data);
            fclose($fh);
            if (!$ok) {
                @unlink($file);
            } else {
                @chmod($file, 0640);
            }
        }
    }
    $hex = is_file($file) ? (include $file) : null;
    return is_string($hex) && preg_match('/^[0-9a-f]{64}$/', $hex) ? hex2bin($hex) : null;
}

function secret_is_encrypted(string $value): bool
{
    return strncmp($value, SECRET_PREFIX, strlen(SECRET_PREFIX)) === 0;
}

/** يعيد النص كما هو إن تعذّر التشفير (تظهره صفحة التدقيق كفشل). */
function secret_encrypt(string $name, string $plain): string
{
    if ($plain === '' || secret_is_encrypted($plain) || !function_exists('openssl_encrypt') || ($key = secret_key(true)) === null) {
        return $plain;
    }
    $iv  = random_bytes(12);
    $tag = '';
    $ct  = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $name, 16);
    return $ct === false ? $plain : SECRET_PREFIX . base64_encode($iv . $tag . $ct);
}

/** يحفظ سر TOTP مشفراً، ويبقيه صريحاً إن لم يتسع العمود (فشلت ترقية القاعدة) حتى لا يُبتر. */
function totp_secret_store(int $userId, string $plain): void
{
    $enc = secret_encrypt('totp:' . $userId, $plain);
    try {
        db_update('users', ['totp_secret' => $enc], 'id = ?', [$userId]);
        if ((string)db_val('SELECT totp_secret FROM users WHERE id = ?', [$userId]) === $enc) {
            return;
        }
    } catch (PDOException $e) {
        error_log('[Secrets] totp_secret: ' . $e->getMessage());
    }
    db_update('users', ['totp_secret' => $plain], 'id = ?', [$userId]);
}

function totp_secret_read(int $userId, ?string $stored): string
{
    return secret_decrypt('totp:' . $userId, (string)$stored);
}

/** القيم غير المشفرة (القديمة) تمرّ كما هي. عند تعذّر الفك تعود سلسلة فارغة. */
function secret_decrypt(string $name, string $value): string
{
    if (!secret_is_encrypted($value)) {
        return $value;
    }
    $raw = base64_decode(substr($value, strlen(SECRET_PREFIX)), true);
    $key = secret_key();
    if ($raw === false || strlen($raw) < 29 || $key === null || !function_exists('openssl_decrypt')) {
        return '';
    }
    $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $name);
    return $pt === false ? '' : $pt;
}
