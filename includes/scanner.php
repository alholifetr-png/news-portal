<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/scanner.php
 *  Description : فحص أمني ومضاد فيروسات وبرامج خبيثة للصور والفيديو والصوتيات
 *  Version     : 2.3.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/**
 * نقطة الفحص الموحدة لكل الملفات المرفوعة (صور / فيديو / صوتيات).
 * تجمع بين:
 *  1) التحقق من اسم الملف ومنع الامتدادات المزدوجة الخطرة.
 *  2) مطابقة البصمة الثنائية الفعلية (Magic Bytes) للحاوية مع نوع MIME.
 *  3) فحص تدفقي لكامل الملف ضد البرمجيات التنفيذية وحقن PHP/JS وملفات Polyglot.
 *  4) فحص ClamAV (عبر socket/TCP INSTREAM أو CLI) عند تفعيله من الإعدادات.
 */
function scan_uploaded_media(string $filePath, string $kind, string $mime, string $originalName = ''): void
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        throw new RuntimeException('تعذّر قراءة الملف المرفوع للفحص الأمني.');
    }
    $size = (int)@filesize($filePath);
    if ($size <= 0) {
        throw new RuntimeException('الملف المرفوع فارغ.');
    }

    if ($originalName !== '') {
        media_assert_safe_filename($originalName);
    }

    if (setting('av_deep_scan', '1') !== '0') {
        media_assert_magic_bytes($filePath, $kind, $mime);
        media_scan_payload_stream($filePath, $kind);
    }

    if (media_clamav_enabled()) {
        media_scan_clamav($filePath, $kind, $originalName);
    }
}

/** منع الحروف الصفرية والامتدادات المزدوجة الخطرة في اسم الملف الأصلي. */
function media_assert_safe_filename(string $name): void
{
    if (strpos($name, "\0") !== false) {
        media_log_threat('filename', 'اسم ملف يحتوي بايتاً صفرياً', $name);
        throw new RuntimeException('اسم الملف غير صالح.');
    }
    $base = strtolower(basename(str_replace('\\', '/', $name)));
    $parts = explode('.', $base);
    if (count($parts) > 2) {
        array_pop($parts); // الامتداد النهائي مفحوص مسبقاً
        $danger = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'exe', 'dll', 'so', 'sh', 'bat', 'cmd', 'vbs', 'ps1', 'asp', 'aspx', 'jsp', 'cgi', 'pl', 'py', 'svg', 'html', 'htm', 'js'];
        foreach ($parts as $seg) {
            if (in_array($seg, $danger, true)) {
                media_log_threat('filename', 'امتداد مزدوج مريب في اسم الملف: ' . $seg, $base);
                throw new RuntimeException('اسم الملف يحتوي على امتداد غير مسموح.');
            }
        }
    }
}

