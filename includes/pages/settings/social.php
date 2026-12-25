<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/social.php
 *  Description : إعدادات: التواصل الاجتماعي
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" data-stab="social"<?= $stHide('social') ?>>
    <div class="card-head"><h3>حسابات التواصل الاجتماعي (تظهر في التذييل والشريط العلوي)</h3></div>
    <div class="form-grid">
      <?php foreach ($socialFields as $k => $l): ?>
        <div><label class="lbl"><?= e($l) ?></label><input class="in" dir="ltr" name="social_<?= e($k) ?>" value="<?= e($S('social_' . $k)) ?>" placeholder="https://"></div>
      <?php endforeach; ?>
      <div><label class="lbl">البريد العام للتواصل</label><input class="in" dir="ltr" type="email" name="contact_email" value="<?= e($S('contact_email')) ?>" placeholder="info@example.com"></div>
    </div>
    <p class="hint">اترك أي حقل فارغاً لإخفاء أيقونته من الموقع.</p>
  </section>
