<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/storage.php
 *  Description : قسم إعدادات: storage
 *  Version     : 1.8.8 (Hooks API 1)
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
        <li>احفظ الإعدادات؛ سيُجرى اختبار اتصال تلقائي ويظهر نتيجته.</li>
      </ol>
    </details>
  </section>

<section class="panel-card" id="r2tools" data-stab="storage"<?= $stHide('storage') ?>>
  <div class="card-head"><h3>أدوات Cloudflare R2</h3><span class="badge <?= r2_media_on() || r2_backup_on() ? 'b-green' : '' ?>"><?= r2_media_on() || r2_backup_on() ? 'مفعّل' : 'غير مفعّل' ?></span></div>
  <?php
    $r2Err = json_decode((string)setting('r2_last_error', ''), true);
    $r2Bk = r2_backup_status();
    $r2Pending = r2_media_on() ? r2_pending_count() : 0;
  ?>
  <?php if (is_array($r2Err) && !empty($r2Err['msg'])): ?>
    <div class="flash flash-warn" style="margin-bottom:12px"><?= icon('alert', 18) ?><span>آخر خطأ رفع إلى R2 (<?= e(time_ago((string)($r2Err['at'] ?? ''))) ?>) — بقي الملف على السيرفر: <?= e((string)$r2Err['msg']) ?></span></div>
  <?php endif; ?>
  <?php if ($r2Bk): ?>
    <p class="hint" style="margin-bottom:12px">آخر نسخة احتياطية: <span dir="ltr"><?= e((string)($r2Bk['name'] ?? '')) ?></span> — <?= !empty($r2Bk['ok']) ? '<b style="color:var(--g-600)">وصلت R2</b>' : '<b style="color:var(--amber)">فشل الرفع: ' . e((string)($r2Bk['error'] ?? '')) . '</b>' ?> (<?= e(time_ago((string)($r2Bk['at'] ?? ''))) ?>)</p>
  <?php endif; ?>
  <div class="btn-row">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="r2_test"><button class="btn btn-gold" type="submit">اختبار الاتصال</button></form>
    <?php if (r2_backup_on()): ?><a class="btn btn-ghost" href="<?= e(panel_url('updates.php')) ?>"><?= icon('archive', 17) ?> النسخ الاحتياطية على R2</a><?php endif; ?>
    <?php if (r2_media_on()): ?>
      <button class="btn btn-soft" type="button" id="r2-migrate" data-csrf="<?= e(csrf_token()) ?>" <?= $r2Pending ? '' : 'disabled' ?>><?= icon('upload', 17) ?> نقل الملفات الحالية إلى R2 (<span id="r2-pending"><?= (int)$r2Pending ?></span>)</button>
    <?php endif; ?>
  </div>
  <p class="hint" id="r2-migrate-out" style="margin-top:12px" aria-live="polite"></p>
  <?php if (r2_media_on()): ?><p class="hint">النقل ينسخ الصور والفيديو الموجودة على السيرفر إلى R2 ويحوّل روابطها، ويمكن إيقافه واستكماله لاحقاً. تبقى النسخ المحلية في مكانها (قد تكون الأخبار القديمة تشير إليها)، ويمكنك حذفها يدوياً من <code dir="ltr">uploads/</code> بعد التأكد.</p><?php endif; ?>

  <?php if (r2_backup_on()): ?>
    <?php $ck = r2_cron_key(); ?>
    <details style="margin-top:14px">
      <summary class="hint" style="cursor:pointer">النسخ الاحتياطي التلقائي (Cron)</summary>
      <p class="hint" style="margin:10px 0 6px">أضف مهمة كرون في الاستضافة (مرة كل ساعة تكفي؛ لا تُؤخذ نسخة إلا عند حلول الموعد المضبوط أعلاه):</p>
      <p><code dir="ltr" style="display:block;word-break:break-all">0 * * * * php <?= e(APP_ROOT) ?>/api/cron_backup.php</code></p>
      <p class="hint" style="margin:8px 0 6px">أو عبر رابط (للاستضافات التي لا تدعم CLI):</p>
      <p><code dir="ltr" style="display:block;word-break:break-all"><?= e(abs_url(url('api/cron_backup.php')) . '?key=' . $ck) ?></code></p>
      <form method="post" class="inline" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="r2_regen_key"><button class="btn btn-ghost" type="submit" data-confirm="سيتوقف الرابط الحالي عن العمل. متابعة؟">إنشاء مفتاح جديد</button></form>
    </details>
  <?php endif; ?>
</section>
