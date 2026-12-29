<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/r2.php
 *  Description : ربط اختياري مع Cloudflare R2 (رفع الصور والفيديو والنسخ الاحتياطي) عبر واجهة S3 وتوقيع SigV4
 *  Version     : 2.3.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/*
 * فكرة التخزين: الملفات المرفوعة إلى R2 تُحفظ في قاعدة البيانات بمسارها النسبي المعتاد مسبوقاً بالعلامة «r2:»
 * (مثل r2:images/2026/12/abc.webp). هكذا يعرف النظام مكان كل ملف على حدة، فتتجاور الملفات المحلية القديمة
 * والملفات السحابية الجديدة دون أي تعارض، ويمكن تغيير نطاق R2 العام لاحقاً دون لمس قاعدة البيانات.
 * كل الإعدادات من لوحة التحكم (الإعدادات ← Cloudflare R2)، ويمكن تجاوزها من includes/config.php بمفتاح 'r2' => [...].
 */

const R2_MARK = 'r2:';

/* ============================================================
 *  الإعدادات
 * ============================================================ */

/** إعدادات R2 الفعلية: لوحة التحكم (جدول settings) ويتغلّب عليها مفتاح 'r2' في config.php إن وُجد. */
function r2_conf(): array
{
    $o = cfg('r2', []);
    $o = is_array($o) ? $o : [];
    $g = static function (string $k, string $d = '') use ($o): string {
        if (array_key_exists($k, $o) && $o[$k] !== null) {
            return is_bool($o[$k]) ? ($o[$k] ? '1' : '0') : trim((string)$o[$k]);
        }
        return trim((string)setting('r2_' . $k, $d));
    };
    $prefix = trim(str_replace('\\', '/', $g('prefix')), '/ ');
    return [
        'enabled'         => $g('enabled') === '1',
        'media'           => $g('media', '1') === '1',
        'backup'          => $g('backup') === '1',
        'account_id'      => $g('account_id'),
        'access_key'      => $g('access_key'),
        'secret_key'      => $g('secret_key'),
        'jurisdiction'    => in_array($g('jurisdiction'), ['eu', 'fedramp'], true) ? $g('jurisdiction') : '',
        'bucket'          => $g('bucket'),
        'public_url'      => rtrim($g('public_url'), '/'),
        'prefix'          => $prefix === '' ? '' : $prefix . '/',
        'delete_local'    => $g('delete_local') === '1',
        'backup_bucket'   => $g('backup_bucket'),
        'backup_keep'     => max(1, min(365, (int)($g('backup_keep', '7') ?: 7))),
        'backup_interval' => max(1, min(90, (int)($g('backup_interval', '1') ?: 1))),
        'backup_delete_local' => $g('backup_delete_local') === '1',
    ];
}

function r2_has_credentials(): bool
{
    $c = r2_conf();
    return $c['account_id'] !== '' && $c['access_key'] !== '' && $c['secret_key'] !== '';
}

/** هل رفع الصور والفيديو إلى R2 مفعّل ومكتمل الإعداد؟ */
function r2_media_on(): bool
{
    $c = r2_conf();
    return $c['enabled'] && $c['media'] && r2_has_credentials() && $c['bucket'] !== '' && $c['public_url'] !== '';
}

/** هل النسخ الاحتياطي إلى R2 مفعّل ومكتمل الإعداد؟ */
function r2_backup_on(): bool
{
    $c = r2_conf();
    return $c['enabled'] && $c['backup'] && r2_has_credentials() && $c['backup_bucket'] !== '';
}

function is_r2_path(?string $rel): bool
{
    return is_string($rel) && strncmp($rel, R2_MARK, strlen(R2_MARK)) === 0;
}

function r2_strip(string $rel): string
{
    return is_r2_path($rel) ? substr($rel, strlen(R2_MARK)) : $rel;
}

function r2_media_key(string $rel): string
{
    return r2_conf()['prefix'] . ltrim(r2_strip($rel), '/');
}

