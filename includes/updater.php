<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/updater.php
 *  Description : التحديث عبر GitHub + التوقيع الرقمي + النسخ الاحتياطي وحماية التخصيصات
 *  Version     : 2.2.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/* ============================================================
 *  التحديث عبر GitHub Releases + التحقق بتوقيع Ed25519 + الباك آب والاسترجاع التلقائي
 * ============================================================ */

function updater_backups_dir(): string
{
    // الأفضل ضبط 'backup_dir' في config.php على مسار خارج مجلد الويب (النسخ تحوي قاعدة البيانات كاملة)
    $cfgDir = trim((string)cfg('backup_dir', ''));
    $dir = $cfgDir !== '' ? rtrim($cfgDir, '/\\') : APP_ROOT . '/cache/backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (is_dir($dir) && is_writable($dir)) {
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
        if (!is_file($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', '');
        }
    }
    return $dir;
}

function updater_valid_repo(string $repo): bool
{
    return preg_match('/^[A-Za-z0-9_.\-]+\/[A-Za-z0-9_.\-]+$/', trim($repo)) === 1;
}

function updater_repo(): string
{
    $cfgRepo = trim((string)cfg('update_repo', ''));
    if ($cfgRepo !== '' && updater_valid_repo($cfgRepo)) {
        return $cfgRepo;
    }
    $constRepo = defined('APP_UPDATE_REPO') ? trim((string)APP_UPDATE_REPO) : '';
    return updater_valid_repo($constRepo) ? $constRepo : '';
}

function updater_pubkey_bytes(): ?string
{
    if (!defined('APP_UPDATE_PUBKEY') || !function_exists('sodium_crypto_sign_verify_detached')) {
        return null;
    }
    // 'update_pubkey' في config.php يتغلّب على الثابت (فلا يضيع ضبط الموزّع عند استبدال version.php بالتحديث)
    $pubStr = trim((string)cfg('update_pubkey', '')) !== '' ? trim((string)cfg('update_pubkey', '')) : trim((string)APP_UPDATE_PUBKEY);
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

function updater_verify_signature(string $zipPath, ?string $sigContent): void
{
    $pub = updater_pubkey_bytes();
    if ($pub === null) {
        // الفشل المغلق: لا يُسمح بتثبيت حزمة غير موثّقة إلا بإذن صريح في config.php ('allow_unsigned_updates' => true)
        if (cfg('allow_unsigned_updates', false) === true) {
            return;
        }
        throw new RuntimeException('تعذّر التحقق من توقيع الحزمة: إضافة sodium أو المفتاح العام (APP_UPDATE_PUBKEY) غير متوفرين. تم رفض التحديث لحماية النظام.');
    }
    if ($sigContent === null || trim($sigContent) === '') {
        throw new RuntimeException('حزمة التحديث غير موقّعة رقمياً (ملف .sig مفقود).');
    }

    $sig = null;
    $trimmed = trim($sigContent);
    if (strlen($sigContent) === SODIUM_CRYPTO_SIGN_BYTES) {
        $sig = $sigContent;
    } elseif (preg_match('/^[0-9a-fA-F]{128}$/', $trimmed)) {
        $sig = hex2bin($trimmed) ?: null;
    } else {
        $dec = base64_decode($trimmed, true);
        if ($dec !== false && strlen($dec) === SODIUM_CRYPTO_SIGN_BYTES) {
            $sig = $dec;
        }
    }

    if ($sig === null || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
        throw new RuntimeException('توقيع الحزمة (Ed25519) غير صالح.');
    }
    $data = (string)file_get_contents($zipPath);
    if (!sodium_crypto_sign_verify_detached($sig, $data, $pub)) {
        throw new RuntimeException('فشل التحقق من توقيع الحزمة الرقمي! تم رفض التحديث لحماية النظام.');
    }
}

/** يسمح فقط بروابط https لنطاقات GitHub المعروفة (يمنع SSRF وتسريب التوكن لمضيف آخر). */
function updater_url_allowed(string $url): bool
{
    $p = parse_url($url);
    if (!is_array($p) || strtolower((string)($p['scheme'] ?? '')) !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['port'])) {
        return false;
    }
    $h = strtolower((string)$p['host']);
    foreach (['api.github.com', 'github.com', 'codeload.github.com'] as $ok) {
        if ($h === $ok) {
            return true;
        }
    }
    return (bool)preg_match('/(^|\.)githubusercontent\.com$/', $h);
}

