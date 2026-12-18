<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : logout.php
 *  Description : تسجيل الخروج (POST + CSRF)
 *  Version     : 1.4.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// تسجيل الخروج يتم عبر POST + رمز CSRF لمنع الخروج القسري من روابط خارجية
if (is_post() && csrf_valid()) {
    if (current_user()) {
        log_activity('logout');
    }
    logout_user();
}
redirect('login.php');
