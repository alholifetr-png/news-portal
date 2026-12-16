<?php
declare(strict_types=1);

/**
 * نظام التحديث عبر GitHub Releases.
 *
 * التدفق: فحص الإصدار الأحدث ← تنزيل الحزمة والتحقق من التوقيع (Ed25519) وبصمات الملفات
 *         ← نسخة احتياطية (الكود + قاعدة البيانات) ← وضع الصيانة ← استبدال الملفات ذرّياً
 *         ← (عند الفشل: تراجع تلقائي عن الكود) ← إعادة توجيه لطلب جديد لتشغيل ترقية قاعدة البيانات.
 */

const UPD_PROTECTED_DIRS = ['uploads', 'cache', 'backups', 'database', 'install'];
const UPD_PROTECTED_FILES = ['includes/config.php', 'includes/installed.lock', 'assets/css/custom.css', '.htaccess', 'release.key'];
const UPD_MAX_UNPACKED = 200 * 1024 * 1024;

function upd_repo(): string
{
    $r = trim((string)cfg('update_repo', APP_UPDATE_REPO));
    return preg_match('~^[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+$~', $r) && $r !== 'OWNER/REPO' ? $r : '';
}

function upd_api_url(): string
{
    $o = trim((string)cfg('update_api_url', ''));
    if ($o !== '') {
        return $o;
    }
    $r = upd_repo();
    return $r === '' ? '' : 'https://api.github.com/repos/' . $r . '/releases/latest';
}

function upd_pubkey(): string
{
    return trim((string)cfg('update_pubkey', APP_UPDATE_PUBKEY));
}

function upd_is_protected(string $rel): bool
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (in_array($rel, UPD_PROTECTED_FILES, true)) {
        return true;
    }
    $first = explode('/', $rel, 2)[0];
    return in_array($first, UPD_PROTECTED_DIRS, true);
}

function upd_safe_rel(string $rel): bool
{
    return $rel !== '' && $rel[0] !== '/' && strpos($rel, "\0") === false && strpos($rel, '\\') === false
        && strpos($rel, '..') === false && !preg_match('~^[A-Za-z]:~', $rel);
}