function updater_curl_base(): array
{
    $o = [
        CURLOPT_USERAGENT      => 'NewsPortal/' . APP_VERSION,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if (defined('CURLPROTO_HTTPS')) {
        $o[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        $o[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    return $o;
}

function updater_valid_tag(string $tag): bool
{
    return preg_match('/^[vV]?\d{1,4}(\.\d{1,4}){0,3}(-[0-9A-Za-z.]{1,20})?$/', $tag) === 1;
}

function updater_check(bool $force = false): ?array
{
    $repo = updater_repo();
    if ($repo === '') {
        return null;
    }

    $cacheKey = 'github_release_' . md5($repo);
    if (!$force) {
        $cached = cache_get($cacheKey, 21600);
        if (is_array($cached)) {
            return $cached;
        }
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'إضافة cURL غير مفعّلة على السيرفر.'];
    }

    $token = trim((string)setting('github_token', ''));
    $headers = [
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
    ];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $ch = curl_init('https://api.github.com/repos/' . $repo . '/releases/latest');
    curl_setopt_array($ch, updater_curl_base() + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err || !$res || $code >= 400) {
        $msg = $code === 404 ? 'لم يُعثر على إصدارات (Releases) في المستودع.' : ("تعذّر الاتصال بـ GitHub (HTTP {$code}) " . $err);
        $out = ['ok' => false, 'error' => $msg, 'checked_at' => now()];
        if (!$force) {
            cache_set($cacheKey, $out);
        }
        return $out;
    }

    $data = json_decode((string)$res, true);
    if (!is_array($data) || empty($data['tag_name'])) {
        return ['ok' => false, 'error' => 'استجابة غير صالحة من GitHub.', 'checked_at' => now()];
    }

    $tag = (string)$data['tag_name'];
    if (!updater_valid_tag($tag)) {
        return ['ok' => false, 'error' => 'وسم الإصدار في GitHub بصيغة غير صالحة.', 'checked_at' => now()];
    }
    $ver = ltrim($tag, 'vV ');
    $downloadUrl = (string)($data['zipball_url'] ?? '');
    $sigUrl = '';

    foreach (($data['assets'] ?? []) as $asset) {
        $nm = (string)($asset['name'] ?? '');
        $u = $token !== '' ? (string)($asset['url'] ?? $asset['browser_download_url'] ?? '') : (string)($asset['browser_download_url'] ?? '');
        if ($u === '') {
            continue;
        }
        if (preg_match('/\.zip$/i', $nm)) {
            $downloadUrl = $u;
        } elseif (preg_match('/\.sig$/i', $nm)) {
            $sigUrl = $u;
        }
    }

    if ($downloadUrl !== '' && !updater_url_allowed($downloadUrl)) {
        $downloadUrl = '';
    }
    if ($sigUrl !== '' && !updater_url_allowed($sigUrl)) {
        $sigUrl = '';
    }
    $htmlUrl = (string)($data['html_url'] ?? '');
    if (!preg_match('~^https://github\.com/[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+/releases/~', $htmlUrl)) {
        $htmlUrl = '';
    }

    $info = [
        'ok'           => true,
        'repo'         => $repo,
        'tag'          => $tag,
        'version'      => $ver,
        'has_update'   => version_compare($ver, APP_VERSION, '>'),
        'title'        => (string)($data['name'] ?? $tag),
        'notes'        => (string)($data['body'] ?? ''),
        'published_at' => (string)($data['published_at'] ?? ''),
        'html_url'     => $htmlUrl,
        'download_url' => $downloadUrl,
        'sig_url'      => $sigUrl,
        'checked_at'   => now(),
    ];
    cache_set($cacheKey, $info);
    return $info;
}

function updater_has_available(): ?array
{
    static $done = false, $res = null;
    if ($done) {
        return $res;
    }
    $done = true;
    $repo = updater_repo();
    if ($repo === '') {
        return null;
    }
    // كاش النتيجة سلباً أو إيجاباً لتقليل أي عمل عند كل تحميل لوحة
    $ck = 'github_release_' . md5($repo);
    $cached = cache_get($ck, 21600);
    if (is_array($cached) && !empty($cached['ok'])) {
        $res = !empty($cached['has_update']) ? $cached : null;
        return $res;
    }
    // لا نضرب شبكة GitHub هنا — يُحدَّث من صفحة التحديثات فقط
    cache_set($ck, ['ok' => 1, 'has_update' => 0], 3600);
    return null;
}

function updater_export_sql(): string
{
    if (db_driver() === 'sqlite') {
        return '';
    }
    $pdo = db();
    $out = "-- Backup v" . APP_VERSION . " (" . date('c') . ")\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
        $tblEsc = str_replace('`', '``', (string)$tbl);
        $cr = $pdo->query("SHOW CREATE TABLE `{$tblEsc}`")->fetch(PDO::FETCH_NUM);
        $out .= "DROP TABLE IF EXISTS `{$tblEsc}`;\n" . $cr[1] . ";\n\n";
        $st = $pdo->query("SELECT * FROM `{$tblEsc}`");
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row);
            $colsEsc = array_map(fn($c) => str_replace('`', '``', (string)$c), array_keys($row));
            $out .= "INSERT INTO `{$tblEsc}` (`" . implode('`,`', $colsEsc) . "`) VALUES (" . implode(',', $vals) . ");\n";
        }
        $out .= "\n";
    }
    return $out . "SET FOREIGN_KEY_CHECKS=1;\n";
}