/** الرابط العام لملف محفوظ على R2 (يعتمد على النطاق المضبوط حالياً). */
function r2_public_url_for(string $rel): string
{
    $c = r2_conf();
    if ($c['public_url'] === '') {
        return '';
    }
    return $c['public_url'] . '/' . implode('/', array_map('rawurlencode', explode('/', r2_media_key($rel))));
}

function r2_mime_for(string $path): string
{
    static $m = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'wav' => 'audio/wav', 'zip' => 'application/zip',
    ];
    return $m[strtolower((string)pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
}

/* ============================================================
 *  عميل S3 (توقيع AWS Signature V4) — بلا أي مكتبات خارجية
 * ============================================================ */

/** @return array{0:string,1:string,2:string} [المخطط، قيمة Host، العنوان الأساسي] */
function r2_endpoint(array $c): array
{
    $o = cfg('r2', []);
    // عنوان بديل للاختبار المحلي فقط (لا يُقبل خارج الاختبارات)
    if (defined('APP_TESTING') && is_array($o) && !empty($o['endpoint']) && preg_match('~^(https?)://([A-Za-z0-9.\-]+(?::\d+)?)$~', (string)$o['endpoint'], $m)) {
        return [strtolower($m[1]), $m[2], strtolower($m[1]) . '://' . $m[2]];
    }
    $sub = $c['jurisdiction'] !== '' ? '.' . $c['jurisdiction'] : '';
    $host = $c['account_id'] . $sub . '.r2.cloudflarestorage.com';
    return ['https', $host, 'https://' . $host];
}

function r2_canon_path(string $bucket, string $key): string
{
    $p = '/' . rawurlencode($bucket);
    if ($key !== '') {
        $p .= '/' . implode('/', array_map('rawurlencode', explode('/', $key)));
    }
    return $p;
}

function r2_canon_query(array $q): string
{
    $pairs = [];
    foreach ($q as $k => $v) {
        $pairs[rawurlencode((string)$k)] = rawurlencode((string)$v);
    }
    ksort($pairs, SORT_STRING);
    $out = [];
    foreach ($pairs as $k => $v) {
        $out[] = $k . '=' . $v;
    }
    return implode('&', $out);
}

function r2_signing_key(string $secret, string $date): string
{
    $k = hash_hmac('sha256', $date, 'AWS4' . $secret, true);
    $k = hash_hmac('sha256', 'auto', $k, true);
    $k = hash_hmac('sha256', 's3', $k, true);
    return hash_hmac('sha256', 'aws4_request', $k, true);
}

function r2_safe_key(string $key): string
{
    if ($key === '' || strlen($key) > 900 || strpos($key, '..') !== false || preg_match('/[\x00-\x1f\x7f\\\\]/', $key) || $key[0] === '/') {
        throw new RuntimeException('مسار ملف غير صالح للتخزين السحابي.');
    }
    return $key;
}

/**
 * ينفّذ طلباً موقّعاً إلى R2.
 * خيارات $o: query[], headers[], body (نص)، file (مسار ملف يُرفع بالبث)، sink (مسار ملف يُحفظ فيه الرد)، timeout.
 * @return array{status:int,body:string,headers:array,error:string}
 */
function r2_request(string $method, string $bucket, string $key, array $o = []): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('إضافة cURL غير مفعّلة على السيرفر وهي مطلوبة للتخزين السحابي.');
    }
    $c = r2_conf();
    if (!r2_has_credentials()) {
        throw new RuntimeException('بيانات الاتصال بـ R2 غير مكتملة.');
    }
    [$scheme, $host, $base] = r2_endpoint($c);
    $query = (array)($o['query'] ?? []);
    $file = $o['file'] ?? null;
    $body = (string)($o['body'] ?? '');
    $size = 0;
    if ($file !== null) {
        $size = (int)filesize((string)$file);
        // عبر HTTPS يُسمح بحمولة غير موقّعة (لا حاجة لقراءة الملف كله مرتين)
        $payload = $scheme === 'https' ? 'UNSIGNED-PAYLOAD' : (string)hash_file('sha256', (string)$file);
    } else {
        $payload = hash('sha256', $body);
    }

    $now = time();
    $amz = gmdate('Ymd\THis\Z', $now);
    $ds = gmdate('Ymd', $now);
    $h = [];
    foreach ((array)($o['headers'] ?? []) as $hk => $hv) {
        $h[strtolower((string)$hk)] = trim((string)$hv);
    }
    $h['host'] = $host;
    $h['x-amz-content-sha256'] = $payload;
    $h['x-amz-date'] = $amz;
    ksort($h, SORT_STRING);

    $canonHeaders = '';
    foreach ($h as $hk => $hv) {
        $canonHeaders .= $hk . ':' . $hv . "\n";
    }
    $signed = implode(';', array_keys($h));
    $path = r2_canon_path($bucket, $key);
    $cq = r2_canon_query($query);
    $canonical = $method . "\n" . $path . "\n" . $cq . "\n" . $canonHeaders . "\n" . $signed . "\n" . $payload;
    $scope = $ds . '/auto/s3/aws4_request';
    $sts = "AWS4-HMAC-SHA256\n" . $amz . "\n" . $scope . "\n" . hash('sha256', $canonical);
    $sig = hash_hmac('sha256', $sts, r2_signing_key($c['secret_key'], $ds));
    $auth = 'AWS4-HMAC-SHA256 Credential=' . $c['access_key'] . '/' . $scope . ', SignedHeaders=' . $signed . ', Signature=' . $sig;

    $lines = ['Authorization: ' . $auth, 'Expect:'];
    foreach ($h as $hk => $hv) {
        if ($hk !== 'host') {
            $lines[] = $hk . ': ' . $hv;
        }
    }

    static $ch = null; // مقبض واحد يُعاد استعماله ليُبقي الاتصال مفتوحاً بين الطلبات
    if ($ch === null) {
        $ch = curl_init();
    } else {
        curl_reset($ch);
    }
    $respHeaders = [];
    $opts = [
        CURLOPT_URL            => $base . $path . ($cq !== '' ? '?' . $cq : ''),
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $lines,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => (int)($o['timeout'] ?? 30),
        CURLOPT_LOW_SPEED_LIMIT => 1024,   // يقطع الطلب إن بقي أقل من 1KB/ث لمدة دقيقة (انقطاع حقيقي)
        CURLOPT_LOW_SPEED_TIME  => 60,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS      => defined('APP_TESTING') ? (CURLPROTO_HTTP | CURLPROTO_HTTPS) : CURLPROTO_HTTPS,
        CURLOPT_HEADERFUNCTION => static function ($c2, $line) use (&$respHeaders) {
            $p = explode(':', $line, 2);
            if (count($p) === 2) {
                $respHeaders[strtolower(trim($p[0]))] = trim($p[1]);
            }
            return strlen($line);
        },
    ];
    $fh = null;
    $sink = null;
    if ($file !== null) {
        $fh = fopen((string)$file, 'rb');
        if (!$fh) {
            throw new RuntimeException('تعذّرت قراءة الملف المراد رفعه.');
        }
        $opts[CURLOPT_UPLOAD] = true;
        $opts[CURLOPT_INFILE] = $fh;
        $opts[CURLOPT_INFILESIZE] = $size;
    } elseif ($body !== '' || $method === 'PUT') {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    if (isset($o['sink'])) {
        $sink = fopen((string)$o['sink'], 'wb');
        if (!$sink) {
            throw new RuntimeException('تعذّرت الكتابة في الملف المحلي.');
        }
        $opts[CURLOPT_RETURNTRANSFER] = false;
        $opts[CURLOPT_FILE] = $sink;
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = $resp === false ? curl_error($ch) : '';
    if ($fh) {
        fclose($fh);
    }
    if ($sink) {
        fclose($sink);
    }
    return ['status' => $status, 'body' => is_string($resp) ? $resp : '', 'headers' => $respHeaders, 'error' => $err];
}

/** يحوّل ردّ R2 غير الناجح إلى رسالة عربية مفهومة. */
function r2_error_text(array $res): string
{
    if ($res['error'] !== '') {
        return 'تعذّر الاتصال بـ Cloudflare R2: ' . $res['error'];
    }
    $code = '';
    $msg = '';
    if ($res['body'] !== '' && preg_match('~<Code>([^<]*)</Code>~', $res['body'], $m)) {
        $code = $m[1];
    }
    if ($res['body'] !== '' && preg_match('~<Message>([^<]*)</Message>~', $res['body'], $m)) {
        $msg = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1);
    }
    $hints = [
        'SignatureDoesNotMatch' => 'مفتاح الوصول السري (Secret Access Key) غير صحيح أو Account ID خاطئ.',
        'InvalidAccessKeyId'    => 'معرّف مفتاح الوصول (Access Key ID) غير صحيح.',
        'NoSuchBucket'          => 'الـ Bucket غير موجود — تحقق من اسمه (وأنه في نفس الحساب).',
        'AccessDenied'          => 'الصلاحية مرفوضة — أنشئ API Token بصلاحية «Object Read & Write» وأدرج الـ Bucket ضمنه.',
        'RequestTimeTooSkewed'  => 'وقت السيرفر غير مضبوط بدقة (فرق كبير عن الوقت الحقيقي).',
        'EntityTooLarge'        => 'حجم الملف أكبر من المسموح.',
    ];
    $text = $hints[$code] ?? ($msg !== '' ? $msg : 'خطأ غير معروف');
    return 'R2 رفض الطلب (HTTP ' . $res['status'] . ($code !== '' ? ' / ' . $code : '') . '): ' . $text;
}

