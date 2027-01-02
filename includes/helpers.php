<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/helpers.php
 *  Description : دوال مساعدة عامة (روابط، تواريخ، تنسيق، أمان البروكسي)
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cfg(string $key, $default = null)
{
    $c = $GLOBALS['CONFIG'] ?? [];
    return $c[$key] ?? $default;
}

/** هل الطلب وارد عبر بروكسي عكسي موثوق (مدرج في trusted_proxies أو loopback محلي)؟ */
function is_trusted_proxy_request(): bool
{
    $remote = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    if ($remote === '127.0.0.1' || $remote === '::1') {
        return true;
    }
    $trusted = (array)cfg('trusted_proxies', []);
    if (!$trusted) {
        return false;
    }
    foreach ($trusted as $range) {
        if (ip_in_cidr($remote, (string)$range)) {
            return true;
        }
    }
    return false;
}

function is_https(): bool
{
    if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443')) {
        return true;
    }
    if (!is_trusted_proxy_request()) {
        return false;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
        return true;
    }
    $cfv = (string)($_SERVER['HTTP_CF_VISITOR'] ?? '');
    return $cfv !== '' && stripos($cfv, '"https"') !== false;
}

function detect_base_path(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $c = cfg('base_path');
    if (is_string($c)) {
        return $cached = rtrim($c, '/');
    }
    $root = str_replace('\\', '/', (string)realpath(APP_ROOT));
    $dr = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
    $doc = $dr !== '' ? str_replace('\\', '/', (string)realpath($dr)) : '';
    if ($doc !== '' && $root !== '' && strpos($root, $doc) === 0) {
        return $cached = rtrim(substr($root, strlen($doc)), '/');
    }
    $dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
    $dir = (string)preg_replace('~/(admin|staff|install|api)$~', '', $dir);
    return $cached = ($dir === '/' || $dir === '.' ? '' : rtrim($dir, '/'));
}

function url(string $path = ''): string
{
    return detect_base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $f = APP_ROOT . '/assets/' . $path;
    $v = is_file($f) ? (string)filemtime($f) : APP_VERSION;
    return url('assets/' . $path) . '?v=' . $v;
}

/** ملفات أنماط الموقع العام بالترتيب */
const FRONT_CSS = ['css/site.css', 'css/extras.css', 'css/comments.css', 'css/reader.css', 'css/enhance.css', 'css/stories.css', 'css/mobile.css'];

/** الملف المدمج المضغوط إن كان محدّثاً، وإلا الملفات الأصلية (عند تعديلها يدوياً) */
function front_css_files(): array
{
    $min = APP_ROOT . '/assets/css/front.min.css';
    if (is_file($min)) {
        $t = (int)filemtime($min) + 300; // هامش لفروق التوقيت عند فك الحزمة
        foreach (FRONT_CSS as $f) {
            if ((int)@filemtime(APP_ROOT . '/assets/' . $f) > $t) {
                return FRONT_CSS;
            }
        }
        return ['css/front.min.css'];
    }
    return FRONT_CSS;
}

function upload_url(?string $rel): string
{
    if (!$rel) {
        return '';
    }
    // ملف محفوظ على Cloudflare R2 (مسار يبدأ بـ r2:) → الرابط العام للحاوية
    if (strncmp($rel, 'r2:', 3) === 0) {
        return function_exists('r2_public_url_for') ? r2_public_url_for($rel) : '';
    }
    return url('uploads/' . ltrim($rel, '/'));
}

/** يختزل «رابط الموقع» إلى المخطط والمضيف والمنفذ فقط؛ المسار الفرعي يضيفه url() (يمنع تكرار /news/news). */
function origin_only(string $u): ?string
{
    return preg_match('~^(https?://[^\s/?#]+)~i', trim($u), $m) ? rtrim($m[1], '/') : null;
}

function site_origin(): string
{
    $o = origin_only((string)setting('site_url', ''));
    if ($o !== null) {
        return $o;
    }
    return (is_https() ? 'https' : 'http') . '://' . safe_request_host();
}

/** اسم المضيف من الطلب بعد تحقق صارم من الصيغة (للعرض والروابط العامة فقط، لا للرسائل الحساسة). */
function safe_request_host(): string
{
    $h = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)*(?::\d{1,5})?$|^\[[0-9a-f:]+\](?::\d{1,5})?$/', $h)) {
        $h = strtolower((string)($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $h = preg_match('/^[a-z0-9.\-]{1,253}$/', $h) ? $h : 'localhost';
    }
    return $h;
}

