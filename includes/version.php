<?php
declare(strict_types=1);

/**
 * هوية النظام وإعدادات التحديث.
 * يحدّث هذا الملف مع كل إصدار؛ لا تعدّله يدوياً إلا لضبط APP_UPDATE_REPO و APP_UPDATE_PUBKEY مرة واحدة.
 */
const APP_NAME = 'نيوز بورتال';
const APP_HOME_URL = 'https://alrase.site';
const APP_VERSION = '1.1.0';

/** مستودع GitHub الذي تُنشر فيه الإصدارات بصيغة owner/repo (يمكن تجاوزه بمفتاح update_repo في config.php). */
const APP_UPDATE_REPO = 'alholifetr-png/news-portal';

/** المفتاح العام (Ed25519، base64) للتحقق من توقيع حزم التحديث. يُولَّد بالأمر: php tools/release.php keygen */
const APP_UPDATE_PUBKEY = 'eM4mAh0Hq4ozbDs8ddTkX8FlukWYwDRDNDIIc9QvhLU=';
