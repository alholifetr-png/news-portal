# مرجع الخطافات (Hooks API — الإصدار 1)

**ضمان التوافق:** الخطافات الواردة هنا لا تُحذف ولا يتغيّر ترتيب معاملاتها ما دام `APP_API_VERSION` كما هو. قد تُضاف خطافات ومعاملات جديدة في نهاية القائمة فقط. أي تغيير يكسر التوافق يرفع `APP_API_VERSION`، وتُعطَّل الإضافات القديمة مع تنبيه واضح بدل أن تعطّل الموقع.

```php
add_action('اسم_الخطاف', function ($arg1, $arg2) { /* نفّذ شيئاً أو اطبع HTML */ }, 10 /*الأولوية*/, 2 /*عدد المعاملات*/);
add_filter('اسم_الخطاف', function ($value, $arg1) { return $value; /* عدّل وأعد القيمة */ }, 10, 2);
```
الأولوية الأصغر تُنفَّذ أولاً (الافتراضي 10). أي استثناء داخل خطافك يُسجَّل ويُتجاوَز ولا يوقف الصفحة.

## الإجراءات (Actions)
| الخطاف | المعاملات | متى يُنفَّذ |
|---|---|---|
| `plugins_loaded` | — | بعد تحميل كل الإضافات |
| `init` | — | بعد `plugins_loaded` في كل طلب |
| `core_updated` | `$old, $new` | أول طلب بعد تحديث النظام (رحّل بياناتك هنا) |
| `before_update` | `$newVersion, $oldVersion` | قبل نسخ ملفات التحديث |
| `plugin_enabled` / `plugin_disabled` | `$slug` | عند التفعيل/التعطيل من اللوحة |
| `front_head` | — | داخل `<head>` بعد كل الأنماط (اطبع `<meta>`/`<style>`/تتبّع) |
| `front_body_open` | — | أول `<body>` |
| `front_topbar` | — | داخل الشريط العلوي |
| `front_after_header` | — | بعد الهيدر/الشريط العاجل وقبل `<main>` |
| `front_main_top` / `front_main_bottom` | — | بداية/نهاية `<main>` |
| `front_footer_links` | — | داخل قائمة «الوسائط» (اطبع `<li><a>`) |
| `front_footer_columns` | — | عمود جديد في ذيل الموقع |
| `front_footer_bottom` | — | قبل إغلاق الذيل |
| `front_footer` | — | قبل `</body>` (سكربتات) |
| `home_top` / `home_bottom` | — | بداية/نهاية الصفحة الرئيسية |
| `home_after_hero` | `$heroNews` | بعد قسم الأخبار المميزة |
| `home_main_top` / `home_after_latest` / `home_main_bottom` | — | أعلى عمود الأخبار / بعد «آخر الأخبار» / أسفل عمود الأخبار (*جديد 1.4.0*) |
| `home_sidebar_top` / `home_sidebar_bottom` | — | أعلى/أسفل الشريط الجانبي للرئيسية (*جديد 1.4.0*) |
| `home_after_layout` / `home_after_photos` | — | بعد الأخبار+الشريط الجانبي / بعد مكتبة الصور (*جديد 1.4.0*) |
| `plugin_installed` | `$slug, $version, $oldVersion\|null` | بعد رفع إضافة أو استبدالها من اللوحة (*جديد*) |
| `plugin_removed` | `$slug` | بعد حذف ملفات إضافة من اللوحة (*جديد*) |
| `plugin_uninstall` / `plugin_uninstall:<slug>` | `$slug` | قبل الحذف الكامل لإضافة **مفعّلة**، لتنظّف أي بيانات خاصة بها (*جديد*) |
| `plugin_uninstalled` | `$slug` | بعد اكتمال الحذف الكامل (*جديد*) |
| `article_before_body` / `article_after_body` / `article_after` | `$n` | حول نص الخبر |
| `article_sidebar_top` | `$n` | أعلى الشريط الجانبي للخبر |
| `article_viewed` | `$id` | عند احتساب مشاهدة جديدة |
| `panel_head` / `panel_footer` | — | رأس/ذيل صفحات اللوحة |
| `panel_notices` | — | تحت رسائل التنبيه في اللوحة |
| `dashboard_stats` | `$user` | بطاقات إحصاء إضافية (`stat_card()`) |
| `dashboard_widgets` | `$user` | ودجت أسفل لوحة المعلومات |
| `news_edit_main` | `$news\|null` | أسفل محرر الخبر |
| `news_edit_sidebar` | `$news\|null` | الشريط الجانبي لمحرر الخبر (الحقول داخل النموذج وتُرسَل معه) |
| `news_saved` | `$newsId, $data, $oldNews\|null, $act` | بعد حفظ خبر (`$act`: save/submit/publish) |
| `user_login` | `$userId` | بعد دخول ناجح |
| `member_registered` | `$userId` | بعد إنشاء حساب عضو (*جديد 1.5.0*) |
| `comment_created` | `$id, $type, $entityId, $status` | بعد إضافة تعليق/رد؛ `$type`: news/media/video (*جديد 1.5.0*) |
| `comment_status_changed` | `$id, $old, $new` | عند قبول/رفض تعليق (*جديد 1.5.0*) |
| `comment_deleted` | `$id` | بعد حذف تعليق (*جديد 1.5.0*) |
| `activity` | `$action, $entity, $id, $details` | **كل** أحداث سجل النشاط |
| `activity.<action>` | `$entity, $id, $details` | حدث بعينه، مثل `activity.news.publish`, `activity.news.delete`, `activity.user.create`, `activity.media.upload` |
| `db_inserted` | `$table, $id, $data` | بعد أي `db_insert` (احذر من الحلقات إن أدخلتَ داخله) |
| `db_updated` | `$table, $data, $where, $params` | بعد أي `db_update` |
| `db_deleted` | `$table, $where, $params` | بعد أي `db_delete` |