/** التحقق من البصمة الثنائية (Magic Bytes) لمحتوى الملف الفعلي. */
function media_assert_magic_bytes(string $filePath, string $kind, string $mime): void
{
    $fh = @fopen($filePath, 'rb');
    if (!$fh) {
        throw new RuntimeException('تعذّر فتح الملف للتحقق من ترويسته.');
    }
    $head = (string)fread($fh, 128);
    fclose($fh);

    $len = strlen($head);
    if ($len < 4) {
        throw new RuntimeException('الملف تالف أو حجمه غير صالح.');
    }

    // رفض الملفات التنفيذية والأرشيفات التنفيذية في البداية لأي وسائط
    $execSigs = [
        "\x4D\x5A",                 // PE / EXE / DLL
        "\x7F\x45\x4C\x46",         // ELF Linux executable
        "\xFE\xED\xFA\xCE",         // Mach-O 32
        "\xFE\xED\xFA\xCF",         // Mach-O 64
        "\xCF\xFA\xED\xFE",         // Mach-O LE
        "\xCA\xFE\xBA\xBE",         // Mach-O Universal / Java class
        "\x50\x4B\x03\x04",         // ZIP / JAR / APK / DOCX
        "\x52\x61\x72\x21\x1A\x07", // RAR
        "\x23\x21",                 // Shebang (#!) script
    ];
    foreach ($execSigs as $sig) {
        if (strncmp($head, $sig, strlen($sig)) === 0) {
            media_log_threat($kind, 'محاولة رفع ملف تنفيذي أو أرشيف متنكر', $mime);
            throw new RuntimeException('تم رفض الملف: البصمة الثنائية تعود لملف تنفيذي غير مسموح.');
        }
    }

    $ok = false;
    if ($kind === 'image') {
        $ok = match ($mime) {
            'image/jpeg' => strncmp($head, "\xFF\xD8\xFF", 3) === 0,
            'image/png'  => strncmp($head, "\x89PNG\r\n\x1A\n", 8) === 0,
            'image/gif'  => preg_match('/\AGIF8[79]a/', $head) === 1,
            'image/webp' => $len >= 12 && strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WEBP',
            default      => false,
        };
    } elseif ($kind === 'video') {
        $ok = match ($mime) {
            'video/mp4'       => $len >= 8 && substr($head, 4, 4) === 'ftyp',
            'video/webm'      => strncmp($head, "\x1A\x45\xDF\xA3", 4) === 0 && stripos($head, 'webm') !== false,
            'video/ogg',
            'application/ogg' => strncmp($head, 'OggS', 4) === 0,
            default           => false,
        };
    } elseif ($kind === 'audio') {
        if ($mime === 'audio/mpeg' || $mime === 'audio/mp3') {
            $ok = strncmp($head, 'ID3', 3) === 0
                || ($head[0] === "\xFF" && (ord($head[1]) & 0xE0) === 0xE0 && (ord($head[1]) & 0x06) !== 0);
        } elseif ($mime === 'audio/mp4' || $mime === 'audio/x-m4a' || $mime === 'video/mp4') {
            $ok = $len >= 8 && substr($head, 4, 4) === 'ftyp';
        } elseif ($mime === 'audio/aac' || $mime === 'audio/x-aac' || $mime === 'audio/x-hx-aac-adts') {
            $ok = strncmp($head, 'ID3', 3) === 0
                || strncmp($head, 'ADIF', 4) === 0
                || ($head[0] === "\xFF" && (ord($head[1]) & 0xF6) === 0xF0);
        } elseif ($mime === 'audio/ogg' || $mime === 'application/ogg' || $mime === 'audio/x-ogg') {
            $ok = strncmp($head, 'OggS', 4) === 0;
        } elseif ($mime === 'audio/wav' || $mime === 'audio/x-wav' || $mime === 'audio/vnd.wave') {
            $ok = $len >= 12 && strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WAVE';
        }
    }

    if (!$ok) {
        media_log_threat($kind, 'عدم تطابق البصمة الثنائية مع نوع الملف', $mime);
        throw new RuntimeException('بصمة الملف الفعلية لا تطابق صيغته المعلنة.');
    }
}

/**
 * فحص تدفقي (Chunked Stream) لكامل الملف بحثاً عن شيفرات PHP/JS الخبيثة وملفات Polyglot
 * دون تحميل الملف كاملاً في الذاكرة (آمن للفيديوهات والصوتيات الكبيرة).
 */
function media_scan_payload_stream(string $filePath, string $kind): void
{
    $fh = @fopen($filePath, 'rb');
    if (!$fh) {
        throw new RuntimeException('تعذّر فتح الملف للفحص.');
    }

    // تواقيع دقيقة لا تظهر صدفة في التدفقات المضغوطة وتكشف محاولات حقن الشيفرات
    $commonRe = '~<\?php\b|<\?=|\b__HALT_COMPILER\s*\(|<script\b[^>]*>|<\s*/\s*script\s*>|\b(?:shell_exec|passthru|proc_open|popen|gzinflate|gzuncompress|base64_decode|str_rot13)\s*\(|\$_(?:GET|POST|REQUEST|COOKIE|FILES)\s*\[~i';
    $imageRe  = '~<(?:svg|html|iframe|object|embed|applet)\b[^>]*>|javascript\s*:|\bon(?:load|error|click|mouseover)\s*=~i';

    // بيانات توثيق المصدر C2PA قد تحوي أيقونة SVG. تُستثنى من فحص الوسوم فقط، وإعادة ترميز الصورة تحذفها.
    $skip = $kind === 'image' ? media_c2pa_ranges($fh) : [];
    rewind($fh);
    $offset = 0;

    $overlap = '';
    $chunkSize = 524288; // 512 KB
    try {
        while (!feof($fh)) {
            $chunk = fread($fh, $chunkSize);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buf = $overlap . $chunk;
            $bufStart = $offset - strlen($overlap);
            $offset += strlen($chunk);
            $tags = $buf;
            foreach ($skip as [$from, $to]) {
                $a = max(0, $from - $bufStart);
                $b = min(strlen($tags), $to - $bufStart);
                if ($b > $a) {
                    $tags = substr_replace($tags, str_repeat("\0", $b - $a), $a, $b - $a);
                }
            }

            if (preg_match($commonRe, $buf, $m)) {
                media_log_threat($kind, 'اكتشاف شيفرة برمجية محقونة داخل الوسائط', substr((string)$m[0], 0, 60));
                throw new RuntimeException('تم رفض الملف لاحتوائه على شيفرة برمجية غير مسموحة.');
            }
            if ($kind === 'image' && preg_match($imageRe, $tags, $m)) {
                media_log_threat($kind, 'اكتشاف وسم HTML/SVG مريب داخل الصورة', substr((string)$m[0], 0, 60));
                throw new RuntimeException('تم رفض الصورة لاحتوائها على وسوم أو سكربتات غير آمنة.');
            }

            $overlap = strlen($buf) > 256 ? substr($buf, -256) : $buf;
        }
    } finally {
        fclose($fh);
    }
}