function updater_restore_sql(string $sql): void
{
    if (trim($sql) === '' || db_driver() === 'sqlite') {
        return;
    }
    $pdo = db();
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $buf = '';
    foreach (preg_split('/\r?\n/', $sql) ?: [] as $line) {
        $trim = trim($line);
        if ($trim === '' || strpos($trim, '--') === 0) {
            continue;
        }
        $buf .= $line . "\n";
        if (substr($trim, -1) === ';') {
            $pdo->exec($buf);
            $buf = '';
        }
    }
    if (trim($buf) !== '') {
        $pdo->exec($buf);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

function updater_is_excluded(string $rel): bool
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    foreach (['uploads/', 'cache/', '.git/', 'node_modules/'] as $pre) {
        if ($rel === rtrim($pre, '/') || strpos($rel, $pre) === 0) {
            return true;
        }
    }
    return false;
}

function updater_is_protected(string $rel): bool
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if (updater_is_excluded($rel)) {
        return true;
    }
    if ($rel === 'includes/config.php' || $rel === 'includes/secret.key.php' || $rel === 'assets/css/custom.css') {
        return true;
    }
    // مسارات إضافية يحميها العميل بنفسه: 'update_protect' => ['assets/img/logo.png', 'my-folder/'] في config.php
    foreach ((array)cfg('update_protect', []) as $pr) {
        $pr = ltrim(str_replace('\\', '/', (string)$pr), '/');
        if ($pr === '' || strpos($pr, '..') !== false) {
            continue;
        }
        if ($rel === $pr || (substr($pr, -1) === '/' && strpos($rel, $pr) === 0)) {
            return true;
        }
    }
    // مجلد custom/ ملك العميل: لا يُستبدل ولا يُحذف أي ملف موجود فيه؛ يُسمح فقط بإنشاء ملفات هيكلية ناقصة
    if (strpos($rel, 'custom/') === 0 && is_file(APP_ROOT . '/' . $rel)) {
        return true;
    }
    // .htaccess الجذر قد يحوي تعديلات الاستضافة: لا يُستبدل إن وُجد (النسخة الحديثة تصل باسم .htaccess.dist)
    if ($rel === '.htaccess' && is_file(APP_ROOT . '/.htaccess')) {
        return true;
    }
    if (preg_match('/^database\/.*\.sqlite(-wal|-shm)?$/i', $rel)) {
        return true;
    }
    // لا نعيد إنشاء مجلد التنصيب/الأدوات إذا حذفه المدير (إجراء أمني موصى به)
    foreach (['install/', 'tools/'] as $pre) {
        if (strpos($rel, $pre) === 0 && !is_dir(APP_ROOT . '/' . rtrim($pre, '/'))) {
            return true;
        }
    }
    return false;
}

/* ---------- بصمة سلامة الملفات: لاكتشاف تعديل العميل لملفات النظام قبل استبدالها ---------- */

function updater_integrity_path(?string $root = null): string
{
    return ($root ?? APP_ROOT) . '/includes/integrity.json';
}