/**
 * أصل الموقع الموثوق للروابط داخل الرسائل الحساسة (استعادة كلمة المرور).
 * لا يُؤخذ أبداً من ترويسة Host لأن المهاجم يتحكم بها (Host Header Poisoning).
 * يعيد null إن لم يكن «رابط الموقع» مضبوطاً في الإعدادات.
 */
function trusted_origin(): ?string
{
    return origin_only((string)setting('site_url', '')) ?? origin_only((string)cfg('site_url', ''));
}

/** ترميز JSON آمن للإدراج داخل وسم <script> (يمنع الخروج منه بـ </script>). */
function json_for_script($data): string
{
    return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
}

/* ---------- كلمات المرور ---------- */

function password_algo()
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function password_opts(): array
{
    return defined('PASSWORD_ARGON2ID') ? ['memory_cost' => 32768, 'time_cost' => 3, 'threads' => 1] : [];
}

function hash_password(string $plain): string
{
    return password_hash($plain, password_algo(), password_opts());
}

function password_needs_upgrade(string $hash): bool
{
    return password_needs_rehash($hash, password_algo(), password_opts());
}

/** بصمة قصيرة لهاش كلمة المرور؛ تُخزَّن في الجلسة فتبطل كل الجلسات القديمة عند تغيير كلمة المرور. */
function password_fingerprint(string $hash): string
{
    return substr(hash_hmac('sha256', $hash, 'pwv-v1'), 0, 20);
}

function abs_url(string $path): string
{
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    return site_origin() . ($path !== '' && $path[0] === '/' ? $path : '/' . $path);
}

