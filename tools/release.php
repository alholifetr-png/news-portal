<?php
declare(strict_types=1);
/**
 * أداة المطوّر لإصدار نسخ جديدة (تعمل من سطر الأوامر فقط).
 *
 *   php tools/release.php keygen            توليد زوج مفاتيح التوقيع (مرة واحدة)
 *   php tools/release.php build 1.0.1       بناء حزم الإصدار داخل dist/
 *
 * ينتج build:
 *   newsportal-1.0.1.zip       حزمة التحديث (يقرؤها نظام التحديث في المواقع)
 *   newsportal-1.0.1.zip.sig   التوقيع (Ed25519)
 *   newsportal-1.0.1.zip.sha256
 *   newsportal-1.0.1-full.zip  حزمة تثبيت جديد (تتضمن install/)
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$root = dirname(__DIR__);
$cmd = $argv[1] ?? '';

function die_msg(string $m): never { fwrite(STDERR, $m . "\n"); exit(1); }

if ($cmd === 'keygen') {
    if (!function_exists('sodium_crypto_sign_keypair')) die_msg('امتداد sodium مطلوب.');
    $keyFile = $root . '/release.key';
    if (is_file($keyFile)) die_msg('release.key موجود مسبقاً. احذفه فقط إن أردت مفتاحاً جديداً (ستنكسر التحديثات للمواقع القديمة).');
    $kp = sodium_crypto_sign_keypair();
    $pub = base64_encode(sodium_crypto_sign_publickey($kp));
    $sec = base64_encode(sodium_crypto_sign_secretkey($kp));
    file_put_contents($keyFile, $sec . "\n");
    @chmod($keyFile, 0600);
    $vf = $root . '/includes/version.php';
    $s = (string)file_get_contents($vf);
    $s = preg_replace("~const APP_UPDATE_PUBKEY = '[^']*';~", "const APP_UPDATE_PUBKEY = '{$pub}';", $s, 1, $n);
    if (!$n) die_msg('تعذّر تعديل version.php');
    file_put_contents($vf, $s);
    echo "تم. المفتاح العام كُتب في includes/version.php:\n{$pub}\n\n";
    echo "المفتاح السري محفوظ في release.key (لا ترفعه إلى GitHub!).\n";
    echo "أضف محتواه كسر (Secret) في المستودع باسم UPDATE_SIGNING_KEY:\n{$sec}\n";
    exit(0);
}

if ($cmd === 'build') {
    $ver = $argv[2] ?? '';
    if (!preg_match('/^\d+\.\d+\.\d+$/', $ver)) die_msg('الاستخدام: php tools/release.php build X.Y.Z');
    if (!class_exists('ZipArchive')) die_msg('امتداد zip مطلوب.');
    $secB64 = getenv('UPDATE_SIGNING_KEY') ?: (is_file($root . '/release.key') ? trim((string)file_get_contents($root . '/release.key')) : '');
    $sec = $secB64 !== '' ? base64_decode($secB64, true) : false;
    if ($sec === false || strlen($sec) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) die_msg('مفتاح التوقيع مفقود: ضع release.key أو متغير UPDATE_SIGNING_KEY.');

    // المفتاح العام في version.php يجب أن يطابق السري
    $vs = (string)file_get_contents($root . '/includes/version.php');
    if (!preg_match("~APP_UPDATE_PUBKEY = '([^']+)'~", $vs, $m) || base64_decode($m[1], true) !== sodium_crypto_sign_publickey_from_secretkey($sec)) {
        die_msg('المفتاح العام في includes/version.php لا يطابق مفتاح التوقيع.');
    }
    if (strpos($vs, "'OWNER/REPO'") !== false) fwrite(STDERR, "تحذير: APP_UPDATE_REPO لم يُضبط بعد.\n");

    $excludeTop = ['.git', '.github', 'tools', 'dist', 'backups', 'cache', 'uploads', 'database', 'release.key', 'includes/config.php', 'includes/installed.lock', 'assets/css/custom.css', 'manifest.json'];
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        $top = explode('/', $rel, 2)[0];
        if (in_array($rel, $excludeTop, true) || in_array($top, ['.git', '.github', 'tools', 'dist', 'backups', 'cache', 'uploads'], true)) continue;
        if ($top === 'database' && $rel !== 'database/schema.sql') continue;
        if (preg_match('~\.(sqlite|upd-new)$~', $rel) || $rel === '.gitignore') continue;
        $files[$rel] = $f->getPathname();
    }
    ksort($files);

    // نسخة version.php بالإصدار الجديد
    $verPhp = preg_replace("~const APP_VERSION = '[^']*';~", "const APP_VERSION = '{$ver}';", $vs, 1, $n);
    if (!$n) die_msg('تعذّر ضبط APP_VERSION');

    $content = fn(string $rel): string => $rel === 'includes/version.php' ? $verPhp : (string)file_get_contents($files[$rel]);

    $dist = $root . '/dist';
    if (!is_dir($dist)) mkdir($dist, 0755, true);

    // حزمة التحديث (بدون install/)
    $manifestFiles = [];
    foreach ($files as $rel => $_) {
        if (in_array(explode('/', $rel, 2)[0], ['install', 'database'], true)) continue;
        $manifestFiles[$rel] = hash('sha256', $content($rel));
    }
    $manifest = json_encode(['name' => 'newsportal', 'version' => $ver, 'built' => gmdate('c'), 'files' => $manifestFiles], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    $upd = "$dist/newsportal-$ver.zip";
    @unlink($upd);
    $z = new ZipArchive();
    $z->open($upd, ZipArchive::CREATE);
    $z->addFromString('manifest.json', $manifest);
    foreach ($manifestFiles as $rel => $_) $z->addFromString($rel, $content($rel));
    $z->close();
    $sig = base64_encode(sodium_crypto_sign_detached((string)file_get_contents($upd), $sec));
    file_put_contents($upd . '.sig', $sig . "\n");
    file_put_contents($upd . '.sha256', hash_file('sha256', $upd) . '  newsportal-' . $ver . ".zip\n");

    // حزمة التثبيت الكامل
    $full = "$dist/newsportal-$ver-full.zip";
    @unlink($full);
    $z = new ZipArchive();
    $z->open($full, ZipArchive::CREATE);
    $pre = 'newsportal/';
    foreach ($files as $rel => $_) $z->addFromString($pre . $rel, $content($rel));
    $z->addFromString($pre . 'manifest.json', $manifest);
    foreach (['uploads/.htaccess', 'uploads/index.html', 'cache/.htaccess', 'backups/.htaccess', 'backups/index.html', 'database/.htaccess', 'database/index.html'] as $keep) {
        if (is_file("$root/$keep")) $z->addFile("$root/$keep", $pre . $keep);
    }
    $z->close();
    echo "تم بناء الإصدار $ver في dist/ :\n";
    foreach (glob("$dist/newsportal-$ver*") as $f) printf("  %-40s %s KB\n", basename($f), number_format(filesize($f) / 1024, 1));
    exit(0);
}

echo "الأوامر: keygen | build X.Y.Z\n";