function r2_expect(array $res, array $ok = [200, 204]): array
{
    if (!in_array($res['status'], $ok, true)) {
        throw new RuntimeException(r2_error_text($res));
    }
    return $res;
}

function r2_put_file(string $bucket, string $key, string $file, string $mime, bool $immutable = true): void
{
    @set_time_limit(0);
    $h = ['content-type' => $mime];
    if ($immutable) {
        $h['cache-control'] = 'public, max-age=31536000, immutable';
    }
    r2_expect(r2_request('PUT', $bucket, r2_safe_key($key), ['file' => $file, 'headers' => $h]));
}

function r2_put_string(string $bucket, string $key, string $data, string $mime = 'text/plain'): void
{
    r2_expect(r2_request('PUT', $bucket, r2_safe_key($key), ['body' => $data, 'headers' => ['content-type' => $mime], 'timeout' => 60]));
}

function r2_delete(string $bucket, string $key): void
{
    r2_expect(r2_request('DELETE', $bucket, r2_safe_key($key), ['timeout' => 60]), [200, 204, 404]);
}

function r2_get_file(string $bucket, string $key, string $dest): void
{
    @set_time_limit(0);
    $tmp = $dest . '.part';
    $res = r2_request('GET', $bucket, r2_safe_key($key), ['sink' => $tmp]);
    if ($res['status'] !== 200) {
        $body = is_file($tmp) ? (string)file_get_contents($tmp, false, null, 0, 4096) : '';
        @unlink($tmp);
        throw new RuntimeException(r2_error_text(array_merge($res, ['body' => $body])));
    }
    if (!@rename($tmp, $dest)) {
        @unlink($tmp);
        throw new RuntimeException('تعذّر حفظ الملف المنزَّل.');
    }
}