function redirect(string $to, int $code = 302): never
{
    $to = str_replace(["\r", "\n", "\0"], '', (string)$to);
    $to = trim($to);
    if ($to === '') {
        $to = url('');
    }

    if (!preg_match('#^https?://#i', $to)) {
        $to = str_replace('\\', '/', $to);
        if ($to === '' || $to[0] !== '/') {
            $to = url($to);
        }
        $to = '/' . ltrim($to, '/');
        $origin = (is_https() ? 'https' : 'http') . '://' . safe_request_host();
        $to = $origin . $to;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (!headers_sent()) {
        header('Location: ' . $to, true, ($code === 303 ? 302 : $code));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
        header('X-LiteSpeed-Cache-Control: no-cache');
    } else {
        $safe = htmlspecialchars($to, ENT_QUOTES, 'UTF-8');
        echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta http-equiv="refresh" content="0;url=' . $safe . '">'
            . '<script>location.replace(' . json_encode($to, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ');</script>'
            . '</head><body><p><a href="' . $safe . '">متابعة</a></p></body></html>';
    }
    exit;
}

function redirect_self(): never
{
    redirect((string)($_SERVER['REQUEST_URI'] ?? url('')));
}

/** روابط جميلة للوسوم والكتّاب والصور والألبومات؛ تحتاج قواعد .htaccess الجديدة لذا لها مفتاح مستقل */
function extra_url(string $pretty, string $plain): string
{
    return url(pretty_urls() && cfg('pretty_urls_extra', false) ? $pretty : $plain);
}

function pretty_urls(): bool
{
    return (bool)cfg('pretty_urls', false);
}

function news_url(array $n): string
{
    $id = (int)$n['id'];
    $u = pretty_urls()
        ? url('news/' . $id . '-' . rawurlencode((string)($n['slug'] ?? '')))
        : url('article.php?id=' . $id);
    return (string)apply_filters('news_url', $u, $n);
}

function category_url(array $c): string
{
    if (!empty($c['link_url'])) {
        $u = trim((string)$c['link_url']);
        return (preg_match('~^https?://~i', $u) || $u[0] === '/') ? $u : url($u);
    }
    $id = (int)$c['id'];
    $slug = (string)($c['slug'] ?? $c['category_slug'] ?? '');
    return pretty_urls() ? url('category/' . $id . '-' . rawurlencode($slug)) : url('category.php?id=' . $id);
}

function external_link_attrs(string $href): string
{
    if (!preg_match('~^https?://~i', $href)) {
        return '';
    }
    $linkHost = strtolower((string)parse_url($href, PHP_URL_HOST));
    $siteHost = strtolower((string)parse_url(site_origin(), PHP_URL_HOST));
    return ($linkHost !== '' && $linkHost !== $siteHost) ? ' target="_blank" rel="noopener noreferrer"' : '';
}

function album_url(array $a): string
{
    $id = (int)$a['id'];
    return pretty_urls() ? url('gallery/' . $id . '-' . rawurlencode((string)($a['slug'] ?? ''))) : url('gallery.php?album=' . $id);
}

function video_album_url(array $a): string
{
    return extra_url('videos/' . (int)$a['id'], 'videos.php?album=' . (int)$a['id']);
}

function video_url(array $v): string
{
    $id = (int)$v['id'];
    return pretty_urls() ? url('video/' . $id) : url('video.php?id=' . $id);
}

function photo_url(array $m): string
{
    return extra_url('photo/' . (int)$m['id'], 'photo.php?id=' . (int)$m['id']);
}

function tag_url(array $t): string
{
    return extra_url('tag/' . (int)$t['id'], 'tag.php?id=' . (int)$t['id']);
}

function author_url(array $u): string
{
    return extra_url('author/' . (int)$u['id'], 'author.php?id=' . (int)$u['id']);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post_str(string $k, string $d = ''): string
{
    $v = $_POST[$k] ?? $d;
    return is_string($v) ? trim($v) : $d;
}

function get_str(string $k, string $d = ''): string
{
    $v = $_GET[$k] ?? $d;
    return is_string($v) ? trim($v) : $d;
}

function post_int(string $k, int $d = 0): int
{
    return isset($_POST[$k]) && is_scalar($_POST[$k]) ? (int)$_POST[$k] : $d;
}

function get_int(string $k, int $d = 0): int
{
    return isset($_GET[$k]) && is_scalar($_GET[$k]) ? (int)$_GET[$k] : $d;
}

/** هل يقع عنوان IP ضمن مدى CIDR (يدعم IPv4 وIPv6)؟ */
function ip_in_cidr(string $ip, string $cidr): bool
{
    if (strpos($cidr, '/') === false) {
        return $ip === $cidr;
    }
    [$subnet, $bits] = explode('/', $cidr, 2);
    $bits = (int)$bits;
    $ipBin = @inet_pton($ip);
    $subBin = @inet_pton($subnet);
    if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
        return false;
    }
    $bytes = intdiv($bits, 8);
    $rem = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
        return false;
    }
    if ($rem === 0) {
        return true;
    }
    $mask = chr((0xFF << (8 - $rem)) & 0xFF);
    return (substr($ipBin, $bytes, 1) & $mask) === (substr($subBin, $bytes, 1) & $mask);
}

function client_ip(): string
{
    $remote = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    $trusted = (array)cfg('trusted_proxies', []);
    if (!$trusted) {
        return $remote;
    }
    $isTrusted = false;
    foreach ($trusted as $range) {
        if (ip_in_cidr($remote, (string)$range)) {
            $isTrusted = true;
            break;
        }
    }
    if (!$isTrusted) {
        return $remote;
    }
    $cf = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        return substr($cf, 0, 45);
    }
    $chain = array_reverse(array_map('trim', explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));
    foreach ($chain as $hop) {
        if (!filter_var($hop, FILTER_VALIDATE_IP)) {
            break;
        }
        foreach ($trusted as $range) {
            if (ip_in_cidr($hop, (string)$range)) {
                continue 2;
            }
        }
        return substr($hop, 0, 45);
    }
    return $remote;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['t' => $type, 'm' => $msg];
}

function pull_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function slugify(string $s, int $max = 80): string
{
    $s = mb_strtolower(trim($s));
    $s = (string)preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);
    $s = (string)preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
    $s = trim($s, '-');
    if (mb_strlen($s) > $max) {
        $s = trim(mb_substr($s, 0, $max), '-');
    }
    return $s !== '' ? $s : 'item';
}

function plain_text(string $html): string
{
    $html = str_ireplace(['</p>', '<br>', '<br/>', '<br />', '</li>', '</h2>', '</h3>', '</h4>', '</div>', '</blockquote>'], ' ', $html);
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string)preg_replace('/\s+/u', ' ', $t));
}

function str_limit(string $html, int $n = 140): string
{
    $s = plain_text($html);
    return mb_strlen($s) > $n ? rtrim(mb_substr($s, 0, $n - 1)) . '…' : $s;
}

function inject_mid_article(string $html, string $insert): string
{
    if (trim($insert) === '') {
        return $html;
    }
    $count = 0;
    return (string)preg_replace_callback('~</p>~i', function ($m) use (&$count, $insert) {
        $count++;
        return $count === 2 ? $m[0] . "\n" . $insert : $m[0];
    }, $html, 2);
}

