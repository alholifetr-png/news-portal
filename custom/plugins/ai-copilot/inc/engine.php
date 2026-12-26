<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/inc/engine.php
 *  Description : محرك الذكاء الاصطناعي للمساعد وإدارة الحالة الدائمة
 *  Version     : 2.0.9 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

function aic_ready(): bool
{
    return function_exists('ai_enabled') && ai_enabled();
}

function aic_json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** مجلد حالة المساعد المستقل عن cache_flush() حتى لا تضيع مؤقتات المجدول مع أي حفظ */
function aic_state_dir(): string
{
    $d = cache_dir() . '/aic';
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    if (is_dir($d)) {
        if (!is_file($d . '/.htaccess')) {
            @file_put_contents($d . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
        if (!is_file($d . '/index.html')) {
            @file_put_contents($d . '/index.html', '');
        }
    }
    return $d;
}

function aic_state_all(bool $refresh = false): array
{
    static $st = null;
    if ($st !== null && !$refresh) {
        return $st;
    }
    $f = aic_state_dir() . '/state.json';
    $raw = is_file($f) ? @file_get_contents($f) : '';
    $d = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    return $st = is_array($d) ? $d : [];
}

function aic_state_get(string $key, $default = null)
{
    $all = aic_state_all();
    return array_key_exists($key, $all) ? $all[$key] : $default;
}

function aic_state_set(string $key, $val): void
{
    $f = aic_state_dir() . '/state.json';
    $h = @fopen($f, 'c+');
    if (!$h) {
        return;
    }
    flock($h, LOCK_EX);
    $raw = stream_get_contents($h);
    $all = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($all)) {
        $all = [];
    }
    $all[$key] = $val;
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, (string)json_encode($all, JSON_UNESCAPED_UNICODE));
    flock($h, LOCK_UN);
    fclose($h);
    aic_state_all(true);
}

function aic_persona(): string
{
    $p = trim((string)plugin_option(AIC_SLUG, 'persona_note', ''));
    return $p !== '' ? "\nتوجيه الإدارة: " . $p : '';
}

function aic_log(string $kind, string $summary, string $details = '', string $severity = 'info'): void
{
    try {
        db_insert(plugin_table(AIC_SLUG, 'logs'), [
            'kind'       => mb_substr($kind, 0, 30),
            'severity'   => in_array($severity, ['info', 'warn', 'danger'], true) ? $severity : 'info',
            'summary'    => mb_substr($summary, 0, 255),
            'details'    => $details !== '' ? mb_substr($details, 0, 3000) : null,
            'created_at' => now(),
        ]);
        if (random_int(1, 50) === 1) {
            db_delete(plugin_table(AIC_SLUG, 'logs'), 'created_at < ?', [date('Y-m-d H:i:s', strtotime('-90 day'))]);
        }
    } catch (Throwable $e) {
    }
}

function aic_openai_base(string $provider): string
{
    return $provider === 'openai'
        ? (string)cfg('ai_openai_base', 'https://api.openai.com/v1')
        : (string)cfg('ai_groq_base', 'https://api.groq.com/openai/v1');
}

function aic_gemini_url(string $model): string
{
    $base = rtrim((string)cfg('ai_gemini_base', 'https://generativelanguage.googleapis.com/v1beta'), '/');
    return $base . '/models/' . rawurlencode($model) . ':generateContent';
}

