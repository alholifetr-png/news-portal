<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/ads.php
 *  Description : إعدادات: الإعلانات
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" data-stab="ads"<?= $stHide('ads') ?>>
    <div class="card-head"><h3>المساحات الإعلانية</h3></div>
    <label class="chk" style="margin-bottom:16px"><input type="checkbox" name="ads_enabled" value="1" <?= $S('ads_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل نظام الإعلانات العام في الموقع</strong></span></label>
    <?php if ($S('ads_enabled') !== '1' && array_filter(array_map(fn($k) => trim($S($k)), array_keys($adSlots)))): ?>
      <div class="flash flash-warn" style="margin-bottom:14px"><?= icon('alert', 18) ?><span><strong>الإعلانات لن تظهر للزوار</strong> لأن «تفعيل نظام الإعلانات العام» مطفأ رغم وجود أكواد محفوظة. فعّله ثم احفظ.</span></div>
    <?php endif; ?>
    <div class="form-grid">
      <?php foreach ($adSlots as $ak => $al): ?>
        <div<?= $ak === 'ad_sidebar' ? ' class="span-2"' : '' ?>>
          <label class="chk" style="margin:6px 0 8px"><input type="checkbox" name="<?= e($ak) ?>_on" value="1" <?= $S($ak . '_on') === '1' ? 'checked' : '' ?>><span><strong><?= e($al) ?></strong></span></label>
          <?php if (trim($S($ak)) !== ''): ?><small class="hint" style="display:block;margin:0 0 6px"><?= ($S('ads_enabled') === '1' && $S($ak . '_on') === '1') ? '✓ فعّالة وتظهر في الموقع' : '✗ لا تظهر الآن: ' . ($S('ads_enabled') !== '1' ? 'النظام العام مطفأ' : 'مفتاح هذه الخانة مطفأ') ?></small><?php endif; ?>
          <textarea class="in" dir="ltr" name="<?= e($ak) ?>" rows="2" placeholder="أدخل كود HTML / AdSense الخاص بـ <?= e($al) ?>"><?= e($S($ak)) ?></textarea>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
