<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : logout.php
 *  Description : تسجيل الخروج (POST + CSRF)
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// تسجيل الخروج يتم عبر POST + رمز CSRF لمنع الخروج القسري من روابط خارجية
$toSite = false;
if (is_post() && csrf_valid()) {
    if ($cu = current_user()) {
        $toSite = !is_staff_role((string)$cu['role']);
        log_activity('logout');
    }
    logout_user();
}
redirect($toSite ? url('') : 'login.php');
