<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/ai.php
 *  Description : إعدادات: الذكاء الاصطناعي والتبديل التلقائي
 *  Version     : 2.1.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
  <section class="panel-card" id="ai" data-stab="ai"<?= $stHide('ai') ?>>
    <div class="card-head"><h3>الذكاء الاصطناعي — التبديل التلقائي وتلخيص الأخبار</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="ai_enabled" value="1" <?= $S('ai_enabled') === '1' ? 'checked' : '' ?>><span><strong>تفعيل ميزات الذكاء الاصطناعي</strong> <small>(زرّا «لخّص» و«ترجم» للقراء وللمحررين + إضافة المدير الذكي)</small></span></label></div>
      <div class="span-2">
        <label class="lbl">المزوّد الأساسي المفضّل</label>
        <select class="in" name="ai_provider" id="ai-provider">
          <?php foreach (AI_PROVIDERS as $pk => $pl): ?><option value="<?= e($pk) ?>" <?= ai_provider() === $pk ? 'selected' : '' ?>><?= e($pl) ?></option><?php endforeach; ?>
        </select>
      </div>

      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_failover_enabled" value="1" <?= $S('ai_failover_enabled') !== '0' ? 'checked' : '' ?>><span><strong>التبديل التلقائي بين نماذج المزوّد نفسه</strong> <small>(عند امتلاء الحصة أو تعطل النموذج الأساسي ينتقل للنماذج البديلة)</small></span></label></div>
      <div class="chk-col"><label class="chk"><input type="checkbox" name="ai_failover_providers" value="1" <?= $S('ai_failover_providers') !== '0' ? 'checked' : '' ?>><span><strong>الانتقال التلقائي لمزوّد آخر</strong> <small>(إن تعطل المزوّد الأساسي تماماً ينتقل تلقائياً لمزوّد آخر مضبوط)</small></span></label></div>

      <div>
        <label class="lbl">أولوية ترتيب المزودين الاحتياطيين</label>
        <?php $ordCur = $S('ai_fallback_order') ?: 'gemini,groq,openai,anthropic'; ?>
        <select class="in" name="ai_fallback_order">
          <?php foreach ([
            'gemini,groq,openai,anthropic' => 'المجاني السريع أولاً (Gemini ← Groq ← OpenAI ← Anthropic)',
            'groq,gemini,openai,anthropic' => 'السرعة القصوى أولاً (Groq ← Gemini ← OpenAI ← Anthropic)',
            'openai,anthropic,gemini,groq' => 'المدفوع أولاً (OpenAI ← Anthropic ← Gemini ← Groq)',
            'anthropic,openai,gemini,groq' => 'Claude أولاً (Anthropic ← OpenAI ← Gemini ← Groq)',
          ] as $ok => $ol): ?>
            <option value="<?= e($ok) ?>" <?= $ordCur === $ok ? 'selected' : '' ?>><?= e($ol) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">مدة تهدئة النموذج المتعطل (ثانية) <small>(30 إلى 3600)</small></label>
        <input class="in" type="number" min="30" max="3600" name="ai_cooldown_sec" value="<?= e($S('ai_cooldown_sec') ?: '180') ?>">
      </div>
    </div>

    <div style="display:grid;gap:14px;margin-top:16px">
      <?php foreach ([
        'gemini'    => ['ai_gemini_key', 'ai_model_gemini', 'Google Gemini', 'aistudio.google.com/apikey', 'AIza...'],
        'groq'      => ['ai_groq_key', 'ai_model_groq', 'Groq', 'console.groq.com/keys', 'gsk_...'],
        'openai'    => ['ai_openai_key', 'ai_model_openai', 'OpenAI (GPT)', 'platform.openai.com/api-keys', 'sk-...'],
        'anthropic' => ['ai_api_key', 'ai_model', 'Claude (Anthropic)', 'console.anthropic.com', 'sk-ant-...'],
      ] as $pv => [$kName, $mName, $pTitle, $kHelp, $kPh]):
        $savedKeys = ai_api_keys($pv);
        $isPrim = ai_provider() === $pv;
      ?>
      <div class="panel-card" data-ai-card="<?= e($pv) ?>" style="margin:0;padding:16px;border:1.5px solid <?= $isPrim ? 'var(--g-500)' : 'var(--line-strong)' ?>">
        <div class="card-head" style="margin-bottom:10px">
          <h4 style="margin:0"><?= e($pTitle) ?></h4>
          <span class="badge <?= $isPrim ? 'b-green' : ($savedKeys ? 'b-blue' : 'b-gray') ?>" data-ai-badge="<?= e($pv) ?>"><?= $isPrim ? 'المزوّد الأساسي' : ($savedKeys ? 'احتياطي جاهز (' . count($savedKeys) . ' مفتاح)' : 'احتياطي غير مضبوط') ?></span>
        </div>
        <div class="form-grid">
          <div>
            <label class="lbl">مفتاح API <?= $savedKeys ? '<small>(محفوظ ' . count($savedKeys) . ' مفتاح، ينتهي الأول بـ <bdi dir="ltr">…' . e(substr($savedKeys[0], -4)) . '</bdi>)</small>' : '<small>(من <bdi dir="ltr">' . e($kHelp) . '</bdi>)</small>' ?></label>
            <input class="in" dir="ltr" type="password" name="<?= e($kName) ?>" autocomplete="new-password" placeholder="<?= e($kPh) ?> (يمكن وضع أكثر من مفتاح بفاصلة)">
            <?php if ($savedKeys): ?><label class="chk chk-inline"><input type="checkbox" name="<?= e($kName) ?>_remove" value="1"><span>حذف مفاتيح <?= e($pTitle) ?></span></label><?php endif; ?>
          </div>
          <div>
            <label class="lbl">النموذج الأساسي لهذا المزوّد</label>
            <select class="in" name="<?= e($mName) ?>">
              <?php foreach (AI_MODELS_BY_PROVIDER[$pv] as $mk => $ml): ?><option value="<?= e($mk) ?>" <?= ai_model($pv) === $mk ? 'selected' : '' ?>><?= e($ml) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="span-2">
            <label class="lbl">نماذج احتياطية إضافية <small>(اختياري — أسماء نماذج إضافية مفصولة بفاصلة تُجرَّب قبل الانتقال للمزوّد التالي)</small></label>
            <input class="in" dir="ltr" name="ai_custom_models_<?= e($pv) ?>" value="<?= e($S('ai_custom_models_' . $pv)) ?>" placeholder="مثال: model-1, model-2">
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="form-grid" style="margin-top:16px">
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
    <p class="hint"><strong>نصيحة للاستمرارية الكاملة:</strong> أضف مفتاح Google Gemini مع مفتاح Groq (وكلاهما مجاني)، ليقوم النظام تلقائياً بتبديل النموذج أو المزوّد فوراً إذا تعطل أحدهما أو انتهت حصته.</p>
    <div class="btn-row">
      <button class="btn btn-gold" type="submit" form="ai-test-form"><?= icon('sparkles', 17) ?> اختبار الاتصال التلقائي (بعد الحفظ)</button>
      <button class="btn btn-soft" type="submit" form="ai-test-all-form"><?= icon('activity', 17) ?> اختبار جميع المزودين المفعّلين</button>
      <button class="btn btn-ghost" type="submit" form="ai-reset-health-form"><?= icon('history', 17) ?> تصفير حالة التهدئة</button>
    </div>
  </section>

  <section class="panel-card" id="reader" data-stab="ai"<?= $stHide('ai') ?>>
    <div class="card-head"><h3>القارئ الصوتي للأخبار</h3></div>
    <div class="form-grid">
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="tts_enabled" value="1" <?= $S('tts_enabled') === '1' ? 'checked' : '' ?>><span><strong>إظهار زر «استمع للخبر» في صفحة الخبر</strong> <small>(يقرأ الخبر بصوت المتصفح؛ جودة الصوت العربي تعتمد على جهاز الزائر)</small></span></label></div>
    </div>
  </section>