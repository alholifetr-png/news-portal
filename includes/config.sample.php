<?php
declare(strict_types=1);

/**
 * نموذج ملف الإعدادات.
 * المثبّت (install/) ينشئ includes/config.php تلقائياً.
 * للتركيب اليدوي: انسخ هذا الملف باسم config.php وعدّل القيم.
 */
return [
    'db' => [
        'driver' => 'mysql',          // mysql أو sqlite
        'host'   => 'localhost',
        'port'   => 3306,
        'name'   => 'database_name',
        'user'   => 'database_user',
        'pass'   => 'database_password',
        // عند استخدام sqlite: 'driver' => 'sqlite', 'sqlite_path' => __DIR__ . '/../database/site.sqlite'
    ],
    'timezone'    => 'Asia/Riyadh',
    'pretty_urls' => false,
    'debug'       => false,
];