## المرشِّحات (Filters)
| الخطاف | القيمة / المعاملات | الأثر |
|---|---|---|
| `page_title` | `$title, $rawTitle` | عنوان `<title>` |
| `meta_description` | `$desc` | وصف الصفحة |
| `article_data` | `$n, $preview` | بيانات الخبر قبل العرض |
| `article_body` | `$html, $n` | نص الخبر |
| `article_jsonld` | `$ld, $n` | بيانات Schema.org |
| `news_url` | `$url, $n` | رابط الخبر |
| `nav_categories` | `$cats` | تصنيفات القائمة |
| `social_links` | `$links` | روابط التواصل |
| `front_nav_items` | `$items` | عناصر إضافية للقائمة: `['key','label','url','icon']` |
| `public_news_where` | `[$where, $params], $opts` | شرط استعلام الأخبار العامة (معاملات `?` فقط!) |
| `public_news_result` | `$rows, $opts` | نتيجة الاستعلام |
| `html_news_card` / `html_news_overlay` | `$html, $n, $class` | شكل بطاقة الخبر |
| `html_news_row` | `$html, $n, $rank` | صف الخبر |
| `html_video_card` | `$html, $v` | بطاقة الفيديو |
| `html_ad_slot` | `$html, $key, $class` | مكان الإعلان |
| `html_author_card` | `$html, $n` | صندوق الكاتب |
| `can` | `$ok, $perm, $row, $user` | الصلاحيات (أضف صلاحيات باسمك) |
| `activity_labels` | `$map` | أسماء أحداث سجل النشاط |
| `panel_menu` | `$menu, $role` | القائمة الجانبية: `[ملف, مفتاح, عنوان, أيقونة, شارة, مجموعة]` |
| `news_validate` | `$errors, $form, $news` | أضف رسائل خطأ لمنع الحفظ |
| `news_save_data` | `$data, $news` | عدّل بيانات الخبر قبل حفظها |
| `ext_zones` | `$zones` | أضف/عدّل مواضع الودجتات (مفتاح الموضع = اسم الخطاف؛ حقول: label, hint, area, container, widget) |
| `comment_initial_status` | `$status, $user` | غيّر حالة التعليق الجديد (approved/pending) (*جديد 1.5.0*) |
| `members_register_blocker` | `$msg\|null` | أعِد نصاً لإيقاف التسجيل مؤقتاً (*جديد 1.5.0*) |
| `html_share_buttons` | `$html, $url, $text` | عدّل أزرار المشاركة (أخبار/صور/فيديو) (*جديد 1.5.0*) |