/** ملفات تتبَّع بصمتها: كل ملفات النظام عدا ما هو خاص بالعميل/الموقع. */
function updater_is_tracked(string $rel): bool
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '' || $rel === 'includes/integrity.json' || $rel === 'includes/config.php' || $rel === '.htaccess' || $rel === 'assets/css/custom.css') {
        return false;
    }
    foreach (['uploads/', 'cache/', 'custom/', 'database/data', '.git/', 'node_modules/'] as $pre) {
        if (strpos($rel, $pre) === 0) {
            return false;
        }
    }
    return !preg_match('/\.sqlite(-wal|-shm)?$/i', $rel);
}

/** بصمة SHA-256 للملف؛ نهايات الأسطر تُوحَّد في الملفات النصية حتى لا يغيّرها FTP بوضع ASCII. */
function updater_file_hash(string $path): ?string
{
    if (!is_file($path)) {
        return null;
    }
    $data = (string)file_get_contents($path);
    if (preg_match('/\.(php|js|css|sql|md|json|html|svg|dist|txt)$/i', $path) || basename($path) === '.htaccess') {
        $data = str_replace("\r\n", "\n", $data);
    }
    return hash('sha256', $data);
}

/** بصمات الإصدار المثبّت حالياً (أو null إن لم تتوفر، كالإصدارات الأقدم من 1.4.0). */
function updater_local_integrity(): ?array
{
    $f = updater_integrity_path();
    if (!is_file($f)) {
        return null;
    }
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) && is_array($d['files'] ?? null) ? $d : null;
}

/**
 * ملفات النظام التي عدّلها العميل يدوياً بعد التثبيت (بصمتها تخالف بصمة الإصدار المثبّت).
 * إن مُرِّر $pkgRoot يُقتصر على الملفات التي ستُستبدل فعلاً بمحتوى مختلف من الحزمة.
 * @return string[]
 */
function updater_modified_core_files(?string $pkgRoot = null): array
{
    $man = updater_local_integrity();
    if ($man === null) {
        return [];
    }
    $out = [];
    foreach ($man['files'] as $rel => $hash) {
        if (!is_string($rel) || !updater_is_tracked($rel) || updater_is_protected($rel)) {
            continue;
        }
        $local = updater_file_hash(APP_ROOT . '/' . $rel);
        if ($local === null || $local === $hash) {
            continue; // محذوف أو سليم
        }
        if ($pkgRoot !== null) {
            $pk = updater_file_hash($pkgRoot . '/' . $rel);
            if ($pk === null || $pk === $local) {
                continue; // الحزمة لا تمسّه أو تطابق نسخة العميل
            }
        }
        $out[] = $rel;
    }
    sort($out);
    return $out;
}

/** ينسخ ملفات النظام المعدَّلة يدوياً إلى custom/_modified_core/<تاريخ> (محمي من التحديث ومشمول بالنسخ الاحتياطي). */
function updater_preserve_modified(array $rels, string $newVer): ?string
{
    if (!$rels) {
        return null;
    }
    $dirName = date('Ymd_His') . '_v' . preg_replace('/[^0-9A-Za-z._\-]/', '', APP_VERSION) . '_to_v' . preg_replace('/[^0-9A-Za-z._\-]/', '', $newVer);
    $base = APP_ROOT . '/custom/_modified_core/' . $dirName;
    foreach ($rels as $rel) {
        $dest = $base . '/' . $rel;
        if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) {
            throw new RuntimeException('تعذّر حفظ نسخة من ملف عدّلته يدوياً قبل استبداله: ' . $rel);
        }
        if (!@copy(APP_ROOT . '/' . $rel, $dest)) {
            throw new RuntimeException('تعذّر حفظ نسخة من ملف عدّلته يدوياً قبل استبداله: ' . $rel);
        }
    }
    @file_put_contents($base . '/README.txt', "ملفات نظام كنت قد عدّلتها يدوياً، حُفظت هنا قبل أن يستبدلها التحديث (من v" . APP_VERSION . " إلى v{$newVer}).\n"
        . "لا تعدّل ملفات النظام مباشرة؛ انقل تعديلك إلى custom/ (خطافات/CSS/JS) كما في docs/EXTENDING.md، أو قارن هذه النسخ بالجديدة وادمج ما تحتاجه.\n");
    return $dirName;
}

/** يقرأ APP_VERSION من includes/version.php داخل الحزمة المفكوكة (دون تنفيذها). */
function updater_package_version(string $srcRoot): ?string
{
    $f = $srcRoot . '/includes/version.php';
    if (!is_file($f)) {
        return null;
    }
    return preg_match("/const\s+APP_VERSION\s*=\s*'([0-9A-Za-z._\-]+)'/", (string)file_get_contents($f), $m) ? $m[1] : null;
}

