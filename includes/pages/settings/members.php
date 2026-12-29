<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/members.php
 *  Description : إعدادات: الأعضاء
 *  Version     : 2.1.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" data-stab="members"<?= $stHide('members') ?>>
    <div class="card-head"><h3>التحقق بخطوتين وإعدادات البريد (SMTP)</h3></div>
    <div class="form-grid">
      <div>
        <label class="lbl">طريقة تسجيل دخول الفريق (المدير/المحرر/المراسل)</label>
        <select class="in" name="login_mode">
          <option value="password" <?= login_mode() === 'password' ? 'selected' : '' ?>>كلمة المرور فقط (مع TOTP اختياري إن فعّله المستخدم)</option>
          <option value="otp_2fa" <?= login_mode() === 'otp_2fa' ? 'selected' : '' ?>>كلمة المرور + رمز على البريد (اختبر البريد أولاً!)</option>
          <option value="totp_2fa" <?= login_mode() === 'totp_2fa' ? 'selected' : '' ?>>كلمة المرور + تطبيق المصادقة (TOTP) لمن فعّله — مُوصى به</option>
        </select>
      </div>
      <div><label class="lbl">بريد المرسل (From) <small>(اتركه فارغاً للتلقائي)</small></label><input class="in" dir="ltr" type="email" name="mail_from" value="<?= e($S('mail_from')) ?>" placeholder="no-reply@example.com"></div>
      <div><label class="lbl">خادم SMTP <small>(اتركه فارغاً لاستخدام بريد السيرفر الافتراضي)</small></label><input class="in" dir="ltr" name="smtp_host" value="<?= e($S('smtp_host')) ?>" placeholder="smtp.gmail.com"></div>
      <div><label class="lbl">منفذ SMTP <small>(587 لـ TLS أو 465 لـ SSL)</small></label><input class="in" dir="ltr" type="number" name="smtp_port" value="<?= e($S('smtp_port') ?: '587') ?>"></div>
      <div><label class="lbl">مستخدم SMTP</label><input class="in" dir="ltr" name="smtp_user" value="<?= e($S('smtp_user')) ?>" autocomplete="off"></div>
      <div><label class="lbl">كلمة مرور SMTP <?= $S('smtp_pass') !== '' ? '<small>(محفوظة — اتركها فارغة للإبقاء عليها)</small>' : '' ?></label><input class="in" dir="ltr" type="password" name="smtp_pass" autocomplete="new-password"></div>
    </div>
  </section>

  <section class="panel-card" id="av-scanner" data-stab="members"<?= $stHide('members') ?>>
    <div class="card-head"><h3>فحص الصور والفيديو والصوتيات من الفيروسات والبرامج الخبيثة</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="av_deep_scan" value="1" <?= $S('av_deep_scan') !== '0' ? 'checked' : '' ?>><span><strong>الفحص العميق التلقائي للمحتوى (موصى به دائماً)</strong> <small>(يتحقق من البصمة الثنائية الفعلية للحاوية ويمسح كامل الملف لاكتشاف حقن PHP/JS وملفات Polyglot والتنفيذية)</small></span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="av_clamav_enabled" value="1" <?= $S('av_clamav_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل محرك مكافحة الفيروسات ClamAV</strong> <small>(يفحص كل صورة وفيديو وملف صوتي عبر clamd أو clamscan قبل حفظه)</small></span></label></div>
      <div><label class="lbl">مقبس clamd أو عنوان TCP <small>(مثال: <code dir="ltr">/var/run/clamav/clamd.ctl</code> أو <code dir="ltr">127.0.0.1:3310</code>)</small></label><input class="in" dir="ltr" name="av_clamav_socket" value="<?= e($S('av_clamav_socket') ?: '/var/run/clamav/clamd.ctl') ?>" placeholder="/var/run/clamav/clamd.ctl"></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="av_fail_closed" value="1" <?= $S('av_fail_closed') === '1' ? 'checked' : '' ?>><span><strong>منع الرفع عند تعذر الوصول إلى ClamAV</strong> <small>(عند التعطيل يستمر الفحص العميق المدمج فقط إن تعطل clamd)</small></span></label></div>
    </div>
    <div class="btn-row" style="margin-top:12px">
      <button class="btn btn-soft" type="submit" form="av-test-form"><?= icon('shield', 17) ?> اختبار اتصال ClamAV الآن</button>
    </div>
  </section>

  <section class="panel-card" id="members" data-stab="members"<?= $stHide('members') ?>>
    <div class="card-head"><h3>الأعضاء والتعليقات</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="members_register" value="1" <?= $S('members_register') === '1' ? 'checked' : '' ?>><span><strong>السماح بتسجيل الأعضاء الجدد بالبريد الإلكتروني</strong> <small>(صفحة register.php)</small></span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="members_verify_email" value="1" <?= $S('members_verify_email') === '1' ? 'checked' : '' ?>><span><strong>اشتراط تأكيد البريد قبل الدخول</strong> <small>(يتطلب ضبط «رابط الموقع» أعلاه وعمل البريد — اختبره بزر «إرسال رسالة تجريبية»)</small></span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_news" value="1" <?= $S('comments_news') === '1' ? 'checked' : '' ?>><span>التعليقات على الأخبار</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_media" value="1" <?= $S('comments_media') === '1' ? 'checked' : '' ?>><span>التعليقات على الصور</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_video" value="1" <?= $S('comments_video') === '1' ? 'checked' : '' ?>><span>التعليقات على الفيديو</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="comments_audio" value="1" <?= $S('comments_audio') === '1' ? 'checked' : '' ?>><span>التعليقات على الصوتيات</span></label></div>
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