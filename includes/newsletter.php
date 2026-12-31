<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/newsletter.php
 *  Description : النشرة البريدية: الاشتراك المزدوج والإلغاء والإرسال على دفعات
 *  Version     : 2.5.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

function newsletter_enabled(): bool
{
    return setting('newsletter_enabled', '0') === '1' && (int)setting('schema_version', '1') >= 12;
}

function newsletter_link(string $kind, string $token): string
{
    // روابط البريد لا تُبنى من ترويسة Host التي يتحكم بها الزائر
    return (string)trusted_origin() . url('subscribe.php') . '?' . $kind . '=' . rawurlencode($token);
}

/** يسجّل الاشتراك ويرسل رسالة التأكيد. يعيد [نجاح، رسالة للزائر]. */
function newsletter_subscribe(string $email, string $ip): array
{
    $email = mb_strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        return [false, 'أدخل بريداً إلكترونياً صحيحاً.'];
    }
    if (trusted_origin() === null) {
        error_log('newsletter: «رابط الموقع» غير مضبوط في الإعدادات.');
        return [false, 'الاشتراك غير متاح مؤقتاً. حاول لاحقاً.'];
    }
    $since = date('Y-m-d H:i:s', time() - 3600);
    if ((int)db_val('SELECT COUNT(*) FROM subscribers WHERE ip = ? AND created_at >= ?', [$ip, $since]) >= 5) {
        return [false, 'محاولات كثيرة، حاول لاحقاً.'];
    }
    $row = db_row('SELECT * FROM subscribers WHERE email = ?', [$email]);
    $ok = 'إن كان البريد صالحاً فستصلك رسالة لتأكيد الاشتراك. تحقق من صندوق الوارد (وأحياناً الرسائل غير المرغوبة).';
    if ($row && $row['status'] === 'active') {
        return [true, $ok]; // لا نكشف وجود المشترك
    }
    $token = bin2hex(random_bytes(16));
    if ($row) {
        if ($row['status'] === 'pending' && strtotime((string)$row['created_at']) > time() - 600) {
            return [true, $ok]; // لا نغرق صندوق أحدهم برسائل التأكيد
        }
        db_update('subscribers', ['token' => $token, 'status' => 'pending', 'ip' => $ip, 'created_at' => now()], 'id = ?', [(int)$row['id']]);
    } else {
        db_insert('subscribers', ['email' => $email, 'token' => $token, 'status' => 'pending', 'ip' => $ip, 'last_campaign' => 0, 'created_at' => now()]);
    }
    $site = (string)setting('site_name');
    $body = "مرحباً،\n\nطلب شخص (نأمل أنك أنت) الاشتراك بنشرة {$site} البريدية.\nلتأكيد اشتراكك اضغط الرابط:\n" . newsletter_link('confirm', $token) . "\n\nإن لم تطلب ذلك فتجاهل هذه الرسالة ولن يُضاف بريدك.\n";
    if (!send_site_email($email, 'تأكيد الاشتراك في نشرة ' . $site, $body)) {
        return [false, 'تعذّر إرسال رسالة التأكيد الآن. حاول لاحقاً.'];
    }
    return [true, $ok];
}

function newsletter_confirm(string $token): bool
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return false;
    }
    $row = db_row('SELECT id, created_at FROM subscribers WHERE token = ? AND status <> ?', [$token, 'unsub']);
    if (!$row || strtotime((string)$row['created_at']) < time() - 7 * 86400) {
        return false;
    }
    db_update('subscribers', ['status' => 'active', 'confirmed_at' => now()], 'id = ?', [(int)$row['id']]);
    return true;
}

function newsletter_unsub(string $token): bool
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return false;
    }
    $row = db_row('SELECT id FROM subscribers WHERE token = ?', [$token]);
    if (!$row) {
        return false;
    }
    db_update('subscribers', ['status' => 'unsub'], 'id = ?', [(int)$row['id']]);
    return true;
}

function newsletter_counts(): array
{
    $c = ['active' => 0, 'pending' => 0, 'unsub' => 0];
    foreach (db_all('SELECT status, COUNT(*) AS c FROM subscribers GROUP BY status') as $r) {
        $c[$r['status']] = (int)$r['c'];
    }
    return $c;
}

/** يبدأ حملة جديدة: يحفظ الموضوع وأخبار الحملة (آخر 7 أيام، حتى 8). */
function newsletter_start_campaign(string $subject): int
{
    $items = public_news(['limit' => 8, 'since' => date('Y-m-d H:i:s', strtotime('-7 days'))]);
    if (!$items) {
        return 0;
    }
    $cid = time();
    set_setting('newsletter_campaign', (string)$cid);
    set_setting('newsletter_subject', mb_substr($subject, 0, 150));
    set_setting('newsletter_news_ids', implode(',', array_map(fn($n) => (int)$n['id'], $items)));
    return $cid;
}

