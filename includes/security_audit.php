<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/security_audit.php
 *  Description : فحوص التدقيق الأمني
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/** فحوص صفحة «التدقيق الأمني». كل نتيجة: [المجموعة، البند، pass|warn|fail، التفاصيل]. */

function audit_fetch(string $url): array
{
    if (!function_exists('curl_init')) {
        return [0, ''];
    }
    $body = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION  => static function ($c, string $chunk) use (&$body): int {
            $body .= $chunk;
            return strlen($body) > 65536 ? 0 : strlen($chunk);
        },
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

/** يحكم على محاولة الوصول لملف محمي: ظهور العلامة = مكشوف، 403/404 = محمي، وغير ذلك غير محسوم. */
function audit_judge_exposure(int $code, string $body, string $marker): string
{
    if ($code === 200 && strpos($body, $marker) !== false) {
        return 'fail';
    }
    return in_array($code, [403, 404], true) ? 'pass' : 'warn';
}

function audit_run(): array
{
    $out = [];
    $add = static function (string $group, string $name, string $state, string $note) use (&$out): void {
        $out[] = [$group, $name, $state, $note];
    };
    $run = static function (string $group, string $name, callable $fn) use ($add): void {
        try {
            [$state, $note] = $fn();
        } catch (Throwable $e) {
            error_log('[SecurityAudit] ' . $name . ': ' . $e->getMessage());
            [$state, $note] = ['warn', 'تعذّر إجراء الفحص. راجع سجل أخطاء PHP.'];
        }
        $add($group, $name, $state, $note);
    };

    /* الخادم والاتصال */
    $run('الخادم', 'الاتصال عبر HTTPS', fn() => is_https()
        ? ['pass', 'الطلب الحالي مشفّر، وكوكي الجلسة يحمل علم Secure.']
        : ['fail', 'فعّل شهادة SSL وحوّل كل الزيارات إلى https. خلف بروكسي اضبط trusted_proxies في config.php.']);
    $run('الخادم', 'ترويسة HSTS', fn() => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        ? ['pass', 'يرسلها السكربت.']
        : ['warn', 'السكربت لا يرسلها في هذا الإعداد. إن كنت خلف Cloudflare ففعّل HSTS من لوحته.']);
    $run('الخادم', 'إخفاء أخطاء PHP', fn() => empty(cfg('debug'))
        ? ['pass', 'وضع debug متوقف.']
        : ['fail', "اضبط 'debug' => false في includes/config.php."]);
    $run('الخادم', 'مجلد التنصيب', fn() => is_dir(APP_ROOT . '/install')
        ? ['warn', 'احذف مجلد install/ بعد اكتمال التركيب.']
        : ['pass', 'غير موجود.']);

    /* حماية الملفات: طلبات HTTP حقيقية، لا مجرد وجود .htaccess */
    $origin = trusted_origin();
    if ($origin === null || !function_exists('curl_init')) {
        $add('الملفات', 'الوصول المباشر للملفات', 'warn', 'تعذّر الفحص: اضبط «رابط الموقع» في الإعدادات وتأكد من تفعيل cURL.');
    } else {
        $base = $origin . detect_base_path();
        foreach ([
            ['database/schema.sql', 'CREATE TABLE'],
            ['includes/integrity.json', '"files"'],
            ['docs/CHANGELOG.md', '#'],
        ] as [$rel, $marker]) {
            if (!is_file(APP_ROOT . '/' . $rel)) {
                continue;
            }
            $run('الملفات', 'منع الوصول إلى ' . $rel, static function () use ($base, $rel, $marker) {
                [$code, $body] = audit_fetch($base . '/' . $rel);
                $state = audit_judge_exposure($code, $body, $marker);
                return [$state, match ($state) {
                    'pass'  => 'محجوب (HTTP ' . $code . ').',
                    'fail'  => 'الملف مكشوف للزوار: الخادم (' . ($_SERVER['SERVER_SOFTWARE'] ?? 'غير معروف') . ') لا يطبّق قواعد .htaccess. امنع المجلد من إعداداته.',
                    default => 'نتيجة غير محسومة (HTTP ' . $code . '). جرّب فتح الرابط يدوياً.',
                }];
            });
        }
        $run('الملفات', 'منع تنفيذ PHP داخل uploads/', static function () use ($base) {
            $name  = 'audit-' . bin2hex(random_bytes(8)) . '.php';
            $path  = APP_ROOT . '/uploads/' . $name;
            $token = bin2hex(random_bytes(8));
            // الملف يطبع العلامة مقلوبة: ظهورها مقلوبة يعني أن PHP نُفِّذ
            if (@file_put_contents($path, '<?php echo strrev(' . var_export($token, true) . ');') === false) {
                return ['warn', 'تعذّر إنشاء ملف الاختبار داخل uploads/.'];
            }
            try {
                [$code, $body] = audit_fetch($base . '/uploads/' . $name);
            } finally {
                @unlink($path);
            }
            if ($code === 200 && strpos($body, strrev($token)) !== false) {
                return ['fail', 'الخادم ينفّذ PHP داخل uploads/. امنعه من إعدادات الخادم فوراً.'];
            }
            return in_array($code, [403, 404], true)
                ? ['pass', 'محجوب (HTTP ' . $code . ').']
                : ['warn', 'لم يُنفَّذ، لكن الرد غير متوقع (HTTP ' . $code . ').'];
        });
    }
    $run('الملفات', 'سلامة ملفات النظام', static function () {
        $man = updater_local_integrity();
        if ($man === null) {
            return ['warn', 'ملف البصمات integrity.json غير موجود.'];
        }
        $changed = updater_modified_core_files();
        foreach (array_keys($man['files']) as $rel) {
            // حذف install/ مطلوب بعد التركيب فلا يُحسب نقصاً
            if (updater_is_tracked($rel) && !updater_is_protected($rel) && strpos($rel, 'install/') !== 0 && strpos($rel, 'tools/') !== 0 && !is_file(APP_ROOT . '/' . $rel)) {
                $changed[] = $rel . ' (محذوف)';
            }
        }
        return $changed === []
            ? ['pass', 'مطابقة لبصمات الإصدار.']
            : ['warn', count($changed) . ' ملف مختلف: ' . implode('، ', array_slice($changed, 0, 5))];
    });
    $run('الملفات', 'مكان النسخ الاحتياطية', static function () {
        $dir  = str_replace('\\', '/', (string)realpath(updater_backups_dir()));
        $root = str_replace('\\', '/', (string)realpath(APP_ROOT));
        return $dir !== '' && strpos($dir . '/', $root . '/') !== 0
            ? ['pass', 'خارج مجلد السكربت.']
            : ['warn', "النسخ داخل مجلد الويب. الأفضل ضبط 'backup_dir' في config.php على مسار خارجه."];
    });

    /* الحسابات والأسرار */
    $run('الحسابات', 'التحقق بخطوتين للمدراء', static function () {
        if (login_mode() !== 'password') {
            return ['pass', 'رمز البريد مفعّل عند الدخول.'];
        }
        $n = (int)db_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND (totp_enabled = 0 OR totp_secret IS NULL)");
        return $n === 0
            ? ['pass', 'كل المدراء يستخدمون تطبيق المصادقة.']
            : ['warn', $n . ' مدير دون تحقق بخطوتين. فعّله من «ملفي الشخصي».'];
    });
    $run('الحسابات', 'تشفير كلمات المرور والمفاتيح المحفوظة', static function () {
        $plain = count(audit_plain_secrets()) + count(audit_totp_secrets(false));
        if ($plain > 0) {
            return ['fail', $plain . ' قيمة سرية محفوظة نصاً صريحاً. اضغط «تشفير الأسرار المحفوظة».'];
        }
        $broken = 0;
        foreach (audit_raw_secrets() as $k => $v) {
            $broken += secret_decrypt($k, $v) === '' ? 1 : 0;
        }
        foreach (audit_totp_secrets(true) as $id => $v) {
            $broken += totp_secret_read($id, $v) === '' ? 1 : 0;
        }
        return $broken > 0
            ? ['fail', $broken . ' قيمة تعذّر فك تشفيرها (تغيّر المفتاح أو فُقد). أعد إدخالها في الإعدادات.']
            : ['pass', 'لا توجد قيم سرية بنص صريح ضمن الإعدادات.'];
    });

    /* اختبارات ذاتية */
    $run('الاختبارات', 'تنقية المحتوى من XSS', static function () {
        $evil = '<p onclick="x()">a</p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">b</a><iframe srcdoc="x"></iframe>';
        foreach ([clean_html($evil), clean_comment_html($evil)] as $clean) {
            if (preg_match('~<script|<[^>]*\son[a-z]+\s*=|(?:href|src)\s*=\s*["\']?\s*javascript:|srcdoc~i', $clean)) {
                return ['fail', 'مرّت شيفرة خطرة من دالة التنقية.'];
            }
        }
        return ['pass', 'أزالت دالتا تنقية الأخبار والتعليقات عينات الاختبار.'];
    });
    $run('الاختبارات', 'رفض ملفات Polyglot', static function () {
        $tmp = tempnam(sys_get_temp_dir(), 'aud');
        if ($tmp === false) {
            return ['warn', 'تعذّر إنشاء ملف مؤقت.'];
        }
        $GLOBALS['__security_selftest'] = true; // لا تُسجَّل العينة كهجوم
        try {
            file_put_contents($tmp, "GIF89a<?php echo 1;");
            try {
                media_scan_payload_stream($tmp, 'image');
                $state = ['fail', 'قبل الفاحص المدمج صورة تحوي شيفرة PHP.'];
            } catch (RuntimeException $e) {
                $state = ['pass', 'رفض الفاحص المدمج صورة تحوي شيفرة PHP.'];
            }
        } finally {
            unset($GLOBALS['__security_selftest']);
            @unlink($tmp);
        }
        if (setting('av_deep_scan', '1') === '0') {
            return ['fail', 'الفحص العميق للرفوعات متوقف في الإعدادات.'];
        }
        return $state;
    });
    $run('الاختبارات', 'مكافح الفيروسات ClamAV', static function () {
        if (!media_clamav_enabled()) {
            return ['warn', 'غير مفعّل (اختياري). الفاحص المدمج ليس مكافح فيروسات.'];
        }
        $tmp = tempnam(sys_get_temp_dir(), 'aud');
        if ($tmp === false) {
            return ['warn', 'تعذّر إنشاء ملف مؤقت.'];
        }
        $GLOBALS['__security_selftest'] = true;
        try {
            // سلسلة EICAR القياسية، مقسّمة حتى لا يُصنَّف هذا الملف نفسه فيروساً
            file_put_contents($tmp, 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR' . '-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*');
            try {
                media_scan_clamav($tmp, 'image', 'eicar.txt');
                return ['fail', 'لم يكشف ClamAV عينة EICAR، أو أنه لا يستجيب.'];
            } catch (RuntimeException $e) {
                return strpos($e->getMessage(), 'برمجية خبيثة') !== false
                    ? ['pass', 'كشف عينة EICAR.']
                    : ['fail', 'ClamAV لا يستجيب.'];
            }
        } finally {
            unset($GLOBALS['__security_selftest']);
            @unlink($tmp);
        }
    });
    if (function_exists('aic_radar_is_safe_url')) {
        $run('الاختبارات', 'منع SSRF في جلب الأخبار', static function () {
            foreach (['http://127.0.0.1/', 'https://10.0.0.1/', 'https://169.254.169.254/', 'https://[::1]/', 'file:///etc/passwd'] as $u) {
                if (aic_radar_is_safe_url($u)) {
                    return ['fail', 'سُمح بعنوان داخلي: ' . $u];
                }
            }
            return ['pass', 'حُجبت العناوين الداخلية التجريبية.'];
        });
    }

    /* النظام */
    $run('النظام', 'التوقيع الرقمي (Sodium)', fn() => function_exists('sodium_crypto_sign_verify_detached')
        ? ['pass', 'متوفر للتحقق من التحديثات والترخيص.']
        : ['fail', 'فعّل امتداد sodium في PHP.']);
    $run('النظام', 'الترخيص', static function () {
        $st = license_local_status();
        return ($st['state'] ?? '') === 'valid' ? ['pass', 'ساري.'] : ['warn', 'راجع صفحة «ترخيص النظام».'];
    });
    $run('النظام', 'تحديثات النظام', fn() => updater_has_available()
        ? ['warn', 'يوجد إصدار أحدث في صفحة «التحديثات».']
        : ['pass', 'لا يوجد تحديث معروف حسب آخر فحص.']);

    return $out;
}

/** القيم السرية كما هي مخزنة في القاعدة (دون فك). */
function audit_raw_secrets(): array
{
    $keys = secret_setting_keys();
    $rows = db_all('SELECT skey, svalue FROM settings WHERE skey IN (' . implode(',', array_fill(0, count($keys), '?')) . ')', $keys);
    $out = [];
    foreach ($rows as $r) {
        if ((string)$r['svalue'] !== '') {
            $out[(string)$r['skey']] = (string)$r['svalue'];
        }
    }
    return $out;
}

function audit_plain_secrets(): array
{
    return array_filter(audit_raw_secrets(), static fn(string $v): bool => !secret_is_encrypted($v));
}

/** أسرار TOTP المخزنة: المشفرة (true) أو الصريحة (false)، مفهرسة برقم المستخدم. */
function audit_totp_secrets(bool $encrypted): array
{
    $out = [];
    foreach (db_all("SELECT id, totp_secret FROM users WHERE totp_secret IS NOT NULL AND totp_secret <> ''") as $r) {
        if (secret_is_encrypted((string)$r['totp_secret']) === $encrypted) {
            $out[(int)$r['id']] = (string)$r['totp_secret'];
        }
    }
    return $out;
}

/** يعيد عدد القيم التي بقيت دون تشفير. */
function audit_encrypt_secrets(): int
{
    $plain = audit_plain_secrets();
    if ($plain) {
        set_settings($plain);
    }
    foreach (audit_totp_secrets(false) as $id => $v) {
        totp_secret_store($id, $v);
    }
    return count(audit_plain_secrets()) + count(audit_totp_secrets(false));
}
