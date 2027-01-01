<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/upload.php
 *  Description : رفع الصور والفيديو ومعالجتها وفحصها أمنياً
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

function uploads_dir(): string
{
    return APP_ROOT . '/uploads';
}

function ensure_dir(string $dir): void
{
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('تعذّر إنشاء مجلد الرفع. تأكد من صلاحيات الكتابة على مجلد uploads.');
    }
}

function upload_error_text(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'حجم الملف أكبر من الحد المسموح به في إعدادات السيرفر (upload_max_filesize / post_max_size).';
        case UPLOAD_ERR_PARTIAL:
            return 'تم رفع جزء من الملف فقط، أعد المحاولة.';
        case UPLOAD_ERR_NO_FILE:
            return 'لم يتم اختيار ملف.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
            return 'تعذّر حفظ الملف على السيرفر.';
        default:
            return 'حدث خطأ غير متوقع أثناء الرفع.';
    }
}

function normalize_files(array $f): array
{
    if (!isset($f['name'])) {
        return [];
    }
    if (!is_array($f['name'])) {
        return [$f];
    }
    $out = [];
    foreach (array_keys($f['name']) as $i) {
        $out[] = [
            'name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
            'error' => $f['error'][$i], 'size' => $f['size'][$i],
        ];
    }
    return $out;
}

function assert_uploaded(array $f): void
{
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_error_text($err));
    }
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($tmp === '' || (!is_uploaded_file($tmp) && !defined('APP_TESTING'))) {
        throw new RuntimeException('ملف الرفع غير صالح.');
    }
}

function save_uploaded_image(array $f): array
{
    assert_uploaded($f);
    $max = max(1, (int)setting('max_image_mb', 8)) * 1048576;
    if ((int)$f['size'] > $max) {
        throw new RuntimeException('حجم الصورة يتجاوز الحد المسموح (' . format_bytes($max) . ').');
    }
    return store_image_from_path((string)$f['tmp_name'], (string)($f['name'] ?? ''));
}

function store_image_from_path(string $tmp, string $originalName = ''): array
{
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
    if (!isset($types[$mime])) {
        throw new RuntimeException('نوع الملف غير مدعوم. الصيغ المسموحة: JPG, PNG, WEBP, GIF.');
    }

    // فحص أمني شامل: البصمة الثنائية + كامل الملف + ClamAV
    if (function_exists('scan_uploaded_media')) {
        scan_uploaded_media($tmp, 'image', $mime, $originalName);
    }

    $info = @getimagesize($tmp);
    if (!$info || $info[0] < 1 || $info[1] < 1) {
        throw new RuntimeException('الملف ليس صورة صالحة.');
    }
    if ($info[0] * $info[1] > 40000000) {
        throw new RuntimeException('أبعاد الصورة كبيرة جداً.');
    }
    if (!function_exists('imagecreatefromstring')) {
        throw new RuntimeException('إضافة GD غير مفعّلة على السيرفر.');
    }

    $raw = (string)file_get_contents($tmp);
    $img = @imagecreatefromstring($raw);
    if (!$img) {
        throw new RuntimeException('تعذّرت قراءة الصورة، قد تكون تالفة.');
    }
    if (function_exists('imagepalettetotruecolor') && !imageistruecolor($img)) {
        @imagepalettetotruecolor($img);
    }

    $ext = $types[$mime];
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $o = (int)($exif['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) {
            $rot = imagerotate($img, $angle, 0);
            if ($rot) {
                $img = $rot;
            }
        }
    }

    $w = imagesx($img);
    $h = imagesy($img);
    $maxDim = 2400;
    if (max($w, $h) > $maxDim) {
        $r = $maxDim / max($w, $h);
        $img = gd_resize($img, (int)round($w * $r), (int)round($h * $r), $ext !== 'jpg');
        $w = imagesx($img);
        $h = imagesy($img);
    }

    $sub = 'images/' . date('Y') . '/' . date('m');
    ensure_dir(uploads_dir() . '/' . $sub);
    $base = random_name();
    $useWebp = $ext !== 'gif' && function_exists('imagewebp');

    if ($ext === 'gif') {
        $full = $sub . '/' . $base . '.gif';
        $isAnimated = preg_match_all('/\x00\x21\xF9\x04/', $raw) > 1;
        if ($isAnimated) {
            if (preg_match('/\AGIF8[79]a/', $raw) !== 1 || substr(rtrim($raw, "\x00\r\n\t "), -1) !== ';') {
                throw new RuntimeException('بنية صورة GIF غير صالحة أو تحتوي على بيانات زائدة.');
            }
            if (!@copy($tmp, uploads_dir() . '/' . $full)) {
                throw new RuntimeException('تعذّر حفظ الصورة.');
            }
            @chmod(uploads_dir() . '/' . $full, 0644);
        } else {
            gd_save($img, uploads_dir() . '/' . $full, 'gif');
        }
        $storedMime = $mime;
    } elseif ($useWebp) {
        $full = $sub . '/' . $base . '.webp';
        gd_save($img, uploads_dir() . '/' . $full, 'webp', 86);
        $storedMime = 'image/webp';
    } else {
        $full = $sub . '/' . $base . '.' . $ext;
        gd_save($img, uploads_dir() . '/' . $full, $ext);
        $storedMime = $mime;
    }

    $thumbExt = $useWebp ? 'webp' : (in_array($ext, ['png', 'webp'], true) ? $ext : 'jpg');
    $thumbRel = $sub . '/' . $base . '_t.' . $thumbExt;
    $tw = min(640, $w);
    $th = (int)round($h * ($tw / $w));
    $thumb = gd_resize($img, $tw, max(1, $th), $thumbExt !== 'jpg');
    gd_save($thumb, uploads_dir() . '/' . $thumbRel, $thumbExt, 82);

    $size = (int)@filesize(uploads_dir() . '/' . $full);
    $title = trim((string)pathinfo($originalName, PATHINFO_FILENAME));
    $title = mb_substr(preg_replace('/[_\-]+/', ' ', $title) ?? '', 0, 150);

    // رفع اختياري إلى Cloudflare R2 (عند الفشل يبقى الملف محلياً دون تعطيل الرفع)
    $full = r2_offload($full, $storedMime);
    $thumbRel = r2_offload($thumbRel);

    // مقاسات وسيطة ونسخ AVIF للصور المحلية فقط (ليس GIF ولا المرفوعة إلى R2)
    if ($ext !== 'gif' && strncmp($full, 'r2:', 3) !== 0) {
        make_image_variants($img, $full);
    }

    return [
        'path' => $full, 'thumb' => $thumbRel, 'width' => $w, 'height' => $h,
        'size' => $size, 'mime' => $storedMime, 'title' => $title,
    ];
}

