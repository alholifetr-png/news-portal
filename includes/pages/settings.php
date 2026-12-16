<?php
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
$user = require_panel(PANEL);
if ($user['role'] !== 'admin') {
    deny();
}

$socialFields = [
    'x'         => 'إكس (تويتر)',
    'instagram' => 'إنستغرام',
    'youtube'   => 'يوتيوب',
    'facebook'  => 'فيسبوك',
    'telegram'  => 'تيليجرام',
    'whatsapp'  => 'واتساب (قناة)',
    'tiktok'    => 'تيك توك',
    'snapchat'  => 'سناب شات',
    'linkedin'  => 'لينكدإن',
];

$action = panel_post_action();
if ($action === 'save') {
    $text = ['site_name' => 120, 'site_tagline' => 160, 'site_description' => 300, 'footer_about' => 400, 'footer_text' => 200, 'contact_email' => 160];
    foreach ($text as $k => $max) {
        set_setting($k, mb_substr(post_str($k), 0, $max));
    }
    if (post_str('site_name') === '') {
        set_setting('site_name', 'بوابتي الإخبارية');
    }
    $siteUrl = rtrim(post_str('site_url'), '/');
    set_setting('site_url', preg_match('~^https?://[^\s/]+(/[^\s]*)?$~i', $siteUrl) ? $siteUrl : '');
    foreach (array_keys($socialFields) as $s) {
        $v = post_str('social_' . $s);
        set_setting('social_' . $s, preg_match('~^https?://~i', $v) ? mb_substr($v, 0, 250) : '');
    }
    set_setting('per_page', (string)min(48, max(6, post_int('per_page', 12))));
    set_setting('max_image_mb', (string)min(30, max(1, post_int('max_image_mb', 8))));
    set_setting('max_video_mb', (string)min(2000, max(5, post_int('max_video_mb', 200))));
    set_setting('ticker_enabled', isset($_POST['ticker_enabled']) ? '1' : '0');

    // الفريق والبطولات (اختياري)
    set_setting('team_name', mb_substr(post_str('team_name'), 0, 80));
    set_setting('team_keywords', mb_substr(post_str('team_keywords'), 0, 200));
    set_setting('team_search', mb_substr(post_str('team_search'), 0, 80));
    set_setting('squad_title', mb_substr(post_str('squad_title'), 0, 80) ?: 'قائمة الفريق');
    set_setting('trophies_text', mb_substr(trim((string)($_POST['trophies_text'] ?? '')), 0, 4000));
    set_setting('league_names', mb_substr(trim((string)($_POST['league_names'] ?? '')), 0, 2000));
    set_setting('goal_api_league_id', mb_substr((string)preg_replace('/[^A-Za-z0-9_\-]/', '', post_str('goal_api_league_id')), 0, 60));
    // الهوية البصرية
    foreach (['theme_primary', 'theme_accent'] as $tk) {
        $tv = strtolower(post_str($tk));
        set_setting($tk, preg_match('/^#[0-9a-f]{6}$/', $tv) ? $tv : '');
    }
    $logo = post_str('logo_url');
    set_setting('logo_url', (preg_match('~^https?://~i', $logo) || preg_match('~^uploads/[A-Za-z0-9_./\-]+$~', $logo)) ? mb_substr($logo, 0, 250) : '');
    set_setting('show_credit', isset($_POST['show_credit']) ? '1' : '0');
    cache_flush();

    // إعدادات مركز المباريات (GOAL API)
    set_setting('matches_enabled', isset($_POST['matches_enabled']) ? '1' : '0');
    set_setting('goal_api_key', mb_substr((string)preg_replace('/[\x00-\x20\x7F]+/', '', post_str('goal_api_key')), 0, 200));
    set_setting('goal_api_team_id', mb_substr((string)preg_replace('/[^A-Za-z0-9_\-]/', '', post_str('goal_api_team_id')), 0, 60));
    $goalUrl = rtrim(post_str('goal_api_url'), '/');
    set_setting('goal_api_url', preg_match('~^https?://[^\s/]+(/[^\s]*)?$~i', $goalUrl) ? mb_substr($goalUrl, 0, 250) : '');

    $lm = post_str('login_mode', 'password');
    set_setting('login_mode', $lm === 'otp_2fa' ? 'otp_2fa' : 'password');
    $mf = post_str('mail_from');
    set_setting('mail_from', filter_var($mf, FILTER_VALIDATE_EMAIL) ? $mf : '');
    set_setting('smtp_host', mb_substr(post_str('smtp_host'), 0, 150));
    set_setting('smtp_port', (string)min(65535, max(1, post_int('smtp_port', 587))));
    set_setting('smtp_user', mb_substr(post_str('smtp_user'), 0, 150));
    if (isset($_POST['smtp_pass']) && (string)$_POST['smtp_pass'] !== '') {
        set_setting('smtp_pass', (string)$_POST['smtp_pass']);
    } elseif (post_str('smtp_host') === '') {
        set_setting('smtp_pass', '');
    }

    $osId = post_str('onesignal_app_id');
    set_setting('onesignal_app_id', preg_match('/^[0-9a-f\-]{36}$/i', $osId) ? $osId : '');

    set_setting('ads_enabled', isset($_POST['ads_enabled']) ? '1' : '0');
    foreach (['ad_header', 'ad_home_mid', 'ad_article_top', 'ad_article_mid', 'ad_sidebar'] as $ak) {
        set_setting($ak, trim((string)($_POST[$ak] ?? '')));
    }

    log_activity('settings.update', 'settings', null, 'تحديث إعدادات الموقع');
    flash('success', 'تم حفظ الإعدادات.');
    redirect(panel_url('settings.php'));
}
if ($action === 'test_email') {
    $ok = send_site_email((string)$user['email'], 'اختبار إرسال البريد - ' . setting('site_name'), "مرحباً {$user['name']},\n\nهذه رسالة تجريبية للتأكد من عمل إرسال رموز الدخول بنجاح.\n");
    flash($ok ? 'success' : 'error', $ok ? 'أُرسلت رسالة تجريبية إلى بريدك (' . $user['email'] . ').' : 'فشل إرسال البريد. تأكد من إعدادات SMTP أو خدمة البريد في السيرفر.');
    redirect(panel_url('settings.php'));
}
if ($action === 'flush_cache') {
    cache_flush();
    flash('success', 'تم تفريغ ذاكرة التخزين المؤقت (الكاش) وكاش المباريات بنجاح.');
    redirect(panel_url('settings.php'));
}
if ($action === 'prune_logs') {
    $n = db_delete('activity_log', 'created_at < ?', [date('Y-m-d H:i:s', strtotime('-90 days'))]);
    flash('success', "تم حذف {$n} سجل نشاط أقدم من 90 يوماً.");
    redirect(panel_url('settings.php'));
}
if ($action === 'backup_db') {
    $name = 'backup_' . date('Y-m-d_Hi');
    if (db_driver() === 'sqlite') {
        $p = cfg('db', [])['sqlite_path'] ?? '';
        if ($p && is_file($p)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $name . '.sqlite"');
            readfile($p);
            exit;
        }
    } else {
        $pdo = db();
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '.sql"');
        echo "-- Newsroom SQL Backup (" . date('c') . ")\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
            $cr = $pdo->query("SHOW CREATE TABLE `{$tbl}`")->fetch(PDO::FETCH_NUM);
            echo "DROP TABLE IF EXISTS `{$tbl}`;\n" . $cr[1] . ";\n\n";
            $st = $pdo->query("SELECT * FROM `{$tbl}`");
            while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row);
                echo "INSERT INTO `{$tbl}` (`" . implode('`,`', array_keys($row)) . "`) VALUES (" . implode(',', $vals) . ");\n";
            }
            echo "\n";
        }
        echo "SET FOREIGN_KEY_CHECKS=1;\n";
        exit;
    }
}
$S = fn(string $k) => (string)setting($k, '');
panel_begin('إعدادات الموقع', 'settings');
?>
<form method="post" class="settings" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">

  <section class="panel-card">
    <div class="card-head"><h3>الهوية والعناوين</h3></div>
    <div class="form-grid">
      <div><label class="lbl">اسم الموقع</label><input class="in" name="site_name" value="<?= e($S('site_name')) ?>" maxlength="120"></div>
      <div><label class="lbl">الشعار النصي (تحت الاسم)</label><input class="in" name="site_tagline" value="<?= e($S('site_tagline')) ?>" maxlength="160"></div>
      <div class="span-2"><label class="lbl">وصف الموقع (لمحركات البحث)</label><textarea class="in" name="site_description" rows="2" maxlength="300"><?= e($S('site_description')) ?></textarea></div>
      <div class="span-2"><label class="lbl">رابط الموقع الكامل <small>(مهم لروابط المشاركة وRSS والسايت ماب — مثال https://example.com)</small></label><input class="in" dir="ltr" name="site_url" value="<?= e($S('site_url')) ?>" placeholder="https://example.com"></div>
    </div>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>الألوان والشعار</h3></div>
    <div class="form-grid">
      <div><label class="lbl">اللون الأساسي</label><input class="in" type="color" name="theme_primary" value="<?= e(theme_colors()['primary']) ?>" style="height:46px;padding:4px"></div>
      <div><label class="lbl">لون التمييز (الذهبي)</label><input class="in" type="color" name="theme_accent" value="<?= e(theme_colors()['accent']) ?>" style="height:46px;padding:4px"></div>
      <div class="span-2"><label class="lbl">رابط الشعار <small>(اختياري — رابط كامل أو مسار مثل uploads/images/logo.png؛ اتركه فارغاً لاستخدام الشعار الافتراضي)</small></label><input class="in" dir="ltr" name="logo_url" value="<?= e($S('logo_url')) ?>" placeholder="https://example.com/logo.png"></div>
      <div class="span-2"><label class="chk"><input type="checkbox" name="show_credit" value="1" <?= $S('show_credit') !== '0' ? 'checked' : '' ?>><span>إظهار «مدعوم بنظام نيوز بورتال» في التذييل</span></label></div>
    </div>
    <p class="hint">لتعديلات أعمق أنشئ الملف <code dir="ltr">assets/css/custom.css</code> وسيُحمَّل تلقائياً بعد باقي الأنماط ولا يُمسّ عند التحديثات.</p>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>الفريق والبطولات <small style="font-weight:400">(اختياري — لمواقع الأندية والفرق)</small></h3></div>
    <div class="form-grid">
      <div><label class="lbl">اسم الفريق (يظهر في مركز المباريات)</label><input class="in" name="team_name" value="<?= e($S('team_name')) ?>" maxlength="80"></div>
      <div><label class="lbl">عنوان صفحة الفريق</label><input class="in" name="squad_title" value="<?= e($S('squad_title')) ?>" maxlength="80"></div>
      <div><label class="lbl">كلمات تعريف الفريق <small>(مفصولة بفاصلة، عربي وإنجليزي، لمطابقة اسم الفريق في نتائج الـ API)</small></label><input class="in" name="team_keywords" value="<?= e($S('team_keywords')) ?>" placeholder="مثال: الهلال, al-hilal"></div>
      <div><label class="lbl">اسم الفريق بالإنجليزية للبحث التلقائي</label><input class="in" dir="ltr" name="team_search" value="<?= e($S('team_search')) ?>" placeholder="Al Hilal"></div>
      <div><label class="lbl">معرّف الدوري لجدول الترتيب <small>(GOAL API leagueId)</small></label><input class="in" dir="ltr" name="goal_api_league_id" value="<?= e($S('goal_api_league_id')) ?>"></div>
      <div class="span-2"><label class="lbl">البطولات <small>(سطر لكل بطولة بالصيغة: الاسم|العدد|وصف اختياري — تظهر صفحة «البطولات» فقط عند تعبئتها)</small></label><textarea class="in" name="trophies_text" rows="5" placeholder="الدوري|10|عدد مرات التتويج"><?= e($S('trophies_text')) ?></textarea></div>
      <div class="span-2"><label class="lbl">ترجمة أسماء البطولات <small>(سطر لكل بطولة: English|العربية)</small></label><textarea class="in" name="league_names" rows="3" dir="ltr"><?= e($S('league_names')) ?></textarea></div>
    </div>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>مركز المباريات (GOAL API)</h3></div>
    <label class="chk" style="margin-bottom:14px">
      <input type="checkbox" name="matches_enabled" value="1" <?= $S('matches_enabled') === '1' ? 'checked' : '' ?>>
      <span>تفعيل قسم مركز المباريات في الصفحة الرئيسية</span>
    </label>
    <div class="form-grid">
      <div>
        <label class="lbl">مفتاح GOAL API</label>
        <input class="in" dir="ltr" name="goal_api_key" value="<?= e($S('goal_api_key')) ?>" placeholder="gapk_..." autocomplete="off">
      </div>
      <div>
        <label class="lbl">معرّف فريقك في GOAL API <small>(اختياري — يُكتشف تلقائياً من «اسم الفريق للبحث»)</small></label>
        <input class="in" dir="ltr" name="goal_api_team_id" value="<?= e($S('goal_api_team_id')) ?>" placeholder="مثال: 1234" autocomplete="off">
      </div>
      <div class="span-2">
        <label class="lbl">رابط الـ API في GOAL API <small>(اختياري — اتركه فارغاً للاعتماد على الرابط الافتراضي في الكود)</small></label>
        <input class="in" dir="ltr" name="goal_api_url" value="<?= e($S('goal_api_url')) ?>" placeholder="https://..." autocomplete="off">
      </div>
    </div>
    <p class="hint">
      عند إزالة علامة التفعيل سيختفي قسم مركز المباريات تماماً من الصفحة الرئيسية والقائمة.
      &nbsp;|&nbsp;
      <a href="<?= e(url('api_matches.php?refresh=1')) ?>" target="_blank" rel="noopener" style="color:var(--g-500);font-weight:700">تحديث المباريات الآن ↗</a>
      ·
      <a href="<?= e(url('api_matches.php?diag=1')) ?>" target="_blank" rel="noopener" style="color:var(--g-500);font-weight:700">فحص الاتصال ↗</a>
    </p>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>حسابات التواصل الاجتماعي (تظهر في التذييل والشريط العلوي)</h3></div>
    <div class="form-grid">
      <?php foreach ($socialFields as $k => $l): ?>
        <div><label class="lbl"><?= e($l) ?></label><input class="in" dir="ltr" name="social_<?= e($k) ?>" value="<?= e($S('social_' . $k)) ?>" placeholder="https://"></div>
      <?php endforeach; ?>
      <div><label class="lbl">البريد العام للتواصل</label><input class="in" dir="ltr" type="email" name="contact_email" value="<?= e($S('contact_email')) ?>" placeholder="info@example.com"></div>
    </div>
    <p class="hint">اترك أي حقل فارغاً لإخفاء أيقونته من الموقع.</p>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>التذييل والإشعارات</h3></div>
    <div class="form-grid">
      <div class="span-2"><label class="lbl">نبذة التذييل</label><textarea class="in" name="footer_about" rows="2" maxlength="400"><?= e($S('footer_about')) ?></textarea></div>
      <div><label class="lbl">نص الحقوق</label><input class="in" name="footer_text" value="<?= e($S('footer_text')) ?>" maxlength="200" placeholder="اتركه فارغاً للنص الافتراضي"></div>
      <div><label class="lbl">معرّف OneSignal للإشعارات الفورية <small>(اختياري)</small></label><input class="in" dir="ltr" name="onesignal_app_id" value="<?= e($S('onesignal_app_id')) ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"></div>
    </div>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>التحقق بخطوتين وإعدادات البريد (SMTP)</h3></div>
    <div class="form-grid">
      <div>
        <label class="lbl">طريقة تسجيل الدخول للوحة التحكم</label>
        <select class="in" name="login_mode">
          <option value="password" <?= login_mode() === 'password' ? 'selected' : '' ?>>كلمة المرور فقط</option>
          <option value="otp_2fa" <?= login_mode() === 'otp_2fa' ? 'selected' : '' ?>>كلمة المرور + رمز تحقق على البريد (اختبر البريد أولاً!)</option>
        </select>
      </div>
      <div><label class="lbl">بريد المرسل (From) <small>(اتركه فارغاً للتلقائي)</small></label><input class="in" dir="ltr" type="email" name="mail_from" value="<?= e($S('mail_from')) ?>" placeholder="no-reply@example.com"></div>
      <div><label class="lbl">خادم SMTP <small>(اتركه فارغاً لاستخدام بريد السيرفر الافتراضي)</small></label><input class="in" dir="ltr" name="smtp_host" value="<?= e($S('smtp_host')) ?>" placeholder="smtp.gmail.com"></div>
      <div><label class="lbl">منفذ SMTP <small>(587 لـ TLS أو 465 لـ SSL)</small></label><input class="in" dir="ltr" type="number" name="smtp_port" value="<?= e($S('smtp_port') ?: '587') ?>"></div>
      <div><label class="lbl">مستخدم SMTP</label><input class="in" dir="ltr" name="smtp_user" value="<?= e($S('smtp_user')) ?>" autocomplete="off"></div>
      <div><label class="lbl">كلمة مرور SMTP <?= $S('smtp_pass') !== '' ? '<small>(محفوظة — اتركها فارغة للإبقاء عليها)</small>' : '' ?></label><input class="in" dir="ltr" type="password" name="smtp_pass" autocomplete="new-password"></div>
    </div>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>المساحات الإعلانية</h3></div>
    <label class="chk" style="margin-bottom:12px"><input type="checkbox" name="ads_enabled" value="1" <?= $S('ads_enabled') === '1' ? 'checked' : '' ?>><span>تفعيل عرض الإعلانات في الموقع</span></label>
    <div class="form-grid">
      <div><label class="lbl">إعلان أعلى الموقع (Header)</label><textarea class="in" dir="ltr" name="ad_header" rows="2"><?= e($S('ad_header')) ?></textarea></div>
      <div><label class="lbl">إعلان منتصف الرئيسية</label><textarea class="in" dir="ltr" name="ad_home_mid" rows="2"><?= e($S('ad_home_mid')) ?></textarea></div>
      <div><label class="lbl">إعلان أعلى المقال</label><textarea class="in" dir="ltr" name="ad_article_top" rows="2"><?= e($S('ad_article_top')) ?></textarea></div>
      <div><label class="lbl">إعلان وسط المقال (بعد الفقرة الثانية)</label><textarea class="in" dir="ltr" name="ad_article_mid" rows="2"><?= e($S('ad_article_mid')) ?></textarea></div>
      <div class="span-2"><label class="lbl">إعلان الشريط الجانبي (Sidebar)</label><textarea class="in" dir="ltr" name="ad_sidebar" rows="2"><?= e($S('ad_sidebar')) ?></textarea></div>
    </div>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>العرض والرفع</h3></div>
    <div class="form-grid">
      <div><label class="lbl">عدد الأخبار في الصفحة</label><input class="in" type="number" min="6" max="48" name="per_page" value="<?= e($S('per_page')) ?>"></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ticker_enabled" value="1" <?= $S('ticker_enabled') === '1' ? 'checked' : '' ?>><span>إظهار شريط الأخبار العاجلة</span></label></div>
      <div><label class="lbl">أقصى حجم للصورة (م.ب)</label><input class="in" type="number" min="1" max="30" name="max_image_mb" value="<?= e($S('max_image_mb')) ?>"></div>
      <div><label class="lbl">أقصى حجم للفيديو (م.ب)</label><input class="in" type="number" min="5" max="2000" name="max_video_mb" value="<?= e($S('max_video_mb')) ?>"></div>
    </div>
    <p class="hint">السيرفر الحالي: upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?> ، post_max_size = <?= e((string)ini_get('post_max_size')) ?>.</p>
  </section>

  <div class="btn-row" style="margin-bottom:22px"><button class="btn btn-primary" type="submit"><?= icon('check', 18) ?> حفظ الإعدادات</button></div>
</form>

<section class="panel-card">
  <div class="card-head"><h3>الصيانة والنسخ الاحتياطي واختبار الخدمات</h3></div>
  <p class="hint" style="margin-bottom:14px">روابط خرائط الموقع لمحركات البحث: <code dir="ltr"><?= e(abs_url(url('sitemap.php'))) ?></code> و <code dir="ltr"><?= e(abs_url(url('sitemap.php?type=news'))) ?></code></p>
  <div class="btn-row">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="test_email"><button class="btn btn-gold" type="submit">إرسال رسالة تجريبية لبريدي</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="flush_cache"><button class="btn btn-soft" type="submit">تفريغ الكاش الآن</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="backup_db"><button class="btn btn-ghost" type="submit"><?= icon('download', 17) ?> تنزيل نسخة احتياطية (SQL)</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="prune_logs"><button class="btn btn-warn" type="submit" data-confirm="حذف سجلات النشاط الأقدم من 90 يوماً؟">تنظيف السجلات القديمة</button></form>
  </div>
</section>

<?php panel_end(); ?>