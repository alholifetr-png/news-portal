<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/inc/editor.php
 *  Description : مساعد التحرير الذكي (مؤشر جاهزية + Vision Dropzone + تبويبات مرتبة + مزامنة صندوق التحرير)
 *  Version     : 2.6.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

add_action('news_edit_sidebar', function ($news): void {
    $nid = (int)($news['id'] ?? 0);
    $langs = ai_enabled_langs();

    echo '<details class="panel-card side-fold aic-box" open data-news-id="' . $nid . '">'
        . '<summary class="side-title">' . icon('sparkles', 16) . ' المدير التحريري الذكي</summary>'
        . '<div class="side-fold-body">';

    if (!aic_ready()) {
        echo '<p class="hint">فعّل الذكاء الاصطناعي من الإعدادات لاستخدام أدوات التحرير الذكية.</p></div></details>';
        return;
    }

    // مؤشر الجاهزية الفوري (يعمل محلياً بدون استهلاك طلبات AI)
    echo '<div id="aic-live-readiness" class="aic-readiness">'
        . '<div class="aic-readiness-top"><span>جاهزية الخبر الفورية</span><b data-aic-r-score>0%</b></div>'
        . '<div class="aic-readiness-bar"><div class="aic-readiness-fill"></div></div>'
        . '<div class="aic-readiness-tags">'
        . '<span class="aic-rtag" data-aic-r="title">العنوان</span>'
        . '<span class="aic-rtag" data-aic-r="summary">الملخص</span>'
        . '<span class="aic-rtag" data-aic-r="cover">الغلاف</span>'
        . '<span class="aic-rtag" data-aic-r="words">النص (0 كلمة)</span>'
        . '</div></div>';

    // تبويبات تنظيم أدوات المحرر
    echo '<div class="aic-ed-tabs" role="tablist">'
        . '<button type="button" class="aic-ed-tab is-active" data-aic-ed-tab="quality">فحص وجودة</button>'
        . '<button type="button" class="aic-ed-tab" data-aic-ed-tab="produce">إنتاج وتنسيق</button>'
        . '<button type="button" class="aic-ed-tab" data-aic-ed-tab="vision">صور وترجمة</button>'
        . '</div>';

    // التبويب 1: الفحص والجودة
    echo '<div class="aic-ed-pane" data-aic-ed-pane="quality">'
        . '<div class="aic-btn-grid">'
        . '<button type="button" class="btn btn-primary btn-sm" data-aic-op="prepublish">' . icon('check', 15) . ' فحص ما قبل النشر (شامل)</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="proofread">' . icon('check', 15) . ' تدقيق إملائي ولغوي</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="audit">' . icon('shield', 15) . ' تقييم جودة الخبر (100/100)</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="duplicate_check">' . icon('search', 15) . ' فحص التكرار والتشابه</button>'
        . '<button type="button" class="btn btn-ghost btn-sm" data-aic-pro-op="fact_check">' . icon('alert', 15) . ' فحص الاتساق والأركان (5Ws)</button>'
        . '</div></div>';

    // التبويب 2: الإنتاج والتحسين
    echo '<div class="aic-ed-pane" data-aic-ed-pane="produce" hidden>'
        . '<div class="aic-btn-grid">'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="seo">' . icon('tag', 15) . ' باقة SEO كاملة</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="social">' . icon('share', 15) . ' منشورات التواصل (4 منصات)</button>'
        . '<button type="button" class="btn btn-ghost btn-sm" data-aic-pro-op="structure_enhance">' . icon('activity', 15) . ' هيكلة المقال وقابلية القراءة</button>'
        . '<button type="button" class="btn btn-ghost btn-sm" data-aic-pro-op="internal_links">' . icon('external', 15) . ' اقتراح روابط داخلية من الأرشيف</button>'
        . '</div>'
        . '<div class="aic-tr-row">'
        . '<select class="in in-sm" id="aic-rw-style" aria-label="أسلوب إعادة الصياغة">'
        . '<option value="news">أسلوب خبر صحفي رصين</option>'
        . '<option value="breaking">أسلوب عاجل ومختصر</option>'
        . '<option value="report">أسلوب تقرير تحليلي</option>'
        . '</select>'
        . '<button type="button" class="btn btn-ghost btn-sm" data-aic-op="rewrite">' . icon('edit', 15) . ' إعادة صياغة</button>'
        . '</div></div>';

    // التبويب 3: الرؤية البصرية والترجمة
    echo '<div class="aic-ed-pane" data-aic-ed-pane="vision" hidden>'
        . '<div class="aic-vision-body">'
        . '<div class="aic-dropzone" data-aic-dropzone data-aic-preview="#aic-vis-preview">'
        . '<strong>اسحب الصور هنا أو اضغط للاختيار</strong>'
        . '<small>حتى 3 صور — يدعم اللصق المباشر (Ctrl+V)</small>'
        . '<input type="file" id="aic-vis-files" accept="image/jpeg,image/png,image/webp,image/gif" multiple aria-label="إرفاق صور">'
        . '</div>'
        . '<div id="aic-vis-preview" class="aic-vis-preview"></div>'
        . '<label class="lbl aic-mt-2" for="aic-vis-points">النقاط أو المعلومات الأساسية</label>'
        . '<textarea class="in" id="aic-vis-points" rows="4" placeholder="• النقطة الأولى&#10;• النقطة الثانية&#10;• النقطة الثالثة"></textarea>'
        . '<button type="button" class="btn btn-gold btn-sm btn-block aic-mt-2" data-aic-vision="fill">' . icon('sparkles', 15) . ' تحليل الصور وصياغة الخبر هنا</button>'
        . '</div>';

    if ($langs) {
        echo '<div class="aic-tr-row">'
            . '<select class="in in-sm" id="aic-tr-lang" aria-label="لغة الترجمة">';
        foreach ($langs as $lc => $lv) {
            echo '<option value="' . e($lc) . '">' . e($lv[0]) . '</option>';
        }
        echo '</select>'
            . '<button type="button" class="btn btn-ghost btn-sm" data-aic-op="translate_draft">' . icon('globe', 15) . ' ترجمة كمسودة</button>'
            . '</div>';
    }
    echo '</div>';

    echo '<button type="button" id="aic-undo" class="btn btn-ghost btn-sm btn-block aic-mt-2" hidden>↶ تراجع عن آخر تطبيق</button>';
    echo '<div id="aic-editor-out" class="aic-out" role="status" hidden></div>';
    echo '<div id="aic-pro-editor-tools"><div id="aic-pro-editor-out" class="aic-out" hidden></div></div>';

    echo '</div></details>';
    // حارس مزامنة إضافي بعد أي نقر داخل صندوق مخرجات المساعد (زر اعتماد / تطبيق / اختيار)
    echo '<script>(function(){var box=document.querySelector(".aic-box");if(!box)return;'
        . 'box.addEventListener("click",function(e){if(!e.target.closest("button"))return;'
        . 'setTimeout(function(){if(window.__npEditor&&window.__npEditor.syncNow)window.__npEditor.syncNow();},40);'
        . 'setTimeout(function(){if(window.__npEditor&&window.__npEditor.syncNow)window.__npEditor.syncNow();},200);});'
        . '})();</script>';
});

