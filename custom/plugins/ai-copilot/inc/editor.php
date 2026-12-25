<?php
/**
 * مساعد التحرير الذكي داخل محرر الخبر (news_edit.php):
 * - صياغة خبر كامل من 1-3 صور ونقاط (Vision AI)
 * - تدقيق إملائي ونحوي مع تصحيح فوري
 * - تقييم جودة الخبر (0 - 100)
 * - كاشف التكرار والتشابه
 * - إعادة صياغة بأساليب صحفية + باقة SEO + منشورات التواصل + ترجمة كمسودة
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

    echo '<details class="aic-vision-box" open>'
        . '<summary class="btn btn-gold btn-sm btn-block">' . icon('image', 15) . ' صياغة خبر من صور ونقاط</summary>'
        . '<div class="aic-vision-body">'
        . '<label class="lbl" style="margin-top:8px">أرفق حتى 3 صور</label>'
        . '<input class="in in-sm" type="file" id="aic-vis-files" accept="image/jpeg,image/png,image/webp,image/gif" multiple>'
        . '<div id="aic-vis-preview" class="aic-vis-preview"></div>'
        . '<label class="lbl">النقاط أو المعلومات الأساسية</label>'
        . '<textarea class="in" id="aic-vis-points" rows="4" placeholder="• النقطة الأولى&#10;• النقطة الثانية&#10;• النقطة الثالثة"></textarea>'
        . '<button type="button" class="btn btn-primary btn-sm btn-block" style="margin-top:8px" data-aic-vision="fill">' . icon('sparkles', 15) . ' تحليل الصور وصياغة الخبر هنا</button>'
        . '</div></details>';

    echo '<div class="aic-btn-grid" style="margin-top:10px">'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="proofread">' . icon('check', 15) . ' تدقيق إملائي ولغوي</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="audit">' . icon('shield', 15) . ' تقييم جودة الخبر (100/100)</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="duplicate_check">' . icon('search', 15) . ' فحص التكرار والتشابه</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="seo">' . icon('tag', 15) . ' باقة SEO كاملة</button>'
        . '<button type="button" class="btn btn-soft btn-sm" data-aic-op="social">' . icon('share', 15) . ' منشورات التواصل (4 منصات)</button>'
        . '</div>';

    echo '<div class="aic-tr-row">'
        . '<select class="in in-sm" id="aic-rw-style" aria-label="أسلوب إعادة الصياغة">'
        . '<option value="news">أسلوب خبر صحفي رصين</option>'
        . '<option value="breaking">أسلوب عاجل ومختصر</option>'
        . '<option value="report">أسلوب تقرير تحليلي</option>'
        . '</select>'
        . '<button type="button" class="btn btn-ghost btn-sm" data-aic-op="rewrite">' . icon('edit', 15) . ' إعادة صياغة</button>'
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

    echo '<div id="aic-editor-out" class="aic-out" hidden></div>'
        . '</div></details>';
});

add_action('news_saved', function (int $newsId, array $data, $oldNews, string $act): void {
    if ($act !== 'publish' || !aic_ready() || plugin_option(AIC_SLUG, 'auto_social_on_publish', '0') !== '1') {
        return;
    }
    $uid = (int)(current_user()['id'] ?? 0) ?: null;
    // يُنفَّذ بعد إرسال رد الحفظ حتى لا ينتظر المحرر مزوّد الذكاء الاصطناعي
    register_shutdown_function(static function () use ($newsId, $data, $uid): void {
    session_write_close();
    ignore_user_abort(true);
    @set_time_limit(120);
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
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
                $uid,
                null,
                'news',
                $newsId
            );
        }
        aic_log('social', 'منشور ترويجي تلقائي للخبر #' . $newsId, $postText);
    } catch (Throwable $e) {
        error_log('ai-copilot social: ' . $e->getMessage());
    }
    });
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
                'is_cover'    => 1, // صور المساعد لا تظهر في ألبوم الصور ولا مكتبة الصور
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
        // تعليمات موجزة للاقتصاد في التوكن مع 3 صور
        $sys = "أنت رئيس تحرير عربي. ادمج محتوى الصور مع النقاط لصياغة خبر صحفي رصين دون اختلاق وقائع. "
            . "التصنيفات (" . implode('|', $cats) . ")."
            . ' أعد JSON فقط: {"title":"عنوان 45-70 حرف","summary":"ملخص 120-155 حرف","slug":"english-slug","tags":"وسم1، وسم2، وسم3، وسم4","category_id":0,"paragraphs":["فقرة1","فقرة2","فقرة3","فقرة4"],"image_captions":["وصف1","وصف2","وصف3"]}';

        $prompt = "النقاط:\n{$points}\nعدد الصور: " . count($uploaded);
        $ai = aic_call_vision_json($sys, $prompt, $imagesB64, 1300);
    } catch (Throwable $e) {
        // تنظيف الصور التي رُفعت في هذه المحاولة الفاشلة حتى لا تتراكم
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
        return [
            'ok'      => true,
            'news_id' => $nid,
            'title'   => $title,
            'message' => 'تم تحليل الصور وصياغة الخبر وحفظه كمسودة مع الغلاف والصور.',
            'link'    => panel_url('news_edit.php?id=' . $nid),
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

function aic_handle_editor_ajax(array $user, string $op): ?array
{
    $uid = (int)$user['id'];
    $title = mb_substr(post_str('title'), 0, 255);
    $body = ai_plain((string)($_POST['body'] ?? ''), 10000);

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
        $data = aic_call_json(
            'أنت مدقق لغوي وصحفي عربي محترف. افحص النص وأعد JSON بالمفاتيح: '
            . '{"issues":["قائمة الأخطاء الإملائية والنحوية وعلامات الترقيم والركاكة"],"corrected_title":"العنوان المصحح","corrected_body":"النص المصحح كاملاً مع سطر فارغ بين كل فقرة"}',
            "العنوان:\n{$title}\n\nالنص:\n{$body}",
            2400
        );
        return ['ok' => true, 'data' => $data];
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
            "أنت محرر صحفي محترف. أعد صياغة الخبر التالي بأسلوب: {$styleDesc}، مع الحفاظ التام على الحقائق والأرقام. "
            . 'أعد JSON: {"rewritten_title":"عنوان مقترح","rewritten_body":"النص المعاد صياغته مع سطر فارغ بين الفقرات"}',
            "العنوان: {$title}\n\nالنص:\n{$body}",
            2200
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