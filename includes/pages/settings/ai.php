<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/ai.php
 *  Description : إعدادات: الذكاء الاصطناعي
 *  Version     : 2.0.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" id="ai" data-stab="ai"<?= $stHide('ai') ?>>
    <div class="card-head"><h3>الذكاء الاصطناعي — تلخيص وترجمة الأخبار</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="ai_enabled" value="1" <?= $S('ai_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل ميزات الذكاء الاصطناعي</strong> <small>(زرّا «لخّص» و«ترجم» للقراء وللمحررين + إضافة المدير الذكي)</small></span></label></div>
      <div class="span-2">
        <label class="lbl">مزوّد الخدمة</label>
        <select class="in" name="ai_provider" id="ai-provider">
          <?php foreach (AI_PROVIDERS as $pk => $pl): ?><option value="<?= e($pk) ?>" <?= ai_provider() === $pk ? 'selected' : '' ?>><?= e($pl) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php foreach ([
        'gemini'    => ['ai_gemini_key', 'ai_model_gemini', 'مفتاح Google Gemini API', 'aistudio.google.com/apikey', 'AIza...'],
        'groq'      => ['ai_groq_key', 'ai_model_groq', 'مفتاح Groq API', 'console.groq.com/keys', 'gsk_...'],
        'openai'    => ['ai_openai_key', 'ai_model_openai', 'مفتاح OpenAI API', 'platform.openai.com/api-keys', 'sk-...'],
        'anthropic' => ['ai_api_key', 'ai_model', 'مفتاح Anthropic API', 'console.anthropic.com', 'sk-ant-...'],
      ] as $pv => [$kName, $mName, $kLbl, $kHelp, $kPh]): ?>
      <div data-ai-prov="<?= e($pv) ?>">
        <label class="lbl"><?= e($kLbl) ?> <?= $S($kName) !== '' ? '<small>(محفوظ ينتهي بـ <bdi dir="ltr">…' . e(substr($S($kName), -4)) . '</bdi> — اتركه فارغاً للإبقاء عليه)</small>' : '<small>(من <bdi dir="ltr">' . e($kHelp) . '</bdi>)</small>' ?></label>
        <input class="in" dir="ltr" type="password" name="<?= e($kName) ?>" autocomplete="new-password" placeholder="<?= e($kPh) ?>">
        <?php if ($S($kName) !== ''): ?><label class="chk chk-inline"><input type="checkbox" name="<?= e($kName) ?>_remove" value="1"><span>حذف المفتاح المحفوظ</span></label><?php endif; ?>
      </div>
      <div data-ai-prov="<?= e($pv) ?>">
        <label class="lbl">النموذج</label>
        <select class="in" name="<?= e($mName) ?>">
          <?php foreach (AI_MODELS_BY_PROVIDER[$pv] as $mk => $ml): ?><option value="<?= e($mk) ?>" <?= ai_model($pv) === $mk ? 'selected' : '' ?>><?= e($ml) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endforeach; ?>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_reader_summary" value="1" <?= $S('ai_reader_summary') !== '0' ? 'checked' : '' ?>><span>زر «لخّص» في صفحة الخبر للقراء</span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_reader_translate" value="1" <?= $S('ai_reader_translate') !== '0' ? 'checked' : '' ?>><span>زر «ترجم» في صفحة الخبر للقراء</span></label></div>
      <div class="span-2">
        <label class="lbl">لغات الترجمة المتاحة</label>
        <div class="lang-checks">
          <?php $enLangs = ai_enabled_langs(); foreach (ai_languages() as $lc => $lv): ?>
            <label class="chk chk-inline"><input type="checkbox" name="ai_langs[]" value="<?= e($lc) ?>" <?= isset($enLangs[$lc]) ? 'checked' : '' ?>><span><?= e($lv[0]) ?> <small dir="ltr">(<?= e($lv[1]) ?>)</small></span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div><label class="lbl">حد الطلبات لكل زائر في الساعة <small>(النتائج المخزَّنة لا تُحتسب)</small></label><input class="in" type="number" min="3" max="200" name="ai_ip_limit" value="<?= e($S('ai_ip_limit') ?: '12') ?>"></div>
      <div><label class="lbl">الحد اليومي الإجمالي لاستدعاءات الخدمة <small>(حماية من تجاوز التكلفة)</small></label><input class="in" type="number" min="10" max="100000" name="ai_daily_limit" value="<?= e($S('ai_daily_limit') ?: '300') ?>"></div>
    </div>
    <p class="hint"><strong>Google Gemini (AI Studio)</strong> مجاني بدون بطاقة ائتمان ويدعم الصور والعربية بحدود مريحة جداً. تُخزَّن الملخصات والترجمات مؤقتاً بالسيرفر فلا تتكرر لنفس الخبر.</p>
    <div class="btn-row"><button class="btn btn-gold" type="submit" form="ai-test-form"><?= icon('sparkles', 17) ?> اختبار الاتصال (بعد الحفظ)</button></div>
  </section>

  <section class="panel-card" id="reader" data-stab="ai"<?= $stHide('ai') ?>>
    <div class="card-head"><h3>القارئ الصوتي للأخبار</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="tts_enabled" value="1" <?= $S('tts_enabled') === '1' ? 'checked' : '' ?>><span><strong>إظهار زر «استمع للخبر» في صفحة الخبر</strong> <small>(يقرأ الخبر بصوت المتصفح؛ جودة الصوت العربي تعتمد على جهاز الزائر)</small></span></label></div>
    </div>
  </section>