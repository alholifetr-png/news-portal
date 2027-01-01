<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/cron_newsletter.php
 *  Description : إرسال دفعات النشرة عبر Cron
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
if (!newsletter_enabled() || !hash_equals(newsletter_cron_key(), get_str('key'))) {
    http_response_code(403);
    exit('Forbidden');
}
@set_time_limit(240);
[$sent, $fail, $left] = newsletter_send_batch();
echo "sent={$sent} failed={$fail} remaining={$left}\n";
