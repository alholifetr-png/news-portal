<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/general.php
 *  Description : إعدادات: العامة
 *  Version     : 2.1.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" data-stab="general"<?= $stHide('general') ?>>
    <div class="card-head"><h3>الهوية والعناوين</h3></div>
    <div class="form-grid">
      <div><label class="lbl">اسم الموقع</label><input class="in" name="site_name" value="<?= e($S('site_name')) ?>" maxlength="120"></div>
      <div><label class="lbl">الشعار النصي (تحت الاسم)</label><input class="in" name="site_tagline" value="<?= e($S('site_tagline')) ?>" maxlength="160"></div>
      <div class="span-2"><label class="lbl">وصف الموقع (لمحركات البحث)</label><textarea class="in" name="site_description" rows="2" maxlength="300"><?= e($S('site_description')) ?></textarea></div>
      <div class="span-2"><label class="lbl">رابط الموقع الكامل <small>(مهم لروابط المشاركة وRSS والسايت ماب — مثال https://example.com — بدون مسار المجلد الفرعي؛ يُضاف تلقائياً)</small></label><input class="in" dir="ltr" name="site_url" value="<?= e($S('site_url')) ?>" placeholder="https://example.com"></div>
    </div>
  </section>

  <section class="panel-card" data-stab="general"<?= $stHide('general') ?>>
    <div class="card-head"><h3>التذييل والإشعارات</h3></div>
    <div class="form-grid">
      <div class="span-2"><label class="lbl">نبذة التذييل</label><textarea class="in" name="footer_about" rows="2" maxlength="400"><?= e($S('footer_about')) ?></textarea></div>
      <div><label class="lbl">نص الحقوق</label><input class="in" name="footer_text" value="<?= e($S('footer_text')) ?>" maxlength="200" placeholder="اتركه فارغاً للنص الافتراضي"></div>
      <div><label class="lbl">معرّف OneSignal للإشعارات الفورية <small>(اختياري)</small></label><input class="in" dir="ltr" name="onesignal_app_id" value="<?= e($S('onesignal_app_id')) ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"></div>
    </div>
  </section>

  <section class="panel-card" data-stab="general"<?= $stHide('general') ?>>
    <div class="card-head"><h3>العرض والرفع</h3></div>
    <div class="form-grid">
      <div><label class="lbl">عدد الأخبار في الصفحة</label><input class="in" type="number" min="6" max="48" name="per_page" value="<?= e($S('per_page')) ?>"></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ticker_enabled" value="1" <?= $S('ticker_enabled') === '1' ? 'checked' : '' ?>><span>إظهار شريط الأخبار العاجلة</span></label></div>
      <div><label class="lbl">أقصى حجم للصورة (م.ب)</label><input class="in" type="number" min="1" max="30" name="max_image_mb" value="<?= e($S('max_image_mb')) ?>"></div>
      <div><label class="lbl">أقصى حجم للفيديو (م.ب)</label><input class="in" type="number" min="5" max="2000" name="max_video_mb" value="<?= e($S('max_video_mb')) ?>"></div>
      <div><label class="lbl">أقصى حجم للملف الصوتي (م.ب)</label><input class="in" type="number" min="1" max="500" name="max_audio_mb" value="<?= e($S('max_audio_mb')) ?>"></div>
    </div>
    <p class="hint">السيرفر الحالي: upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?> ، post_max_size = <?= e((string)ini_get('post_max_size')) ?>.</p>
  </section>