/**
 * مواضع كتل C2PA في PNG (caBX) وJPEG (APP11) وWEBP (C2PA)، بصيغة [بداية، نهاية].
 * تُقرأ من بنية الملف نفسها، وأي بنية غير مفهومة تُنهي البحث فيُفحص الباقي كاملاً.
 */
function media_c2pa_ranges($fh): array
{
    $ranges = [];
    rewind($fh);
    $head = (string)fread($fh, 12);
    if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
        $pos = 8;
        for ($i = 0; $i < 10000 && fseek($fh, $pos) === 0; $i++) {
            $h = (string)fread($fh, 8);
            if (strlen($h) < 8 || substr($h, 4) === 'IEND') {
                break;
            }
            $next = $pos + 12 + unpack('N', $h)[1];
            if (substr($h, 4) === 'caBX') {
                $ranges[] = [$pos + 8, $next - 4];
            }
            $pos = $next;
        }
    } elseif (str_starts_with($head, "\xFF\xD8")) {
        $pos = 2;
        for ($i = 0; $i < 10000 && fseek($fh, $pos) === 0; $i++) {
            $h = (string)fread($fh, 4);
            // 0xDA بداية بيانات الصورة: لا كتل بعدها
            if (strlen($h) < 4 || $h[0] !== "\xFF" || $h[1] === "\xDA") {
                break;
            }
            $next = $pos + 2 + unpack('n', substr($h, 2))[1];
            if ($h[1] === "\xEB") {
                $ranges[] = [$pos + 4, $next];
            }
            $pos = $next;
        }
    } elseif (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
        $pos = 12;
        for ($i = 0; $i < 10000 && fseek($fh, $pos) === 0; $i++) {
            $h = (string)fread($fh, 8);
            if (strlen($h) < 8) {
                break;
            }
            $len = unpack('V', substr($h, 4))[1];
            if (substr($h, 0, 4) === 'C2PA') {
                $ranges[] = [$pos + 8, $pos + 8 + $len];
            }
            $pos += 8 + $len + ($len & 1);
        }
    }
    return $ranges;
}

/* ---------- تكامل ClamAV (اختياري عبر الإعدادات أو config.php) ---------- */

function media_clamav_enabled(): bool
{
    $cfgAv = cfg('av_clamav_enabled');
    if ($cfgAv !== null) {
        return (bool)$cfgAv;
    }
    return setting('av_clamav_enabled', '0') === '1';
}

function media_clamav_endpoint(): string
{
    $c = trim((string)cfg('av_clamav_socket', ''));
    if ($c !== '') {
        return $c;
    }
    $s = trim((string)setting('av_clamav_socket', ''));
    return $s !== '' ? $s : '/var/run/clamav/clamd.ctl';
}

function media_av_fail_closed(): bool
{
    $c = cfg('av_fail_closed');
    if ($c !== null) {
        return (bool)$c;
    }
    return setting('av_fail_closed', '0') === '1';
}

