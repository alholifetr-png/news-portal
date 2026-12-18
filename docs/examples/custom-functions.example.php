<?php
/**
 * مثال لملف custom/functions.php — أسرع طريقة لتخصيص بسيط دون إنشاء إضافة.
 * انسخه إلى custom/functions.php وعدّل. كل ما فيه يبقى بعد التحديث.
 */
defined('APP_ROOT') or exit;

// 1) كود تتبّع (Google Analytics وغيره) في <head>
add_action('front_head', function () {
    echo "<!-- ضع كود التتبع هنا -->\n";
});

// 2) تغيير عنوان الصفحة
add_filter('page_title', fn($title) => $title . ' ★');

// 3) إلحاق نص في نهاية كل خبر
add_filter('article_body', fn($html, $n) => $html . '<p><em>تابعونا على قنواتنا.</em></p>', 10, 2);

// 4) عند نشر أي خبر: نفّذ شيئاً (إشعار، webhook، ...)
add_action('activity.news.publish', function ($entity, $id, $details) {
    error_log("نُشر الخبر #{$id}: {$details}");
});

// 5) إخفاء تصنيف من القائمة العلوية (مثال: الرقم 5)
add_filter('nav_categories', fn($cats) => array_values(array_filter($cats, fn($c) => (int)$c['id'] !== 5)));

// 6) تغيير شكل بطاقة الخبر بالكامل
// add_filter('html_news_card', fn($html, $n) => '<div>' . e($n['title']) . '</div>', 10, 2);

// 7) منح المحرر صلاحية جديدة اخترعتها
add_filter('can', function ($ok, $perm, $row, $user) {
    if ($perm === 'mysite.export' && $user && in_array($user['role'], ['admin', 'editor'], true)) {
        return true;
    }
    return $ok;
}, 10, 4);
