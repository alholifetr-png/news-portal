<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings.php
 *  Description : صفحة إعدادات الموقع
 *  Version     : 1.6.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
require_once APP_ROOT . '/includes/demo.php';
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

$adSlots = [
    'ad_header'      => 'إعلان أعلى الموقع (Header)',
    'ad_home_mid'    => 'إعلان منتصف الرئيسية',
    'ad_article_top' => 'إعلان أعلى المقال',
    'ad_article_mid' => 'إعلان وسط المقال (بعد الفقرة الثانية)',
    'ad_sidebar'     => 'إعلان الشريط الجانبي (Sidebar)',
];

$action = panel_post_action();
if ($action === 'save') {
    $text = ['site_name' => 120, 'site_tagline' => 160, 'site_description' => 300, 'footer_about' => 400, 'footer_text' => 200, 'contact_email' => 160];
    foreach ($text as $k => $max) {
        set_setting($k, mb_substr(post_str($k), 0, $max));
    }
    $siteUrl = rtrim(post_str('site_url'), '/');
    set_setting('site_url', preg_match('~^https?://[^\s/]+(/[^\s]*)?$~i', $siteUrl) ? $siteUrl : '');

    $pCol = post_str('primary_color', '#006838');
    $aCol = post_str('accent_color', '#c8a24a');
    set_setting('primary_color', preg_match('/^#[0-9a-fA-F]{6}$/', $pCol) ? $pCol : '#006838');
    set_setting('accent_color', preg_match('/^#[0-9a-fA-F]{6}$/', $aCol) ? $aCol : '#c8a24a');
    $logo = ltrim(post_str('site_logo'), '/');
    $logoOk = $logo === '' || preg_match('~^https?://~i', $logo) || (strpos($logo, '..') === false && preg_match('/^[A-Za-z0-9_.\-\/]+\.(png|jpe?g|webp|svg|gif)$/i', $logo));
    set_setting('site_logo', $logoOk ? mb_substr($logo, 0, 255) : '');

    foreach (array_keys($socialFields) as $s) {
        $v = post_str('social_' . $s);
        set_setting('social_' . $s, preg_match('~^https?://~i', $v) ? mb_substr($v, 0, 250) : '');
    }
    set_setting('per_page', (string)min(48, max(6, post_int('per_page', 12))));
    set_setting('max_image_mb', (string)min(30, max(1, post_int('max_image_mb', 8))));
    set_setting('max_video_mb', (string)min(2000, max(5, post_int('max_video_mb', 200))));
    set_setting('ticker_enabled', isset($_POST['ticker_enabled']) ? '1' : '0');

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

    set_setting('tts_enabled', isset($_POST['tts_enabled']) ? '1' : '0');
    set_setting('members_register', isset($_POST['members_register']) ? '1' : '0');
    set_setting('members_verify_email', isset($_POST['members_verify_email']) ? '1' : '0');
    foreach (['comments_news', 'comments_media', 'comments_video'] as $ck) {
        set_setting($ck, isset($_POST[$ck]) ? '1' : '0');
    }
    set_setting('google_login', isset($_POST['google_login']) ? '1' : '0');
    set_setting('google_client_id', mb_substr(post_str('google_client_id'), 0, 200));
    if (post_str('google_client_secret') !== '') { // يبقى السر القديم إن تُرك الحقل فارغاً
        set_setting('google_client_secret', mb_substr(post_str('google_client_secret'), 0, 200));
    }
    $cm = post_str('comments_moderation', 'all');
    set_setting('comments_moderation', in_array($cm, ['off', 'new', 'all'], true) ? $cm : 'all');

    $osId = post_str('onesignal_app_id');
    set_setting('onesignal_app_id', preg_match('/^[0-9a-f\-]{36}$/i', $osId) ? $osId : '');

    set_setting('ads_enabled', isset($_POST['ads_enabled']) ? '1' : '0');
    foreach (array_keys($adSlots) as $ak) {
        set_setting($ak, trim((string)($_POST[$ak] ?? '')));
        set_setting($ak . '_on', isset($_POST[$ak . '_on']) ? '1' : '0');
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
    flash('success', 'تم تفريغ ذاكرة التخزين المؤقت (الكاش) بنجاح.');
    redirect(panel_url('settings.php'));
}
if ($action === 'prune_logs') {
    $n = db_delete('activity_log', 'created_at < ?', [date('Y-m-d H:i:s', strtotime('-90 days'))]);
    flash('success', "تم حذف {$n} سجل نشاط أقدم من 90 يوماً.");
    redirect(panel_url('settings.php'));
}
if ($action === 'backup_db') {
    log_activity('db.backup', 'settings', null, 'تنزيل نسخة احتياطية من قاعدة البيانات');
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
if ($action === 'delete_demo') {
    $n = delete_demo_content();
    log_activity('demo.delete', 'settings', null, 'حذف المحتوى التجريبي');
    flash('success', $n ? 'تم حذف المحتوى التجريبي.' : 'لا يوجد محتوى تجريبي لحذفه.');
    redirect(panel_url('settings.php'));
}

$hasDemo = trim((string)setting('demo_ids', '')) !== '';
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
      <div class="span-2"><label class="lbl">رابط الموقع الكامل <small>(مهم لروابط المشاركة وRSS والسايت ماب — مثال https://example.com — بدون مسار المجلد الفرعي؛ يُضاف تلقائياً)</small></label><input class="in" dir="ltr" name="site_url" value="<?= e($S('site_url')) ?>" placeholder="https://example.com"></div>
    </div>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>الألوان والشعار</h3></div>
    <div class="form-grid">
      <div>
        <label class="lbl">اللون الأساسي</label>
        <input class="in in-color" type="color" name="primary_color" value="<?= e($S('primary_color') ?: '#006838') ?>">
      </div>
      <div>
        <label class="lbl">لون التمييز (الذهبي)</label>
        <input class="in in-color" type="color" name="accent_color" value="<?= e($S('accent_color') ?: '#c8a24a') ?>">
      </div>
      <div class="span-2">
        <label class="lbl">رابط الشعار <small>(اختياري — رابط كامل أو مسار مثل uploads/images/logo.png؛ اتركه فارغاً لاستخدام الشعار الافتراضي)</small></label>
        <input class="in" dir="ltr" name="site_logo" value="<?= e($S('site_logo')) ?>" placeholder="https://example.com/logo.png">
      </div>
    </div>
    <p class="hint">لتعديلات أعمق أنشئ الملف <code dir="ltr">assets/css/custom.css</code> وسيُحمّل تلقائياً بعد باقي الأنماط ولا يُمس عند التحديثات.</p>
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
        <label class="lbl">طريقة تسجيل دخول الفريق (المدير/المحرر/المراسل)</label>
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

  <section class="panel-card" id="reader">
    <div class="card-head"><h3>القارئ الصوتي للأخبار</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="tts_enabled" value="1" <?= $S('tts_enabled') === '1' ? 'checked' : '' ?>><span><strong>إظهار زر «استمع للخبر» في صفحة الخبر</strong> <small>(يقرأ الخبر بصوت المتصفح؛ جودة الصوت العربي تعتمد على جهاز الزائر)</small></span></label></div>
    </div>
  </section>

  <section class="panel-card" id="members">
    <div class="card-head"><h3>الأعضاء والتعليقات</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="members_register" value="1" <?= $S('members_register') === '1' ? 'checked' : '' ?>><span><strong>السماح بتسجيل الأعضاء الجدد بالبريد الإلكتروني</strong> <small>(صفحة register.php)</small></span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="members_verify_email" value="1" <?= $S('members_verify_email') === '1' ? 'checked' : '' ?>><span><strong>اشتراط تأكيد البريد قبل الدخول</strong> <small>(يتطلب ضبط «رابط الموقع» أعلاه وعمل البريد — اختبره بزر «إرسال رسالة تجريبية»)</small></span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_news" value="1" <?= $S('comments_news') === '1' ? 'checked' : '' ?>><span>التعليقات على الأخبار</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_media" value="1" <?= $S('comments_media') === '1' ? 'checked' : '' ?>><span>التعليقات على الصور</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_video" value="1" <?= $S('comments_video') === '1' ? 'checked' : '' ?>><span>التعليقات على الفيديو</span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="google_login" value="1" <?= $S('google_login') === '1' ? 'checked' : '' ?>><span><strong>التسجيل وتسجيل الدخول بحساب جوجل</strong> <small>(يتطلب ضبط «رابط الموقع» وبيانات OAuth أدناه)</small></span></label></div>
      <div><label class="lbl">Google Client ID</label><input class="in" name="google_client_id" dir="ltr" value="<?= e($S('google_client_id')) ?>" placeholder="xxxx.apps.googleusercontent.com" autocomplete="off"></div>
      <div><label class="lbl">Google Client Secret</label><input class="in" name="google_client_secret" type="password" dir="ltr" value="" placeholder="<?= $S('google_client_secret') !== '' ? '•••••• (محفوظ — اتركه فارغاً للإبقاء عليه)' : '' ?>" autocomplete="new-password"></div>
      <div class="span-2"><p class="hint" style="margin:0">من Google Cloud Console ← APIs &amp; Services ← Credentials ← OAuth client ID (Web application)، وأضف في «Authorized redirect URIs» العنوان: <code dir="ltr"><?= e(google_redirect_uri() ?? '(اضبط «رابط الموقع» أولاً)') ?></code></p></div>
      <div class="span-2">
        <label class="lbl">موافقة المشرفين على التعليقات والردود</label>
        <select class="in" name="comments_moderation">
          <?php foreach (['all' => 'كل التعليقات والردود تحتاج موافقة المشرف قبل ظهورها', 'new' => 'تعليق العضو الأول فقط يحتاج موافقة (بعد قبوله تُنشر تعليقاته مباشرة)', 'off' => 'النشر الفوري بلا موافقة (يمكن حذف أي تعليق لاحقاً)'] as $mk => $ml): ?>
            <option value="<?= e($mk) ?>" <?= comment_moderation_mode() === $mk ? 'selected' : '' ?>><?= e($ml) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <p class="hint">تعليقات المدير والمحرر تُنشر دائماً مباشرة. تراجع التعليقات من «التعليقات» في القائمة الجانبية (يظهر عدد المعلّق منها).</p>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>المساحات الإعلانية</h3></div>
    <label class="chk" style="margin-bottom:16px"><input type="checkbox" name="ads_enabled" value="1" <?= $S('ads_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل نظام الإعلانات العام في الموقع</strong></span></label>
    <div class="form-grid">
      <?php foreach ($adSlots as $ak => $al): ?>
        <div<?= $ak === 'ad_sidebar' ? ' class="span-2"' : '' ?>>
          <label class="chk" style="margin:6px 0 8px"><input type="checkbox" name="<?= e($ak) ?>_on" value="1" <?= $S($ak . '_on') === '1' ? 'checked' : '' ?>><span><strong><?= e($al) ?></strong></span></label>
          <textarea class="in" dir="ltr" name="<?= e($ak) ?>" rows="2" placeholder="أدخل كود HTML / AdSense الخاص بـ <?= e($al) ?>"><?= e($S($ak)) ?></textarea>
        </div>
      <?php endforeach; ?>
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

<?php if ($hasDemo): ?>
<section class="panel-card danger-zone">
  <div class="card-head"><h3>المحتوى التجريبي</h3></div>
  <p>أُضيف محتوى تجريبي أثناء التثبيت (أخبار وصور وألبومات). احذفه قبل الإطلاق الفعلي للموقع.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_demo">
    <button class="btn btn-danger" type="submit" data-confirm="سيتم حذف الأخبار والصور والألبومات التجريبية فقط. متابعة؟"><?= icon('trash', 17) ?> حذف المحتوى التجريبي</button></form>
</section>
<?php endif; ?>
<?php panel_end(); ?>