function gd_resize($src, int $w, int $h, bool $alpha)
{
    $dst = imagecreatetruecolor($w, $h);
    if ($alpha) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
    return $dst;
}

function gd_save($img, string $path, string $ext, int $quality = 86): void
{
    $ok = false;
    switch ($ext) {
        case 'png':
            imagesavealpha($img, true);
            $ok = imagepng($img, $path, 7);
            break;
        case 'gif':
            $ok = function_exists('imagegif') ? imagegif($img, $path) : imagepng($img, $path, 7);
            break;
        case 'webp':
            if (function_exists('imagewebp')) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = imagewebp($img, $path, $quality);
            } else {
                $ok = imagejpeg($img, $path, $quality);
            }
            break;
        default:
            $ok = imagejpeg($img, $path, $quality);
    }
    if (!$ok) {
        throw new RuntimeException('تعذّر حفظ الصورة على السيرفر.');
    }
    @chmod($path, 0644);
}

function save_uploaded_video(array $f): array
{
    assert_uploaded($f);
    $max = max(1, (int)setting('max_video_mb', 200)) * 1048576;
    if ((int)$f['size'] > $max) {
        throw new RuntimeException('حجم الفيديو يتجاوز الحد المسموح (' . format_bytes($max) . ').');
    }
    $tmp = (string)$f['tmp_name'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
    $map = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/ogg' => 'ogv', 'application/ogg' => 'ogv'];
    if (!isset($map[$mime])) {
        throw new RuntimeException('صيغة الفيديو غير مدعومة. المسموح: MP4 و WEBM و OGG.');
    }

    // فحص أمني شامل للفيديو (البصمة الثنائية + حقن الشيفرات + ClamAV)
    if (function_exists('scan_uploaded_media')) {
        scan_uploaded_media($tmp, 'video', $mime, (string)($f['name'] ?? ''));
    }

    $sub = 'videos/' . date('Y') . '/' . date('m');
    ensure_dir(uploads_dir() . '/' . $sub);
    $rel = $sub . '/' . random_name() . '.' . $map[$mime];
    $dest = uploads_dir() . '/' . $rel;
    $moved = is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : @copy($tmp, $dest);
    if (!$moved) {
        throw new RuntimeException('تعذّر حفظ الفيديو على السيرفر.');
    }
    @chmod($dest, 0644);
    $size = (int)filesize($dest);
    return ['path' => r2_offload($rel, $mime), 'size' => $size, 'mime' => $mime];
}

function make_image_variants($img, string $rel): void
{
    $w = imagesx($img);
    $h = imagesy($img);
    $info = pathinfo($rel);
    $base = uploads_dir() . '/' . $info['dirname'] . '/' . $info['filename'];
    $avif = function_exists('imageavif');
    try {
        foreach (array_unique([400, 800, 1200, $w]) as $tw) {
            if ($tw > $w) {
                continue;
            }
            $v = $tw === $w ? $img : gd_resize($img, $tw, max(1, (int)round($h * $tw / $w)), $info['extension'] !== 'jpg');
            if ($tw !== $w) {
                gd_save($v, $base . '_w' . $tw . '.' . $info['extension'], $info['extension'], 82);
            }
            if ($avif) {
                imagepalettetotruecolor($v);
                imagesavealpha($v, true);
                $out = $base . '_w' . $tw . '.avif';
                // بعض نسخ GD تنتج ملفاً فارغاً إن لم يتوفر مُرمِّز AVIF
                if (!@imageavif($v, $out, 60, 8) || !filesize($out)) {
                    @unlink($out);
                    $avif = false;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('image variants: ' . $e->getMessage()); // لا نُفشل الرفع بسبب النسخ الإضافية
    }
}

function delete_upload(?string $rel): void
{
    if (!$rel) {
        return;
    }
    if (is_r2_path($rel)) { // ملف على Cloudflare R2
        r2_delete_rel(r2_strip($rel));
        return;
    }
    $base = realpath(uploads_dir());
    $file = realpath(uploads_dir() . '/' . $rel);
    if ($base && $file && strpos($file, $base . DIRECTORY_SEPARATOR) === 0 && is_file($file)) {
        @unlink($file);
        $info = pathinfo($file);
        foreach (glob($info['dirname'] . '/' . $info['filename'] . '_w*') ?: [] as $variant) {
            @unlink($variant);
        }
    }
}

/**
 * تحليل روابط الفيديو: يوتيوب، فيميو، ديلي موشن، Streamable، Google Drive، OK.ru، VK،
 * أو رابط ملف فيديو مباشر على سيرفر (MP4 / WebM / OGV / M4V / MOV).
 */
function parse_video_url(string $url, bool $allowAnyDirectUrl = false): ?array
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\x00-\x20\x7f"\'<>]/', $url)) {
        return null;
    }
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
        return ['youtube', $m[1]];
    }
    if (preg_match('~vimeo\.com/(?:video/)?(\d+)~i', $url, $m)) {
        return ['vimeo', $m[1]];
    }
    if (preg_match('~(?:dailymotion\.com/(?:embed/)?video/|dai\.ly/)([A-Za-z0-9]+)~i', $url, $m)) {
        return ['dailymotion', $m[1]];
    }
    if (preg_match('~dailymotion\.com/player(?:\.html)?\?(?:[^#]*&)?video=([A-Za-z0-9]+)~i', $url, $m)) {
        return ['dailymotion', $m[1]];
    }
    if (preg_match('~streamable\.com/(?:e/)?([A-Za-z0-9]+)~i', $url, $m)) {
        return ['streamable', $m[1]];
    }
    if (preg_match('~drive\.google\.com/file/d/([A-Za-z0-9_-]+)~i', $url, $m)) {
        return ['gdrive', $m[1]];
    }
    if (preg_match('~ok\.ru/video(?:embed)?/(\d+)~i', $url, $m)) {
        return ['okru', $m[1]];
    }
    if (preg_match('~vk\.com/video(-?\d+)_(\d+)~i', $url, $m)) {
        return ['vk', $m[1] . '_' . $m[2]];
    }

    // رابط ملف فيديو مباشر على سيرفر (http/https أو مسار نسبي داخل الموقع)
    $isHttp = preg_match('~^https?://[^\s/?#]+~i', $url) === 1;
    $isLocal = preg_match('~^/(?!/)[^\s?#]+~', $url) === 1;
    if ($isHttp || $isLocal) {
        $path = (string)parse_url($url, PHP_URL_PATH);
        if (preg_match('~\.(mp4|webm|ogv|ogg|m4v|mov)$~i', $path)) {
            return ['url', $url];
        }
        if ($allowAnyDirectUrl && $isHttp) {
            return ['url', $url];
        }
    }

    return null;
}