/** فحص الملف باستخدام ClamAV عبر مقبس clamd (INSTREAM) أو سطر الأوامر إن توفر. */
function media_scan_clamav(string $filePath, string $kind, string $originalName = ''): void
{
    $endpoint = media_clamav_endpoint();
    $res = media_clamav_socket_scan($filePath, $endpoint);

    if ($res['status'] === 'unavailable') {
        $res = media_clamav_cli_scan($filePath);
    }

    if ($res['status'] === 'infected') {
        $sig = (string)($res['signature'] ?? 'Malware');
        media_log_threat($kind, 'ClamAV: ملف مصاب (' . $sig . ')', $originalName);
        throw new RuntimeException('تم حظر الملف: اكتشف فاحص الفيروسات برمجية خبيثة (' . $sig . ').');
    }

    if ($res['status'] !== 'clean') {
        $err = (string)($res['error'] ?? 'خدمة ClamAV غير متاحة.');
        error_log('[Scanner] ClamAV unavailable: ' . $err);
        if (media_av_fail_closed()) {
            throw new RuntimeException('تعذّر إتمام فحص الفيروسات الإلزامي حالياً. حاول لاحقاً.');
        }
    }
}

/** الاتصال بخدمة clamd مباشرة عبر TCP أو Unix Socket (لا يتطلب exec). */
function media_clamav_socket_scan(string $filePath, string $endpoint): array
{
    $endpoint = trim($endpoint);
    if ($endpoint === '') {
        return ['status' => 'unavailable', 'error' => 'لم يُحدَّد مسار مقبس ClamAV.'];
    }

    if (preg_match('~^([A-Za-z0-9.\-]+):(\d{1,5})$~', $endpoint, $m)) {
        $dsn = 'tcp://' . $m[1] . ':' . (int)$m[2];
    } elseif (str_starts_with($endpoint, 'unix://') || str_starts_with($endpoint, 'tcp://')) {
        $dsn = $endpoint;
    } else {
        if (!file_exists($endpoint)) {
            return ['status' => 'unavailable', 'error' => 'مقبس clamd غير موجود: ' . $endpoint];
        }
        $dsn = 'unix://' . $endpoint;
    }

    $sock = @stream_socket_client($dsn, $errno, $errstr, 4);
    if (!$sock) {
        return ['status' => 'unavailable', 'error' => "تعذّر الاتصال بـ clamd ({$errstr})"];
    }
    stream_set_timeout($sock, 25);

    $fh = @fopen($filePath, 'rb');
    if (!$fh) {
        fclose($sock);
        return ['status' => 'error', 'error' => 'تعذّر فتح الملف للقراءة.'];
    }

    try {
        if (fwrite($sock, "zINSTREAM\0") === false) {
            return ['status' => 'error', 'error' => 'فشل بدء البث إلى clamd.'];
        }
        while (!feof($fh)) {
            $chunk = fread($fh, 65536);
            if ($chunk === false) {
                break;
            }
            if ($chunk !== '') {
                $pkt = pack('N', strlen($chunk)) . $chunk;
                if (fwrite($sock, $pkt) === false) {
                    return ['status' => 'error', 'error' => 'انقطع الاتصال أثناء إرسال الملف إلى clamd.'];
                }
            }
        }
        fwrite($sock, "\x00\x00\x00\x00");
        $resp = trim((string)stream_get_contents($sock), "\0 \r\n\t");
    } finally {
        fclose($fh);
        fclose($sock);
    }

    if (preg_match('/:\s*(.+?)\s+FOUND\b/i', $resp, $m)) {
        return ['status' => 'infected', 'signature' => trim($m[1])];
    }
    if (preg_match('/:\s*OK\b/i', $resp)) {
        return ['status' => 'clean'];
    }
    return ['status' => 'error', 'error' => $resp !== '' ? $resp : 'رد غير مفهوم من clamd'];
}