function aic_call(string $system, string $userPrompt, int $maxTokens = 1600, float $temperature = 0.25, int $timeout = 75): string
{
    if (!aic_ready()) {
        throw new RuntimeException('الذكاء الاصطناعي غير مفعّل. فعّله وأضف مفتاح API من إعدادات الموقع ← الذكاء الاصطناعي.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('إضافة cURL غير مفعّلة على الخادم.');
    }

    $provider = ai_provider();
    $model = ai_model($provider);
    $key = ai_api_key($provider);

    if ($provider === 'gemini') {
        $url = aic_gemini_url($model);
        $headers = ['content-type: application/json', 'x-goog-api-key: ' . $key];
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents'          => [['role' => 'user', 'parts' => [['text' => $userPrompt]]]],
            'generationConfig'  => [
                'temperature'     => $temperature,
                'maxOutputTokens' => max(800, $maxTokens * 3),
            ],
        ];
    } elseif ($provider === 'anthropic') {
        $url = rtrim((string)cfg('ai_api_base', 'https://api.anthropic.com'), '/') . '/v1/messages';
        $headers = [
            'content-type: application/json',
            'x-api-key: ' . $key,
            'anthropic-version: 2023-06-01',
        ];
        $payload = [
            'model'       => $model,
            'max_tokens'  => $maxTokens,
            'temperature' => $temperature,
            'system'      => $system,
            'messages'    => [['role' => 'user', 'content' => $userPrompt]],
        ];
    } else {
        $url = rtrim(aic_openai_base($provider), '/') . '/chat/completions';
        $headers = [
            'content-type: application/json',
            'authorization: Bearer ' . $key,
        ];
        $isReasoning = strpos($model, 'gpt-oss') !== false || strpos($model, 'qwen3') !== false;
        $max = $isReasoning ? max(400, $maxTokens * 3) : $maxTokens;
        if ($provider === 'groq' && strpos($model, 'qwen3') !== false) {
            $max = min(900, $max);
        }
        $payload = [
            'model'       => $model,
            'max_tokens'  => $max,
            'temperature' => $temperature,
            'messages'    => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];
    }

    return aic_http_ai_request($url, $headers, $payload, $provider, $timeout);
}

function aic_image_to_base64(string $filePath): array
{
    if (!is_file($filePath) || !function_exists('imagecreatefromstring')) {
        throw new RuntimeException('تعذّرت معالجة الصورة للتحليل البصري.');
    }
    $raw = (string)file_get_contents($filePath);
    $img = @imagecreatefromstring($raw);
    if (!$img) {
        throw new RuntimeException('تعذّرت قراءة بيانات الصورة.');
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $maxDim = 1024;
    if (max($w, $h) > $maxDim) {
        $r = $maxDim / max($w, $h);
        $img = gd_resize($img, max(1, (int)round($w * $r)), max(1, (int)round($h * $r)), false);
    } else {
        $img = gd_resize($img, $w, $h, false);
    }
    ob_start();
    imagejpeg($img, null, 82);
    $jpeg = (string)ob_get_clean();
    return ['mime' => 'image/jpeg', 'b64' => base64_encode($jpeg)];
}

function aic_call_vision_json(string $system, string $userPrompt, array $imagesB64, int $maxTokens = 2200): array
{
    if (!aic_ready()) {
        throw new RuntimeException('الذكاء الاصطناعي غير مفعّل.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('إضافة cURL غير مفعّلة على الخادم.');
    }

    $provider = ai_provider();
    $key = ai_api_key($provider);
    $sys = $system . "\nأعد JSON صالحاً فقط دون أي نص خارجه ودون ```json.";

    if ($provider === 'gemini') {
        $model = ai_model('gemini');
        $url = aic_gemini_url($model);
        $headers = ['content-type: application/json', 'x-goog-api-key: ' . $key];
        $parts = [];
        foreach ($imagesB64 as $im) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $im['mime'],
                    'data'      => $im['b64'],
                ],
            ];
        }
        $parts[] = ['text' => $userPrompt];
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $sys]]],
            'contents'          => [['role' => 'user', 'parts' => $parts]],
            'generationConfig'  => [
                'temperature'      => 0.25,
                'maxOutputTokens'  => max(2600, $maxTokens * 2),
                'responseMimeType' => 'application/json',
            ],
        ];
    } elseif ($provider === 'anthropic') {
        $model = ai_model('anthropic');
        $url = rtrim((string)cfg('ai_api_base', 'https://api.anthropic.com'), '/') . '/v1/messages';
        $headers = [
            'content-type: application/json',
            'x-api-key: ' . $key,
            'anthropic-version: 2023-06-01',
        ];
        $content = [];
        foreach ($imagesB64 as $im) {
            $content[] = [
                'type'   => 'image',
                'source' => ['type' => 'base64', 'media_type' => $im['mime'], 'data' => $im['b64']],
            ];
        }
        $content[] = ['type' => 'text', 'text' => $userPrompt];
        $payload = [
            'model'       => $model,
            'max_tokens'  => $maxTokens,
            'temperature' => 0.25,
            'system'      => $sys,
            'messages'    => [['role' => 'user', 'content' => $content]],
        ];
    } else {
        $model = $provider === 'groq' ? 'qwen/qwen3.8-27b' : ai_model($provider);
        $url = rtrim(aic_openai_base($provider), '/') . '/chat/completions';
        $headers = [
            'content-type: application/json',
            'authorization: Bearer ' . $key,
        ];
        $content = [['type' => 'text', 'text' => $userPrompt]];
        foreach ($imagesB64 as $im) {
            $content[] = [
                'type'      => 'image_url',
                'image_url' => ['url' => 'data:' . $im['mime'] . ';base64,' . $im['b64']],
            ];
        }
        $vMax = ($provider === 'groq') ? 900 : max(2400, $maxTokens * 2);
        $payload = [
            'model'       => $model,
            'max_tokens'  => $vMax,
            'temperature' => 0.25,
            'messages'    => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => $content],
            ],
        ];
        if ($provider === 'groq') {
            $payload['reasoning_effort'] = 'none';
        }
    }

    $raw = aic_http_ai_request($url, $headers, $payload, $provider, 75);
    return aic_decode_json_text($raw);
}

