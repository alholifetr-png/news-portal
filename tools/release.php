<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : tools/release.php
 *  Description : أداة الإصدار: build / sign / keygen / stamp / check
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}
$cmd = $argv[1] ?? '';
if (in_array($cmd, ['keygen', 'sign'], true) && !function_exists('sodium_crypto_sign_keypair')) {
    fwrite(STDERR, "Sodium extension is required.\n");
    exit(1);
}

const HDR_MARK = 'News Portal | نيوز بورتال';

function rel_version(string $root): array
{
    $v = (string)file_get_contents($root . '/includes/version.php');
    $ver = preg_match("/const\s+APP_VERSION\s*=\s*'([^']+)'/", $v, $m) ? $m[1] : 'dev';
    $api = preg_match('/const\s+APP_API_VERSION\s*=\s*(\d+)/', $v, $m) ? (int)$m[1] : 1;
    return [$ver, $api];
}

function hdr_is_stampable(string $rel): bool
{
    $base = basename($rel);
    $isHt = $base === '.htaccess' || $base === '.htaccess.dist';
    if (preg_match('~^(docs|\.git|node_modules|assets/js/vendor)/~', $rel) || $rel === 'includes/config.php' || $rel === 'includes/secret.key.php') {
        return false;
    }
    if (preg_match('~^(custom|uploads|cache)/~', $rel)) {
        return in_array($rel, ['custom/.htaccess', 'uploads/.htaccess', 'cache/.htaccess', 'cache/backups/.htaccess'], true);
    }
    return $isHt || (bool)preg_match('/\.(php|js|css|sql)$/', $rel);
}

function hdr_style(string $rel): string
{
    $base = basename($rel);
    if ($base === '.htaccess' || $base === '.htaccess.dist') {
        return 'hash';
    }
    return str_ends_with($rel, '.sql') ? 'dash' : 'block';
}

function hdr_build(string $rel, string $desc, string $ver, int $api): string
{
    $lines = [
        '==============================================================',
        HDR_MARK,
        '--------------------------------------------------------------',
        'File        : ' . $rel,
        'Description : ' . $desc,
        'Version     : ' . $ver . ' (Hooks API ' . $api . ')',
        'Author      : خضر الحليفي — https://alrase.site',
        'Copyright   : © alrase.site — جميع الحقوق محفوظة',
        '==============================================================',
    ];
    $style = hdr_style($rel);
    if ($style === 'block') {
        return "/**\n" . implode("\n", array_map(fn($l) => ' * ' . (str_starts_with($l, '=') || str_starts_with($l, '-') ? '' : ' ') . $l, $lines)) . "\n */\n";
    }
    $pre = $style === 'hash' ? '# ' : '-- ';
    return implode("\n", array_map(fn($l) => $pre . $l, $lines)) . "\n";
}

function hdr_strip(string $src, string $rel): string
{
    $style = hdr_style($rel);
    if ($style === 'block') {
        $blk = '\/\*\*\n \* =+\n \*  ' . preg_quote(HDR_MARK, '/') . '\n.*?\n \*\/\n';
        if (preg_match('/\A<\?php\n' . $blk . '\?>\n/su', $src, $m)) {
            return substr($src, strlen($m[0]));
        }
        if (preg_match('/\A<\?php\n' . $blk . '/su', $src, $m)) {
            return "<?php\n" . substr($src, strlen($m[0]));
        }
        if (preg_match('/\A' . $blk . '/su', $src, $m)) {
            return substr($src, strlen($m[0]));
        }
        return $src;
    }
    $p = $style === 'hash' ? '# ' : '-- ';
    $re = '/\A' . preg_quote($p, '/') . '=+\n' . preg_quote($p . HDR_MARK, '/') . '\n(?:' . preg_quote($p, '/') . '[^\n]*\n)*?' . preg_quote($p, '/') . '=+\n/su';
    return preg_match($re, $src, $m) ? substr($src, strlen($m[0])) : $src;
}