/** طلب HTTP بسيط. يعيد [رمز الحالة, النص] أو يكتب في ملف عند تمرير $dest. */
function upd_http(string $url, int $timeout = 10, ?string $dest = null): array
{
    if (!function_exists('curl_init')) {
        return [0, 'امتداد curl غير مفعّل.'];
    }
    $isLocal = !preg_match('~^https://~i', $url);
    if ($isLocal && !cfg('update_api_url')) {
        return [0, 'يُسمح بروابط HTTPS فقط.'];
    }
    $ch = curl_init($url);
    $fp = null;
    $opts = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_USERAGENT => 'NewsPortal-Updater/' . APP_VERSION,
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json, application/octet-stream, */*'],
    ];
    if (!$isLocal) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    if ($dest !== null) {
        $fp = fopen($dest, 'wb');
        if (!$fp) {
            return [0, 'تعذّر إنشاء ملف التنزيل.'];
        }
        $opts[CURLOPT_FILE] = $fp;
        $opts[CURLOPT_RETURNTRANSFER] = false;
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fp) {
        fclose($fp);
    }
    if ($body === false && $err !== '') {
        return [0, $err];
    }
    return [$code, $dest !== null ? '' : (string)$body];
}

function upd_cache_file(): string
{
    return APP_ROOT . '/cache/update_check.json';
}

/** يقرأ نتيجة الفحص المخزّنة دون اتصال بالشبكة. */
function upd_cached(): ?array
{
    $f = upd_cache_file();
    $d = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}

function upd_cache_fresh(?array $d, int $ttl = 43200): bool
{
    return $d !== null && (time() - (int)($d['checked_at'] ?? 0)) < $ttl && ($d['current'] ?? '') === APP_VERSION;
}

/** يفحص وجود إصدار أحدث. يستخدم الكاش (12 ساعة) ما لم يُطلب $force. */
function upd_check(bool $force = false, int $timeout = 8): array
{
    $c = upd_cached();
    if (!$force && upd_cache_fresh($c)) {
        return $c;
    }
    $res = ['current' => APP_VERSION, 'latest' => APP_VERSION, 'available' => false, 'notes' => '', 'name' => '',
        'zip_url' => '', 'sig_url' => '', 'published' => '', 'checked_at' => time(), 'error' => ''];
    $api = upd_api_url();
    if ($api === '') {
        $res['error'] = 'لم يُضبط مستودع التحديثات (APP_UPDATE_REPO).';
    } else {
        [$code, $body] = upd_http($api, $timeout);
        $j = $code === 200 ? json_decode($body, true) : null;
        if (!is_array($j) || empty($j['tag_name'])) {
            $res['error'] = $code === 404 ? 'لا توجد إصدارات منشورة في المستودع بعد.'
                : ($code === 403 || $code === 429 ? 'تجاوزت حدّ طلبات GitHub مؤقتاً، حاول لاحقاً.' : 'تعذّر الاتصال بخادم التحديثات' . ($code ? " ($code)" : '') . '.');
        } else {
            $ver = ltrim((string)$j['tag_name'], 'vV');
            if (!preg_match('/^\d+\.\d+\.\d+$/', $ver)) {
                $res['error'] = 'صيغة رقم الإصدار غير صالحة: ' . $ver;
            } else {
                $res['latest'] = $ver;
                $res['name'] = (string)($j['name'] ?? $j['tag_name']);
                $res['notes'] = mb_substr((string)($j['body'] ?? ''), 0, 6000);
                $res['published'] = (string)($j['published_at'] ?? '');
                foreach (($j['assets'] ?? []) as $a) {
                    $n = (string)($a['name'] ?? '');
                    $u = (string)($a['browser_download_url'] ?? '');
                    if (preg_match('/^newsportal-\d+\.\d+\.\d+\.zip$/', $n)) $res['zip_url'] = $u;
                    if (preg_match('/^newsportal-\d+\.\d+\.\d+\.zip\.sig$/', $n)) $res['sig_url'] = $u;
                }
                $res['available'] = version_compare($ver, APP_VERSION, '>') && $res['zip_url'] !== '';
            }
        }
    }
    if (is_dir(APP_ROOT . '/cache') && is_writable(APP_ROOT . '/cache')) {
        @file_put_contents(upd_cache_file(), json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
    return $res;
}

/** فحوصات الجاهزية قبل التحديث. تعيد قائمة مشاكل (فارغة = جاهز). */
function upd_preflight(): array
{
    $p = [];
    if (!class_exists('ZipArchive')) $p[] = 'امتداد zip غير مفعّل على الخادم.';
    if (!function_exists('sodium_crypto_sign_verify_detached')) $p[] = 'امتداد sodium غير مفعّل (مطلوب للتحقق من توقيع التحديث).';
    if (upd_pubkey() === '') $p[] = 'المفتاح العام للتحقق من التوقيع غير مضبوط (APP_UPDATE_PUBKEY) — لن يُسمح بالتثبيت الآلي.';
    if (!function_exists('curl_init')) $p[] = 'امتداد curl غير مفعّل.';
    foreach (['backups', 'cache'] as $d) {
        if (!is_dir(APP_ROOT . '/' . $d) || !is_writable(APP_ROOT . '/' . $d)) $p[] = "المجلد {$d}/ غير قابل للكتابة.";
    }
    foreach (['includes', 'assets', 'admin'] as $d) {
        if (!is_writable(APP_ROOT . '/' . $d)) $p[] = "المجلد {$d}/ غير قابل للكتابة؛ لن يتمكن النظام من استبدال الملفات.";
    }
    return $p;
}

/* ---------- وضع الصيانة ---------- */

function upd_flag_file(): string
{
    return APP_ROOT . '/cache/maintenance.flag';
}

function upd_maintenance_active(): bool
{
    $f = upd_flag_file();
    return is_file($f) && (time() - (int)@filemtime($f)) < 600;
}

/* ---------- النسخ الاحتياطي ---------- */

function upd_backup_dir(): string
{
    return APP_ROOT . '/backups';
}

function upd_dump_sql(string $path): void
{
    $pdo = db();
    $fp = fopen($path, 'wb');
    if (!$fp) {
        throw new RuntimeException('تعذّر إنشاء ملف النسخة الاحتياطية لقاعدة البيانات.');
    }
    fwrite($fp, "-- " . APP_NAME . " SQL Backup v" . APP_VERSION . " (" . date('c') . ")\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
        $cr = $pdo->query("SHOW CREATE TABLE `{$tbl}`")->fetch(PDO::FETCH_NUM);
        fwrite($fp, "DROP TABLE IF EXISTS `{$tbl}`;\n" . $cr[1] . ";\n\n");
        $st = $pdo->query("SELECT * FROM `{$tbl}`");
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row);
            fwrite($fp, "INSERT INTO `{$tbl}` (`" . implode('`,`', array_keys($row)) . "`) VALUES (" . implode(',', $vals) . ");\n");
        }
        fwrite($fp, "\n");
    }
    fwrite($fp, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fp);
}

/** ينشئ نسخة احتياطية كاملة (كود + قاعدة بيانات) ويعيد اسم المجلد. */
function upd_backup(): string
{
    $name = 'backup-' . date('Ymd-His') . '-v' . APP_VERSION;
    $dir = upd_backup_dir() . '/' . $name;
    if (!@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('تعذّر إنشاء مجلد النسخ الاحتياطي.');
    }
    // 1) الكود
    $zip = new ZipArchive();
    if ($zip->open($dir . '/code.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('تعذّر إنشاء أرشيف الكود.');
    }
    $skip = ['backups', 'cache', 'uploads', 'database', '.git'];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen(APP_ROOT) + 1));
        if (in_array(explode('/', $rel, 2)[0], $skip, true)) continue;
        $zip->addFile($f->getPathname(), $rel);
    }
    $zip->close();
    // 2) قاعدة البيانات
    if (db_driver() === 'sqlite') {
        $p = (string)(cfg('db', [])['sqlite_path'] ?? '');
        $real = $p !== '' ? realpath($p) : false;
        if (!$real || !@copy($real, $dir . '/db.sqlite')) {
            throw new RuntimeException('تعذّر نسخ قاعدة SQLite.');
        }
    } else {
        upd_dump_sql($dir . '/db.sql');
    }
    @file_put_contents($dir . '/info.json', json_encode(['version' => APP_VERSION, 'created' => date('c'), 'driver' => db_driver()]));
    upd_prune_backups(3);
    return $name;
}