function newsletter_body(array $sub): string
{
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)setting('newsletter_news_ids', '')))));
    $items = $ids ? db_all(news_list_sql() . " WHERE n.status = 'published' AND n.id IN (" . in_placeholders($ids) . ') ORDER BY n.published_at DESC', $ids) : [];
    $site = (string)setting('site_name');
    $b = "أهم أخبار {$site}:\n\n";
    foreach ($items as $n) {
        $b .= '• ' . $n['title'] . "\n";
        $sum = trim((string)($n['summary'] ?: str_limit((string)$n['body'], 160)));
        if ($sum !== '') {
            $b .= '  ' . $sum . "\n";
        }
        $b .= '  ' . abs_url(news_url($n)) . "\n\n";
    }
    return $b . "—\nلإلغاء الاشتراك: " . newsletter_link('unsub', (string)$sub['token']) . "\n";
}

function newsletter_html(array $sub): string
{
    $ids = array_values(array_filter(array_map('intval', explode(',', (string)setting('newsletter_news_ids', '')))));
    $items = $ids ? db_all(news_list_sql() . " WHERE n.status = 'published' AND n.id IN (" . in_placeholders($ids) . ') ORDER BY n.published_at DESC', $ids) : [];
    $logo = (string)setting('site_logo', '');
    $h = '<!doctype html><html lang="ar" dir="rtl"><body style="margin:0;background:#f4f4f5;font-family:Tahoma,Arial,sans-serif">'
        . '<div dir="rtl" style="max-width:600px;margin:auto;background:#fff;padding:24px;text-align:right;color:#18181b">'
        . ($logo !== '' ? '<img src="' . e(abs_url(upload_url($logo))) . '" alt="' . e((string)setting('site_name')) . '" style="max-height:60px">' : '<h1>' . e((string)setting('site_name')) . '</h1>');
    foreach ($items as $n) {
        $link = e(abs_url(news_url($n)));
        $img = (string)($n['cover_thumb'] ?: $n['cover_path']);
        $h .= '<div style="border-top:1px solid #e4e4e7;padding:16px 0">'
            . ($img !== '' ? '<a href="' . $link . '"><img src="' . e(abs_url(upload_url($img))) . '" alt="" width="552" style="width:100%;height:auto;border-radius:8px"></a>' : '')
            . '<h2 style="font-size:19px;margin:10px 0"><a href="' . $link . '" style="color:#18181b;text-decoration:none">' . e($n['title']) . '</a></h2>'
            . '<p style="line-height:1.8;margin:0">' . e((string)($n['summary'] ?: str_limit(plain_text((string)$n['body']), 160))) . '</p></div>';
    }
    return $h . '<p style="font-size:12px;color:#71717a"><a href="' . e(newsletter_link('unsub', (string)$sub['token'])) . '">إلغاء الاشتراك</a></p></div></body></html>';
}

function newsletter_cron_key(): string
{
    $k = (string)setting('newsletter_cron_key', '');
    if ($k === '') {
        $k = bin2hex(random_bytes(24));
        set_setting('newsletter_cron_key', $k);
    }
    return $k;
}

function newsletter_remaining(): int
{
    $cid = (int)setting('newsletter_campaign', '0');
    return $cid ? (int)db_val("SELECT COUNT(*) FROM subscribers WHERE status = 'active' AND last_campaign <> ?", [$cid]) : 0;
}

/** يرسل دفعة واحدة من الحملة الحالية. يعيد [مرسل، فشل، متبقٍّ]. */
function newsletter_send_batch(): array
{
    $cid = (int)setting('newsletter_campaign', '0');
    if (!$cid || trusted_origin() === null) {
        return [0, 0, 0];
    }
    // قفل يمنع إرسال Cron والضغط اليدوي في اللحظة نفسها (رسائل مكررة)
    $lock = @fopen(APP_ROOT . '/cache/newsletter.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return [0, 0, newsletter_remaining()];
    }
    $limit = max(5, min(100, (int)setting('newsletter_batch', '40')));
    $rows = db_all("SELECT * FROM subscribers WHERE status = 'active' AND last_campaign <> ? ORDER BY id ASC LIMIT " . $limit, [$cid]);
    $sent = $fail = 0;
    $subject = (string)setting('newsletter_subject', '') ?: ('أهم أخبار ' . setting('site_name'));
    foreach ($rows as $r) {
        // نعلّم المشترك أولاً حتى لا تتكرر الرسالة له إن انقطع الطلب
        db_update('subscribers', ['last_campaign' => $cid], 'id = ?', [(int)$r['id']]);
        if (send_site_email((string)$r['email'], $subject, newsletter_body($r), newsletter_html($r), ['List-Unsubscribe: <' . newsletter_link('unsub', (string)$r['token']) . '>'])) {
            $sent++;
        } else {
            $fail++;
        }
    }
    fclose($lock);
    return [$sent, $fail, newsletter_remaining()];
}