function updater_create_backup(): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('إضافة ZipArchive غير مفعّلة على السيرفر.');
    }
    @set_time_limit(180);
    $dir = updater_backups_dir();
    if (!is_writable($dir)) {
        throw new RuntimeException('مجلد النسخ الاحتياطي غير قابل للكتابة.');
    }

    // لاحقة عشوائية: اسم النسخة غير قابل للتخمين حتى لو لم يمنع السيرفر الوصول لمجلد cache/
    $name = 'backup_v' . preg_replace('/[^0-9A-Za-z._\-]/', '', APP_VERSION) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.zip';
    $zipPath = $dir . '/' . $name;

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('تعذّر إنشاء ملف النسخة الاحتياطية.');
    }

    $root = str_replace('\\', '/', (string)realpath(APP_ROOT));
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $full = str_replace('\\', '/', $file->getPathname());
        $rel = ltrim(substr($full, strlen($root)), '/');
        // بيانات الاتصال بقاعدة البيانات وملف SQLite لا يدخلان في أرشيف الملفات (الأخير يُضاف منفصلاً)
        if (updater_is_excluded($rel) || $rel === 'includes/config.php' || $rel === 'includes/secret.key.php' || preg_match('/^database\/.*\.sqlite(-wal|-shm)?$/i', $rel)) {
            continue;
        }
        $zip->addFile($full, 'files/' . $rel);
    }

    if (db_driver() === 'sqlite') {
        $sp = cfg('db', [])['sqlite_path'] ?? (APP_ROOT . '/database/data.sqlite');
        if (is_file($sp)) {
            $zip->addFile($sp, 'backup_db.sqlite');
        }
    } else {
        $zip->addFromString('backup_db.sql', updater_export_sql());
    }
    $zip->addFromString('meta.json', (string)json_encode(['version' => APP_VERSION, 'created_at' => now()], JSON_UNESCAPED_UNICODE));
    $zip->close();
    @chmod($zipPath, 0640);

    // نسخة إضافية على Cloudflare R2 إن فُعّل (فشل الرفع السحابي لا يُفشل النسخة المحلية)
    r2_backup_push($zipPath, $name);

    return $name;
}

function updater_list_backups(): array
{
    $dir = updater_backups_dir();
    $files = glob($dir . '/backup_*.zip') ?: [];
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    return array_map(fn($f) => [
        'name' => basename($f),
        'size' => (int)filesize($f),
        'date' => date('Y-m-d H:i:s', (int)filemtime($f)),
    ], $files);
}

function updater_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

function updater_restore_from_zip(string $backupZipPath, array $addedFiles = []): void
{
    $zip = new ZipArchive();
    if ($zip->open($backupZipPath) !== true) {
        throw new RuntimeException('تعذّر فتح ملف النسخة الاحتياطية للاسترجاع.');
    }

    foreach ($addedFiles as $rel) {
        $p = APP_ROOT . '/' . ltrim($rel, '/');
        if (is_file($p)) {
            @unlink($p);
        }
    }

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->getNameIndex($i);
        if (!is_string($entry) || $entry === '' || preg_match('~(^|[/\\\\])\.\.([/\\\\]|$)~', $entry) || $entry[0] === '/' || strpos($entry, '\\') !== false || strpos($entry, "\0") !== false) {
            continue;
        }
        if (strpos($entry, 'files/') === 0) {
            $rel = substr($entry, 6);
            if ($rel === '' || substr($rel, -1) === '/' || updater_is_excluded($rel) || $rel === 'includes/config.php') {
                continue;
            }
            $dest = APP_ROOT . '/' . $rel;
            $d = dirname($dest);
            if (!is_dir($d)) {
                @mkdir($d, 0755, true);
            }
            $data = $zip->getFromIndex($i);
            if ($data !== false) {
                @file_put_contents($dest, $data, LOCK_EX);
            }
        }
    }

    if (db_driver() === 'sqlite') {
        $sp = cfg('db', [])['sqlite_path'] ?? (APP_ROOT . '/database/data.sqlite');
        $dbData = $zip->getFromName('backup_db.sqlite');
        if ($dbData !== false && $sp) {
            @file_put_contents($sp, $dbData, LOCK_EX);
        }
    } else {
        $sql = $zip->getFromName('backup_db.sql');
        if ($sql !== false) {
            updater_restore_sql($sql);
        }
    }
    $zip->close();
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
}