function upd_list_backups(): array
{
    $out = [];
    foreach (glob(upd_backup_dir() . '/backup-*', GLOB_ONLYDIR) ?: [] as $d) {
        $n = basename($d);
        $size = 0;
        foreach (glob($d . '/*') ?: [] as $f) $size += (int)@filesize($f);
        $out[] = ['name' => $n, 'time' => (int)@filemtime($d), 'size' => $size,
            'files' => array_map('basename', glob($d . '/{code.zip,db.sql,db.sqlite}', GLOB_BRACE) ?: [])];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

function upd_rmtree(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

function upd_prune_backups(int $keep): void
{
    foreach (array_slice(upd_list_backups(), $keep) as $b) {
        if (preg_match('/^backup-[0-9]{8}-[0-9]{6}-v[0-9.]+$/', $b['name'])) {
            upd_rmtree(upd_backup_dir() . '/' . $b['name']);
        }
    }
}

/* ---------- التطبيق ---------- */

function upd_log(string $msg): void
{
    @file_put_contents(upd_backup_dir() . '/update.log', '[' . date('c') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}

function upd_verify_signature(string $zipFile, string $sigB64): bool
{
    $pk = base64_decode(upd_pubkey(), true);
    $sig = base64_decode(trim($sigB64), true);
    if ($pk === false || $sig === false || strlen($pk) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
        return false;
    }
    $data = file_get_contents($zipFile);
    return $data !== false && sodium_crypto_sign_verify_detached($sig, $data, $pk);
}

/**
 * ينفّذ التحديث. يعيد ['ok'=>bool, 'message'=>string, 'backup'=>string].
 * عند النجاح تكون الملفات قد استُبدلت ويجب إعادة التوجيه لطلب جديد يُكمل ترقية قاعدة البيانات.
 */
function upd_apply(): array
{
    @set_time_limit(600);
    ignore_user_abort(true);
    $backup = '';
    $touched = [];
    $flagSet = false;
    $tmp = APP_ROOT . '/cache/update-tmp';
    $lockFp = null;

    try {
        $problems = upd_preflight();
        if ($problems) {
            return ['ok' => false, 'message' => implode(' ', $problems), 'backup' => ''];
        }
        $lockFp = fopen(upd_backup_dir() . '/.update.lock', 'c');
        if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
            return ['ok' => false, 'message' => 'عملية تحديث أخرى جارية الآن.', 'backup' => ''];
        }
        $info = upd_check(true, 12);
        if (!$info['available']) {
            return ['ok' => false, 'message' => $info['error'] ?: 'لا يوجد تحديث متاح.', 'backup' => ''];
        }
        if ($info['sig_url'] === '') {
            return ['ok' => false, 'message' => 'الإصدار لا يحتوي ملف التوقيع (.sig) فتم رفضه.', 'backup' => ''];
        }

        upd_rmtree($tmp);
        @mkdir($tmp, 0750, true);
        $zipFile = $tmp . '/package.zip';
        [$c1] = upd_http($info['zip_url'], 300, $zipFile);
        [$c2, $sig] = upd_http($info['sig_url'], 20);
        if ($c1 !== 200 || $c2 !== 200 || !is_file($zipFile) || filesize($zipFile) < 1000) {
            throw new RuntimeException('فشل تنزيل حزمة التحديث.');
        }
        if (!upd_verify_signature($zipFile, $sig)) {
            throw new RuntimeException('توقيع الحزمة غير صحيح — أُلغي التحديث حمايةً للموقع.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('الحزمة تالفة.');
        }
        $manifest = json_decode((string)$zip->getFromName('manifest.json'), true);
        if (!is_array($manifest) || ($manifest['version'] ?? '') !== $info['latest'] || !is_array($manifest['files'] ?? null)) {
            throw new RuntimeException('ملف manifest في الحزمة غير صالح أو لا يطابق رقم الإصدار.');
        }
        $files = [];
        $total = 0;
        foreach ($manifest['files'] as $rel => $hash) {
            $rel = (string)$rel;
            if (!upd_safe_rel($rel) || !preg_match('/^[a-f0-9]{64}$/', (string)$hash)) {
                throw new RuntimeException('مسار غير آمن في الحزمة: ' . $rel);
            }
            if (upd_is_protected($rel)) continue;
            $st = $zip->statName($rel);
            if ($st === false) {
                throw new RuntimeException('ملف ناقص في الحزمة: ' . $rel);
            }
            $total += (int)$st['size'];
            $files[$rel] = (string)$hash;
        }
        if ($total > UPD_MAX_UNPACKED || !isset($files['includes/version.php'])) {
            throw new RuntimeException('محتوى الحزمة غير متوقع.');
        }

        // نسخة احتياطية قبل أي تعديل
        $backup = upd_backup();
        upd_log("backup created: {$backup}; updating " . APP_VERSION . " -> {$info['latest']}");

        // وضع الصيانة
        file_put_contents(upd_flag_file(), (string)time());
        $flagSet = true;

        $codeBackup = new ZipArchive();
        $codeBackup->open(upd_backup_dir() . '/' . $backup . '/code.zip');

        foreach ($files as $rel => $hash) {
            $target = APP_ROOT . '/' . $rel;
            $data = $zip->getFromName($rel);
            if ($data === false || hash('sha256', $data) !== $hash) {
                throw new RuntimeException('بصمة الملف لا تطابق: ' . $rel);
            }
            $dir = dirname($target);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                throw new RuntimeException('تعذّر إنشاء المجلد: ' . dirname($rel));
            }
            $touched[] = [$rel, is_file($target)];
            $part = $target . '.upd-new';
            if (@file_put_contents($part, $data) === false || !@rename($part, $target)) {
                @unlink($part);
                throw new RuntimeException('تعذّرت كتابة الملف: ' . $rel);
            }
        }

        // حذف الملفات التي أُزيلت في الإصدار الجديد
        $oldManifest = is_file(APP_ROOT . '/manifest.json') ? json_decode((string)file_get_contents(APP_ROOT . '/manifest.json'), true) : null;
        if (is_array($oldManifest['files'] ?? null)) {
            foreach (array_keys($oldManifest['files']) as $rel) {
                $rel = (string)$rel;
                if (!isset($files[$rel]) && upd_safe_rel($rel) && !upd_is_protected($rel) && is_file(APP_ROOT . '/' . $rel)) {
                    @unlink(APP_ROOT . '/' . $rel);
                }
            }
        }
        file_put_contents(APP_ROOT . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $codeBackup->close();
        $zip->close();
        upd_rmtree($tmp);
        @unlink(upd_cache_file());
        if (function_exists('opcache_reset')) @opcache_reset();
        upd_log("files replaced OK -> {$info['latest']}");
        return ['ok' => true, 'message' => 'استُبدلت الملفات بنجاح.', 'backup' => $backup, 'version' => $info['latest']];
    } catch (Throwable $e) {
        upd_log('FAILED: ' . $e->getMessage());
        $rolled = false;
        if ($backup !== '' && $touched) {
            $rolled = upd_rollback_code($backup, $touched);
        }
        if ($flagSet) @unlink(upd_flag_file());
        upd_rmtree($tmp);
        return ['ok' => false, 'backup' => $backup,
            'message' => $e->getMessage() . ($rolled ? ' — تم التراجع تلقائياً إلى الإصدار السابق.' : '')];
    } finally {
        if ($lockFp) {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }
}

/** يعيد الملفات المعدَّلة إلى حالتها من نسخة الكود الاحتياطية. */
function upd_rollback_code(string $backup, array $touched): bool
{
    $z = new ZipArchive();
    if ($z->open(upd_backup_dir() . '/' . $backup . '/code.zip') !== true) {
        return false;
    }
    $ok = true;
    foreach ($touched as [$rel, $existed]) {
        $target = APP_ROOT . '/' . $rel;
        if ($existed) {
            $d = $z->getFromName($rel);
            if ($d === false || @file_put_contents($target, $d) === false) $ok = false;
        } else {
            @unlink($target);
        }
    }
    $z->close();
    if (function_exists('opcache_reset')) @opcache_reset();
    return $ok;
}

/** استعادة كل الكود من نسخة احتياطية (لا تمسّ قاعدة البيانات). */
function upd_restore_code(string $name): array
{
    if (!preg_match('/^backup-[0-9]{8}-[0-9]{6}-v[0-9.]+$/', $name)) {
        return ['ok' => false, 'message' => 'اسم نسخة غير صالح.'];
    }
    $z = new ZipArchive();
    if ($z->open(upd_backup_dir() . '/' . $name . '/code.zip') !== true) {
        return ['ok' => false, 'message' => 'أرشيف الكود غير موجود.'];
    }
    $n = 0;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $rel = (string)$z->getNameIndex($i);
        if (!upd_safe_rel($rel) || substr($rel, -1) === '/' || upd_is_protected($rel)) continue;
        $d = $z->getFromIndex($i);
        $t = APP_ROOT . '/' . $rel;
        if ($d !== false && (is_dir(dirname($t)) || @mkdir(dirname($t), 0755, true)) && @file_put_contents($t, $d) !== false) $n++;
    }
    $z->close();
    @unlink(upd_cache_file());
    if (function_exists('opcache_reset')) @opcache_reset();
    return ['ok' => true, 'message' => "استُعيد {$n} ملفاً من النسخة {$name}. إن كان التحديث قد غيّر بنية قاعدة البيانات فاستعدها من ملف db أيضاً."];
}

/** يُستدعى في طلب جديد بعد التحديث: يتأكد من ترقية قاعدة البيانات ويرفع وضع الصيانة. */
function upd_finish(): array
{
    try {
        maybe_upgrade_schema();
        $ver = (int)setting('schema_version', '1');
        if ($ver < SCHEMA_VERSION) {
            return ['ok' => false, 'message' => "لم تكتمل ترقية قاعدة البيانات (الإصدار {$ver} من " . SCHEMA_VERSION . ')، راجع سجل الأخطاء.'];
        }
        cache_flush();
        @unlink(upd_flag_file());
        upd_log('finished OK; running ' . APP_VERSION);
        return ['ok' => true, 'message' => 'اكتمل التحديث إلى الإصدار ' . APP_VERSION . '.'];
    } catch (Throwable $e) {
        upd_log('finish FAILED: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'فشلت ترقية قاعدة البيانات: ' . $e->getMessage() . ' — يمكنك استعادة النسخة الاحتياطية من هذه الصفحة.'];
    }
}