function reading_time(string $html): int
{
    $t = plain_text($html);
    if ($t === '') {
        return 1;
    }
    $words = count(preg_split('/\s+/u', $t) ?: []);
    return max(1, (int)ceil($words / 180));
}

/** تنسيق «دقيقة قراءة» بالعربية لعرضه تحت العنوان. */
function reading_time_label(string $html): string
{
    $m = reading_time($html);
    if ($m === 1) {
        return 'دقيقة قراءة واحدة';
    }
    if ($m === 2) {
        return 'دقيقتان قراءة';
    }
    if ($m >= 3 && $m <= 10) {
        return $m . ' دقائق قراءة';
    }
    return $m . ' دقيقة قراءة';
}

/** تدرج لوني هادئ فريد من اسم الكاتب/العضو لاستخدامه في الأفاتار */
function avatar_style(string $name): string
{
    $palette = [
        ['#0d5c46', '#1a8a68'],
        ['#1b4d6e', '#2d7aad'],
        ['#5c3d1a', '#a67c3a'],
        ['#4a2c6a', '#7b4fa3'],
        ['#6b2d3c', '#a84d62'],
        ['#1f5c5c', '#2f8f8f'],
        ['#3d5a1f', '#6a9a3a'],
        ['#5a3a5c', '#8a5a8c'],
        ['#2c4a6b', '#4a7a9b'],
        ['#6b4a1f', '#a07a3a'],
    ];
    $h = 0;
    $len = mb_strlen($name);
    for ($i = 0; $i < $len; $i++) {
        $h = ($h * 31 + mb_ord(mb_substr($name, $i, 1))) & 0x7fffffff;
    }
    $pair = $palette[$h % count($palette)];
    return 'background:linear-gradient(145deg,' . $pair[0] . ',' . $pair[1] . ')';
}

/** HTML لأفاتار: صورة شخصية أو حرف بتدرج لوني */
function avatar_html(string $name, ?string $avatarPath = null, string $class = 'author-av', int $size = 0): string
{
    $style = avatar_style($name);
    if ($avatarPath) {
        $url = upload_url($avatarPath);
        $sz = $size > 0 ? ' width="' . $size . '" height="' . $size . '"' : '';
        return '<span class="' . e($class) . ' has-photo"><img src="' . e($url) . '" alt=""' . $sz . ' loading="lazy" decoding="async"></span>';
    }
    return '<span class="' . e($class) . '" style="' . e($style) . '">' . e(mb_substr($name !== '' ? $name : '?', 0, 1)) . '</span>';
}

function format_bytes(int $b): string
{
    if ($b >= 1048576) {
        return round($b / 1048576, 1) . ' م.ب';
    }
    if ($b >= 1024) {
        return round($b / 1024) . ' ك.ب';
    }
    return $b . ' بايت';
}

function format_num($n): string
{
    $n = (int)$n;
    if ($n >= 1000000) {
        return round($n / 1000000, 1) . ' مليون';
    }
    if ($n >= 10000) {
        return round($n / 1000, 1) . ' ألف';
    }
    return number_format($n);
}

function ar_months(): array
{
    return ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
}

function ar_days(): array
{
    return ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
}

function to_ts($dt): int
{
    if ($dt instanceof DateTimeInterface) {
        return $dt->getTimestamp();
    }
    if (is_int($dt)) {
        return $dt;
    }
    $t = strtotime((string)$dt);
    return $t === false ? 0 : $t;
}

function ar_time($dt): string
{
    $ts = to_ts($dt);
    $h = (int)date('G', $ts);
    $h12 = ($h % 12) ?: 12;
    return $h12 . ':' . date('i', $ts) . ' ' . ($h >= 12 ? 'م' : 'ص');
}

