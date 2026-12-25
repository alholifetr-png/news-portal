<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : tools/headers.map.php
 *  Description : أوصاف الملفات المستعملة في الترويسات التعريفية
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);

/**
 * وصف كل ملف يُوضع في ترويسته التعريفية (يستعمله: php tools/release.php stamp).
 * مفتاح غير موجود هنا ⇒ يرفض الأمر stamp ويطلب إضافة وصف له (حتى لا يبقى ملف بلا ترويسة).
 */
return [
    // الجذر
    'index.php'        => 'الصفحة الرئيسية للموقع',
    'article.php'      => 'صفحة الخبر',
    'category.php'     => 'صفحة التصنيف',
    'tag.php'          => 'صفحة الوسم',
    'author.php'       => 'صفحة الكاتب',
    'search.php'       => 'صفحة البحث',
    'subscribe.php'    => 'الاشتراك في النشرة البريدية وتأكيده وإلغاؤه',
    'saved.php'        => 'الأخبار المحفوظة للقراءة لاحقاً (من متصفح الزائر)',
    'gallery.php'      => 'معرض الصور وألبوماته',
    'videos.php'       => 'مكتبة الفيديو وألبوماتها',
    'video.php'        => 'صفحة الفيديو',
    'photo.php'        => 'صفحة الصورة: عرض ومشاركة وتعليقات',
    'register.php'     => 'إنشاء حساب عضو بالبريد الإلكتروني',
    'verify.php'       => 'تأكيد البريد الإلكتروني للأعضاء وإعادة إرسال الرابط',
    'account.php'      => 'حساب العضو: بياناته وكلمة المرور وتعليقاته',
    'google.php'       => 'بدء وإكمال تسجيل الدخول بحساب جوجل',
    'comment.php'      => 'استقبال التعليقات والردود وحذفها (POST + CSRF)',
    'ext.php'          => 'صفحات الموقع التي تسجّلها الإضافات',
    'login.php'        => 'تسجيل الدخول (الفريق والأعضاء)',
    'logout.php'       => 'تسجيل الخروج (POST + CSRF)',
    'forgot.php'       => 'طلب استعادة كلمة المرور',
    'reset.php'        => 'تعيين كلمة مرور جديدة',
    'rss.php'          => 'خلاصة RSS',
    'sitemap.php'      => 'خريطة الموقع XML',
    'robots.php'       => 'robots.txt الديناميكي',
    'manifest.php'     => 'ملف PWA manifest',
    'sw.js'            => 'Service Worker (تخزين مؤقت للأصول)',
    '.htaccess'        => 'قواعد الاستضافة: روابط جميلة وحماية الملفات الحساسة',
    '.htaccess.dist'   => 'نسخة قواعد الاستضافة الحديثة (للمقارنة مع .htaccess)',

    // لوحات التحكم (نقاط الدخول)
    'admin/index.php'        => 'لوحة المدير: لوحة المعلومات',
    'admin/news.php'         => 'لوحة المدير: قائمة الأخبار',
    'admin/news_edit.php'    => 'لوحة المدير: محرر الخبر',
    'admin/media.php'        => 'لوحة المدير: مكتبة الصور',
    'admin/albums.php'       => 'لوحة المدير: ألبومات الصور',
    'admin/videos.php'       => 'لوحة المدير: مكتبة الفيديو',
    'admin/video_albums.php' => 'لوحة المدير: ألبومات الفيديو',
    'admin/categories.php'   => 'لوحة المدير: التصنيفات',
    'admin/users.php'        => 'لوحة المدير: المستخدمون',
    'admin/comments.php'     => 'لوحة المدير: إشراف التعليقات',
    'staff/comments.php'     => 'لوحة الفريق: إشراف التعليقات',
    'admin/activity.php'     => 'لوحة المدير: سجل النشاط',
    'admin/updates.php'      => 'لوحة المدير: التحديثات والنسخ الاحتياطي',
    'admin/subscribers.php' => 'لوحة المدير: مشتركو النشرة البريدية',
    'admin/settings.php'     => 'لوحة المدير: إعدادات الموقع',
    'admin/profile.php'      => 'لوحة المدير: الملف الشخصي',
    'admin/plugins.php'      => 'لوحة المدير: الإضافات (رفع وتفعيل ومواضع)',
    'admin/ext.php'          => 'لوحة المدير: صفحات الإضافات',
    'staff/index.php'        => 'لوحة الفريق: لوحة المعلومات',
    'staff/news.php'         => 'لوحة الفريق: الأخبار',
    'staff/news_edit.php'    => 'لوحة الفريق: محرر الخبر',
    'staff/media.php'        => 'لوحة الفريق: مكتبة الصور',
    'staff/albums.php'       => 'لوحة الفريق: ألبومات الصور',
    'staff/videos.php'       => 'لوحة الفريق: مكتبة الفيديو',
    'staff/video_albums.php' => 'لوحة الفريق: ألبومات الفيديو',
    'staff/profile.php'      => 'لوحة الفريق: الملف الشخصي',
    'staff/ext.php'          => 'لوحة الفريق: صفحات الإضافات',

    // الواجهات البرمجية
    'api/upload.php' => 'API رفع الصور والملفات',
    'api/breaking.php' => 'API تنبيه الأخبار العاجلة (آخر خبر عاجل منشور)',
    'api/ai.php'     => 'API الذكاء الاصطناعي (تلخيص وترجمة الأخبار)',
    'api/media.php'  => 'API مكتبة الوسائط',
    'api/cron_backup.php' => 'نسخة احتياطية تلقائية إلى Cloudflare R2 عبر الكرون (CLI أو رابط بمفتاح سري)',

    // النواة
    'includes/bootstrap.php'       => 'الإقلاع: تحميل النواة والإعدادات والجلسة والإضافات',
    'includes/version.php'         => 'هوية النظام ورقم الإصدار وإعدادات التحديث',
    'includes/config.sample.php'   => 'نموذج ملف الإعدادات config.php',
    'includes/helpers.php'         => 'دوال مساعدة عامة (روابط، تواريخ، تنسيق)',
    'includes/hooks.php'           => 'نظام الخطافات (Actions/Filters) للإضافات',
    'includes/credit_guard.php'    => 'حارس شريط اعتماد المطوّر: يضمن ظهوره في كل صفحة عامة',
    'includes/extend.php'          => 'طبقة الامتدادات: custom/ والإضافات وصفحاتها وأصولها',
    'includes/widgets.php'         => 'مواضع الإضافات (Zones) والودجتات في الصفحة الرئيسية',
    'includes/plugin_manager.php'  => 'رفع الإضافات من اللوحة واستبدالها وحذفها',
    'includes/db.php'              => 'قاعدة البيانات (MySQL/SQLite) والإعدادات',
    'includes/upgrade.php'         => 'ترقية هيكل قاعدة البيانات تلقائياً',
    'includes/auth.php'            => 'الجلسات والمصادقة والصلاحيات وCSRF وسجل النشاط',
    'includes/sanitize.php'        => 'تنقية HTML بقائمة بيضاء',
    'includes/upload.php'          => 'رفع الصور والفيديو ومعالجتها',
    'includes/r2.php'              => 'ربط اختياري مع Cloudflare R2 (رفع الصور والفيديو والنسخ الاحتياطي) عبر واجهة S3 وتوقيع SigV4',
    'includes/repo.php'            => 'استعلامات الأخبار والتصنيفات والوسائط',
    'includes/view.php'            => 'مكوّنات العرض (بطاقات الأخبار، الإعلانات…)',
    'includes/panel.php'           => 'هيكل لوحات التحكم والقائمة الجانبية',
    'includes/mail.php'            => 'إرسال البريد (SMTP/mail)',
    'includes/members.php'         => 'الأعضاء: التسجيل بالبريد، تأكيد البريد، قالب صفحات الحساب',
    'includes/google.php'          => 'تسجيل الدخول/التسجيل بحساب جوجل (OAuth 2.0)',
    'includes/comments.php'        => 'التعليقات والردود على الأخبار والصور والفيديو + الموافقة',
    'includes/newsletter.php'      => 'النشرة البريدية: الاشتراك المزدوج والإلغاء والإرسال على دفعات',
    'includes/pages/subscribers.php' => 'صفحة مشتركي النشرة البريدية وإرسال الحملات',
    'assets/js/lightbox.js' => 'عارض صور متن الخبر (Lightbox) مع التنقل والسحب',
    'assets/js/livesearch.js' => 'البحث الفوري في الهيدر (Live Search) مع التنقل بالأسهم',
    'api/search.php' => 'API البحث الفوري (نتائج مختصرة للأخبار المنشورة)',
    'includes/home.php' => 'الصفحة الرئيسية: قوالب الأقسام والمخصّص، تبويبات الشريط الجانبي، الكتّاب والآراء',
    'assets/js/alerts.js' => 'تنبيه الأخبار العاجلة أثناء تصفح الموقع',
    'includes/ai.php'              => 'الذكاء الاصطناعي: تلخيص وترجمة الأخبار عبر Claude',
    'includes/cache.php'           => 'التخزين المؤقت',
    'includes/icons.php'           => 'مكتبة الأيقونات SVG',
    'includes/demo.php'            => 'المحتوى التجريبي',
    'includes/updater.php'         => 'التحديث عبر GitHub + التوقيع الرقمي + النسخ الاحتياطي وحماية التخصيصات',
    'includes/.htaccess'           => 'منع الوصول المباشر عبر المتصفح',
    'tools/.htaccess'             => 'منع الوصول المباشر عبر المتصفح لأدوات الإصدار',
    'includes/partials/front_header.php' => 'قالب رأس الموقع',
    'includes/partials/front_footer.php' => 'قالب ذيل الموقع',
    'includes/partials/theme_boot.php'   => 'تهيئة الوضع الليلي قبل الرسم',

    // صفحات اللوحة (المنطق)
    'includes/pages/index.php'        => 'صفحة لوحة المعلومات',
    'includes/pages/news.php'         => 'صفحة قائمة الأخبار',
    'includes/pages/news_edit.php'    => 'صفحة محرر الخبر',
    'includes/pages/media.php'        => 'صفحة مكتبة الصور',
    'includes/pages/albums.php'       => 'صفحة ألبومات الصور',
    'includes/pages/videos.php'       => 'صفحة مكتبة الفيديو',
    'includes/pages/video_albums.php' => 'صفحة ألبومات الفيديو',
    'includes/pages/categories.php'   => 'صفحة التصنيفات',
    'includes/pages/users.php'        => 'صفحة المستخدمين',
    'includes/pages/comments.php'     => 'صفحة إشراف التعليقات (قبول/رفض/حذف) للمدير والمحرر',
    'includes/pages/activity.php'     => 'صفحة سجل النشاط',
    'includes/pages/updates.php'      => 'صفحة التحديثات والنسخ الاحتياطي وحماية التخصيصات',
    'includes/pages/settings.php'     => 'صفحة إعدادات الموقع',
    'includes/pages/profile.php'      => 'صفحة الملف الشخصي',
    'includes/pages/plugins.php'      => 'صفحة الإضافات: رفع/تفعيل/حذف وتحديد المواضع',
    'includes/pages/ext.php'          => 'صفحات اللوحة التي تسجّلها الإضافات',

    // الأصول
    'assets/css/site.css'   => 'أنماط الموقع العام',
    'assets/css/extras.css' => 'أنماط إضافية للموقع (التواصل، مواضع الإضافات)',
    'assets/css/comments.css' => 'تنسيق التعليقات والمحرر وصفحة الصورة وحساب العضو',
    'assets/css/panel.css'  => 'أنماط لوحات التحكم',
    'assets/css/login.css'  => 'أنماط صفحات الدخول',
    'assets/js/site.js'     => 'سكربت الموقع العام',
    'assets/js/enhance.js'  => 'تحسينات القارئ: متابعة القراءة، مشاركة الاقتباس، السجل، اختصارات لوحة المفاتيح',
    'assets/css/enhance.css' => 'تنسيق تحسينات القارئ',
    'assets/css/reader.css' => 'تنسيق القارئ الصوتي للأخبار',
    'assets/js/ai.js'     => 'أزرار التلخيص والترجمة بالذكاء الاصطناعي (القارئ والمحرر)',
    'assets/js/reader.js' => 'القارئ الصوتي للأخبار (Web Speech API)',
    'assets/js/comments.js' => 'محرر ردود الأعضاء + الرد المتداخل',
    'assets/js/panel.js'    => 'سكربت لوحات التحكم',

    // قاعدة البيانات والتنصيب
    'database/schema.sql'            => 'هيكل قاعدة بيانات MySQL/MariaDB',
    'database/.htaccess'             => 'منع الوصول المباشر لمجلد قاعدة البيانات',
    'install/index.php'              => 'المثبّت التلقائي (احذفه بعد التنصيب)',
    'install/schema_sqlite.sql'      => 'هيكل قاعدة بيانات SQLite',
    'install/.htaccess'              => 'حماية مجلد التنصيب',

    // مجلدات النظام
    'cache/.htaccess'          => 'منع الوصول المباشر للتخزين المؤقت',
    'cache/backups/.htaccess'  => 'منع الوصول المباشر للنسخ الاحتياطية',
    'uploads/.htaccess'        => 'منع تنفيذ PHP داخل الرفوعات',
    'custom/.htaccess'         => 'منع تنفيذ/تحميل PHP داخل custom/ مباشرة',

    // أدوات المطوّر
    'tools/release.php' => 'أداة الإصدار: build / sign / keygen / stamp / check',
    'tools/headers.map.php' => 'أوصاف الملفات المستعملة في الترويسات التعريفية',

    // ملفات أُضيفت بلا وصف
    'api/news_feed.php' => 'تغذية الأخبار للتحميل التدريجي',
    'api/panel_notifications.php' => 'إشعارات لوحة التحكم',
    'api/panel_search.php' => 'البحث السريع في لوحة التحكم',
    'includes/notifications.php' => 'دوال الإشعارات',
    'includes/rate_limit.php' => 'تحديد معدل الطلبات',
    'includes/totp.php' => 'المصادقة الثنائية TOTP (تطبيق المصادقة)',
    'includes/pages/settings/ads.php' => 'إعدادات: الإعلانات',
    'includes/pages/settings/ai.php' => 'إعدادات: الذكاء الاصطناعي',
    'includes/pages/settings/alerts.php' => 'إعدادات: التنبيهات',
    'includes/pages/settings/appearance.php' => 'إعدادات: المظهر',
    'includes/pages/settings/general.php' => 'إعدادات: العامة',
    'includes/pages/settings/home.php' => 'إعدادات: الصفحة الرئيسية',
    'includes/pages/settings/maintenance.php' => 'إعدادات: الصيانة',
    'includes/pages/settings/members.php' => 'إعدادات: الأعضاء',
    'includes/pages/settings/newsletter.php' => 'إعدادات: النشرة البريدية',
    'includes/pages/settings/social.php' => 'إعدادات: التواصل الاجتماعي',
    'includes/pages/settings/storage.php' => 'إعدادات: التخزين',
];
