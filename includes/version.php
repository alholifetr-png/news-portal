<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/version.php
 *  Description : هوية النظام ورقم الإصدار وإعدادات التحديث والترخيص
 *  Version     : 2.0.9 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/**
 * هوية النظام وإعدادات التحديث والترخيص.
 * يُستبدل هذا الملف مع كل تحديث. لضبط مستودع/مفتاح مختلفين بشكل دائم ضع 'update_repo' و 'update_pubkey' في includes/config.php.
 */
const APP_NAME = 'نيوز بورتال';
const APP_PRODUCT_ID = 'news-portal';

const APP_HOME_URL = 'https://alrase.site';
const APP_VERSION = '2.0.9';

/**
 * واجهة الإضافات (Hooks API).
 */
const APP_API_VERSION = 1;
const APP_API_MIN = 1;

/** مستودع GitHub الذي تُنشر فيه الإصدارات بصيغة owner/repo */
const APP_UPDATE_REPO = 'alholifetr-png/news-portal';

/** المفتاح العام (Ed25519، base64) للتحقق من توقيع حزم التحديث */
const APP_UPDATE_PUBKEY = 'eM4mAh0Hq4ozbDs8ddTkX8FlukWYwDRDNDIIc9QvhLU=';

/** نقطة التحقق المركزية للترخيص والمفتاح العام (Ed25519، base64) لفك رموز التفعيل */
const APP_LICENSE_API = 'https://api.alrase.site/license/verify';
const APP_LICENSE_PUBKEY = 'A9pfTz+xcFpHXW7w+TxsnZ2fG2EuVceY9w1aEZvwcdA=';