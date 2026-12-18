<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/plugin_manager.php
 *  Description : رفع الإضافات من اللوحة واستبدالها وحذفها
 *  Version     : 1.4.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);

/* ============================================================
 *  مدير الإضافات: رفع إضافة (ZIP) من لوحة التحكم، استبدالها، وحذفها.
 *
 *  الإضافة شيفرة PHP بكامل صلاحيات الموقع، لذلك يُحاط الرفع بحمايات:
 *   - مدير فقط + CSRF + إعادة إدخال كلمة مرور المدير.
 *   - فحص الـ ZIP: مسارات آمنة، لا روابط رمزية، حدود للحجم والعدد، منع ملفات الخادم الخطرة.
 *   - فحص صياغة كل ملفات PHP قبل التثبيت (ملف معطوب لا يُثبَّت).
 *   - لا تُفعَّل الإضافة تلقائياً بعد الرفع.
 *   - عند الاستبدال/الحذف تُنقل النسخة القديمة إلى مجلد النسخ الاحتياطي (لا تُمحى) وتبقى بيانات الإضافة وإعداداتها.
 *  تعطيل الميزة كلياً: 'plugin_upload' => false في includes/config.php.
 * ============================================================ */

function plugin_upload_enabled(): bool
{
    return cfg('plugin_upload', true) !== false && class_exists('ZipArchive');
}

/** حدود الرفع الافتراضية (بالبايت/العدد). */
function plugin_upload_limits(): array
{
    return ['zip' => 20 * 1048576, 'files' => 1500, 'total' => 80 * 1048576, 'file' => 20 * 1048576];
}

function plugin_upload_error_message(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'حجم الملف أكبر من المسموح في إعدادات الخادم (upload_max_filesize = ' . (string)ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_PARTIAL:
            return 'انقطع رفع الملف قبل اكتماله. أعد المحاولة.';
        case UPLOAD_ERR_NO_FILE:
            return 'اختر ملف ZIP للإضافة أولاً.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:
            return 'تعذّر حفظ الملف المرفوع على الخادم (مجلد مؤقت مفقود أو غير قابل للكتابة).';
        default:
            return 'فشل رفع الملف.';
    }
}

/** يحوّل اسماً خاماً (اسم مجلد/ملف ZIP) إلى slug صالح، ويزيل لاحقة الإصدار/الفرع مثل -1.2.0 و -main. */
function plugin_slug_from_name(string $raw): string
{
    $s = strtolower(trim($raw));
    $s = (string)preg_replace('/\.zip$/', '', $s);
    $s = (string)preg_replace('/[^a-z0-9_\-]+/', '-', $s);
    $s = trim($s, '-_');
    for ($i = 0; $i < 2; $i++) {
        $s = (string)preg_replace('/[-_](v?\d+(\.\d+)*|main|master|latest|final)$/', '', $s);
    }
    $s = trim($s, '-_');
    return substr($s, 0, 50);
}

function plugin_rrmdir(string $dir): void
{
    if (function_exists('updater_rrmdir')) {
        updater_rrmdir($dir);
    }
}

function plugin_copy_tree(string $src, string $dst): void
{
    if (!is_dir($dst) && !@mkdir($dst, 0755, true)) {
        throw new RuntimeException('تعذّر إنشاء المجلد: ' . basename($dst));
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $item) {
        $rel = substr(str_replace('\\', '/', $item->getPathname()), strlen(str_replace('\\', '/', $src)) + 1);
        $to = $dst . '/' . $rel;
        if ($item->isDir()) {
            if (!is_dir($to) && !@mkdir($to, 0755, true)) {
                throw new RuntimeException('تعذّر إنشاء المجلد: ' . $rel);
            }
        } elseif (!@copy($item->getPathname(), $to)) {
            throw new RuntimeException('تعذّر نسخ الملف: ' . $rel);
        }
    }
}

/** ينقل مجلداً (rename ثم نسخ+حذف كاحتياط عند اختلاف الأقراص). */
function plugin_move_dir(string $from, string $to): void
{
    if (@rename($from, $to)) {
        return;
    }
    plugin_copy_tree($from, $to);
    plugin_rrmdir($from);
}

function plugin_backups_dir(): string
{
    $d = updater_backups_dir() . '/plugins';
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    return $d;
}