## دوال مساعدة للإضافات
| الدالة | الغرض |
|---|---|
| `plugin_option($slug,$key,$def)` / `plugin_option_set($slug,$key,$val)` | إعدادات الإضافة (جدول settings بمفتاح `plg.<slug>.<key>`) |
| `plugin_migrate($slug, [1=>fn(PDO,bool $sqlite), ...])` | جداول الإضافة: تُنفَّذ مرة لكل رقم |
| `plugin_table($slug,$name)` | اسم جدول بالبادئة `plg_` |
| `register_front_page($slug, $render, $opts)` | صفحة عامة `ext.php?p=slug` (`title`, `nav`, `nav_label`, `meta_desc`) |
| `register_panel_page($slug, $render, $opts)` | صفحة في اللوحة (`title`, `menu`, `label`, `icon`, `roles`, `panel`: admin/staff/both) |
| `ext_settings_form($slug, $fields, $title)` | نموذج إعدادات جاهز مع CSRF والحفظ |
| `enqueue_style/enqueue_script($handle,$url,$scope)` | تحميل CSS/JS (`front`/`panel`/`all`) |
| `plugin_asset_url($slug,$rel)` / `custom_asset_url($rel)` | روابط الأصول |
| `ext_front_url($slug)` / `ext_panel_url($slug)` | روابط صفحاتك |
| `register_widget($id, $render, $opts)` | ودجت يختار المدير موضعه من اللوحة (انظر أدناه) |

## الودجتات ومواضع الصفحة الرئيسية
بدل أن تربط إضافتك بخطاف واحد ثابت، سجّل **ودجتاً** ودع المدير يختار مكانه وترتيبه من **الإضافات ← مواضع الإضافات في الصفحة الرئيسية**:
```php
register_widget('promo-box', function (string $zone, array $ctx) {
    echo '<div class="my-box">…</div>';          // أو: return '<div>…</div>';
}, [
    'title'         => 'صندوق ترويجي',          // الاسم الظاهر في اللوحة
    'description'   => 'يظهر أين شئت',
    'default_zone'  => 'home_after_hero',        // اختياري: موضع قبل أن يختار المدير (وإلا يبقى مخفياً حتى يُحدَّد)
    'default_order' => 10,
]);
```
المواضع المتاحة: `home_top`, `home_after_hero`, `home_main_top`, `home_after_latest`, `home_main_bottom`, `home_sidebar_top`, `home_sidebar_bottom`, `home_after_layout`, `home_after_photos`, `home_bottom`. في مواضع الشريط الجانبي يُضاف للودجت الصنف `.widget` تلقائياً، وفي المواضع العريضة يُغلَّف بـ `.container`. للمدير: افتح الرئيسية بإضافة `?ext_zones=1` لرؤية حدود كل موضع واسمه. أي خطأ داخل ودجت يُعزل ويُسجَّل ولا يكسر الصفحة. اختيار المدير محفوظ في قاعدة البيانات (`ext_widget_placement`) فيبقى بعد تحديث النظام أو الإضافة، وحتى لو عُطِّلت الإضافة مؤقتاً. يمكنك إضافة مواضع لقوالبك بمرشِّح `ext_zones` ثم استدعاء `ext_zone('اسم_الموضع')` في القالب.