function hdr_apply(string $src, string $rel, string $desc, string $ver, int $api): string
{
    $src = hdr_strip($src, $rel);
    $h = hdr_build($rel, $desc, $ver, $api);
    if (hdr_style($rel) === 'block' && str_ends_with($rel, '.php')) {
        if (str_starts_with($src, "<?php\n")) {
            return "<?php\n" . $h . substr($src, 6);
        }
        return "<?php\n" . $h . "?>\n" . $src;
    }
    return $h . $src;
}

function hdr_list(string $root): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) {
            $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
            if (hdr_is_stampable($rel)) {
                $out[] = $rel;
            }
        }
    }
    sort($out);
    return $out;
}

function hdr_stamp_all(string $root, bool $write): array
{
    [$ver, $api] = rel_version($root);
    $map = require __DIR__ . '/headers.map.php';
    $changed = $missing = [];
    foreach (hdr_list($root) as $rel) {
        if (!isset($map[$rel])) {
            $missing[] = $rel;
            continue;
        }
        $src = (string)file_get_contents($root . '/' . $rel);
        $new = hdr_apply($src, $rel, (string)$map[$rel], $ver, $api);
        if ($new !== $src) {
            $changed[] = $rel;
            if ($write) {
                file_put_contents($root . '/' . $rel, $new);
            }
        }
    }
    return ['changed' => $changed, 'missing' => $missing, 'version' => $ver];
}

function integ_is_tracked(string $rel): bool
{
    if ($rel === 'includes/integrity.json' || $rel === 'includes/config.php' || $rel === '.htaccess' || $rel === 'assets/css/custom.css') {
        return false;
    }
    foreach (['uploads/', 'cache/', 'custom/', 'database/data', '.git/', 'node_modules/'] as $pre) {
        if (strpos($rel, $pre) === 0) {
            return false;
        }
    }
    return !preg_match('/\.sqlite(-wal|-shm)?$/i', $rel);
}

function integ_hash(string $path): string
{
    $data = (string)file_get_contents($path);
    if (preg_match('/\.(php|js|css|sql|md|json|html|svg|dist|txt)$/i', $path) || basename($path) === '.htaccess') {
        $data = str_replace("\r\n", "\n", $data);
    }
    return hash('sha256', $data);
}

function build_min_css(string $root): void
{
    $out = '';
    foreach (['site', 'extras', 'comments', 'reader', 'enhance', 'stories', 'mobile'] as $name) {
        $css = (string)file_get_contents($root . '/assets/css/' . $name . '.css');
        // حذف التعليقات والمسافات البادئة والأسطر الفارغة فقط (ضغط آمن)
        $css = (string)preg_replace('~/\*.*?\*/~s', '', $css);
        $out .= (string)preg_replace('~^[ \t]+|[ \t\r]+$|^\n~m', '', $css) . "\n";
    }
    file_put_contents($root . '/assets/css/front.min.css', $out);
}

if ($cmd === 'min') {
    build_min_css(dirname(__DIR__));
    hdr_stamp_all(dirname(__DIR__), true);
    echo "Built assets/css/front.min.css\n";
    exit(0);
}

if ($cmd === 'stamp') {
    $root = dirname(__DIR__);
    $r = hdr_stamp_all($root, true);
    if ($r['missing']) {
        fwrite(STDERR, "ملفات بلا وصف في tools/headers.map.php:\n  " . implode("\n  ", $r['missing']) . "\n");
        exit(1);
    }
    echo 'Stamped v' . $r['version'] . ': ' . count($r['changed']) . " file(s) updated.\n";
    exit(0);
}

if ($cmd === 'check') {
    $root = dirname(__DIR__);
    $r = hdr_stamp_all($root, false);
    if ($r['missing'] || $r['changed']) {
        fwrite(STDERR, "ترويسات ناقصة/قديمة (شغّل: php tools/release.php stamp):\n  " . implode("\n  ", array_merge($r['missing'], $r['changed'])) . "\n");
        exit(1);
    }
    echo 'OK: all headers match v' . $r['version'] . ".\n";
    exit(0);
}

