<?php
declare(strict_types=1);
/**
 * معالج تثبيت نيوز بورتال.
 * بعد نجاح التثبيت يُنشأ الملف includes/config.php ويُقفل المعالج تلقائياً.
 * يُنصح بحذف مجلد install/ بعد التثبيت.
 */
define('APP_INSTALLING', true);
require dirname(__DIR__) . '/includes/bootstrap.php';

if (is_file(APP_ROOT . '/includes/config.php')) {
    http_response_code(403);
    echo '<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;direction:rtl;text-align:center;padding:60px"><h2>النظام مثبَّت مسبقاً</h2><p>لإعادة التثبيت احذف الملف <code>includes/config.php</code> أولاً. يُنصح بحذف مجلد <code>install/</code>.</p><p><a href="' . htmlspecialchars(detect_base_path() . '/') . '">الذهاب للموقع</a></p></body>';
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['inst_csrf'])) {
    $_SESSION['inst_csrf'] = bin2hex(random_bytes(16));
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

/* ---------- فحص المتطلبات ---------- */
$root = APP_ROOT;
$checks = [
    ['PHP 8.1 أو أحدث (الحالي ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.1.0', '>='), true],
    ['امتداد PDO', extension_loaded('pdo'), true],
    ['pdo_mysql أو pdo_sqlite', extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'), true],
    ['mbstring', extension_loaded('mbstring'), true],
    ['gd (لمعالجة الصور)', extension_loaded('gd'), true],
    ['curl (لمركز المباريات والتحديثات)', extension_loaded('curl'), false],
    ['zip (لنظام التحديث)', class_exists('ZipArchive'), false],
    ['sodium (للتحقق من توقيع التحديثات)', function_exists('sodium_crypto_sign_verify_detached'), false],
    ['كتابة في includes/', is_writable($root . '/includes'), true],
    ['كتابة في cache/', is_writable($root . '/cache'), true],
    ['كتابة في uploads/', is_writable($root . '/uploads'), true],
    ['كتابة في database/ (لـ SQLite)', is_writable($root . '/database'), false],
    ['كتابة في backups/ (للنسخ الاحتياطية)', is_writable($root . '/backups'), false],
];
$blocking = false;
foreach ($checks as $c) {
    if ($c[2] && !$c[1]) $blocking = true;
}

$errors = [];
$v = [
    'driver' => 'mysql', 'host' => 'localhost', 'port' => '3306', 'name' => '', 'user' => '', 'pass' => '',
    'site_name' => '', 'site_url' => '', 'admin_name' => '', 'admin_user' => 'admin', 'admin_email' => '', 'admin_pass' => '',
    'timezone' => 'Asia/Riyadh',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $v['pass'] = (string)($_POST['pass'] ?? '');
    $v['admin_pass'] = (string)($_POST['admin_pass'] ?? '');

    if (!hash_equals($_SESSION['inst_csrf'], (string)($_POST['csrf'] ?? ''))) $errors[] = 'انتهت صلاحية الجلسة، أعد المحاولة.';
    if ($blocking) $errors[] = 'يرجى استيفاء المتطلبات الإلزامية أولاً.';
    if (!in_array($v['driver'], ['mysql', 'sqlite'], true)) $errors[] = 'نوع قاعدة البيانات غير صالح.';
    if ($v['site_name'] === '') $errors[] = 'اسم الموقع مطلوب.';
    if ($v['admin_name'] === '') $errors[] = 'اسم المدير مطلوب.';
    if (!preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $v['admin_user'])) $errors[] = 'اسم المستخدم: 3–40 حرفاً إنجليزياً/أرقام/._- فقط.';
    if (!filter_var($v['admin_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'بريد المدير غير صالح.';
    if (strlen($v['admin_pass']) < 8) $errors[] = 'كلمة مرور المدير يجب ألا تقل عن 8 أحرف.';
    if (!in_array($v['timezone'], timezone_identifiers_list(), true)) $v['timezone'] = 'Asia/Riyadh';
    if ($v['site_url'] !== '' && !preg_match('~^https?://[^\s/]+(/[^\s]*)?$~i', $v['site_url'])) $errors[] = 'رابط الموقع غير صالح.';

    $pdo = null;
    $dbCfg = [];
    if (!$errors) {
        try {
            if ($v['driver'] === 'sqlite') {
                if (!extension_loaded('pdo_sqlite')) throw new RuntimeException('pdo_sqlite غير مفعّل على هذا الخادم.');
                $file = $root . '/database/site-' . bin2hex(random_bytes(6)) . '.sqlite';
                $pdo = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
                $dbCfg = ['driver' => 'sqlite', 'sqlite_path' => $file];
            } else {
                if (!extension_loaded('pdo_mysql')) throw new RuntimeException('pdo_mysql غير مفعّل على هذا الخادم.');
                if ($v['name'] === '' || $v['user'] === '') throw new RuntimeException('اسم قاعدة البيانات والمستخدم مطلوبان.');
                $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $v['host'] ?: 'localhost', (int)$v['port'] ?: 3306, $v['name']), $v['user'], $v['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $exists = $pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn();
                if ($exists) throw new RuntimeException('قاعدة البيانات تحتوي جداول سابقة للنظام. استخدم قاعدة فارغة.');
                $dbCfg = ['driver' => 'mysql', 'host' => $v['host'] ?: 'localhost', 'port' => (int)$v['port'] ?: 3306, 'name' => $v['name'], 'user' => $v['user'], 'pass' => $v['pass']];
            }
        } catch (Throwable $e) {
            $errors[] = 'تعذّر الاتصال بقاعدة البيانات: ' . $e->getMessage();
        }
    }

    if (!$errors && $pdo) {
        try {
            $sqlite = $v['driver'] === 'sqlite';
            foreach (schema_statements($v['driver']) as $stmt) {
                try {
                    $pdo->exec($stmt);
                } catch (Throwable $e) {
                    if (strpos($stmt, 'FULLTEXT') !== false) { $noFt = true; continue; }
                    throw $e;
                }
            }
            $now = date('Y-m-d H:i:s');
            // الإعدادات
            $defaults = settings_defaults();
            $defaults['site_name'] = $v['site_name'];
            $defaults['site_url'] = rtrim($v['site_url'], '/');
            $defaults['schema_version'] = (string)SCHEMA_VERSION;
            $defaults['has_fulltext'] = (!$sqlite && empty($noFt)) ? '1' : '0';
            $defaults['login_mode'] = 'password';
            $ins = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
            foreach ($defaults as $k => $val) {
                $ins->execute([$k, (string)$val]);
            }
            // تصنيفات افتراضية محايدة
            $cat = $pdo->prepare('INSERT INTO categories (name, slug, description, color, sort_order, is_active, created_at) VALUES (?,?,?,?,?,1,?)');
            foreach ([['الأخبار', '#0e5a8a'], ['تقارير', '#7a4fa3'], ['مقالات', '#b58a25'], ['رياضة', '#2a8a5a'], ['منوعات', '#d46a2a']] as $i => [$n, $col]) {
                $cat->execute([$n, slugify($n), null, $col, $i + 1, $now]);
            }
            // المدير
            $pdo->prepare('INSERT INTO users (name, username, email, password_hash, role, is_active, created_at) VALUES (?,?,?,?,?,1,?)')
                ->execute([$v['admin_name'], $v['admin_user'], $v['admin_email'], password_hash($v['admin_pass'], PASSWORD_DEFAULT), 'admin', $now]);

            // ملف الإعدادات
            $config = ['db' => $dbCfg, 'timezone' => $v['timezone'], 'pretty_urls' => false, 'debug' => false];
            $php = "<?php\nreturn " . var_export($config, true) . ";\n";
            if ($sqlite) {
                $php = preg_replace("~'sqlite_path' => '[^']*'~", "'sqlite_path' => __DIR__ . '/../database/" . basename($file) . "'", $php);
            }
            if (@file_put_contents($root . '/includes/config.php', $php, LOCK_EX) === false) {
                throw new RuntimeException('تعذّرت كتابة includes/config.php — تحقق من الصلاحيات.');
            }
            @chmod($root . '/includes/config.php', 0640);
            @file_put_contents($root . '/includes/installed.lock', date('c') . "\n");
            unset($_SESSION['inst_csrf']);
            header('Location: ' . detect_base_path() . '/install/index.php?done=1');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'فشل التثبيت: ' . $e->getMessage();
            if ($v['driver'] === 'sqlite' && isset($file)) { $pdo = null; @unlink($file); }
        }
    }
}

$base = detect_base_path();
$autoUrl = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base;
if ($v['site_url'] === '') $v['site_url'] = $autoUrl;
?><!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>تثبيت <?= $h(APP_NAME) ?></title>
<style>
:root{--p:#0e5a8a;--bg:#f3f6f9;--ink:#10202e;--mut:#5b6b7a;--line:#d9e1e8;--ok:#1a8a4a;--bad:#c0392b}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.7 "Segoe UI",Tahoma,Arial,sans-serif}
.wrap{max-width:760px;margin:0 auto;padding:24px 16px 60px}
h1{margin:10px 0 4px;font-size:26px}.sub{color:var(--mut);margin:0 0 20px}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:20px;margin-bottom:16px}
.card h2{margin:0 0 12px;font-size:18px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:600px){.grid{grid-template-columns:1fr}}
label{display:block;font-weight:600;font-size:14px;margin-bottom:4px}
input,select{width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;background:#fff}
input:focus,select:focus{outline:2px solid var(--p);border-color:transparent}
.full{grid-column:1/-1}small{color:var(--mut);font-weight:400}
.btn{background:var(--p);color:#fff;border:0;border-radius:10px;padding:12px 22px;font:inherit;font-weight:700;cursor:pointer}
.btn:disabled{opacity:.5;cursor:not-allowed}
ul.req{list-style:none;margin:0;padding:0}ul.req li{padding:4px 0;display:flex;gap:8px}
.ok{color:var(--ok)}.bad{color:var(--bad)}.warn{color:#b7791f}
.err{background:#fdecea;border:1px solid #f5c2bd;color:#8a1f14;border-radius:10px;padding:12px 16px;margin-bottom:16px}
.done{text-align:center}.done a.btn{display:inline-block;text-decoration:none;margin:6px}
code{background:#eef2f6;padding:1px 6px;border-radius:6px;direction:ltr;display:inline-block}
</style></head><body><div class="wrap">
<h1>تثبيت <?= $h(APP_NAME) ?></h1><p class="sub">الإصدار <?= $h(APP_VERSION) ?> — خطوة واحدة وينتهي التثبيت.</p>

<?php if (!empty($_GET['done']) && is_file($root . '/includes/config.php')): ?>
  <div class="card done">
    <h2 class="ok">✔ تم التثبيت بنجاح</h2>
    <p>احذف مجلد <code>install/</code> من الخادم الآن لأسباب أمنية، ثم ادخل إلى لوحة التحكم وخصّص موقعك من <b>الإعدادات</b>.</p>
    <a class="btn" href="<?= $h($base) ?>/login.php">تسجيل الدخول</a>
    <a class="btn" style="background:#5b6b7a" href="<?= $h($base) ?>/">زيارة الموقع</a>
  </div>
<?php else: ?>
  <div class="card"><h2>متطلبات الخادم</h2><ul class="req">
    <?php foreach ($checks as [$label, $okc, $must]): ?>
      <li class="<?= $okc ? 'ok' : ($must ? 'bad' : 'warn') ?>"><span><?= $okc ? '✔' : ($must ? '✘' : '!') ?></span><span><?= $h($label) ?><?= (!$okc && !$must) ? ' <small>(اختياري، لكن بعض الميزات لن تعمل)</small>' : '' ?></span></li>
    <?php endforeach; ?>
  </ul></div>

  <?php if ($errors): ?><div class="err"><?php foreach ($errors as $e): ?><div>• <?= $h($e) ?></div><?php endforeach; ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['inst_csrf']) ?>">
    <div class="card"><h2>قاعدة البيانات</h2><div class="grid">
      <div class="full"><label>النوع</label><select name="driver" id="drv"><option value="mysql" <?= $v['driver'] === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB (موصى به)</option><option value="sqlite" <?= $v['driver'] === 'sqlite' ? 'selected' : '' ?>>SQLite (بدون إعداد — للمواقع الصغيرة والتجربة)</option></select></div>
      <div class="my"><label>الخادم</label><input name="host" dir="ltr" value="<?= $h($v['host']) ?>"></div>
      <div class="my"><label>المنفذ</label><input name="port" dir="ltr" value="<?= $h($v['port']) ?>"></div>
      <div class="my"><label>اسم القاعدة</label><input name="name" dir="ltr" value="<?= $h($v['name']) ?>"></div>
      <div class="my"><label>المستخدم</label><input name="user" dir="ltr" value="<?= $h($v['user']) ?>"></div>
      <div class="my full"><label>كلمة المرور</label><input type="password" name="pass" dir="ltr" autocomplete="new-password"></div>
    </div></div>

    <div class="card"><h2>الموقع</h2><div class="grid">
      <div><label>اسم الموقع</label><input name="site_name" value="<?= $h($v['site_name']) ?>" required></div>
      <div><label>المنطقة الزمنية</label><input name="timezone" dir="ltr" value="<?= $h($v['timezone']) ?>"></div>
      <div class="full"><label>رابط الموقع <small>(بدون / في النهاية)</small></label><input name="site_url" dir="ltr" value="<?= $h($v['site_url']) ?>"></div>
    </div></div>

    <div class="card"><h2>حساب المدير</h2><div class="grid">
      <div><label>الاسم</label><input name="admin_name" value="<?= $h($v['admin_name']) ?>" required></div>
      <div><label>اسم المستخدم</label><input name="admin_user" dir="ltr" value="<?= $h($v['admin_user']) ?>" required></div>
      <div><label>البريد الإلكتروني</label><input type="email" name="admin_email" dir="ltr" value="<?= $h($v['admin_email']) ?>" required></div>
      <div><label>كلمة المرور <small>(8 أحرف فأكثر)</small></label><input type="password" name="admin_pass" dir="ltr" autocomplete="new-password" required></div>
    </div></div>

    <button class="btn" type="submit" <?= $blocking ? 'disabled' : '' ?>>تثبيت الآن</button>
  </form>
  <script>
  var d=document.getElementById('drv');function t(){document.querySelectorAll('.my').forEach(function(e){e.style.display=d.value==='sqlite'?'none':''})}d.onchange=t;t();
  </script>
<?php endif; ?>
</div></body></html>