add_action('news_saved', function (int $newsId, array $data, $oldNews, string $act): void {
    if ($act !== 'publish' || !aic_ready() || plugin_option(AIC_SLUG, 'auto_social_on_publish', '0') !== '1') {
        return;
    }
    try {
        $text = ai_plain((string)($data['body'] ?? ''), 3000);
        if (mb_strlen($text) < 40) {
            return;
        }
        $postText = aic_call(
            'أنت محرر منصات تواصل. اكتب منشوراً إخبارياً موجزاً وجذاباً بالعربية لمنصة إكس وتيليجرام مع 3 وسوم مناسبة.',
            "العنوان: {$data['title']}\n\n{$text}",
            320
        );
        if (function_exists('notify_panel')) {
            notify_panel(
                'ai.social',
                'منشور جاهز للنشر: ' . mb_substr((string)$data['title'], 0, 70),
                $postText,
                panel_url('news_edit.php?id=' . $newsId),
                (int)(current_user()['id'] ?? 0) ?: null,
                null,
                'news',
                $newsId
            );
        }
        aic_log('social', 'منشور ترويجي تلقائي للخبر #' . $newsId, $postText);
    } catch (Throwable $e) {
    }
}, 20, 4);

/**
 * تحليل 1-3 صور مرفوعة + نقاط نصية بالرؤية البصرية، مع التنظيف التلقائي للصور إذا فشل الطلب.
 */
