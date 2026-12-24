<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/appearance.php
 *  Description : قسم إعدادات: appearance
 *  Version     : 1.8.8 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" id="logo" data-stab="appearance"<?= $stHide('appearance') ?>>
    <div class="card-head"><h3>الألوان والشعار وترويسة الموقع</h3></div>

    <div class="lp" id="lp" data-htheme="<?= e(logo_opt('header_theme')) ?>" data-hlayout="<?= e(logo_opt('header_layout')) ?>" data-logo="<?= e(logo_opt('logo_display')) ?>" data-night="0" aria-label="معاينة حية للهيدر">
      <div class="lp-bar">
        <span class="lp-brand">
          <span class="lp-crest" id="lp-crest"></span>
          <span class="lp-text" id="lp-text"><strong id="lp-name"><?= e($S('site_name')) ?></strong><small id="lp-tag"><?= e($S('site_tagline')) ?></small></span>
        </span>
        <span class="lp-search"><i></i><b></b></span>
      </div>
      <div class="lp-nav"><span>الرئيسية</span><span>محليات</span><span>اقتصاد</span><span>رياضة</span></div>
    </div>
    <template id="lp-default-crest"><?= brand_crest_svg(54) ?></template>
    <div class="lp-modes" role="group" aria-label="وضع المعاينة">
      <span class="lp-modes-t">معاينة قبل الحفظ:</span>
      <button class="btn btn-ghost is-on" type="button" data-lp-mode="day"><?= icon('sun', 15) ?> الوضع النهاري</button>
      <button class="btn btn-ghost" type="button" data-lp-mode="night"><?= icon('moon', 15) ?> الوضع الليلي</button>
      <input type="checkbox" id="lp-night" hidden>
    </div>

    <div class="form-grid">
      <div>
        <label class="lbl">اللون الأساسي</label>
        <input class="in in-color" type="color" name="primary_color" value="<?= e($S('primary_color') ?: '#006838') ?>">
      </div>
      <div>
        <label class="lbl">لون التمييز (الذهبي)</label>
        <input class="in in-color" type="color" name="accent_color" value="<?= e($S('accent_color') ?: '#c8a24a') ?>">
      </div>

      <div class="chk-col"><label class="chk"><input type="checkbox" name="night_mode_site" value="1" <?= night_mode_enabled('site') ? 'checked' : '' ?>><span><strong>الوضع الليلي في الموقع العام</strong> <small>(عند الإيقاف يختفي زر التبديل ويُعرض الموقع بالوضع النهاري للجميع)</small></span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="night_mode_panel" value="1" <?= night_mode_enabled('panel') ? 'checked' : '' ?>><span><strong>الوضع الليلي في لوحة التحكم</strong> <small>(عند الإيقاف تُعرض لوحات الإدارة بالوضع النهاري فقط)</small></span></label></div>

      <div class="span-2 logo-field" data-logo-field="site_logo">
        <label class="lbl">الشعار <small>(PNG / WEBP / JPG / GIF — تُحفظ الشفافية، ويُرفع إلى R2 تلقائياً إن كان مفعّلاً)</small></label>
        <div class="logo-row">
          <input class="in" type="file" name="logo_file" accept="image/png,image/webp,image/jpeg,image/gif" data-logo-file>
          <?php if ($S('site_logo') !== ''): ?><label class="chk chk-inline"><input type="checkbox" name="remove_site_logo" value="1" data-logo-remove><span>إزالة الشعار</span></label><?php endif; ?>
        </div>
        <input class="in" dir="ltr" name="site_logo" value="<?= e($S('site_logo')) ?>" placeholder="أو رابط/مسار: https://example.com/logo.png أو uploads/images/logo.png" data-logo-url>
        <p class="hint">اتركه فارغاً لاستخدام الشعار الافتراضي.</p>
        <p class="hint logo-spec"><strong>المقاس المناسب:</strong> شعار أفقي عريض <bdi dir="ltr">600×180px</bdi> (نسبة 3:1) · شعار مربّع/أيقوني <bdi dir="ltr">256×256px</bdi> · الحد الأدنى للارتفاع <bdi dir="ltr">160px</bdi> ليبقى واضحاً على الشاشات عالية الدقة (يُعرض بارتفاع 42–78px). الأفضل PNG أو WEBP بخلفية شفافة، وبحجم أقل من 1MB. استخدم هنا النسخة <strong>الداكنة/الملوّنة</strong> المناسبة للخلفية الفاتحة.</p>
        <div class="logo-actions"><span class="logo-dim" data-logo-dim></span><button class="btn btn-gold" type="button" data-lp-go="day"><?= icon('eye', 15) ?> مشاهدة في الوضع النهاري</button></div>
      </div>

      <div class="span-2 logo-field" data-logo-field="site_logo_dark">
        <label class="lbl">شعار بديل للخلفية الداكنة <small>(اختياري — نسخة فاتحة/بيضاء من الشعار تُعرض تلقائياً على الهيدر الداكن والذيل ولوحة التحكم والوضع الليلي)</small></label>
        <div class="logo-row">
          <input class="in" type="file" name="logo_dark_file" accept="image/png,image/webp,image/jpeg,image/gif" data-logo-file>
          <?php if ($S('site_logo_dark') !== ''): ?><label class="chk chk-inline"><input type="checkbox" name="remove_site_logo_dark" value="1" data-logo-remove><span>إزالة الشعار البديل</span></label><?php endif; ?>
        </div>
        <input class="in" dir="ltr" name="site_logo_dark" value="<?= e($S('site_logo_dark')) ?>" placeholder="https://example.com/logo-light.png" data-logo-url>
        <p class="hint logo-spec"><strong>المقاس المناسب:</strong> نفس مقاس الشعار الأساسي تماماً (مثلاً <bdi dir="ltr">600×180px</bdi>) حتى لا يتغيّر الحجم عند التبديل. استخدم نسخة <strong>بيضاء أو فاتحة</strong> بخلفية شفافة تظهر بوضوح على الأخضر والداكن.</p>
        <div class="logo-actions"><span class="logo-dim" data-logo-dim></span><button class="btn btn-gold" type="button" data-lp-go="night"><?= icon('eye', 15) ?> مشاهدة في الوضع الليلي</button></div>
      </div>

      <div>
        <label class="lbl">طريقة عرض الشعار <small>(logo_display)</small></label>
        <select class="in" name="logo_display" data-lp="logo">
          <?php foreach (['both' => 'الشعار + اسم الموقع والوصف', 'logo' => 'الشعار فقط (للشعارات العريضة التي تضم الاسم)', 'text' => 'النص فقط'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('logo_display') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="hint">في «الشعار فقط» يبقى اسم الموقع مقروءاً للقارئات الشاشة ومحركات البحث.</p>
      </div>
      <div>
        <label class="lbl">حجم الشعار <small>(logo_size)</small></label>
        <select class="in" name="logo_size" data-lp="size">
          <?php foreach (['sm' => 'صغير (42px)', 'md' => 'متوسط (54px)', 'lg' => 'كبير (66px)', 'xl' => 'كبير جداً (78px)'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('logo_size') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="hint">يتدرّج الحجم تلقائياً على الجوال.</p>
      </div>
      <div>
        <label class="lbl">وضوح خلفية الشعار <small>(logo_backdrop)</small></label>
        <select class="in" name="logo_backdrop" data-lp="backdrop">
          <?php foreach (['none' => 'شفاف', 'card' => 'بطاقة بيضاء ناعمة (للشعارات الداكنة والملوّنة)', 'glass' => 'إطار زجاجي بلمسة ذهبية'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('logo_backdrop') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">نمط خلفية الهيدر <small>(header_theme)</small></label>
        <select class="in" name="header_theme" data-lp="theme">
          <?php foreach (['green' => 'الهوية الخضراء', 'light' => 'خلفية فاتحة/بيضاء (تتحول تلقائياً في الوضع الليلي)', 'dark' => 'داكن أنيق'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('header_theme') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">تخطيط الهيدر <small>(header_layout)</small></label>
        <select class="in" name="header_layout" data-lp="layout">
          <?php foreach (['row' => 'أفقي (الشعار يميناً والبحث يساراً)', 'center' => 'صحفي متوسّط (الشعار متوسّط وبارز في الأعلى)'] as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= logo_opt('header_layout') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <p class="hint">لتعديلات أعمق أنشئ الملف <code dir="ltr">assets/css/custom.css</code> وسيُحمّل تلقائياً بعد باقي الأنماط ولا يُمس عند التحديثات.</p>
  </section>