function updater_apply_zip(string $pkgZipPath, ?string $sigContent = null): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('إضافة ZipArchive غير مفعّلة على السيرفر.');
    }
    @set_time_limit(180);

    updater_verify_signature($pkgZipPath, $sigContent);

    $backupName = updater_create_backup();
    $backupPath = updater_backups_dir() . '/' . $backupName;

    $stage = APP_ROOT . '/cache/stage_' . bin2hex(random_bytes(6));
    if (!@mkdir($stage, 0755, true)) {
        throw new RuntimeException('تعذّر إنشاء مجلد فك التحديث المؤقت.');
    }

    $added = [];
    $preservedDir = null;
    $modified = [];
    try {
        $zip = new ZipArchive();
        if ($zip->open($pkgZipPath) !== true) {
            throw new RuntimeException('ملف التحديث المضغوط (ZIP) غير صالح أو تالف.');
        }

        if ($zip->numFiles > 5000) {
            $zip->close();
            throw new RuntimeException('ملف التحديث يحتوي على عدد ملفات غير معقول.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if ($name === '' || $name[0] === '/' || preg_match('~(^|/)\.\.(/|$)~', $name) || strpos($name, "\0") !== false || preg_match('~^[A-Za-z]:~', $name)) {
                $zip->close();
                throw new RuntimeException('ملف التحديث يحتوي على مسار غير آمن.');
            }
            $zip->getExternalAttributesIndex($i, $opsys, $attr);
            if ($opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
                $zip->close();
                throw new RuntimeException('ملف التحديث يحتوي على روابط رمزية (symlink) وهذا غير مسموح.');
            }
            $st = $zip->statIndex($i);
            $total += (int)($st['size'] ?? 0);
            if ($total > 250 * 1048576) {
                $zip->close();
                throw new RuntimeException('حجم محتوى ملف التحديث بعد فك الضغط كبير جداً.');
            }
        }
        if (!$zip->extractTo($stage)) {
            $zip->close();
            throw new RuntimeException('فشل استخراج ملفات التحديث.');
        }
        $zip->close();

        $srcRoot = $stage;
        $entries = array_values(array_diff(scandir($stage) ?: [], ['.', '..']));
        if (count($entries) === 1 && is_dir($stage . '/' . $entries[0])) {
            $sub = $stage . '/' . $entries[0];
            $subEntries = array_values(array_diff(scandir($sub) ?: [], ['.', '..']));
            if (is_file($sub . '/includes/bootstrap.php') || is_file($sub . '/index.php')) {
                $srcRoot = $sub;
            } elseif (count($subEntries) === 1 && is_dir($sub . '/' . $subEntries[0])) {
                $srcRoot = $sub . '/' . $subEntries[0];
            }
        }

        if (!is_file($srcRoot . '/includes/bootstrap.php') && !is_file($srcRoot . '/index.php')) {
            throw new RuntimeException('الحزمة المرفوعة لا تحتوي على ملفات النظام الصحيحة.');
        }

        $newVer = updater_package_version($srcRoot);
        if ($newVer === null) {
            throw new RuntimeException('تعذّر تحديد إصدار الحزمة (includes/version.php مفقود أو غير صالح).');
        }
        // منع هجوم «التخفيض»: إعادة تثبيت إصدار قديم موقّع وفيه ثغرات معروفة
        if (version_compare($newVer, APP_VERSION, '<') && cfg('allow_downgrade', false) !== true) {
            throw new RuntimeException("الحزمة (v{$newVer}) أقدم من الإصدار الحالي (v" . APP_VERSION . ') — تم رفض التخفيض.');
        }

        // حماية تعديلات العميل اليدوية على ملفات النظام: تُحفظ نسخة منها قبل الاستبدال
        $modified = updater_modified_core_files($srcRoot);
        $preservedDir = updater_preserve_modified($modified, $newVer);

        do_action('before_update', $newVer, APP_VERSION);

        $srcRootNorm = str_replace('\\', '/', (string)realpath($srcRoot));
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($srcRootNorm, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        $count = 0;
        foreach ($it as $file) {
            if ($file->isLink() || is_link($file->getPathname()) || !$file->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($full, strlen($srcRootNorm)), '/');
            if ($rel === '' || updater_is_protected($rel)) {
                continue;
            }
            $dest = APP_ROOT . '/' . $rel;
            $destDir = dirname($dest);
            if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
                throw new RuntimeException("تعذّر إنشاء المجلد: {$rel}");
            }
            $existed = is_file($dest);
            if (!@copy($full, $dest)) {
                throw new RuntimeException("فشل كتابة الملف: {$rel}");
            }
            if (!$existed) {
                $added[] = $rel;
            }
            $count++;
        }

        if ($count === 0) {
            throw new RuntimeException('لم يتم تحديث أي ملف من الحزمة.');
        }

        if (!is_file(APP_ROOT . '/includes/bootstrap.php') || !is_file(APP_ROOT . '/includes/config.php')) {
            throw new RuntimeException('فشل التحقق من سلامة الملفات الأساسية بعد التحديث.');
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        db_val('SELECT 1');
        if (function_exists('maybe_upgrade_schema')) {
            maybe_upgrade_schema();
        }
        cache_flush();

        if ($preservedDir !== null) {
            try {
                set_setting('update_preserved', (string)json_encode(['dir' => $preservedDir, 'files' => $modified, 'at' => now(), 'version' => $newVer], JSON_UNESCAPED_UNICODE));
            } catch (Throwable $e) {
            }
        }
        r2_backup_local_cleanup($backupName); // بعد نجاح التحديث فقط (النسخة المحلية لازمة للاسترجاع التلقائي قبل ذلك)
        return ['backup' => $backupName, 'files_updated' => $count, 'preserved_dir' => $preservedDir, 'preserved_files' => $modified];
    } catch (Throwable $e) {
        if ($preservedDir !== null) {
            updater_rrmdir(APP_ROOT . '/custom/_modified_core/' . $preservedDir);
        }
        try {
            updater_restore_from_zip($backupPath, $added);
            cache_flush();
        } catch (Throwable $re) {
            throw new RuntimeException($e->getMessage() . ' — وفشل الاسترجاع التلقائي: ' . $re->getMessage());
        }
        throw new RuntimeException('فشل التحديث وتم استرجاع جميع الملفات وقاعدة البيانات كما كانت بنجاح. السبب: ' . $e->getMessage());
    } finally {
        updater_rrmdir($stage);
    }
}

