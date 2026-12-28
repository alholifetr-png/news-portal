<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/ai.php
 *  Description : API الذكاء الاصطناعي (تلخيص وترجمة الأخبار مع التبديل التلقائي)
 *  Version     : 2.1.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'طريقة الطلب غير مسموحة.'], 405);
}
csrf_guard(true);
if (!ai_enabled()) {
    json_out(['ok' => false, 'error' => 'ميزة الذكاء الاصطناعي غير مفعّلة.'], 403);
}
ai_gc();

$mode = post_str('mode') === 'editor' ? 'editor' : 'reader';
$action = post_str('action') === 'translate' ? 'translate' : 'summary';
$lang = post_str('lang');
if ($action === 'translate' && !isset(ai_enabled_langs()[$lang])) {
    json_out(['ok' => false, 'error' => 'اللغة غير متاحة.'], 422);
}
$daily = max(10, (int)setting('ai_daily_limit', '300'));

try {
    if ($mode === 'editor') {
        $u = require_staff_json();
        $text = ai_plain((string)($_POST['text'] ?? ''), 15000);
        $title = mb_substr(trim(post_str('title')), 0, 255);
        if (mb_strlen($text) < 40) {
            json_out(['ok' => false, 'error' => 'اكتب نص الخبر أولاً (40 حرفاً على الأقل).'], 422);
        }
        if (!ai_counter_hit('u' . (int)$u['id'], 60, 3600) || !ai_counter_hit('day' . date('Ymd'), $daily, 86400)) {
            json_out(['ok' => false, 'error' => 'تجاوزت الحد المسموح من الطلبات حالياً. حاول لاحقاً.'], 429);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $out = $action === 'summary' ? ai_summarize($title, $text) : ai_translate($title, $text, $lang);
        log_activity('ai.' . $action, 'news', null, $action === 'translate' ? $lang : '');
        $active = ai_circuit_all()['active'] ?? null;
        json_out([
            'ok'       => true,
            'text'     => $out,
            'cached'   => false,
            'provider' => is_array($active) ? (string)($active['provider'] ?? '') : ai_provider(),
            'model'    => is_array($active) ? (string)($active['model'] ?? '') : ai_model(),
        ]);
    }

    // القارئ: النص يُؤخذ من قاعدة البيانات (خبر منشور فقط) ولا يُقبل من الزائر
    if (setting($action === 'summary' ? 'ai_reader_summary' : 'ai_reader_translate', '1') !== '1') {
        json_out(['ok' => false, 'error' => 'هذه الميزة غير مفعّلة للقراء.'], 403);
    }
    $n = db_row("SELECT id, title, summary, body, updated_at, published_at FROM news WHERE id = ? AND status = 'published' AND published_at <= ?", [post_int('id'), now()]);
    if (!$n) {
        json_out(['ok' => false, 'error' => 'الخبر غير متاح.'], 404);
    }
    $key = implode('|', [$action, (int)$n['id'], (string)$n['updated_at'], $action === 'translate' ? $lang : '-', ai_provider(), ai_model()]);
    if (($hit = ai_cache_get($key)) !== null) {
        json_out(['ok' => true, 'text' => (string)$hit['text'], 'truncated' => !empty($hit['truncated']), 'cached' => true]);
    }
    if (!ai_counter_hit('ip' . client_ip(), max(3, (int)setting('ai_ip_limit', '12')), 3600)) {
        json_out(['ok' => false, 'error' => 'وصلتَ للحد المسموح من الطلبات في الساعة. حاول لاحقاً.'], 429);
    }
    if (!ai_counter_hit('day' . date('Ymd'), $daily, 86400)) {
        json_out(['ok' => false, 'error' => 'بلغت الخدمة حدّها اليومي. حاول غداً.'], 429);
    }
    $full = ai_plain((string)$n['body'], 100000);
    $limit = $action === 'summary' ? 12000 : 9000;
    $truncated = mb_strlen($full) > $limit;
    $text = mb_substr($full, 0, $limit);
    if (mb_strlen($text) < 40) {
        $text = trim((string)$n['summary'] . "\n\n" . $text);
    }
    if (mb_strlen($text) < 20) {
        json_out(['ok' => false, 'error' => 'محتوى الخبر قصير جداً ولا يكفي للمعالجة.'], 422);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $out = $action === 'summary' ? ai_summarize((string)$n['title'], $text) : ai_translate((string)$n['title'], $text, $lang);
    ai_cache_put($key, ['text' => $out, 'truncated' => $truncated && $action === 'translate']);
    json_out(['ok' => true, 'text' => $out, 'truncated' => $truncated && $action === 'translate', 'cached' => false]);
} catch (RuntimeException $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], 502);
}