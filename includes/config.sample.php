<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/config.sample.php
 *  Description : نموذج ملف الإعدادات config.php
 *  Version     : 1.6.0 (Hooks API 1)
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
];