if ($cmd === 'keygen') {
    $kp = sodium_crypto_sign_keypair();
    $pub = base64_encode(sodium_crypto_sign_publickey($kp));
    $sec = base64_encode(sodium_crypto_sign_secretkey($kp));
    echo "Public Key (ضعها في APP_UPDATE_PUBKEY داخل includes/version.php):\n{$pub}\n\n";
    echo "Secret Key (احتفظ بها سراً للتوقيع ولا ترفعها على السيرفر أو GitHub):\n{$sec}\n";
    exit(0);
}

if ($cmd === 'sign') {
    $zipFile = $argv[2] ?? '';
    $secB64 = $argv[3] ?? '';
    if (!$zipFile || !is_file($zipFile) || !$secB64) {
        fwrite(STDERR, "Usage: php tools/release.php sign <package.zip> <SECRET_KEY_BASE64>\n");
        exit(1);
    }
    $sec = base64_decode($secB64, true);
    if ($sec === false || strlen($sec) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        fwrite(STDERR, "Invalid secret key.\n");
        exit(1);
    }
    $sig = sodium_crypto_sign_detached((string)file_get_contents($zipFile), $sec);
    $outFile = $zipFile . '.sig';
    file_put_contents($outFile, base64_encode($sig));
    echo "Signed successfully: {$outFile}\n";
    exit(0);
}

if ($cmd === 'build') {
    if (!class_exists('ZipArchive')) {
        fwrite(STDERR, "ZipArchive extension is required.\n");
        exit(1);
    }
    $root = dirname(__DIR__);
    build_min_css($root);
    $st = hdr_stamp_all($root, true);
    if ($st['missing']) {
        fwrite(STDERR, "ملفات بلا وصف في tools/headers.map.php:\n  " . implode("\n  ", $st['missing']) . "\n");
        exit(1);
    }
    $ver = $st['version'];
    $out = $argv[2] ?? ($root . '/../news-portal-v' . $ver . '.zip');
    $keep = ['custom/.htaccess', 'custom/index.html', 'custom/README.md', 'custom/plugins/index.html', 'custom/assets/index.html',
        'uploads/.htaccess', 'uploads/index.html', 'cache/.htaccess', 'cache/index.html', 'cache/backups/.htaccess', 'cache/backups/index.html'];
    $skipPrefix = ['uploads/', 'cache/', 'custom/', '.git/', 'node_modules/'];
    @unlink($out);
    $zip = new ZipArchive();
    if ($zip->open($out, ZipArchive::CREATE) !== true) {
        fwrite(STDERR, "Cannot create {$out}\n");
        exit(1);
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    $n = 0;
    $hashes = [];
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
        // حزمة واحدة للتركيب والتحديث: لا تحمل .htaccess حتى لا تستبدل تعديلات العميل (المثبّت ينشئه من .htaccess.dist)
        $skip = $rel === '.htaccess' || $rel === 'includes/config.php' || $rel === 'includes/secret.key.php' || (bool)preg_match('/\.sqlite(-wal|-shm)?$/i', $rel);
        foreach ($skipPrefix as $pre) {
            if (strpos($rel, $pre) === 0 && !in_array($rel, $keep, true)) {
                $skip = true;
            }
        }
        if (!$skip && $rel !== 'includes/integrity.json') {
            $zip->addFile($f->getPathname(), 'news-portal/' . $rel);
            $n++;
            if (integ_is_tracked($rel)) {
                $hashes[$rel] = integ_hash($f->getPathname());
            }
        }
    }
    ksort($hashes);
    $zip->addFromString('news-portal/includes/integrity.json', (string)json_encode(['app' => 'news-portal', 'version' => $ver, 'files' => $hashes], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    $n++;
    $zip->close();
    echo "Built {$out} ({$n} files, v{$ver}).\nNext: php tools/release.php sign {$out} <SECRET_KEY_BASE64>\n";
    exit(0);
}

echo "Commands:\n  php tools/release.php min     (يدمج أنماط الموقع ويضغطها)\n  php tools/release.php stamp   (يضع/يحدّث الترويسات التعريفية في كل الملفات)\n  php tools/release.php check   (يتحقق من الترويسات)\n  php tools/release.php build [out.zip]\n  php tools/release.php keygen\n  php tools/release.php sign <package.zip> <SECRET_KEY_BASE64>\n";