function aic_http_ai_request(string $url, array $headers, array $payload, string $provider, int $timeout = 75): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => max(5, $timeout),
        CURLOPT_CONNECTTIMEOUT => min(10, max(3, $timeout)),
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($res === false) {
        throw new RuntimeException('تعذّر الاتصال بخدمة الذكاء الاصطناعي: ' . ($err ?: 'خطأ شبكة'));
    }
    $j = json_decode((string)$res, true);
    if ($code !== 200 || !is_array($j)) {
        $msg = trim((string)($j['error']['message'] ?? ($j[0]['error']['message'] ?? '')));
        if ($code === 401 || $code === 403 || stripos($msg, 'API key') !== false) {
            throw new RuntimeException('مفتاح الذكاء الاصطناعي غير صالح أو لا يملك صلاحية' . ($msg !== '' ? ' (' . mb_substr($msg, 0, 120) . ')' : '.'));
        }
        if ($code === 429 || $code === 413) {
            throw new RuntimeException('تجاوز حد الطلبات/التوكن المسموح لدى المزوّد' . ($msg !== '' ? ' (' . mb_substr($msg, 0, 180) . ')' : '. حاول بعد قليل.'));
        }
        throw new RuntimeException('خطأ من المزوّد (HTTP ' . $code . ')' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 180) : ''));
    }

    $text = '';
    if ($provider === 'gemini') {
        foreach ((array)($j['candidates'][0]['content']['parts'] ?? []) as $part) {
            if (isset($part['text']) && empty($part['thought'])) {
                $text .= (string)$part['text'];
            }
        }
    } elseif ($provider === 'anthropic') {
        foreach ((array)($j['content'] ?? []) as $blk) {
            if (($blk['type'] ?? '') === 'text') {
                $text .= (string)$blk['text'];
            }
        }
    } else {
        $text = (string)($j['choices'][0]['message']['content'] ?? '');
        $text = (string)preg_replace('~<think>.*?</think>~su', '', $text);
    }

    $text = trim($text);
    if ($text === '') {
        throw new RuntimeException('أعاد النموذج استجابة فارغة.');
    }
    return $text;
}

