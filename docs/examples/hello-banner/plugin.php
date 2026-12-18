<?php
/**
 * Plugin Name: شريط ترحيب (مثال)
 * Description: يعرض رسالة قابلة للتعديل أعلى كل خبر، ويضيف رابطاً في الذيل وصفحة «من نحن» وصفحة إعدادات في اللوحة.
 * Version: 1.0.0
 * Author: فريق التطوير
 * Requires API: 1
 *
 * للتجربة: انسخ هذا المجلد إلى custom/plugins/hello-banner/ ثم فعّله من «الإضافات».
 */
defined('APP_ROOT') or exit;

const HB_SLUG = 'hello-banner';

/* 1) أنماط الإضافة (تُحمَّل من مجلد الإضافة نفسه) */
enqueue_style('hello-banner', plugin_asset_url(HB_SLUG, 'banner.css'));

/* 2) تعديل محتوى المقال: لا نلمس article.php إطلاقاً */
add_action('article_before_body', function (array $n) {
    $msg = trim((string)plugin_option(HB_SLUG, 'message', 'شكراً لقراءتك!'));
    if ($msg !== '' && plugin_option(HB_SLUG, 'enabled', '1') === '1') {
        echo '<div class="hb-banner">' . e($msg) . '</div>';
    }
});

/* 2.5) ودجت يختار المدير مكانه في الصفحة الرئيسية من: الإضافات ← مواضع الإضافات */
register_widget('hello-banner-box', function (string $zone, array $ctx) {
    $msg = trim((string)plugin_option(HB_SLUG, 'message', 'شكراً لقراءتك!'));
    if ($msg !== '' && plugin_option(HB_SLUG, 'enabled', '1') === '1') {
        echo '<div class="hb-banner">' . e($msg) . '</div>';
    }
}, ['title' => 'شريط الترحيب', 'description' => 'يعرض رسالة الشريط في الصفحة الرئيسية', 'default_zone' => 'home_after_hero']);

/* 3) رابط جديد في ذيل الموقع وفي القائمة الرئيسية */
add_action('front_footer_links', function () {
    echo '<li><a href="' . e(ext_front_url('about-us')) . '">من نحن</a></li>';
});

/* 4) صفحة عامة جديدة على ext.php?p=about-us */
register_front_page('about-us', function () {
    echo '<h1>من نحن</h1><p>' . e((string)plugin_option(HB_SLUG, 'about', 'نبذة عن الموقع.')) . '</p>';
}, ['title' => 'من نحن', 'nav' => true, 'nav_label' => 'من نحن']);

/* 5) صفحة إعدادات في لوحة المدير (تظهر في القائمة الجانبية) */
register_panel_page('hello-banner', function () {
    echo ext_settings_form(HB_SLUG, [
        'enabled' => ['label' => 'تفعيل الشريط', 'type' => 'checkbox', 'default' => '1'],
        'message' => ['label' => 'نص الشريط', 'type' => 'text', 'default' => 'شكراً لقراءتك!'],
        'about'   => ['label' => 'نص صفحة من نحن', 'type' => 'textarea'],
    ], 'إعدادات شريط الترحيب');
}, ['title' => 'شريط الترحيب', 'label' => 'شريط الترحيب', 'menu' => true, 'icon' => 'star', 'roles' => ['admin'], 'panel' => 'admin']);