function ar_date($dt, bool $withTime = false): string
{
    $ts = to_ts($dt);
    if (!$ts) {
        return '';
    }
    $m = ar_months();
    $s = (int)date('j', $ts) . ' ' . $m[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    return $withTime ? $s . ' - ' . ar_time($ts) : $s;
}

function ar_full_date(?int $ts = null): string
{
    $ts = $ts ?? time();
    $s = ar_days()[(int)date('w', $ts)] . '، ' . ar_date($ts);
    if (class_exists('IntlDateFormatter')) {
        try {
            $f = new IntlDateFormatter('ar_SA@calendar=islamic-umalqura', IntlDateFormatter::LONG, IntlDateFormatter::NONE, date_default_timezone_get(), IntlDateFormatter::TRADITIONAL, 'd MMMM y');
            $h = $f->format($ts);
            if (is_string($h) && $h !== '') {
                $s .= ' م  |  ' . $h;
            }
        } catch (Throwable $e) {
        }
    }
    return $s;
}

function ar_unit(int $n, string $one, string $two, string $few, string $many): string
{
    if ($n === 1) {
        return $one;
    }
    if ($n === 2) {
        return $two;
    }
    return $n . ' ' . ($n >= 3 && $n <= 10 ? $few : $many);
}

function time_ago($dt): string
{
    $ts = to_ts($dt);
    if (!$ts) {
        return '';
    }
    $d = time() - $ts;
    if ($d < 0) {
        return ar_date($ts);
    }
    if ($d < 60) {
        return 'الآن';
    }
    if ($d < 3600) {
        return 'منذ ' . ar_unit((int)floor($d / 60), 'دقيقة', 'دقيقتين', 'دقائق', 'دقيقة');
    }
    if ($d < 86400) {
        return 'منذ ' . ar_unit((int)floor($d / 3600), 'ساعة', 'ساعتين', 'ساعات', 'ساعة');
    }
    if ($d < 86400 * 30) {
        return 'منذ ' . ar_unit((int)floor($d / 86400), 'يوم', 'يومين', 'أيام', 'يومًا');
    }
    return ar_date($ts);
}

function paginate(int $total, int $perPage, int $page): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return ['total' => $total, 'perPage' => $perPage, 'pages' => $pages, 'page' => $page, 'offset' => ($page - 1) * $perPage];
}

function page_link(int $page, array $drop = []): string
{
    $q = $_GET;
    foreach ($drop as $k) {
        unset($q[$k]);
    }
    if ($page <= 1) {
        unset($q['page']);
    } else {
        $q['page'] = $page;
    }
    $path = (string)strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?');
    return $path . ($q ? '?' . http_build_query($q) : '');
}

function pagination(array $p, array $drop = []): string
{
    if ($p['pages'] <= 1) {
        return '';
    }
    $cur = $p['page'];
    $last = $p['pages'];
    $set = array_unique(array_filter([1, 2, $cur - 1, $cur, $cur + 1, $last - 1, $last], fn($x) => $x >= 1 && $x <= $last));
    sort($set);
    $h = '<nav class="pager" aria-label="التنقل بين الصفحات">';
    if ($cur > 1) {
        $h .= '<a class="pager-nav" rel="prev" href="' . e(page_link($cur - 1, $drop)) . '">' . icon('chevron-right', 16) . '<span>السابق</span></a>';
    }
    $prev = 0;
    foreach ($set as $n) {
        if ($prev && $n - $prev > 1) {
            $h .= '<span class="pager-gap">…</span>';
        }
        $h .= $n === $cur
            ? '<span class="pager-num is-current" aria-current="page">' . $n . '</span>'
            : '<a class="pager-num" href="' . e(page_link($n, $drop)) . '">' . $n . '</a>';
        $prev = $n;
    }
    if ($cur < $last) {
        $h .= '<a class="pager-nav" rel="next" href="' . e(page_link($cur + 1, $drop)) . '"><span>التالي</span>' . icon('chevron-left', 16) . '</a>';
    }
    return $h . '</nav>';
}

function status_label(string $s): string
{
    return ['draft' => 'مسودة', 'pending' => 'بانتظار المراجعة', 'published' => 'منشور', 'archived' => 'مؤرشف', 'scheduled' => 'مجدول'][$s] ?? $s;
}

function status_class(string $s): string
{
    return ['draft' => 'b-gray', 'pending' => 'b-amber', 'published' => 'b-green', 'archived' => 'b-slate', 'scheduled' => 'b-blue'][$s] ?? 'b-gray';
}

function role_label(string $r): string
{
    return ['admin' => 'المدير', 'editor' => 'محرر', 'reporter' => 'مراسل', 'member' => 'عضو'][$r] ?? $r;
}

function news_display_status(array $n): string
{
    if (($n['status'] ?? '') === 'published' && !empty($n['published_at']) && strtotime((string)$n['published_at']) > time()) {
        return 'scheduled';
    }
    return (string)($n['status'] ?? 'draft');
}

function random_name(): string
{
    return bin2hex(random_bytes(10));
}