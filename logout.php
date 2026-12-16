<?php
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