/** يتحقق من ملف ZIP ويعيد [prefix, guessSlug, files[name=>index]] أو يرمي استثناءً برسالة عربية. */
function plugin_zip_scan(ZipArchive $zip): array
{
    $lim = plugin_upload_limits();
    if ($zip->numFiles < 1) {
        throw new RuntimeException('ملف ZIP فارغ.');
    }
    if ($zip->numFiles > $lim['files']) {
        throw new RuntimeException('عدد الملفات داخل الحزمة غير معقول.');
    }
    $bad = ['phar', 'exe', 'dll', 'so', 'sh', 'bat', 'cmd'];
    $files = [];
    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if ($name === '' || $name[0] === '/' || preg_match('~(^|/)\.\.(/|$)~', $name) || strpos($name, "\0") !== false || preg_match('~^[A-Za-z]:~', $name)) {
            throw new RuntimeException('الحزمة تحتوي على مسار غير آمن.');
        }
        if (strpos($name, '__MACOSX/') === 0 || basename($name) === '.DS_Store' || basename($name) === 'Thumbs.db') {
            continue;
        }
        $zip->getExternalAttributesIndex($i, $opsys, $attr);
        if ($opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
            throw new RuntimeException('الحزمة تحتوي على روابط رمزية (symlink) وهذا غير مسموح.');
        }
        if (substr($name, -1) === '/') {
            continue;
        }
        $base = strtolower(basename($name));
        if (in_array($base, ['.htaccess', '.htpasswd', '.user.ini', 'php.ini', 'web.config'], true)) {
            throw new RuntimeException('الحزمة تحتوي على ملف إعدادات خادم غير مسموح: ' . basename($name));
        }
        if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $bad, true)) {
            throw new RuntimeException('الحزمة تحتوي على ملف تنفيذي غير مسموح: ' . basename($name));
        }
        $st = $zip->statIndex($i);
        $size = (int)($st['size'] ?? 0);
        if ($size > $lim['file']) {
            throw new RuntimeException('ملف كبير جداً داخل الحزمة: ' . basename($name));
        }
        $total += $size;
        if ($total > $lim['total']) {
            throw new RuntimeException('حجم محتوى الحزمة بعد فك الضغط كبير جداً.');
        }
        $files[$name] = $i;
    }
    if (!$files) {
        throw new RuntimeException('ملف ZIP لا يحتوي ملفات.');
    }

    if (isset($files['plugin.php'])) {
        return ['', '', $files];
    }
    $tops = [];
    foreach (array_keys($files) as $n) {
        $tops[explode('/', $n)[0]] = true;
    }
    if (count($tops) === 1) {
        $dir = (string)array_key_first($tops);
        if (isset($files[$dir . '/plugin.php'])) {
            return [$dir . '/', $dir, $files];
        }
    }
    throw new RuntimeException('لم يُعثر على الملف الرئيسي plugin.php في جذر الحزمة أو داخل مجلد واحد فيها.');
}

/**
 * يثبّت إضافة من ملف ZIP.
 * @return array{slug:string,name:string,version:string,old_version:?string,replaced:bool,warning:?string,files:int}
 */