function updater_download_github(string $url, bool $isText = false): string
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('إضافة cURL غير مفعّلة.');
    }
    if (!updater_url_allowed($url)) {
        throw new RuntimeException('رابط التنزيل غير مسموح (يجب أن يكون https من نطاقات GitHub فقط).');
    }
    $token = trim((string)setting('github_token', ''));
    $headers = ['Accept: ' . ($isText ? 'application/octet-stream, text/plain' : 'application/octet-stream')];
    // التوكن يُرسل فقط إلى api.github.com (لا يُرسل لأي مضيف آخر حتى عند التحويل)
    if ($token !== '' && strtolower((string)parse_url($url, PHP_URL_HOST)) === 'api.github.com') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $maxBytes = $isText ? 8192 : 100 * 1048576;
    $progress = static function ($r, $dlTotal, $dlNow) use ($maxBytes) {
        return ($dlNow > $maxBytes) ? 1 : 0; // مقاطعة التنزيل عند تجاوز الحد
    };

    if ($isText) {
        $ch = curl_init($url);
        curl_setopt_array($ch, updater_curl_base() + [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_NOPROGRESS     => false,
            CURLOPT_PROGRESSFUNCTION => $progress,
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!$res || $code >= 400) {
            throw new RuntimeException("فشل تنزيل ملف التوقيع الرقمي (HTTP {$code}).");
        }
        return (string)$res;
    }

    $tmp = APP_ROOT . '/cache/gh_pkg_' . bin2hex(random_bytes(6)) . '.zip';
    $fp = @fopen($tmp, 'wb');
    @chmod($tmp, 0600);
    if (!$fp) {
        throw new RuntimeException('تعذّر إنشاء ملف التحميل المؤقت.');
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, updater_curl_base() + [
        CURLOPT_FILE           => $fp,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_NOPROGRESS     => false,
        CURLOPT_PROGRESSFUNCTION => $progress,
    ]);
    $ok = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    fclose($fp);

    if (!$ok || $code >= 400 || !is_file($tmp) || filesize($tmp) < 200) {
        @unlink($tmp);
        throw new RuntimeException("فشل تنزيل حزمة التحديث من GitHub (HTTP {$code}) {$err}");
    }
    return $tmp;
}