/** بديل CLI (clamdscan / clamscan) في حال عدم وجود socket وتوفر proc_open. */
function media_clamav_cli_scan(string $filePath): array
{
    if (!function_exists('proc_open')) {
        return ['status' => 'unavailable', 'error' => 'proc_open معطّلة على الخادم.'];
    }
    $disabled = strtolower((string)ini_get('disable_functions'));
    if (str_contains($disabled, 'proc_open')) {
        return ['status' => 'unavailable', 'error' => 'proc_open معطّلة في إعدادات PHP.'];
    }

    $bin = null;
    foreach (['/usr/bin/clamdscan', '/usr/local/bin/clamdscan', '/usr/bin/clamscan', '/usr/local/bin/clamscan'] as $cand) {
        if (is_file($cand) && is_executable($cand)) {
            $bin = $cand;
            break;
        }
    }
    if ($bin === null) {
        return ['status' => 'unavailable', 'error' => 'لم يُعثر على clamdscan أو clamscan.'];
    }

    $cmd = [$bin, '--no-summary'];
    if (str_ends_with($bin, 'clamdscan')) {
        $cmd[] = '--fdpass';
    }
    $cmd[] = $filePath;

    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $spec, $pipes);
    if (!is_resource($proc)) {
        return ['status' => 'unavailable', 'error' => 'تعذّر تشغيل أداة ClamAV.'];
    }
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);

    if ($code === 0) {
        return ['status' => 'clean'];
    }
    if ($code === 1) {
        $sig = preg_match('/:\s*(.+?)\s+FOUND\b/i', $out, $m) ? trim($m[1]) : 'Malware';
        return ['status' => 'infected', 'signature' => $sig];
    }
    return ['status' => 'error', 'error' => trim($err ?: $out ?: 'فشل التنفيذ')];
}

/** اختبار سريع لجاهزية ClamAV من لوحة التحكم. */
function media_clamav_ping(): array
{
    $endpoint = media_clamav_endpoint();
    $dsn = preg_match('~^([A-Za-z0-9.\-]+):(\d{1,5})$~', $endpoint, $m)
        ? ('tcp://' . $m[1] . ':' . (int)$m[2])
        : (str_starts_with($endpoint, 'unix://') || str_starts_with($endpoint, 'tcp://') ? $endpoint : 'unix://' . $endpoint);

    if (str_starts_with($dsn, 'unix://') && !file_exists(substr($dsn, 7))) {
        $cliAvailable = false;
        foreach (['/usr/bin/clamdscan', '/usr/local/bin/clamdscan', '/usr/bin/clamscan', '/usr/local/bin/clamscan'] as $b) {
            if (is_file($b) && is_executable($b)) {
                $cliAvailable = true;
                break;
            }
        }
        return $cliAvailable
            ? ['ok' => true, 'mode' => 'CLI', 'msg' => 'أداة ClamAV متوفرة عبر سطر الأوامر.']
            : ['ok' => false, 'mode' => 'none', 'msg' => 'مقبس clamd غير موجود وأداة clamscan غير مثبتة.'];
    }

    $sock = @stream_socket_client($dsn, $errno, $errstr, 3);
    if (!$sock) {
        return ['ok' => false, 'mode' => 'socket', 'msg' => 'تعذّر الاتصال بـ clamd: ' . $errstr];
    }
    stream_set_timeout($sock, 3);
    fwrite($sock, "zPING\0");
    $pong = trim((string)fread($sock, 32), "\0 \r\n\t");
    fclose($sock);
    return strcasecmp($pong, 'PONG') === 0
        ? ['ok' => true, 'mode' => 'clamd', 'msg' => 'خدمة ClamAV Daemon متصلة وتعمل (PONG).']
        : ['ok' => false, 'mode' => 'clamd', 'msg' => 'رد غير متوقع من clamd: ' . $pong];
}

function media_log_threat(string $kind, string $title, string $detail = ''): void
{
    if (!empty($GLOBALS['__security_selftest'])) {
        return;
    }
    error_log("[Security/MalwareBlocked] ({$kind}) {$title}: {$detail}");
    if (function_exists('log_activity')) {
        log_activity('security.malware_blocked', $kind, null, mb_substr($title . ($detail !== '' ? ' — ' . $detail : ''), 0, 450));
    }
    if (function_exists('notify_panel')) {
        $u = function_exists('current_user') ? current_user() : null;
        $who = $u ? ('بواسطة ' . $u['name']) : 'من زائر';
        notify_panel(
            'security.malware',
            'تم إحباط رفع ملف خبيث (' . $kind . ')',
            $title . ' (' . $who . ')',
            function_exists('panel_url') ? panel_url('activity.php') : null,
            null,
            'admin'
        );
    }
}