/** قائمة الكائنات تحت بادئة معيّنة: [['key'=>..., 'size'=>..., 'time'=>timestamp], ...] */
function r2_list(string $bucket, string $prefix, int $limit = 1000): array
{
    $items = [];
    $token = '';
    do {
        $q = ['list-type' => '2', 'prefix' => $prefix, 'max-keys' => (string)min(1000, $limit)];
        if ($token !== '') {
            $q['continuation-token'] = $token;
        }
        $res = r2_expect(r2_request('GET', $bucket, '', ['query' => $q, 'timeout' => 30]), [200]);
        $xml = (string)preg_replace('~\sxmlns="[^"]+"~', '', $res['body'], 1);
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_use_internal_errors($prev);
        if (!$doc) {
            throw new RuntimeException('ردّ غير مفهوم من R2 عند جلب القائمة.');
        }
        foreach ($doc->Contents ?? [] as $it) {
            $items[] = ['key' => (string)$it->Key, 'size' => (int)$it->Size, 'time' => (int)strtotime((string)$it->LastModified)];
        }
        $token = ((string)$doc->IsTruncated === 'true') ? (string)$doc->NextContinuationToken : '';
    } while ($token !== '' && count($items) < $limit);
    return $items;
}

/** رابط تنزيل مؤقت موقّع (يصلح لحاويات خاصة). */
function r2_presign_get(string $bucket, string $key, int $expires = 300, string $downloadName = ''): string
{
    $c = r2_conf();
    [, $host, $base] = r2_endpoint($c);
    $now = time();
    $amz = gmdate('Ymd\THis\Z', $now);
    $ds = gmdate('Ymd', $now);
    $scope = $ds . '/auto/s3/aws4_request';
    $q = [
        'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
        'X-Amz-Credential' => $c['access_key'] . '/' . $scope,
        'X-Amz-Date' => $amz,
        'X-Amz-Expires' => (string)max(1, min(3600, $expires)),
        'X-Amz-SignedHeaders' => 'host',
    ];
    if ($downloadName !== '') {
        $q['response-content-disposition'] = 'attachment; filename="' . preg_replace('/[^A-Za-z0-9_.\-]/', '_', $downloadName) . '"';
    }
    $path = r2_canon_path($bucket, r2_safe_key($key));
    $cq = r2_canon_query($q);
    $canonical = "GET\n" . $path . "\n" . $cq . "\nhost:" . $host . "\n\nhost\nUNSIGNED-PAYLOAD";
    $sts = "AWS4-HMAC-SHA256\n" . $amz . "\n" . $scope . "\n" . hash('sha256', $canonical);
    $sig = hash_hmac('sha256', $sts, r2_signing_key($c['secret_key'], $ds));
    return $base . $path . '?' . $cq . '&X-Amz-Signature=' . $sig;
}

