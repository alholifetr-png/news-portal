<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/version.php
 *  Description : هوية النظام ورقم الإصدار وإعدادات التحديث
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

/**
 * هوية النظام وإعدادات التحديث.
 * يُستبدل هذا الملف مع كل تحديث. لضبط مستودع/مفتاح مختلفين بشكل دائم ضع 'update_repo' و 'update_pubkey' في includes/config.php (يتغلّبان على الثوابت أدناه ولا يمسّهما التحديث).
 */
const APP_NAME = 'نيوز بورتال';

const APP_HOME_URL = 'https://alrase.site';
const APP_VERSION = '1.10.0';

/**
 * واجهة الإضافات (Hooks API). يرتفع الرقم فقط عند تغيير يكسر التوافق (حذف خطاف/تغيير توقيعه).
 * APP_API_MIN = أقدم واجهة ما زال النظام يدعمها؛ إضافة تطلب أقل منها تُعطَّل مع تنبيه.
 */
const APP_API_VERSION = 1;
const APP_API_MIN = 1;

/** مستودع GitHub الذي تُنشر فيه الإصدارات بصيغة owner/repo (يمكن تجاوزه بمفتاح update_repo في config.php). */
const APP_UPDATE_REPO = 'alholifetr-png/news-portal';

/** المفتاح العام (Ed25519، base64) للتحقق من توقيع حزم التحديث. يُولَّد بالأمر: php tools/release.php keygen */
const APP_UPDATE_PUBKEY = 'eM4mAh0Hq4ozbDs8ddTkX8FlukWYwDRDNDIIc9QvhLU=';
