<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : install/index.php
 *  Description : المثبّت التلقائي (احذفه بعد التنصيب)
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);

define('APP_INSTALLING', true);
require dirname(__DIR__) . '/includes/bootstrap.php';

$configFile = APP_ROOT . '/includes/config.php';
$installed = is_file($configFile);

// الحزمة تصل دون .htaccess: يُنشأ في التركيب الجديد فقط، ولا يُستبدل ملف موجود
if (!$installed && !is_file(APP_ROOT . '/.htaccess') && is_file(APP_ROOT . '/.htaccess.dist')) {
    @copy(APP_ROOT . '/.htaccess.dist', APP_ROOT . '/.htaccess');
}

/* ---------- فحص المتطلبات ---------- */
$checks = [
    ['PHP 8.1 أو أحدث (الحالي ' . PHP_VERSION . ')', PHP_VERSION_ID >= 80100, true],
    ['إضافة PDO', extension_loaded('pdo'), true],
    ['pdo_mysql أو pdo_sqlite', extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'), true],
    ['mbstring', extension_loaded('mbstring'), true],
    ['cURL (التحقق من الترخيص والتحديثات)', extension_loaded('curl'), true],
    ['sodium (التحقق من توقيع الترخيص والتحديثات)', function_exists('sodium_crypto_sign_verify_detached'), true],
    ['GD أو Imagick (معالجة الصور)', extension_loaded('gd') || extension_loaded('imagick'), false],
    ['ZipArchive (التحديث والنسخ الاحتياطي)', class_exists('ZipArchive'), false],
    ['قابلية الكتابة: includes/', is_writable(APP_ROOT . '/includes'), true],
    ['قابلية الكتابة: uploads/', is_dir(APP_ROOT . '/uploads') && is_writable(APP_ROOT . '/uploads'), true],
    ['قابلية الكتابة: cache/', is_dir(APP_ROOT . '/cache') && is_writable(APP_ROOT . '/cache'), true],
];
$blocking = array_filter($checks, fn($c) => $c[2] && !$c[1]);

/* ---------- القيم الافتراضية للنموذج ---------- */
$detectedUrl = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(detect_base_path(), '/');
$f = [
    'driver'      => 'mysql',
    'db_host'     => 'localhost',
    'db_port'     => '3306',
    'db_name'     => '',
    'db_user'     => '',
    'db_pass'     => '',
    'license_key' => '',
    'site_name'   => 'نيوز بورتال',
    'site_url'    => $detectedUrl,
    'timezone'    => 'Asia/Riyadh',
    'a_name'      => '',
    'a_user'      => '',
    'a_email'     => '',
];
$errors = [];
$done = false;

function install_tables(): array
{
    return ['activity_log', 'albums', 'categories', 'comments', 'daily_stats', 'email_verifications', 'login_attempts', 'login_codes', 'media', 'news',
        'news_revisions', 'news_tags', 'news_views_daily', 'panel_notifications', 'password_resets', 'settings', 'subscribers', 'tags', 'users', 'videos', 'video_albums', 'audios', 'audio_albums', 'pages', 'contact_messages', 'comment_reactions', 'ad_clicks', 'wp_redirects'];
}

function install_run_sql(PDO $pdo, string $sql, bool $tolerateFulltext = true, ?bool &$fulltext = null): void
{
    $buf = '';
    foreach (preg_split('/\r?\n/', $sql) ?: [] as $line) {
        $t = trim($line);
        if ($t === '' || strpos($t, '--') === 0) {
            continue;
        }
        $buf .= $line . "\n";
        if (substr($t, -1) === ';') {
            try {
                $pdo->exec($buf);
            } catch (Throwable $e) {
                if ($tolerateFulltext && stripos($buf, 'FULLTEXT') !== false) {
                    $fulltext = false;
                } else {
                    throw $e;
                }
            }
            $buf = '';
        }
    }
    if (trim($buf) !== '') {
        $pdo->exec($buf);
    }
}

function install_config_php(array $db, string $tz): string
{
    $export = var_export($db, true);
    return "<?php\ndeclare(strict_types=1);\n\nreturn [\n    'db' => {$export},\n    'timezone'    => " . var_export($tz, true)
        . ",\n    'pretty_urls' => false,\n    'debug'       => false,\n];\n";
}

if (!$installed && !$blocking && is_post()) {
    csrf_guard();
    foreach ($f as $k => $_) {
        $f[$k] = trim((string)($_POST[$k] ?? $f[$k]));
    }
    $pass1 = (string)($_POST['a_pass'] ?? '');
    $pass2 = (string)($_POST['a_pass2'] ?? '');
    $f['db_pass'] = (string)($_POST['db_pass'] ?? '');
    $sqlite = $f['driver'] === 'sqlite';
    $sqliteRel = 'database/data_' . bin2hex(random_bytes(8)) . '.sqlite';

    if ($f['license_key'] === '') {
        $errors[] = 'مفتاح الترخيص مطلوب لتثبيت النظام.';
    }
    if (!$sqlite) {
        if (!extension_loaded('pdo_mysql')) {
            $errors[] = 'إضافة pdo_mysql غير مفعّلة على السيرفر.';
        }
        if ($f['db_name'] === '' || $f['db_user'] === '') {
            $errors[] = 'اسم قاعدة البيانات واسم المستخدم مطلوبان.';
        }
    } elseif (!extension_loaded('pdo_sqlite')) {
        $errors[] = 'إضافة pdo_sqlite غير مفعّلة على السيرفر.';
    }
    if ($f['site_name'] === '') {
        $errors[] = 'اسم الموقع مطلوب.';
    }
    if ($f['a_name'] === '') {
        $errors[] = 'اسم المدير مطلوب.';
    }
    if (!preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $f['a_user'])) {
        $errors[] = 'اسم المستخدم: 3 إلى 40 حرفاً إنجليزياً أو أرقاماً أو ( . _ - ).';
    }
    if (!filter_var($f['a_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'البريد الإلكتروني للمدير غير صالح.';
    }
    if (mb_strlen($pass1) < 8 || strlen($pass1) > 200) {
        $errors[] = 'كلمة مرور المدير يجب أن تكون بين 8 و200 حرف.';
    } elseif ($pass1 !== $pass2) {
        $errors[] = 'تأكيد كلمة المرور غير مطابق.';
    }
    $siteUrl = rtrim($f['site_url'], '/');
    if ($siteUrl !== '' && !preg_match('~^https?://[^\s/]+(/[^\s]*)?$~i', $siteUrl)) {
        $errors[] = 'رابط الموقع غير صالح (مثال: https://example.com).';
    }

    $licToken = '';
    if (!$errors) {
        $licRes = license_request_server($f['license_key'], null, 12);
        if (!$licRes['ok']) {
            $errors[] = 'فشل التحقق من الترخيص: ' . (string)($licRes['error'] ?? 'مفتاح غير صالح.');
        } else {
            $licToken = (string)$licRes['token'];
        }
    }

    if (!$errors) {
        $dbCfg = $sqlite
            ? ['driver' => 'sqlite', 'sqlite_path' => APP_ROOT . '/' . $sqliteRel]
            : ['driver' => 'mysql', 'host' => $f['db_host'] ?: 'localhost', 'port' => (int)($f['db_port'] ?: 3306),
               'name' => $f['db_name'], 'user' => $f['db_user'], 'pass' => $f['db_pass']];
        try {
            if ($sqlite) {
                $pdo = new PDO('sqlite:' . $dbCfg['sqlite_path'], null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
            } else {
                $pdo = new PDO(
                    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbCfg['host'], $dbCfg['port'], $dbCfg['name']),
                    $dbCfg['user'],
                    $dbCfg['pass'],
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
                );
            }
        } catch (Throwable $e) {
            $pdo = null;
            error_log('installer DB connect failed: ' . $e->getMessage());
            $errors[] = 'تعذّر الاتصال بقاعدة البيانات. تحقق من المضيف والمنفذ واسم القاعدة والمستخدم وكلمة المرور.';
        }

        if ($pdo) {
            try {
                $existing = [];
                foreach (install_tables() as $t) {
                    try {
                        $pdo->query("SELECT 1 FROM `{$t}` LIMIT 1");
                        $existing[] = $t;
                    } catch (Throwable $e) {
                    }
                }
                if ($existing) {
                    $hasUsers = in_array('users', $existing, true) && (int)$pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn() > 0;
                    if ($hasUsers) {
                        throw new RuntimeException('قاعدة البيانات تحتوي على نظام منصّب بالفعل (يوجد مستخدمون). استخدم قاعدة فارغة، أو انسخ ملف includes/config.php القديم إن كنت تريد الاحتفاظ بها.');
                    }
                    if (!$sqlite) {
                        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                    }
                    foreach ($existing as $t) {
                        $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
                    }
                    if (!$sqlite) {
                        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
                    }
                }

                $fulltext = true;
                $schemaFile = $sqlite ? __DIR__ . '/schema_sqlite.sql' : APP_ROOT . '/database/schema.sql';
                $sql = (string)file_get_contents($schemaFile);
                if ($sql === '') {
                    throw new RuntimeException('ملف الهيكل غير موجود: ' . basename($schemaFile));
                }
                install_run_sql($pdo, $sql, !$sqlite, $fulltext);

                $now = date('Y-m-d H:i:s');
                $ins = fn(string $table, array $row) => $pdo->prepare(
                    "INSERT INTO {$table} (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')'
                )->execute(array_values($row));

                $cats = [
                    ['أخبار محلية', '#0c7048'], ['أخبار دولية', '#1d6f9f'], ['اقتصاد', '#b58a25'],
                    ['رياضة', '#d46a2a'], ['تقنية', '#7a4fa3'], ['ثقافة ومجتمع', '#b53a4a'],
                ];
                foreach ($cats as $i => [$name, $color]) {
                    $ins('categories', [
                        'name' => $name, 'slug' => slugify($name), 'description' => null, 'color' => $color,
                        'sort_order' => $i + 1, 'is_active' => 1, 'created_at' => $now,
                    ]);
                }

                $settings = [
                    'site_name'            => $f['site_name'],
                    'site_url'             => $siteUrl,
                    'schema_version'       => '19',
                    'has_fulltext'         => ($sqlite || !$fulltext) ? '0' : '1',
                    'login_mode'           => 'password',
                    'license_key'          => $f['license_key'],
                    'license_token'        => $licToken,
                    'license_last_checked' => (string)time(),
                    'license_last_error'   => '',
                ];
                foreach ($settings as $k => $v) {
                    $ins('settings', ['skey' => $k, 'svalue' => $v]);
                }

                $ins('users', [
                    'name' => $f['a_name'], 'username' => $f['a_user'], 'email' => $f['a_email'],
                    'password_hash' => hash_password($pass1), 'role' => 'admin',
                    'is_active' => 1, 'created_at' => $now, 'job_title' => 'مدير النظام', 'email_verified_at' => $now,
                ]);

                $tz = in_array($f['timezone'], DateTimeZone::listIdentifiers(), true) ? $f['timezone'] : 'UTC';
                if (@file_put_contents($configFile, install_config_php($dbCfg, $tz), LOCK_EX) === false) {
                    throw new RuntimeException('تعذّرت كتابة includes/config.php. تأكد من صلاحيات الكتابة على المجلد includes/.');
                }
                @chmod($configFile, 0640);
                if ($sqlite) {
                    @chmod($dbCfg['sqlite_path'], 0640);
                }
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($configFile, true);
                }
                $done = true;
            } catch (Throwable $e) {
                error_log('installer failed: ' . $e->getMessage());
                $errors[] = 'فشل التنصيب: ' . ($e instanceof RuntimeException ? $e->getMessage() : 'خطأ في قاعدة البيانات (راجع سجل أخطاء السيرفر).');
            }
        }
    }
}

$loginUrl = url('login.php');
$curDom = license_current_domain();
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php require APP_ROOT . '/includes/partials/theme_boot.php'; ?>
<title>تنصيب النظام</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/login.css')) ?>">
<style>
.inst-wrap{min-height:100vh;display:flex;align-items:flex-start;justify-content:center;padding:34px 16px}
.inst-card{width:min(720px,100%);background:#fff;border-radius:22px;padding:34px;box-shadow:0 24px 60px rgba(1,29,16,.1);border:1px solid rgba(1,50,28,.08);position:relative;overflow:hidden}
[data-theme="dark"] .inst-card{background:#0a1d14;border-color:rgba(231,242,236,.1)}
.inst-card::before{content:"";position:absolute;inset-inline:0;top:0;height:4px;background:linear-gradient(90deg,#006838,#c8a24a)}
.inst-head{display:flex;gap:14px;align-items:center;margin-bottom:6px}
.inst-card h1{font-family:Cairo,sans-serif;font-size:26px;font-weight:900;margin:0;color:#01321c}
[data-theme="dark"] .inst-card h1{color:#e7f2ec}
.inst-card h2{font-family:Cairo,sans-serif;font-size:17px;margin:26px 0 4px;color:#006838}
[data-theme="dark"] .inst-card h2{color:#8be3b8}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
.grid2 .full{grid-column:1/-1}
.chk{list-style:none;margin:10px 0 0;padding:0;display:grid;gap:6px;font-size:14px}
.chk li{display:flex;gap:8px;align-items:center}
.chk .ok{color:#0a7a45}.chk .bad{color:#c0392b}.chk .warn{color:#b58a25}
.hint{font-size:12.5px;color:#5e7368;margin:6px 0 0}
.seg{display:flex;gap:10px;margin-top:6px}
.seg label{margin:0;display:flex;gap:6px;align-items:center;font-weight:600;cursor:pointer}
.inst-card select{width:100%}
.btn-link{display:inline-block;margin-top:14px;text-decoration:none;text-align:center}
.alert ul{margin:0;padding-inline-start:18px}
@media(max-width:620px){.grid2{grid-template-columns:1fr}.inst-card{padding:24px 18px}}
</style>
</head>
<body class="login-body">
<div class="inst-wrap">
<div class="inst-card">
  <div class="inst-head"><?= brand_crest_svg(46) ?><h1>تنصيب النظام</h1></div>

<?php if ($installed && !$done): ?>
  <p class="sub">النظام منصّب بالفعل (الملف <span dir="ltr">includes/config.php</span> موجود). لإعادة التنصيب احذف هذا الملف أولاً، وتأكد من استخدام قاعدة بيانات فارغة.</p>
  <a class="submit btn-link" href="<?= e($loginUrl) ?>">الذهاب إلى تسجيل الدخول</a>

<?php elseif ($done): ?>
  <div class="alert alert-ok"><?= icon('check', 18) ?><span>تم التنصيب وتفعيل الترخيص بنجاح.</span></div>
  <p class="sub">سجّل الدخول بحساب المدير الذي أنشأته، ثم أكمل الإعدادات من «إعدادات الموقع» (الشعار، الألوان، مفاتيح الخدمات، البريد).</p>
  <div class="alert"><?= icon('alert', 18) ?><span><strong>مهم أمنياً:</strong> احذف المجلد <span dir="ltr">install/</span> من السيرفر الآن.</span></div>
  <a class="submit btn-link" href="<?= e($loginUrl) ?>">تسجيل الدخول <?= icon('chevron-left', 18) ?></a>

<?php else: ?>
  <p class="sub">أدخل مفتاح الترخيص وبيانات قاعدة البيانات وحساب المدير الأول. لن تُضاف أي أخبار أو صور تجريبية.</p>

  <h2>فحص المتطلبات</h2>
  <ul class="chk">
  <?php foreach ($checks as [$label, $ok, $must]): ?>
    <li class="<?= $ok ? 'ok' : ($must ? 'bad' : 'warn') ?>"><?= icon($ok ? 'check' : 'alert', 16) ?><span><?= e($label) ?><?= !$ok && !$must ? ' — اختياري لكن موصى به' : '' ?></span></li>
  <?php endforeach; ?>
  </ul>

  <?php if ($errors): ?>
    <div class="alert" style="margin-top:18px"><?= icon('alert', 18) ?><span><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></span></div>
  <?php endif; ?>

  <?php if ($blocking): ?>
    <div class="alert" style="margin-top:18px"><?= icon('alert', 18) ?><span>أصلح المتطلبات الإلزامية أعلاه ثم حدّث الصفحة.</span></div>
  <?php else: ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>

    <h2>ترخيص النظام</h2>
    <div class="grid2">
      <div class="full">
        <label for="license_key">مفتاح الترخيص (License Key)</label>
        <div class="field"><?= icon('shield', 18) ?><input id="license_key" name="license_key" dir="ltr" value="<?= e($f['license_key']) ?>" placeholder="NP-XXXX-XXXX-XXXX-XXXX" required></div>
        <p class="hint">سيُربط هذا التنصيب بالنطاق الحالي: <strong dir="ltr"><?= e($curDom ?: 'غير معروف') ?></strong></p>
      </div>
    </div>

    <h2>قاعدة البيانات</h2>
    <div class="seg">
      <label><input type="radio" name="driver" value="mysql" <?= $f['driver'] === 'mysql' ? 'checked' : '' ?>> MySQL / MariaDB (موصى به)</label>
      <label><input type="radio" name="driver" value="sqlite" <?= $f['driver'] === 'sqlite' ? 'checked' : '' ?>> SQLite (ملف محلي، بلا بحث نصي كامل)</label>
    </div>
    <div id="mysqlBox" class="grid2">
      <div><label for="db_host">المضيف</label><div class="field"><input id="db_host" name="db_host" dir="ltr" value="<?= e($f['db_host']) ?>"></div></div>
      <div><label for="db_port">المنفذ</label><div class="field"><input id="db_port" name="db_port" dir="ltr" value="<?= e($f['db_port']) ?>"></div></div>
      <div><label for="db_name">اسم قاعدة البيانات</label><div class="field"><input id="db_name" name="db_name" dir="ltr" value="<?= e($f['db_name']) ?>"></div></div>
      <div><label for="db_user">مستخدم قاعدة البيانات</label><div class="field"><input id="db_user" name="db_user" dir="ltr" value="<?= e($f['db_user']) ?>"></div></div>
      <div class="full"><label for="db_pass">كلمة مرور قاعدة البيانات</label><div class="field"><input id="db_pass" name="db_pass" type="password" dir="ltr" autocomplete="new-password"></div>
        <p class="hint">أنشئ قاعدة بترميز utf8mb4 مسبقاً وأعطِ المستخدم كامل الصلاحيات عليها.</p></div>
    </div>

    <h2>الموقع</h2>
    <div class="grid2">
      <div><label for="site_name">اسم الموقع</label><div class="field"><input id="site_name" name="site_name" value="<?= e($f['site_name']) ?>" maxlength="120" required></div></div>
      <div><label for="site_url">رابط الموقع</label><div class="field"><input id="site_url" name="site_url" dir="ltr" value="<?= e($f['site_url']) ?>" placeholder="https://example.com"></div></div>
    </div>

    <div class="grid2">
      <div class="full"><label for="timezone">المنطقة الزمنية</label><div class="field"><select id="timezone" name="timezone" dir="ltr">
        <?php foreach (['Asia/Riyadh' => 'الرياض (UTC+3)', 'Asia/Dubai' => 'دبي (UTC+4)', 'Asia/Kuwait' => 'الكويت (UTC+3)', 'Asia/Qatar' => 'الدوحة (UTC+3)', 'Asia/Baghdad' => 'بغداد (UTC+3)', 'Asia/Amman' => 'عمّان (UTC+3)', 'Africa/Cairo' => 'القاهرة', 'Africa/Casablanca' => 'الدار البيضاء', 'Africa/Algiers' => 'الجزائر', 'Africa/Tunis' => 'تونس', 'Europe/Istanbul' => 'إسطنبول (UTC+3)', 'Europe/London' => 'لندن', 'UTC' => 'UTC'] as $tzv => $tzl): ?>
          <option value="<?= e($tzv) ?>" <?= $f['timezone'] === $tzv ? 'selected' : '' ?>><?= e($tzl) ?> — <?= e($tzv) ?></option>
        <?php endforeach; ?>
      </select></div></div>
    </div>

    <h2>حساب المدير</h2>
    <div class="grid2">
      <div><label for="a_name">الاسم</label><div class="field"><input id="a_name" name="a_name" value="<?= e($f['a_name']) ?>" maxlength="120" required></div></div>
      <div><label for="a_user">اسم المستخدم</label><div class="field"><input id="a_user" name="a_user" dir="ltr" value="<?= e($f['a_user']) ?>" maxlength="40" required></div></div>
      <div class="full"><label for="a_email">البريد الإلكتروني</label><div class="field"><input id="a_email" name="a_email" type="email" dir="ltr" value="<?= e($f['a_email']) ?>" required></div></div>
      <div><label for="a_pass">كلمة المرور (8 أحرف فأكثر)</label><div class="field"><input id="a_pass" name="a_pass" type="password" dir="ltr" autocomplete="new-password" minlength="8" required></div></div>
      <div><label for="a_pass2">تأكيد كلمة المرور</label><div class="field"><input id="a_pass2" name="a_pass2" type="password" dir="ltr" autocomplete="new-password" minlength="8" required></div></div>
    </div>

    <button class="submit" type="submit" style="margin-top:24px">بدء التنصيب <?= icon('chevron-left', 18) ?></button>
  </form>
  <script>
  (function(){
    var box=document.getElementById('mysqlBox');
    function sync(){var s=document.querySelector('input[name=driver]:checked').value==='sqlite';box.style.display=s?'none':'';}
    document.querySelectorAll('input[name=driver]').forEach(function(r){r.addEventListener('change',sync);});
    sync();
  })();
  </script>
  <?php endif; ?>
<?php endif; ?>
</div>
</div>
</body>
</html>