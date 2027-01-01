<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/integrations.php
 *  Description : Turnstile وتيليجرام وWebhook
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/** تكاملات اختيارية تُفعَّل من config.php: ‏Turnstile وتيليجرام وWebhook */
declare(strict_types=1);

function turnstile_on(): bool
{
    return (string)cfg('turnstile_site', '') !== '' && (string)cfg('turnstile_secret', '') !== '';
}

function turnstile_field(): string
{
    if (!turnstile_on()) {
        return '';
    }
    return '<div class="cf-turnstile" data-sitekey="' . e((string)cfg('turnstile_site')) . '"></div>'
        . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
}

function http_post_quiet(string $url, string $body, string $type): string
{
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: ' . $type],
            CURLOPT_TIMEOUT => 5, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false]);
        return (string)curl_exec($c);
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => 'Content-Type: ' . $type, 'content' => $body,
        'timeout' => 5, 'ignore_errors' => true, 'follow_location' => 0,
    ]]);
    return (string)@file_get_contents($url, false, $ctx);
}

function turnstile_ok(): bool
{
    if (!turnstile_on()) {
        return true;
    }
    $res = http_post_quiet('https://challenges.cloudflare.com/turnstile/v0/siteverify', http_build_query([
        'secret' => (string)cfg('turnstile_secret'), 'response' => post_str('cf-turnstile-response'),
    ]), 'application/x-www-form-urlencoded');
    return !empty(json_decode($res, true)['success']);
}

/** نشر خبر جديد إلى تيليجرام و/أو Webhook */
function announce_news(int $id): void
{
    $n = db_row("SELECT * FROM news WHERE id = ? AND status = 'published' AND published_at <= ?", [$id, now()]);
    if (!$n) {
        return;
    }
    $link = abs_url(news_url($n));
    $bot = (string)cfg('telegram_bot_token', '');
    $chat = (string)cfg('telegram_chat_id', '');
    if ($bot !== '' && $chat !== '') {
        http_post_quiet('https://api.telegram.org/bot' . $bot . '/sendMessage',
            http_build_query(['chat_id' => $chat, 'text' => $n['title'] . "\n" . $link]), 'application/x-www-form-urlencoded');
    }
    $hook = (string)cfg('publish_webhook', '');
    if (preg_match('~^https://~i', $hook)) {
        http_post_quiet($hook, (string)json_encode(['event' => 'news.published', 'id' => $id, 'title' => $n['title'], 'url' => $link], JSON_UNESCAPED_UNICODE), 'application/json');
    }
}

add_action('news_saved', function ($id, $data = [], $old = null): void {
    if (($data['status'] ?? '') === 'published' && ($old['status'] ?? '') !== 'published') {
        announce_news((int)$id);
    }
}, 10, 3);
add_action('news_auto_published', fn($id) => announce_news((int)$id));
