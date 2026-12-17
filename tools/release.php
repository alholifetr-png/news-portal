<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}
if (!function_exists('sodium_crypto_sign_keypair')) {
    fwrite(STDERR, "Sodium extension is required.\n");
    exit(1);
}

$cmd = $argv[1] ?? '';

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

echo "Commands:\n  php tools/release.php keygen\n  php tools/release.php sign <package.zip> <SECRET_KEY_BASE64>\n";