/* ============================================================
 *  رفع الصور والفيديو
 * ============================================================ */

/** يرفع ملفاً محلياً (مسار نسبي داخل uploads/) إلى حاوية الوسائط. يرمي استثناءً عند الفشل. */
function r2_upload_rel(string $rel, ?string $mime = null): void
{
    $abs = uploads_dir() . '/' . ltrim($rel, '/');
    if (!is_file($abs)) {
        throw new RuntimeException('الملف المحلي غير موجود: ' . $rel);
    }
    r2_put_file(r2_conf()['bucket'], r2_media_key($rel), $abs, $mime ?: r2_mime_for($rel));
}

/**
 * يرفع ملفاً تم حفظه محلياً للتو إلى R2 ويعيد المسار الذي يُخزَّن في قاعدة البيانات (بعلامة r2: عند النجاح).
 * عند الفشل أو إن كان الربط معطلاً يبقى الملف محلياً ويُعاد مساره كما هو، فلا يتعطل النشر أبداً بسبب R2.
 */
function r2_offload(string $rel, ?string $mime = null): string
{
    if ($rel === '' || is_r2_path($rel) || !r2_media_on()) {
        return $rel;
    }
    try {
        r2_upload_rel($rel, $mime);
    } catch (Throwable $e) {
        error_log('[R2] تعذّر رفع ' . $rel . ' — الملف باقٍ على السيرفر: ' . $e->getMessage());
        r2_remember_error($e->getMessage());
        return $rel;
    }
    if (r2_conf()['delete_local']) {
        @unlink(uploads_dir() . '/' . ltrim($rel, '/'));
    }
    if ((string)setting('r2_last_error', '') !== '') { // نجح الرفع: يُمسح تنبيه الخطأ القديم من اللوحة
        try {
            set_setting('r2_last_error', '');
        } catch (Throwable $e) {
        }
    }
    return R2_MARK . $rel;
}

/** حذف ملف من R2 (لا يرمي استثناءً: فشل الحذف السحابي لا يمنع حذف السجل). */
function r2_delete_rel(string $rel): void
{
    if (!r2_has_credentials()) {
        return;
    }
    $c = r2_conf();
    if ($c['bucket'] === '') {
        return;
    }
    try {
        r2_delete($c['bucket'], r2_media_key($rel));
    } catch (Throwable $e) {
        error_log('[R2] تعذّر حذف ' . $rel . ': ' . $e->getMessage());
    }
}