function plugin_install_from_zip(string $zipPath, string $origName, string $slugOverride = '', bool $allowReplace = false): array
{
    if (!plugin_upload_enabled()) {
        throw new RuntimeException('رفع الإضافات معطَّل على هذا الموقع.');
    }
    $lim = plugin_upload_limits();
    if (!is_file($zipPath) || filesize($zipPath) > $lim['zip']) {
        throw new RuntimeException('حجم ملف ZIP أكبر من الحد المسموح (' . format_bytes($lim['zip']) . ').');
    }
    @set_time_limit(120);

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        throw new RuntimeException('ملف ZIP غير صالح أو تالف.');
    }

    $stage = APP_ROOT . '/cache/stage_plg_' . bin2hex(random_bytes(6));
    try {
        [$prefix, $guess, $files] = plugin_zip_scan($zip);

        $slug = $slugOverride !== '' ? plugin_slug_from_name($slugOverride) : plugin_slug_from_name($guess !== '' ? $guess : $origName);
        if (!plugin_valid_slug($slug)) {
            throw new RuntimeException('تعذّر استنتاج اسم مجلد صالح للإضافة (أحرف لاتينية صغيرة وأرقام و - و _ فقط). اكتب «اسم المجلد» يدوياً في النموذج.');
        }
        if (!@mkdir($stage, 0755, true)) {
            throw new RuntimeException('تعذّر إنشاء مجلد التجهيز المؤقت (تأكد من صلاحيات الكتابة على cache/).');
        }

        // فك الضغط يدوياً مع عدّ البايتات الفعلية (لا نثق بالحجم المعلن)
        $written = 0;
        $count = 0;
        foreach ($files as $name => $idx) {
            if ($prefix !== '' && strpos($name, $prefix) !== 0) {
                continue; // خارج المجلد الرئيسي (ملفات هامشية)
            }
            $rel = substr($name, strlen($prefix));
            if ($rel === '' || substr($rel, -1) === '/') {
                continue;
            }
            $dest = $stage . '/' . $rel;
            if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) {
                throw new RuntimeException('تعذّر إنشاء مجلد داخل الإضافة.');
            }
            $in = $zip->getStream($name);
            $out = @fopen($dest, 'wb');
            if (!$in || !$out) {
                throw new RuntimeException('تعذّر فك ملف: ' . basename($name));
            }
            $n = 0;
            while (!feof($in)) {
                $buf = fread($in, 65536);
                if ($buf === false) {
                    break;
                }
                $n += strlen($buf);
                $written += strlen($buf);
                if ($n > $lim['file'] || $written > $lim['total']) {
                    fclose($in);
                    fclose($out);
                    throw new RuntimeException('حجم الملفات بعد فك الضغط يتجاوز الحد المسموح.');
                }
                fwrite($out, $buf);
            }
            fclose($in);
            fclose($out);
            @chmod($dest, 0644);
            $count++;
        }
        $zip->close();

        // الترويسة إلزامية
        $meta = plugin_parse_header($stage . '/plugin.php');
        if (empty($meta['name'])) {
            throw new RuntimeException('plugin.php لا يحوي ترويسة «Plugin Name:» — هذا ليس ملف إضافة صالحاً (راجع docs/EXTENDING.md).');
        }
        $version = preg_match('/^[0-9A-Za-z.\-+]{1,30}$/', (string)($meta['version'] ?? '')) ? (string)$meta['version'] : '0.0.0';

        // فحص صياغة كل ملفات PHP قبل أي تثبيت
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && preg_match('/\.(php[0-9]?|phtml|inc)$/i', $f->getFilename()) && $f->getSize() < 2 * 1048576) {
                try {
                    token_get_all((string)file_get_contents($f->getPathname()), TOKEN_PARSE);
                } catch (ParseError $e) {
                    $relf = substr(str_replace('\\', '/', $f->getPathname()), strlen($stage) + 1);
                    throw new RuntimeException("خطأ في صياغة PHP داخل الإضافة ({$relf} سطر {$e->getLine()}): " . $e->getMessage());
                }
            }
        }

        // تحذير (لا منع) إن كانت غير متوافقة مع هذه النسخة
        $warning = plugin_incompat_reason([
            'requires_api'  => (int)($meta['requires_api'] ?? 1),
            'requires_core' => (string)($meta['requires_core'] ?? ''),
        ]);

        // التثبيت / الاستبدال
        $dest = plugins_dir() . '/' . $slug;
        $oldVersion = null;
        $backupDir = null;
        if (!is_dir(plugins_dir()) && !@mkdir(plugins_dir(), 0755, true)) {
            throw new RuntimeException('تعذّر إنشاء مجلد custom/plugins/.');
        }
        if (is_dir($dest)) {
            if (!$allowReplace) {
                $cur = is_file($dest . '/plugin.php') ? (plugin_parse_header($dest . '/plugin.php')['version'] ?? '?') : '?';
                throw new RuntimeException("الإضافة «{$slug}» مثبّتة بالفعل (v{$cur}). فعّل خيار «استبدال الإضافة المثبّتة» لتحديثها (تبقى إعداداتها وبياناتها).");
            }
            $oldVersion = is_file($dest . '/plugin.php') ? (string)(plugin_parse_header($dest . '/plugin.php')['version'] ?? '') : '';
            $backupDir = plugin_backups_dir() . '/' . $slug . '_v' . preg_replace('/[^0-9A-Za-z.\-]/', '', $oldVersion ?: 'x') . '_' . date('Ymd_His');
            plugin_move_dir($dest, $backupDir);
        }
        try {
            plugin_move_dir($stage, $dest);
        } catch (Throwable $e) {
            if ($backupDir !== null && is_dir($backupDir)) {
                plugin_rrmdir($dest);
                plugin_move_dir($backupDir, $dest); // أعد القديمة
            }
            throw new RuntimeException('فشل نسخ ملفات الإضافة: ' . $e->getMessage());
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        plugin_discover(true);
        do_action('plugin_installed', $slug, $version, $oldVersion);

        return ['slug' => $slug, 'name' => (string)$meta['name'], 'version' => $version, 'old_version' => $oldVersion, 'replaced' => $oldVersion !== null, 'warning' => $warning, 'files' => $count];
    } finally {
        try {
            $zip->close();
        } catch (Throwable $e) {
        }
        plugin_rrmdir($stage);
    }
}

/** يحذف إضافة معطّلة بنقل مجلدها إلى النسخ الاحتياطي (تبقى إعداداتها وجداولها في قاعدة البيانات). */
function plugin_remove(string $slug): ?string
{
    if (!plugin_valid_slug($slug)) {
        return 'اسم إضافة غير صالح.';
    }
    $dir = plugins_dir() . '/' . $slug;
    if (!is_dir($dir)) {
        return 'الإضافة غير موجودة.';
    }
    if (plugin_is_active($slug)) {
        return 'عطّل الإضافة أولاً ثم احذفها.';
    }
    $ver = is_file($dir . '/plugin.php') ? (string)(plugin_parse_header($dir . '/plugin.php')['version'] ?? '') : '';
    $to = plugin_backups_dir() . '/' . $slug . '_v' . preg_replace('/[^0-9A-Za-z.\-]/', '', $ver ?: 'x') . '_removed_' . date('Ymd_His');
    try {
        plugin_move_dir($dir, $to);
    } catch (Throwable $e) {
        return 'تعذّر حذف مجلد الإضافة: ' . $e->getMessage();
    }
    plugin_discover(true);
    do_action('plugin_removed', $slug);
    return null;
}