function aic_decode_json_text(string $raw): array
{
    $clean = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/iu', '', $raw));
    $decoded = json_decode($clean, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    if (preg_match('/\{.*\}/s', $clean, $m)) {
        $decoded = json_decode($m[0], true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    throw new RuntimeException('تعذّر تحليل رد الذكاء الاصطناعي كـ JSON: ' . mb_substr($clean, 0, 140));
}

function aic_call_json(string $system, string $userPrompt, int $maxTokens = 1800, int $timeout = 75): array
{
    $sys = $system . "\nالتزم بإرجاع كائن JSON صالح 100% فقط دون أي نص قبله أو بعده ودون ```json.";
    $raw = aic_call($sys, $userPrompt, $maxTokens, 0.2, $timeout);
    return aic_decode_json_text($raw);
}

/* ============================================================
 *  ذاكرة المحادثات (History)
 * ============================================================ */
function aic_chat_session_key(int $uid): string
{
    if (empty($_SESSION['aic_chat_sid'][$uid])) {
        $_SESSION['aic_chat_sid'][$uid] = 's_' . date('Ymd') . '_' . bin2hex(random_bytes(4));
    }
    return (string)$_SESSION['aic_chat_sid'][$uid];
}

function aic_chat_reset(int $uid): string
{
    $_SESSION['aic_chat_sid'][$uid] = 's_' . date('Ymd') . '_' . bin2hex(random_bytes(4));
    return (string)$_SESSION['aic_chat_sid'][$uid];
}

function aic_chat_save(int $uid, string $sid, string $role, string $content, ?array $meta = null): void
{
    try {
        db_insert(plugin_table(AIC_SLUG, 'chats'), [
            'user_id'     => $uid,
            'session_key' => $sid,
            'role'        => $role,
            'content'     => mb_substr($content, 0, 8000),
            'meta'        => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            'created_at'  => now(),
        ]);
    } catch (Throwable $e) {
    }
}

function aic_chat_history(int $uid, string $sid, int $limit = 10): array
{
    try {
        $rows = db_all(
            'SELECT role, content, meta, created_at FROM ' . plugin_table(AIC_SLUG, 'chats')
            . ' WHERE user_id = ? AND session_key = ? ORDER BY id DESC LIMIT ' . max(1, min(30, $limit)),
            [$uid, $sid]
        );
        return array_reverse($rows);
    } catch (Throwable $e) {
        return [];
    }
}

/* ============================================================
 *  محرك المحادثة الذكي متعدد الخطوات (Agent Loop)
 * ============================================================ */
function aic_agent_converse(array $user, string $userMessage): array
{
    $uid = (int)$user['id'];
    $sid = aic_chat_session_key($uid);
    $history = aic_chat_history($uid, $sid, 8);

    $readToolsCatalog = aic_read_tools_schema($user);
    $writeToolsCatalog = aic_write_tools_schema($user);
    $cats = array_map(fn($c) => $c['id'] . ':' . $c['name'], all_categories());

    $sys = "أنت «المدير الذكي لموقع " . setting('site_name') . "».\n"
        . "مهمتك مساعدة فريق العمل في إدارة الموقع والمحتوى والرقابة والتخطيط بمهنية عالية.\n"
        . "بيانات المستخدم الحالي: الاسم={$user['name']} | الدور={$user['role']} | التاريخ والوقت=" . now() . "\n"
        . "التصنيفات المتاحة (id:name): " . implode(' | ', $cats) . aic_persona() . "\n\n"
        . "قواعد العمل:\n"
        . "1. لا تخترع أي أرقام أو أخبار أو معرّفات ID غير موجودة؛ استخدم «أدوات القراءة» أولاً لجلب البيانات الحقيقية.\n"
        . "2. لإجراء عملية قراءة، أعد JSON:\n"
        . '   {"mode":"tool","tool":"اسم_الأداة","args":{...}}' . "\n"
        . "3. لإعطاء الرد النهائي (مع أو بدون اقتراح إجراء تنفيذي ينفذه المستخدم بزر تأكيد)، أعد JSON:\n"
        . '   {"mode":"final","reply":"ردك الواضح بالعربية","proposed_actions":[{"type":"اسم_الإجراء","label":"نص الزر","summary":"وصف مختصر لما سيحدث","params":{...}}]}' . "\n"
        . "   (إذا لم يكن هناك إجراءات مقترحة اجعل proposed_actions مصفوفة فارغة []).\n\n"
        . "أدوات القراءة المتاحة لك:\n" . json_encode($readToolsCatalog, JSON_UNESCAPED_UNICODE) . "\n\n"
        . "أدوات التنفيذ المقترحة (لا تُنفّذ إلا بعد موافقة المستخدم):\n" . json_encode($writeToolsCatalog, JSON_UNESCAPED_UNICODE);

    $transcript = '';
    foreach ($history as $h) {
        $lbl = $h['role'] === 'user' ? 'المستخدم' : 'المساعد';
        $transcript .= "{$lbl}: {$h['content']}\n";
    }
    $transcript .= "المستخدم: {$userMessage}\n";

    $usedTools = [];
    for ($step = 0; $step < 4; $step++) {
        $res = aic_call_json($sys, $transcript, 1800);
        $mode = (string)($res['mode'] ?? 'final');

        if ($mode === 'tool' && !empty($res['tool']) && $step < 3) {
            $toolName = (string)$res['tool'];
            $args = is_array($res['args'] ?? null) ? $res['args'] : [];
            $toolResult = aic_run_read_tool($user, $toolName, $args);
            $usedTools[] = $toolName;
            $transcript .= "نتيجة الأداة ({$toolName}): " . json_encode($toolResult, JSON_UNESCAPED_UNICODE) . "\n";
            continue;
        }

        $reply = trim((string)($res['reply'] ?? ''));
        if ($reply === '') {
            $reply = 'تم تحليل الطلب.';
        }
        $actions = [];
        foreach ((array)($res['proposed_actions'] ?? []) as $act) {
            if (is_array($act) && !empty($act['type']) && aic_write_tool_allowed($user, (string)$act['type'])) {
                $actions[] = $act;
            }
        }
        if (!$actions && is_array($res['proposed_action'] ?? null) && !empty($res['proposed_action']['type'])) {
            if (aic_write_tool_allowed($user, (string)$res['proposed_action']['type'])) {
                $actions[] = $res['proposed_action'];
            }
        }

        // زر التنفيذ يصف الإجراء الحقيقي من الخادم، لا النص الذي اقترحه النموذج (حماية من حقن التعليمات)
        $actions = array_map('aic_describe_action', $actions);

        aic_chat_save($uid, $sid, 'user', $userMessage);
        aic_chat_save($uid, $sid, 'assistant', $reply, $actions ? ['actions' => $actions, 'tools' => $usedTools] : null);

        return [
            'reply'            => $reply,
            'proposed_actions' => $actions,
            'used_tools'       => $usedTools,
        ];
    }

    throw new RuntimeException('تجاوز المساعد عدد خطوات التحليل المسموحة. أعد صياغة الطلب بشكل أبسط.');
}

function aic_describe_action(array $act): array
{
    $type = (string)$act['type'];
    $params = is_array($act['params'] ?? null) ? $act['params'] : [];
    $labels = [
        'create_reminder'          => 'إنشاء تذكير',
        'create_draft'             => 'إنشاء مسودة خبر',
        'draft_from_ahli_news'     => 'صياغة مسودة من الرادار',
        'publish_or_schedule_news' => 'نشر / جدولة خبر',
        'return_news_to_author'    => 'إرجاع خبر للكاتب',
        'toggle_news_flags'        => 'تعديل شارات خبر',
        'moderate_comment'         => 'مراجعة تعليقات',
        'prepare_newsletter'       => 'تجهيز النشرة البريدية',
        'flush_cache'              => 'تفريغ الكاش',
        'create_category'          => 'إنشاء تصنيف',
    ];
    $label = $labels[$type] ?? $type;
    if ($type === 'moderate_comment') {
        $ids = (array)($params['comment_ids'] ?? []);
        if (!$ids && !empty($params['comment_id'])) {
            $ids = [$params['comment_id']];
        }
        $reject = (string)($params['decision'] ?? 'approved') === 'rejected';
        $label = ($reject ? 'رفض ' : 'اعتماد ') . 'التعليقات: ' . implode('، ', array_slice(array_map('intval', $ids), 0, 30));
    }
    if (!empty($params['news_id'])) {
        $n = db_row('SELECT id, title, author_id, status FROM news WHERE id = ?', [(int)$params['news_id']]);
        $label .= ' #' . (int)$params['news_id'];
        if ($n && (can('news.view_all') || (int)$n['author_id'] === (int)(current_user()['id'] ?? 0))) {
            $label .= ' «' . mb_substr((string)$n['title'], 0, 60) . '»';
        }
    }
    $act['label'] = $label;
    $act['summary'] = mb_substr((string)($act['summary'] ?? ''), 0, 300);
    return $act;
}