function r2_remember_error(string $msg): void
{
    try {
        set_setting('r2_last_error', (string)json_encode(['msg' => mb_substr($msg, 0, 300), 'at' => now()], JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) {
    }
}

/* ============================================================
 *  نقل الملفات الحالية من السيرفر إلى R2
 * ============================================================ */

/** الجداول والأعمدة التي تحمل مسارات ملفات داخل uploads/. */
function r2_migration_targets(): array
{
    return [
        ['media', ['path', 'thumb_path']],
        ['videos', ['file_path', 'thumb_path']],
        ['video_albums', ['cover_thumb']],
        ['audios', ['file_path', 'thumb_path']],
        ['audio_albums', ['cover_thumb']],
    ];
}

function r2_pending_where(array $cols): string
{
    $parts = [];
    foreach ($cols as $col) {
        $parts[] = "({$col} IS NOT NULL AND {$col} <> '' AND {$col} NOT LIKE 'r2:%' AND {$col} NOT LIKE 'http%')";
    }
    return '(' . implode(' OR ', $parts) . ')';
}

/** عدد السجلات التي ما زالت ملفاتها على السيرفر. */
function r2_pending_count(): int
{
    $n = 0;
    foreach (r2_migration_targets() as [$table, $cols]) {
        try {
            $n += (int)db_val("SELECT COUNT(*) FROM {$table} WHERE " . r2_pending_where($cols));
        } catch (Throwable $e) {
        }
    }
    return $n;
}

/**
 * يعالج دفعة من الملفات (≈ 20 ثانية كحد أقصى) وينسخها إلى R2 ثم يغيّر مسارها في قاعدة البيانات.
 * النسخ المحلية لا تُحذف أبداً هنا (قد تكون مضمّنة بروابطها القديمة داخل نصوص الأخبار).
 * @return array{moved:int,missing:int,errors:int,cursor:array,done:bool,error:string}
 */
function r2_migrate_batch(array $cursor = [], int $budget = 20): array
{
    @set_time_limit(0);
    $targets = r2_migration_targets();
    $t = max(0, (int)($cursor['t'] ?? 0));
    $last = max(0, (int)($cursor['last'] ?? 0));
    $out = ['moved' => 0, 'missing' => 0, 'errors' => 0, 'cursor' => [], 'done' => false, 'error' => ''];
    if (!r2_media_on()) {
        $out['error'] = 'فعّل رفع الوسائط إلى R2 واحفظ الإعدادات أولاً.';
        $out['done'] = true;
        return $out;
    }
    $start = microtime(true);
    $consecutive = 0;
    while ($t < count($targets)) {
        [$table, $cols] = $targets[$t];
        $rows = db_all("SELECT id, " . implode(', ', $cols) . " FROM {$table} WHERE id > ? AND " . r2_pending_where($cols) . ' ORDER BY id LIMIT 10', [$last]);
        if (!$rows) {
            $t++;
            $last = 0;
            continue;
        }
        foreach ($rows as $row) {
            $update = [];
            foreach ($cols as $col) {
                $v = (string)($row[$col] ?? '');
                if ($v === '' || is_r2_path($v) || preg_match('~^https?://~i', $v)) {
                    continue;
                }
                if (!is_file(uploads_dir() . '/' . ltrim($v, '/'))) {
                    $out['missing']++;
                    continue;
                }
                try {
                    r2_upload_rel($v);
                    $update[$col] = R2_MARK . $v;
                    $out['moved']++;
                    $consecutive = 0;
                } catch (Throwable $e) {
                    $out['errors']++;
                    $consecutive++;
                    $out['error'] = $e->getMessage();
                }
            }
            if ($update) {
                db_update($table, $update, 'id = ?', [(int)$row['id']]);
            }
            $last = (int)$row['id'];
            if ($consecutive >= 3) { // غالباً بيانات اتصال خاطئة: لا فائدة من الاستمرار
                $out['cursor'] = ['t' => $t, 'last' => $last];
                $out['done'] = true;
                return $out;
            }
            if (microtime(true) - $start > $budget) {
                $out['cursor'] = ['t' => $t, 'last' => $last];
                return $out;
            }
        }
    }
    $out['done'] = true;
    cache_flush();
    return $out;
}

/* ============================================================
 *  النسخ الاحتياطي إلى R2
 * ============================================================ */

/** مجلد هذا الموقع داخل حاوية النسخ (ثابت بعد إنشائه، يميّز المواقع المتعددة التي تشارك حاوية واحدة). */
function r2_backup_folder(): string
{
    $f = trim((string)setting('r2_backup_folder', ''));
    if (!preg_match('/^[a-z0-9\-]{3,60}$/', $f)) {
        $host = (string)parse_url((string)setting('site_url', ''), PHP_URL_HOST);
        $base = slugify($host !== '' ? $host : (string)setting('site_name', 'site'), 40);
        $base = preg_replace('/[^a-z0-9\-]/', '', strtolower($base)) ?: 'site';
        $f = trim($base, '-') . '-' . bin2hex(random_bytes(3));
        set_setting('r2_backup_folder', $f);
    }
    return 'backups/' . $f . '/';
}

function r2_valid_backup_name(string $name): bool
{
    return preg_match('/^backup_[A-Za-z0-9_.\-]+\.zip$/', $name) === 1;
}

function r2_backup_status(): array
{
    $j = json_decode((string)setting('r2_last_backup', ''), true);
    return is_array($j) ? $j : [];
}

/** يرفع ملف النسخة الاحتياطية إلى R2 ويطبّق سياسة الاحتفاظ. لا يرمي استثناءً أبداً. */
function r2_backup_push(string $zipPath, string $name): bool
{
    if (!r2_backup_on() || !r2_valid_backup_name($name) || !is_file($zipPath)) {
        return false;
    }
    try {
        r2_put_file(r2_conf()['backup_bucket'], r2_backup_folder() . $name, $zipPath, 'application/zip', false);
        set_setting('r2_last_backup', (string)json_encode(['name' => $name, 'at' => now(), 'ok' => true, 'size' => (int)filesize($zipPath)], JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) {
        error_log('[R2] فشل رفع النسخة الاحتياطية: ' . $e->getMessage());
        try {
            set_setting('r2_last_backup', (string)json_encode(['name' => $name, 'at' => now(), 'ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)], JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e2) {
        }
        return false;
    }
    r2_backup_prune();
    return true;
}

/** النسخ الموجودة على R2 (الأحدث أولاً): [['name','size','time'],...] */
function r2_backup_list(): array
{
    $folder = r2_backup_folder();
    $out = [];
    foreach (r2_list(r2_conf()['backup_bucket'], $folder, 1000) as $it) {
        $name = substr($it['key'], strlen($folder));
        if (r2_valid_backup_name($name)) {
            $out[] = ['name' => $name, 'size' => $it['size'], 'time' => $it['time']];
        }
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

/** يبقي أحدث N نسخة على R2 ويحذف الأقدم. */
function r2_backup_prune(): void
{
    try {
        $keep = r2_conf()['backup_keep'];
        $all = r2_backup_list();
        foreach (array_slice($all, $keep) as $old) {
            r2_delete(r2_conf()['backup_bucket'], r2_backup_folder() . $old['name']);
        }
    } catch (Throwable $e) {
        error_log('[R2] تعذّر تنظيف النسخ القديمة: ' . $e->getMessage());
    }
}

/** يحذف النسخة المحلية بعد التأكد أن نسختها وصلت R2 (إن فُعّل الخيار). */
function r2_backup_local_cleanup(string $name): void
{
    $st = r2_backup_status();
    if (!r2_backup_on() || !r2_conf()['backup_delete_local'] || empty($st['ok']) || ($st['name'] ?? '') !== $name || !r2_valid_backup_name($name)) {
        return;
    }
    $p = updater_backups_dir() . '/' . $name;
    if (is_file($p)) {
        @unlink($p);
    }
}

/** ينزّل نسخة من R2 إلى مجلد النسخ المحلي (للاسترجاع) ويعيد مسارها. */
function r2_backup_fetch(string $name): string
{
    if (!r2_valid_backup_name($name)) {
        throw new RuntimeException('اسم النسخة غير صالح.');
    }
    $dest = updater_backups_dir() . '/' . $name;
    if (!is_file($dest)) {
        r2_get_file(r2_conf()['backup_bucket'], r2_backup_folder() . $name, $dest);
        @chmod($dest, 0640);
    }
    return $dest;
}

/** هل حان موعد نسخة تلقائية جديدة (حسب الفاصل المضبوط)؟ */
function r2_backup_due(): bool
{
    $st = r2_backup_status();
    if (empty($st['ok']) || empty($st['at'])) {
        return true;
    }
    return (time() - to_ts($st['at'])) >= (r2_conf()['backup_interval'] * 86400 - 1800); // هامش نصف ساعة لتفاوت توقيت الكرون
}

/** مفتاح سري لرابط/أمر الكرون (يُنشأ عند أول طلب). */
function r2_cron_key(bool $regen = false): string
{
    $k = (string)setting('r2_cron_key', '');
    if ($regen || !preg_match('/^[a-f0-9]{40}$/', $k)) {
        $k = bin2hex(random_bytes(20));
        set_setting('r2_cron_key', $k);
    }
    return $k;
}

/* ============================================================
 *  اختبار الاتصال (من لوحة التحكم)
 * ============================================================ */

/** @return array<int,array{0:string,1:string}> قائمة [النوع success|warn|error، النص] */
function r2_test(): array
{
    $r = [];
    $c = r2_conf();
    if (!function_exists('curl_init')) {
        return [['error', 'إضافة cURL غير مفعّلة على السيرفر.']];
    }
    if (!r2_has_credentials()) {
        return [['error', 'أدخل Account ID و Access Key ID و Secret Access Key أولاً.']];
    }
    $token = bin2hex(random_bytes(8));
    $probe = static function (string $bucket, string $key) use ($token): ?string {
        try {
            r2_put_string($bucket, $key, 'news-portal-r2-test-' . $token);
            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    };

    if ($c['bucket'] !== '') {
        $key = $c['prefix'] . '_r2_test/' . $token . '.txt';
        $err = $probe($c['bucket'], $key);
        if ($err !== null) {
            $r[] = ['error', 'حاوية الوسائط «' . $c['bucket'] . '»: ' . $err];
        } else {
            $r[] = ['success', 'حاوية الوسائط «' . $c['bucket'] . '»: الرفع يعمل.'];
            if ($c['public_url'] !== '') {
                $url = $c['public_url'] . '/' . $key;
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_PROTOCOLS => defined('APP_TESTING') ? (CURLPROTO_HTTP | CURLPROTO_HTTPS) : CURLPROTO_HTTPS]);
                $body = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                if ($code === 200 && is_string($body) && strpos($body, $token) !== false) {
                    $r[] = ['success', 'الرابط العام يعمل: ' . $c['public_url']];
                } else {
                    $r[] = ['warn', 'الرفع نجح لكن الرابط العام لا يخدم الملفات (HTTP ' . ($code ?: 'بلا رد') . '). فعّل «Public access» أو اربط نطاقاً مخصصاً بالحاوية، وتأكد من الرابط العام المُدخل.'];
                }
            }
            try {
                r2_delete($c['bucket'], $key);
            } catch (Throwable $e) {
                $r[] = ['warn', 'لم يُحذف ملف الاختبار: ' . $e->getMessage()];
            }
        }
    }
    if ($c['backup_bucket'] !== '') {
        $key = '_r2_test/' . $token . '.txt';
        $err = $probe($c['backup_bucket'], $key);
        if ($err !== null) {
            $r[] = ['error', 'حاوية النسخ الاحتياطي «' . $c['backup_bucket'] . '»: ' . $err];
        } else {
            $r[] = ['success', 'حاوية النسخ الاحتياطي «' . $c['backup_bucket'] . '»: الرفع يعمل.'];
            try {
                r2_delete($c['backup_bucket'], $key);
            } catch (Throwable $e) {
            }
        }
    }
    if (!$r) {
        $r[] = ['warn', 'لم تُحدَّد أي حاوية (Bucket) للاختبار.'];
    }
    return $r;
}
