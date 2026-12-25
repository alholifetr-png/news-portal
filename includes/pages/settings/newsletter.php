<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/newsletter.php
 *  Description : إعدادات: النشرة البريدية
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" id="newsletter" data-stab="newsletter"<?= $stHide('newsletter') ?>>
    <div class="card-head"><h3>النشرة البريدية</h3><a class="btn btn-soft" href="<?= e(panel_url('subscribers.php')) ?>">إدارة المشتركين وإرسال الحملات</a></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="newsletter_enabled" value="1" <?= $S('newsletter_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل النشرة البريدية</strong> <small>(نموذج اشتراك في التذييل، مع تأكيد بالبريد وإلغاء بنقرة)</small></span></label></div>
      <div class="span-2"><label class="lbl">نص دعوة الاشتراك</label><input class="in" name="newsletter_intro" maxlength="200" value="<?= e($S('newsletter_intro')) ?>"></div>
      <div><label class="lbl">عدد الرسائل في الدفعة الواحدة</label><input class="in" type="number" min="5" max="100" name="newsletter_batch" value="<?= e($S('newsletter_batch')) ?>"></div>
    </div>
    <p class="hint">يحتاج الإرسال إلى بريد يعمل: اضبط SMTP من قسم «الأعضاء والبريد والأمان» ثم جرّب «إرسال رسالة تجريبية» من قسم الصيانة قبل أول حملة.</p>
  </section>
