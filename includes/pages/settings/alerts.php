<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/alerts.php
 *  Description : قسم إعدادات: alerts
 *  Version     : 1.8.8 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" id="alerts" data-stab="alerts"<?= $stHide('alerts') ?>>
    <div class="card-head"><h3>تنبيهات الأخبار العاجلة</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="breaking_alerts" value="1" <?= $S('breaking_alerts') !== '0' ? 'checked' : '' ?>><span><strong>تنبيه الزوار بالخبر العاجل الجديد</strong> <small>(شريط منبثق أثناء تصفحهم، مع إشعار المتصفح إن وافقوا)</small></span></label></div>
      <div><label class="lbl">فاصل التحقق (ثانية)</label><input class="in" type="number" min="30" max="600" name="breaking_poll" value="<?= e($S('breaking_poll')) ?>"></div>
    </div>
    <p class="hint">يظهر التنبيه للزوار الذين يفتحون الموقع فقط (لا يصل لمن أغلق المتصفح)، ويُعتمد فيه آخر خبر منشور ومعلَّم «عاجل» خلال 6 ساعات. فاصل أقل = حمل أكثر على السيرفر.</p>
  </section>
