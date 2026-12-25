<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/credit_guard.php
 *  Description : حارس شريط اعتماد المطوّر: يضمن ظهوره في كل صفحة عامة
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/**
 * الشكل الرسمي لشريط اعتماد المطوّر. هذه الدالة هي المصدر الوحيد المعتمد لإنشائه؛
 * includes/partials/front_footer.php يستدعيها بدل كتابة الوسم يدوياً حتى لا يبقى
 * نص HTML جاهز للحذف بضغطة واحدة داخل القالب.
 */
function credit_badge_html(): string
{
    return '<span class="footer-credit">التصميم والتطوير الرقمي بواسطة <a href="https://alrase.site" target="_blank" rel="noopener noreferrer" dir="ltr">alrase.site</a></span>';
}

/**
 * يبدأ تخزين مؤقّت (Output Buffering) على مستوى الطلب بالكامل، ويتحقق عند إغلاقه
 * (نهاية تنفيذ الصفحة) من وجود شريط الاعتماد فعلياً داخل HTML النهائي المُرسَل للمتصفح.
 *
 * الفكرة: التحقق يتم على المُخرَج النهائي نفسه وليس على محتوى front_footer.php، لذا فإن
 * حذف الوسم من القالب، أو تعديل front_footer.php، أو حتى حذف الملف بالكامل، كلها لا تمنع
 * ظهور الشريط — يُعاد حقنه تلقائياً قبل </body> إن كان غائباً. لا يُطبَّق على لوحة التحكم
 * (PANEL) ولا على استجابات ليست صفحة HTML كاملة (JSON/XML/ملفات...)، فهذه لا تحتوي </body>
 * أصلاً أو لا يراد المساس بها.
 */
function credit_guard_start(): void
{
    if (PHP_SAPI === 'cli' || defined('APP_INSTALLING') || defined('PANEL')) {
        return;
    }
    ob_start(static function (string $html): string {
        if (stripos($html, '</body>') === false || str_contains($html, credit_badge_html())) {
            return $html; // ليست صفحة HTML كاملة، أو الشريط موجود فعلاً بشكله الصحيح
        }
        $pos = strripos($html, '</body>');
        return substr($html, 0, $pos) . credit_badge_html() . "\n" . substr($html, $pos);
    });
}
