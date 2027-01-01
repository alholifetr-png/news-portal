<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/config.sample.php
 *  Description : نموذج ملف الإعدادات config.php
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);

/**
 * نموذج للتنصيب اليدوي: انسخه إلى config.php واملأ البيانات.
 * (الطريقة الموصى بها: افتح /install/ في المتصفح وسيُنشئ config.php تلقائياً.)
 */
return [
    'db' => [
        'driver' => 'mysql',          // أو sqlite (يُخزَّن في database/data.sqlite)
        'host'   => 'localhost',
        'port'   => 3306,
        'name'   => 'DB_NAME',
        'user'   => 'DB_USER',
        'pass'   => 'DB_PASSWORD',
    ],
    'timezone'    => 'Asia/Riyadh',
    'pretty_urls' => false,
    'debug'       => false,

    // كاش Redis اختياري (يتطلب امتداد phpredis). الافتراضي: ملفات داخل cache/
    // 'cache_driver' => 'redis',
    // 'redis_host'   => '127.0.0.1',
    // 'redis_port'   => 6379,
    // 'redis_pass'   => '',
    // 'redis_db'     => 0,
    // 'redis_prefix' => 'np:',

    // للمواقع كثيفة الزيارات: تجميع المشاهدات وكتابتها كل دقيقة تقريباً
    // 'buffer_views' => true,

    // روابط جميلة إضافية (انسخ قواعد .htaccess.dist الجديدة أولاً)
    // 'pretty_urls_extra' => true,

    // تكاملات اختيارية
    // 'turnstile_site' => '', 'turnstile_secret' => '',
    // 'telegram_bot_token' => '', 'telegram_chat_id' => '',
    // 'publish_webhook' => 'https://example.com/hook',

    // خلف بروكسي عكسي موثوق فقط (مثل Cloudflare): مدى عناوينه بصيغة CIDR (أو IP مفرد)،
    // ليُقرأ IP الزائر الحقيقي من CF-Connecting-IP/X-Forwarded-For بدل عنوان البروكسي
    // نفسه لكل الزوار. اتركها فارغة إن لم يكن الموقع خلف بروكسي (الوضع الافتراضي والأكثر أماناً).
    // قائمة Cloudflare الرسمية (تُحدَّث من وقت لآخر): https://www.cloudflare.com/ips/
    // 'trusted_proxies' => ['173.245.48.0/20', '103.21.244.0/22', '2400:cb00::/32'],
];
