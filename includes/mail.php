<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/mail.php
 *  Description : إرسال البريد (SMTP/mail)
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ============================================================
 *  إرسال البريد (SMTP مباشر أو mail() كبديل) + رموز الدخول (OTP)
 * ============================================================ */

function mail_clean_header(string $s): string
{
    return trim((string)preg_replace('/[\r\n]+/', ' ', $s));
}

function mail_from_address(): string
{
    $from = trim((string)setting('mail_from', ''));
    if (filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return $from;
    }
    $host = (string)preg_replace('/[^A-Za-z0-9.\-]/', '', (string)parse_url(site_origin(), PHP_URL_HOST));
    return 'no-reply@' . ($host !== '' ? $host : 'localhost');
}

/** يرسل رسالة نصية. يعيد true عند النجاح. */
function send_site_email(string $to, string $subject, string $body, ?string $html = null, array $extra = []): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $site = mail_clean_header((string)setting('site_name', 'Site'));
    $from = mail_from_address();
    $encSubject = '=?UTF-8?B?' . base64_encode(mail_clean_header($subject)) . '?=';
    $encFrom = '=?UTF-8?B?' . base64_encode($site) . '?= <' . $from . '>';
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'From: ' . $encFrom,
        'Date: ' . date('r'),
    ];
    $payload = chunk_split(base64_encode($body));
    if ($html !== null) {
        // رسالة بنسختين: نص عادي + HTML
        $bd = 'np' . bin2hex(random_bytes(12));
        $headers = array_values(array_filter($headers, fn($h) => stripos($h, 'Content-') !== 0));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $bd . '"';
        $part = fn(string $type, string $text) => "--{$bd}\r\nContent-Type: {$type}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
        $payload = $part('text/plain', $body) . $part('text/html', $html) . "--{$bd}--\r\n";
    }
    foreach ($extra as $h) {
        $headers[] = mail_clean_header($h);
    }

    $host = trim((string)setting('smtp_host', ''));
    if ($host !== '') {
        return smtp_send($host, (int)setting('smtp_port', '587'), (string)setting('smtp_user', ''), (string)setting('smtp_pass', ''), $from, $to, $encSubject, $headers, $payload);
    }
    return @mail($to, $encSubject, $payload, implode("\r\n", $headers));
}

function smtp_send(string $host, int $port, string $user, string $pass, string $from, string $to, string $subject, array $headers, string $payload): bool
{
    $implicit = $port === 465;
    // تحقق صريح من شهادة خادم SMTP واسمه (يمنع الاعتراض/MITM على بيانات الدخول والرموز)
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true, 'allow_self_signed' => false]]);
    $fp = @stream_socket_client(($implicit ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        error_log("SMTP connect failed: {$errstr}");
        return false;
    }
    stream_set_timeout($fp, 12);
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 515)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $out;
    };
    $cmd = function (string $c, string $expect) use ($fp, $read): bool {
        fwrite($fp, $c . "\r\n");
        return strpos($read(), $expect) === 0;
    };
    try {
        if (strpos($read(), '220') !== 0) {
            return false;
        }
        $ehlo = 'localhost';
        if (!$cmd('EHLO ' . $ehlo, '250')) {
            return false;
        }
        if (!$implicit) {
            if (!$cmd('STARTTLS', '220') || !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                return false;
            }
            if (!$cmd('EHLO ' . $ehlo, '250')) {
                return false;
            }
        }
        if ($user !== '') {
            if (!$cmd('AUTH LOGIN', '334') || !$cmd(base64_encode($user), '334') || !$cmd(base64_encode($pass), '235')) {
                return false;
            }
        }
        if (!$cmd('MAIL FROM:<' . $from . '>', '250') || !$cmd('RCPT TO:<' . $to . '>', '250') || !$cmd('DATA', '354')) {
            return false;
        }
        $msg = implode("\r\n", $headers) . "\r\nTo: <{$to}>\r\nSubject: {$subject}\r\n\r\n" . $payload;
        $msg = (string)preg_replace('/^\./m', '..', $msg);
        fwrite($fp, $msg . "\r\n.\r\n");
        $ok = strpos($read(), '250') === 0;
        @fwrite($fp, "QUIT\r\n");
        return $ok;
    } finally {
        @fclose($fp);
    }
}

/* ---------- رموز الدخول (التحقق بخطوتين) ---------- */

function login_mode(): string
{
    $m = (string)setting('login_mode', 'password');
    return in_array($m, ['otp_2fa', 'totp_2fa'], true) ? $m : 'password';
}

/** ينشئ رمزاً من 6 أرقام ويرسله للمستخدم. */
function issue_login_code(array $user): bool
{
    db_delete('login_codes', 'user_id = ? OR expires_at < ?', [(int)$user['id'], now()]);
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db_insert('login_codes', [
        'user_id' => (int)$user['id'],
        'code_hash' => hash('sha256', $code . '|' . (int)$user['id']),
        'attempts' => 0,
        'expires_at' => date('Y-m-d H:i:s', time() + 600),
        'created_at' => now(),
    ]);
    $site = (string)setting('site_name');
    return send_site_email(
        (string)$user['email'],
        'رمز الدخول - ' . $site,
        "مرحباً {$user['name']},\n\nرمز الدخول الخاص بك إلى لوحة {$site}:\n\n{$code}\n\nصالح لمدة 10 دقائق. إذا لم تحاول تسجيل الدخول فتجاهل هذه الرسالة وغيّر كلمة مرورك.\n"
    );
}

/** يتحقق من الرمز: يعيد true عند الصحة، ويحسب المحاولات. */
function verify_login_code(int $userId, string $code): bool
{
    $row = db_row('SELECT * FROM login_codes WHERE user_id = ? AND expires_at >= ? ORDER BY id DESC LIMIT 1', [$userId, now()]);
    if (!$row || (int)$row['attempts'] >= 5) {
        return false;
    }
    // نحجز المحاولة أولاً بعملية ذرّية حتى لا تتجاوز الطلبات المتزامنة حدّ المحاولات
    $claimed = dbq('UPDATE login_codes SET attempts = attempts + 1 WHERE id = ? AND attempts < 5', [(int)$row['id']])->rowCount();
    if ($claimed !== 1) {
        return false;
    }
    if (hash_equals((string)$row['code_hash'], hash('sha256', $code . '|' . $userId))) {
        db_delete('login_codes', 'user_id = ?', [$userId]);
        return true;
    }
    return false;
}
