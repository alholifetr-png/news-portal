<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/storage.php
 *  Description : إعدادات: التخزين
 *  Version     : 2.0.9 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" id="r2" data-stab="storage"<?= $stHide('storage') ?>>
    <div class="card-head"><h3>التخزين السحابي — Cloudflare R2 <small style="font-weight:400">(اختياري)</small></h3></div>
    <p class="hint" style="margin-bottom:12px">عند التفعيل تُرفع الصور والفيديو الجديدة إلى Cloudflare R2 بدلاً من سيرفر الموقع، وتُحفظ النسخ الاحتياطية الكاملة هناك أيضاً. اتركه معطّلاً وسيعمل الموقع بالتخزين المحلي كما هو.</p>
    <?php if (is_array(cfg('r2')) && cfg('r2')): ?>
      <div class="flash flash-warn" style="margin-bottom:12px"><?= icon('alert', 18) ?><span>يوجد مفتاح <code dir="ltr">'r2'</code> في <code dir="ltr">includes/config.php</code> وهو يتغلّب على القيم المحفوظة هنا.</span></div>
    <?php endif; ?>
    <label class="chk" style="margin-bottom:14px"><input type="checkbox" name="r2_enabled" id="r2_enabled" value="1" <?= $S('r2_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل الربط مع Cloudflare R2</strong></span></label>

    <div id="r2_body">
      <div class="form-grid">
        <div><label class="lbl">Account ID <small>(من صفحة R2 في Cloudflare)</small></label><input class="in" dir="ltr" name="r2_account_id" value="<?= e($S('r2_account_id')) ?>" maxlength="32" placeholder="32 خانة (أرقام وحروف a-f)" autocomplete="off"></div>
        <div><label class="lbl">المنطقة (Jurisdiction)</label>
          <select class="in" name="r2_jurisdiction">
            <?php foreach (['' => 'الافتراضية', 'eu' => 'الاتحاد الأوروبي (EU)', 'fedramp' => 'FedRAMP'] as $jk => $jl): ?>
              <option value="<?= e($jk) ?>" <?= $S('r2_jurisdiction') === $jk ? 'selected' : '' ?>><?= e($jl) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div><label class="lbl">Access Key ID</label><input class="in" dir="ltr" name="r2_access_key" value="<?= e($S('r2_access_key')) ?>" autocomplete="off"></div>
        <div><label class="lbl">Secret Access Key <?= $S('r2_secret_key') !== '' ? '<small>(محفوظ — اتركه فارغاً للإبقاء عليه)</small>' : '' ?></label><input class="in" dir="ltr" type="password" name="r2_secret_key" value="" autocomplete="new-password" placeholder="<?= $S('r2_secret_key') !== '' ? '••••••••••••••••' : '' ?>"></div>
      </div>

      <h4 style="margin:22px 0 8px">رفع الصور والفيديو</h4>
      <div class="form-grid">
        <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="r2_media" value="1" <?= ($S('r2_media') === '' || $S('r2_media') === '1') ? 'checked' : '' ?>><span><strong>حفظ الصور والفيديو المرفوعة الجديدة على R2</strong> <small>(الملفات الحالية تبقى تعمل، ويمكنك نقلها من الأسفل)</small></span></label></div>
        <div><label class="lbl">اسم الحاوية (Bucket)</label><input class="in" dir="ltr" name="r2_bucket" value="<?= e($S('r2_bucket')) ?>" placeholder="news-media" autocomplete="off"></div>
        <div><label class="lbl">الرابط العام للحاوية <small>(نطاق مخصص مثل https://media.example.com)</small></label><input class="in" dir="ltr" name="r2_public_url" value="<?= e($S('r2_public_url')) ?>" placeholder="https://media.example.com" autocomplete="off"></div>
        <div><label class="lbl">مجلد داخل الحاوية <small>(اختياري — لا تغيّره بعد الاستخدام)</small></label><input class="in" dir="ltr" name="r2_prefix" value="<?= e($S('r2_prefix')) ?>" placeholder="مثال: mysite" autocomplete="off"></div>
        <div class="chk-col"><label class="chk"><input type="checkbox" name="r2_delete_local" value="1" <?= $S('r2_delete_local') === '1' ? 'checked' : '' ?>><span>حذف النسخة المحلية بعد نجاح الرفع <small>(يوفّر مساحة السيرفر)</small></span></label></div>
      </div>

      <h4 style="margin:22px 0 8px">النسخ الاحتياطي</h4>
      <div class="form-grid">
        <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="r2_backup" value="1" <?= $S('r2_backup') === '1' ? 'checked' : '' ?>><span><strong>رفع كل نسخة احتياطية (ملفات النظام + قاعدة البيانات) إلى R2</strong> <small>(تشمل النسخ التي تؤخذ قبل التحديثات والنسخ التلقائية)</small></span></label></div>
        <div><label class="lbl">حاوية النسخ الاحتياطي <small>(خاصة — بدون Public access، ومنفصلة عن حاوية الوسائط)</small></label><input class="in" dir="ltr" name="r2_backup_bucket" value="<?= e($S('r2_backup_bucket')) ?>" placeholder="news-backups" autocomplete="off"></div>
        <div><label class="lbl">عدد النسخ المحفوظة على R2</label><input class="in" type="number" min="1" max="365" name="r2_backup_keep" value="<?= e($S('r2_backup_keep') ?: '7') ?>"></div>
        <div><label class="lbl">النسخ التلقائي كل <small>(يعمل عند ضبط الكرون أدناه)</small></label>
          <select class="in" name="r2_backup_interval">
            <?php foreach ([1 => 'يوم', 2 => 'يومين', 3 => '3 أيام', 7 => 'أسبوع', 14 => 'أسبوعين', 30 => 'شهر'] as $dk => $dl): ?>
              <option value="<?= (int)$dk ?>" <?= (int)($S('r2_backup_interval') ?: 1) === $dk ? 'selected' : '' ?>><?= e($dl) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="chk-col"><label class="chk"><input type="checkbox" name="r2_backup_delete_local" value="1" <?= $S('r2_backup_delete_local') === '1' ? 'checked' : '' ?>><span>حذف النسخة المحلية بعد رفعها <small>(النسخة المحلية تُبقى حتى ينجح التحديث)</small></span></label></div>
      </div>
    </div>

    <details style="margin-top:16px">
      <summary class="hint" style="cursor:pointer">كيف أجهّز Cloudflare R2؟</summary>
      <ol class="hint" style="line-height:2;margin:10px 0 0;padding-inline-start:20px">
        <li>من لوحة Cloudflare ← <b>R2</b> ← <b>Create bucket</b> لحاوية الوسائط (مثال: <span dir="ltr">news-media</span>).</li>
        <li>داخل الحاوية ← <b>Settings ← Custom Domains</b> وأضف نطاقاً فرعياً (مثل <span dir="ltr">media.example.com</span>)، وضعه في «الرابط العام» أعلاه. (للتجربة فقط يمكن تفعيل <span dir="ltr">r2.dev</span>.)</li>
        <li>أنشئ حاوية ثانية للنسخ الاحتياطي <b>ولا تفعّل لها أي وصول عام</b>.</li>
        <li>R2 ← <b>Manage API Tokens ← Create API token</b> بصلاحية <b>Object Read &amp; Write</b> على الحاويتين، ثم انسخ <b>Access Key ID</b> و<b>Secret Access Key</b> (يظهر السر مرة واحدة).</li>
        <li>معرّف الحساب <b>Account ID</b> يظهر في يمين صفحة R2.</li>
        <li>احفظ الإعدادات؛ ثم استخدم زر «اختبار الاتصال».</li>
      </ol>
    </details>
  </section>