function aic_compose_article_from_media(array $user, array $rawFiles, string $points, bool $saveDraft): array
{
    if (!can('news.create')) {
        throw new RuntimeException('ليست لديك صلاحية إنشاء الأخبار.');
    }
    if (!can('media.upload')) {
        throw new RuntimeException('ليست لديك صلاحية رفع الصور.');
    }

    require_once APP_ROOT . '/includes/upload.php';
    $files = normalize_files($rawFiles);
    if (!$files) {
        throw new RuntimeException('أرفق صورة واحدة على الأقل (حتى 3 صور).');
    }
    if (count($files) > 3) {
        throw new RuntimeException('الحد الأقصى 3 صور في الطلب الواحد.');
    }
    $points = trim(mb_substr($points, 0, 2000));
    if (mb_strlen($points) < 5) {
        throw new RuntimeException('اكتب النقاط الأساسية للخبر (5 أحرف على الأقل).');
    }

    $uid = (int)$user['id'];
    $uploaded = [];
    $imagesB64 = [];

    try {
        foreach ($files as $idx => $f) {
            $saved = save_uploaded_image($f);
            $b64Path = is_file((string)$f['tmp_name']) ? (string)$f['tmp_name'] : (uploads_dir() . '/' . ltrim($saved['path'], '/'));
            $imagesB64[] = aic_image_to_base64($b64Path);

            $mid = db_insert('media', [
                'title'       => $saved['title'] !== '' ? $saved['title'] : ('صورة خبر ' . ($idx + 1)),
                'alt'         => $saved['title'],
                'caption'     => null,
                'path'        => $saved['path'],
                'thumb_path'  => $saved['thumb'],
                'width'       => $saved['width'],
                'height'      => $saved['height'],
                'size'        => $saved['size'],
                'mime'        => $saved['mime'],
                'album_id'    => null,
                'is_cover'    => 1,
                'uploaded_by' => $uid,
                'created_at'  => now(),
            ]);
            $uploaded[] = [
                'id'    => $mid,
                'path'  => $saved['path'],
                'thumb' => $saved['thumb'],
                'url'   => upload_url($saved['path']),
                'turl'  => upload_url($saved['thumb']),
            ];
        }

        $cats = array_map(fn($c) => $c['id'] . ':' . $c['name'], all_categories());
        $sys = "أنت رئيس تحرير عربي. ادمج محتوى الصور مع النقاط لصياغة خبر صحفي رصين دون اختلاق وقائع." . aic_persona()
            . "\nالتصنيفات (" . implode('|', $cats) . ")."
            . ' أعد JSON فقط: {"title":"عنوان 45-70 حرف","summary":"ملخص 120-155 حرف","slug":"english-slug","tags":"وسم1، وسم2، وسم3، وسم4","category_id":0,"paragraphs":["فقرة1","فقرة2","فقرة3","فقرة4"],"image_captions":["وصف1","وصف2","وصف3"]}';

        $prompt = "النقاط:\n{$points}\nعدد الصور: " . count($uploaded);
        $ai = aic_call_vision_json($sys, $prompt, $imagesB64, 1400);
    } catch (Throwable $e) {
        foreach ($uploaded as $um) {
            delete_upload($um['path']);
            delete_upload($um['thumb']);
            db_delete('media', 'id = ?', [$um['id']]);
        }
        throw $e;
    }

    $title = mb_substr(trim((string)($ai['title'] ?? '')), 0, 255);
    if ($title === '') {
        $title = 'تقرير مصور: ' . str_limit($points, 70);
    }
    $summary = mb_substr(trim((string)($ai['summary'] ?? '')), 0, 600);
    $slug = trim((string)($ai['slug'] ?? ''));
    $tags = mb_substr(trim((string)($ai['tags'] ?? '')), 0, 400);
    $catId = (int)($ai['category_id'] ?? 0);
    if ($catId && !category_by_id($catId)) {
        $catId = 0;
    }

    $captions = (array)($ai['image_captions'] ?? []);
    foreach ($uploaded as $i => $um) {
        $cap = mb_substr(trim((string)($captions[$i] ?? '')), 0, 450);
        if ($cap !== '') {
            db_update('media', ['caption' => $cap, 'alt' => mb_substr($cap, 0, 220)], 'id = ?', [$um['id']]);
        }
        $uploaded[$i]['caption'] = $cap;
    }

    $paras = array_values(array_filter(array_map('trim', (array)($ai['paragraphs'] ?? []))));
    if (!$paras && !empty($ai['body'])) {
        $paras = array_values(array_filter(array_map('trim', preg_split("/\n{2,}/", (string)$ai['body']) ?: [])));
    }
    $html = '';
    $extraImgs = array_slice($uploaded, 1);
    foreach ($paras as $pi => $pText) {
        $html .= '<p>' . nl2br(e($pText)) . '</p>';
        if (isset($extraImgs[$pi])) {
            $im = $extraImgs[$pi];
            $cap = (string)($im['caption'] ?? '');
            $html .= '<figure><img src="' . e($im['url']) . '" alt="' . e($cap ?: $title) . '">'
                . ($cap !== '' ? '<figcaption>' . e($cap) . '</figcaption>' : '')
                . '</figure>';
        }
    }
    for ($k = count($paras); $k < count($extraImgs); $k++) {
        $im = $extraImgs[$k];
        $cap = (string)($im['caption'] ?? '');
        $html .= '<figure><img src="' . e($im['url']) . '" alt="' . e($cap ?: $title) . '">'
            . ($cap !== '' ? '<figcaption>' . e($cap) . '</figcaption>' : '')
            . '</figure>';
    }
    $cleanBody = clean_html($html);

    $cover = $uploaded[0];
    if ($saveDraft) {
        $nid = db_insert('news', [
            'title'       => $title,
            'slug'        => unique_slug('news', 'slug', $slug !== '' ? $slug : $title),
            'summary'     => $summary !== '' ? $summary : null,
            'body'        => $cleanBody,
            'category_id' => $catId ?: null,
            'cover_id'    => $cover['id'],
            'status'      => 'draft',
            'author_id'   => $uid,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        if ($tags !== '') {
            sync_news_tags($nid, $tags);
        }
        log_activity('news.create', 'news', $nid, 'صياغة من صور ونقاط بالرؤية البصرية: ' . $title);
        $dups = function_exists('aic_find_similar_news') ? aic_find_similar_news($title, $nid) : [];
        return [
            'ok'         => true,
            'news_id'    => $nid,
            'title'      => $title,
            'message'    => 'تم تحليل الصور وصياغة الخبر وحفظه كمسودة مع الغلاف والصور.' . ($dups ? ' (تنبيه: توجد أخبار مشابهة)' : ''),
            'link'       => panel_url('news_edit.php?id=' . $nid),
            'duplicates' => $dups,
        ];
    }

    return [
        'ok'          => true,
        'title'       => $title,
        'summary'     => $summary,
        'slug'        => $slug !== '' ? slugify($slug) : slugify($title),
        'tags'        => $tags,
        'category_id' => $catId,
        'body_html'   => $cleanBody,
        'cover_id'    => $cover['id'],
        'cover_thumb' => $cover['turl'],
    ];
}

function aic_extract_search_keywords(string $title, string $body): string
{
    $text = (string)preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $title . ' ' . mb_substr($body, 0, 500));
    $text = (string)preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
    $stop = [
        'في' => 1, 'من' => 1, 'على' => 1, 'إلى' => 1, 'عن' => 1, 'مع' => 1, 'بعد' => 1, 'قبل' => 1,
        'أن' => 1, 'إن' => 1, 'هذا' => 1, 'هذه' => 1, 'التي' => 1, 'الذي' => 1, 'الذين' => 1, 'خلال' => 1,
        'حول' => 1, 'بين' => 1, 'اليوم' => 1, 'أمس' => 1, 'أكد' => 1, 'أوضح' => 1, 'قال' => 1, 'أشار' => 1,
        'كما' => 1, 'حيث' => 1, 'وقد' => 1, 'كان' => 1, 'كانت' => 1, 'يكون' => 1, 'تكون' => 1, 'ضد' => 1,
    ];
    $words = array_filter(
        preg_split('/\s+/u', trim($text)) ?: [],
        fn($w) => mb_strlen($w) >= 3 && !isset($stop[mb_strtolower($w)])
    );
    $freq = array_count_values($words);
    arsort($freq);
    return implode(' ', array_slice(array_keys($freq), 0, 5));
}

const AIC_EDITOR_LIMIT = 10000;

function aic_str_list($v, int $max = 12): array
{
    $out = [];
    foreach ((array)$v as $x) {
        $t = trim(is_scalar($x) ? (string)$x : implode(' — ', array_filter((array)$x, 'is_scalar')));
        if ($t !== '' && count($out) < $max) {
            $out[] = $t;
        }
    }
    return $out;
}

function aic_valid_fixes($raw, string $title, string $body): array
{
    $out = [];
    $seen = [];
    foreach ((array)$raw as $f) {
        if (!is_array($f)) {
            continue;
        }
        $from = is_string($f['from'] ?? null) ? $f['from'] : '';
        $to = is_string($f['to'] ?? null) ? $f['to'] : '';
        if (mb_strlen($from) < 2 || $from === $to || isset($seen[$from])) {
            continue;
        }
        $count = mb_substr_count($title, $from) + mb_substr_count($body, $from);
        if ($count === 0) {
            continue;
        }
        $seen[$from] = true;
        $out[] = ['from' => $from, 'to' => $to, 'reason' => is_string($f['reason'] ?? null) ? mb_substr($f['reason'], 0, 140) : '', 'count' => $count];
        if (count($out) >= 40) {
            break;
        }
    }
    return $out;
}

function aic_handle_editor_ajax(array $user, string $op): ?array
{
    $uid = (int)$user['id'];
    $title = mb_substr(post_str('title'), 0, 255);
    $rawBody = (string)($_POST['body'] ?? '');
    $body = ai_plain($rawBody, AIC_EDITOR_LIMIT);
    $isLong = mb_strlen(trim(html_entity_decode(strip_tags($rawBody), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) > AIC_EDITOR_LIMIT;

    $editorOps = ['compose_from_media', 'duplicate_check', 'prepublish', 'proofread', 'audit', 'rewrite', 'seo', 'social', 'structure_enhance', 'fact_check', 'internal_links', 'translate_draft'];
    if (!in_array($op, $editorOps, true)) {
        return null;
    }
    if (!in_array($op, ['duplicate_check', 'internal_links'], true)) {
        aic_ai_rate_guard($uid);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    @set_time_limit(240);

    if ($isLong && in_array($op, ['rewrite', 'structure_enhance', 'translate_draft'], true)) {
        aic_json_out(['ok' => false, 'error' => 'النص أطول من ' . AIC_EDITOR_LIMIT . ' حرف. عالجه على أجزاء حتى لا يضيع آخره.'], 422);
    }

    if ($op === 'compose_from_media') {
        $saveDraft = post_str('save_draft') === '1';
        return aic_compose_article_from_media($user, $_FILES['images'] ?? [], post_str('points'), $saveDraft);
    }

    if ($op === 'duplicate_check') {
        if (mb_strlen($title) < 6) {
            aic_json_out(['ok' => false, 'error' => 'اكتب عنواناً من 6 أحرف على الأقل للفحص.'], 422);
        }
        return ['ok' => true, 'matches' => aic_find_similar_news($title, post_int('news_id'))];
    }

    if ($op === 'proofread') {
        if (mb_strlen($title . $body) < 20) {
            aic_json_out(['ok' => false, 'error' => 'اكتب العنوان أو النص أولاً للتدقيق.'], 422);
        }
        $ai = aic_call_json(
            'أنت مدقق لغوي عربي محترف. استخرج الأخطاء الإملائية والنحوية وعلامات الترقيم والركاكة على شكل تصحيحات موضعية، دون إعادة كتابة النص. '
            . 'from نسخة حرفية من النص (الكلمة الخاطئة مع كلمة مجاورة عند الحاجة، ولا تتجاوز سطراً)، وto بديلها. لا تغيّر الأسماء أو الأرقام أو الاقتباسات. '
            . 'أعد JSON: {"fixes":[{"from":"","to":"","reason":"سبب مختصر"}],"notes":["ملاحظة أسلوبية لا تصلح كاستبدال"]}',
            "العنوان:\n{$title}\n\nالنص:\n{$body}",
            4000
        );
        return ['ok' => true, 'data' => [
            'fixes'   => aic_valid_fixes($ai['fixes'] ?? [], $title, $body),
            'notes'   => aic_str_list($ai['notes'] ?? []),
            'partial' => $isLong,
        ]];
    }

    if ($op === 'prepublish') {
        if (mb_strlen($body) < 40) {
            aic_json_out(['ok' => false, 'error' => 'اكتب نص الخبر أولاً (40 حرفاً على الأقل).'], 422);
        }
        $summary = mb_substr(trim(post_str('summary')), 0, 600);
        $cats = array_map(fn($c) => $c['id'] . ':' . $c['name'], all_categories());
        $ai = aic_call_json(
            'أنت رئيس تحرير. افحص الخبر فحصاً نهائياً قبل النشر: اللغة، اتساق الأرقام والتواريخ، الإسناد، الأركان الخمسة، وSEO. لا تختلق وقائع.' . aic_persona()
            . "\nالتصنيفات (id:name): " . implode(' | ', $cats)
            . "\n" . 'أعد JSON: {"score":0,"verdict":"جملة","blockers":["ما يمنع النشر، أو [] إن لم يوجد"],"warnings":["تحسينات غير مانعة"],'
            . '"fixes":[{"from":"نسخة حرفية من النص","to":"التصحيح","reason":""}],'
            . '"seo":{"title":"40-65 حرفاً","summary":"120-155 حرفاً","slug":"english-slug","tags":"وسم1، وسم2، وسم3","suggested_category_id":0}}',
            "العنوان: {$title}\nالملخص: {$summary}\n\nالنص:\n{$body}",
            4000
        );
        $seo = is_array($ai['seo'] ?? null) ? array_filter($ai['seo'], 'is_scalar') : [];
        $blockers = aic_str_list($ai['blockers'] ?? []);
        $warnings = aic_str_list($ai['warnings'] ?? []);
        if (mb_strlen($title) < 5) {
            array_unshift($blockers, 'العنوان مفقود أو قصير جداً.');
        }
        if ($summary === '') {
            $warnings[] = 'لا يوجد ملخص (وصف محركات البحث).';
        }
        if (post_int('cover_id') <= 0) {
            $warnings[] = 'لا توجد صورة غلاف.';
        }
        $dups = mb_strlen($title) >= 6 ? aic_find_similar_news($title, post_int('news_id')) : [];
        if ($dups) {
            $warnings[] = 'يوجد خبر مشابه: ' . $dups[0]['title'] . ' (' . $dups[0]['score'] . '%)';
        }
        if ($isLong) {
            $warnings[] = 'فُحص أول ' . AIC_EDITOR_LIMIT . ' حرف فقط من النص.';
        }
        return ['ok' => true, 'data' => [
            'score'    => max(0, min(100, (int)($ai['score'] ?? 0))),
            'verdict'  => is_string($ai['verdict'] ?? null) ? $ai['verdict'] : '',
            'blockers' => $blockers,
            'warnings' => $warnings,
            'fixes'    => aic_valid_fixes($ai['fixes'] ?? [], $title, $body),
            'seo'      => $seo,
        ]];
    }

    if ($op === 'audit') {
        if (mb_strlen($title . $body) < 30) {
            aic_json_out(['ok' => false, 'error' => 'اكتب مسودة الخبر أولاً لتقييمها.'], 422);
        }
        $data = aic_call_json(
            'أنت رئيس تحرير محترف. قيّم الخبر الصحفي التالي مهنياً من 100. '
            . 'أعد JSON: {"score":85,"verdict":"حكم عام في جملة","strengths":["نقاط القوة"],"missing":["نقاط النقص"],"tips":["تحسينات مقترحة قبل النشر"]}',
            "العنوان: {$title}\n\nالنص:\n{$body}",
            1400
        );
        return ['ok' => true, 'data' => $data];
    }

    if ($op === 'rewrite') {
        if (mb_strlen($body) < 30) {
            aic_json_out(['ok' => false, 'error' => 'اكتب نص الخبر أولاً لإعادة صياغته.'], 422);
        }
        $style = post_str('style', 'news');
        $styleDesc = [
            'news'     => 'خبر صحفي رصين ومحايد بهرم مقلوب',
            'breaking' => 'خبر عاجل سريع ومختصر في فقرات قصيرة',
            'report'   => 'تقرير تحليلي موسّع ومرتب بسياق واضح',
        ][$style] ?? 'خبر صحفي رصين';

        $data = aic_call_json(
            "أنت محرر صحفي محترف. أعد صياغة الخبر التالي بأسلوب: {$styleDesc}، مع الحفاظ التام على الحقائق والأرقام." . aic_persona()
            . ' أعد JSON: {"rewritten_title":"عنوان مقترح","rewritten_body":"النص المعاد صياغته مع سطر فارغ بين الفقرات"}',
            "العنوان: {$title}\n\nالنص:\n{$body}",
            8000
        );
        return ['ok' => true, 'data' => $data];
    }

    if ($op === 'seo') {
        if (mb_strlen($title . $body) < 30) {
            aic_json_out(['ok' => false, 'error' => 'اكتب مسودة الخبر أولاً لتوليد باقة SEO.'], 422);
        }
        $cats = array_map(fn($c) => $c['id'] . ':' . $c['name'], all_categories());
        $data = aic_call_json(
            'أنت خبير SEO في غرفة أخبار عربية. أعد JSON بالمفاتيح: '
            . '{"titles":["3 عناوين صحفية جاذبة بين 40 و65 حرفاً"],"summary":"ملخص احترافي بين 120 و155 حرفاً","slug":"english-url-slug","tags":"وسم1، وسم2، وسم3، وسم4، وسم5","suggested_category_id":0}. '
            . 'التصنيفات: ' . implode(' | ', $cats),
            "العنوان الحالي: {$title}\n\nالنص:\n{$body}",
            1200
        );
        return ['ok' => true, 'data' => $data];
    }

    if ($op === 'social') {
        if (mb_strlen($title . $body) < 20) {
            aic_json_out(['ok' => false, 'error' => 'اكتب العنوان أو النص أولاً.'], 422);
        }
        $data = aic_call_json(
            'أنت مدير حسابات تواصل لموقع إخباري. أعد JSON بالمفاتيح: '
            . '{"x":"تغريدة موجزة أقل من 240 حرفاً مع وسمين","telegram":"منشور تيليجرام احترافي بنقاط","facebook":"منشور فيسبوك مشوق","instagram":"كابشن إنستغرام مع 5 وسوم"}',
            "العنوان: {$title}\n\nالنص:\n{$body}",
            1200
        );
        return ['ok' => true, 'data' => $data];
    }

    if ($op === 'structure_enhance') {
        if (mb_strlen($body) < 40) {
            aic_json_out(['ok' => false, 'error' => 'اكتب نص الخبر أولاً لتحسين هيكلته.'], 422);
        }
        $words = preg_split('/\s+/u', trim($body)) ?: [];
        $wordCount = count($words);
        $readMin = max(1, (int)ceil($wordCount / 180));

        $ai = aic_call_json(
            'أنت محرر ديسك صحفي خبير بتجربة القارئ والـ SEO. أعد تنظيم المقال التالي بعناوين فرعية جذابة وفقرات متوازنة مع الحفاظ التام على جميع الحقائق والأرقام دون حذف أو اختلاق.'
            . ' أعد JSON بالمفاتيح: {"readability_score":85,"highlights":["3 نقاط مختصرة تلخص أبرز ما جاء في الخبر"],"sections":[{"heading":"عنوان فرعي (اختياري لأول فقرة)","body":"نص الفقرة"}],"notes":["ملاحظة تحسين"]}',
            "العنوان: {$title}\n\nالنص:\n{$body}",
            8000
        );

        $html = '';
        $highlights = aic_str_list($ai['highlights'] ?? [], 4);
        if ($highlights) {
            $html .= '<h3>أبرز ما جاء في الخبر</h3><ul>';
            foreach (array_slice($highlights, 0, 4) as $hl) {
                $html .= '<li>' . e($hl) . '</li>';
            }
            $html .= '</ul>';
        }
        foreach ((array)($ai['sections'] ?? []) as $sec) {
            if (!is_array($sec)) {
                continue;
            }
            $hd = trim((string)($sec['heading'] ?? ''));
            $bd = trim((string)($sec['body'] ?? ''));
            if ($hd !== '') {
                $html .= '<h2>' . e($hd) . '</h2>';
            }
            if ($bd !== '') {
                $html .= '<p>' . nl2br(e($bd)) . '</p>';
            }
        }
        if ($html === '') {
            aic_json_out(['ok' => false, 'error' => 'لم يُرجع النموذج هيكلة صالحة. أعد المحاولة.'], 422);
        }
        $clean = clean_html($html);

        return [
            'ok'   => true,
            'data' => [
                'word_count'        => $wordCount,
                'reading_minutes'   => $readMin,
                'readability_score' => max(0, min(100, (int)($ai['readability_score'] ?? 80))),
                'highlights'        => $highlights,
                'notes'             => aic_str_list($ai['notes'] ?? []),
                'structured_html'   => $clean,
            ],
        ];
    }

    if ($op === 'fact_check') {
        if (mb_strlen($title . $body) < 30) {
            aic_json_out(['ok' => false, 'error' => 'اكتب العنوان ونص الخبر أولاً لفحص الاتساق.'], 422);
        }
        $data = aic_call_json(
            'أنت مدقق حقائق ورئيس ديسك صحفي. افحص الخبر التالي بحثاً عن: تناقض الأرقام أو التواريخ، التعميمات غير المسنودة بمصدر، تطابق العنوان مع المتن، واكتمال الأركان الصحفية الخمسة (من/ماذا/متى/أين/لماذا).'
            . ' أعد JSON: {"readiness":"جاهز|يحتاج تدقيقاً|ناقص","verdict":"خلاصة الفحص في جملتين","five_ws":{"who":"مكتمل/ناقص","what":"مكتمل/ناقص","when":"مكتمل/ناقص","where":"مكتمل/ناقص","why":"مكتمل/ناقص"},"warnings":["نقاط الخلل أو التناقض أو الإسناد الضعيف"],"checks_needed":["أسئلة ينصح بالتحقق منها قبل النشر"]}',
            "العنوان: {$title}\n\nالنص:\n{$body}",
            1500
        );
        return ['ok' => true, 'data' => $data];
    }

    if ($op === 'internal_links') {
        if (mb_strlen($title . $body) < 12) {
            aic_json_out(['ok' => false, 'error' => 'اكتب عنواناً أو فقرة أولى للبحث عن روابط داخلية مرتبطة.'], 422);
        }
        $excludeId = post_int('news_id');
        $kw = aic_extract_search_keywords($title, $body);
        $links = $kw !== '' ? aic_search_internal_links_data($kw, $excludeId, 6) : [];

        if (count($links) < 2 && aic_ready()) {
            try {
                $aiKw = aic_call_json(
                    'استخرج 3 كلمات مفتاحية عربية أساسية (أسماء أشخاص/جهات/موضوع رئيسي) للبحث في الأرشيف. أعد JSON: {"keywords":["كلمة1","كلمة2","كلمة3"]}',
                    "العنوان: {$title}\n" . mb_substr($body, 0, 500),
                    150,
                    25
                );
                $q2 = implode(' ', array_slice(array_filter(array_map('trim', (array)($aiKw['keywords'] ?? []))), 0, 4));
                if ($q2 !== '') {
                    $more = aic_search_internal_links_data($q2, $excludeId, 6);
                    $seen = array_flip(array_map(fn($x) => (int)$x['id'], $links));
                    foreach ($more as $m) {
                        if (!isset($seen[(int)$m['id']])) {
                            $links[] = $m;
                        }
                    }
                    $links = array_slice($links, 0, 6);
                }
            } catch (Throwable $e) {
            }
        }

        return ['ok' => true, 'keywords' => $kw, 'links' => $links];
    }

    if ($op === 'translate_draft') {
        if (!can('news.create')) {
            aic_json_out(['ok' => false, 'error' => 'ليست لديك صلاحية إنشاء خبر.'], 403);
        }
        $lang = post_str('lang', 'en');
        if (!isset(ai_enabled_langs()[$lang])) {
            aic_json_out(['ok' => false, 'error' => 'اللغة المختارة غير متاحة.'], 422);
        }
        if (mb_strlen($body) < 40) {
            aic_json_out(['ok' => false, 'error' => 'اكتب نص الخبر أولاً (40 حرفاً على الأقل).'], 422);
        }
        $tr = ai_translate($title, $body, $lang);
        $parts = preg_split("/\n\s*\n/", $tr, 2) ?: [$tr, ''];
        $newTitle = mb_substr(trim((string)$parts[0]), 0, 255);
        $newBodyText = trim((string)($parts[1] ?? ''));
        if ($newBodyText === '') {
            $newBodyText = $tr;
            $newTitle = $title . ' (' . $lang . ')';
        }
        $paras = array_filter(array_map('trim', preg_split("/\n{2,}/", $newBodyText) ?: []));
        $html = '';
        foreach ($paras as $p) {
            $html .= '<p>' . nl2br(e($p)) . '</p>';
        }
        $catId = post_int('category_id');
        $coverId = post_int('cover_id');
        $nid = db_insert('news', [
            'title'       => $newTitle,
            'slug'        => unique_slug('news', 'slug', $newTitle),
            'body'        => clean_html($html ?: '<p>' . e($tr) . '</p>'),
            'category_id' => ($catId && category_by_id($catId)) ? $catId : null,
            'cover_id'    => ($coverId && db_val('SELECT COUNT(*) FROM media WHERE id = ?', [$coverId])) ? $coverId : null,
            'status'      => 'draft',
            'author_id'   => $uid,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        log_activity('news.create', 'news', $nid, 'مسودة مترجمة آلياً (' . $lang . ')');
        return [
            'ok'      => true,
            'message' => 'تمت الترجمة وحُفظت كمسودة جديدة جاهزة للمراجعة.',
            'link'    => panel_url('news_edit.php?id=' . $nid),
        ];
    }

    return null;
}