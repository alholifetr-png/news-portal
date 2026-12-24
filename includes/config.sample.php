<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/config.sample.php
 *  Description : نموذج ملف الإعدادات config.php
 *  Version     : 1.8.2 (Hooks API 1)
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

    // خلف بروكسي عكسي موثوق فقط (مثل Cloudflare): مدى عناوينه بصيغة CIDR (أو IP مفرد)،
    // ليُقرأ IP الزائر الحقيقي من CF-Connecting-IP/X-Forwarded-For بدل عنوان البروكسي
    // نفسه لكل الزوار. اتركها فارغة إن لم يكن الموقع خلف بروكسي (الوضع الافتراضي والأكثر أماناً).
    // قائمة Cloudflare الرسمية (تُحدَّث من وقت لآخر): https://www.cloudflare.com/ips/
    // 'trusted_proxies' => ['173.245.48.0/20', '103.21.244.0/22', '2400:cb00::/32'],
];
