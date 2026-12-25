<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/settings/maintenance.php
 *  Description : إعدادات: الصيانة
 *  Version     : 2.0.7 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) { http_response_code(404); exit; }
?>
<section class="panel-card" data-stab="maintenance"<?= $stHide('maintenance') ?>>
  <div class="card-head"><h3>الصيانة والنسخ الاحتياطي واختبار الخدمات</h3></div>
  <p class="hint" style="margin-bottom:14px">روابط خرائط الموقع لمحركات البحث: <code dir="ltr"><?= e(abs_url(url('sitemap.php'))) ?></code> و <code dir="ltr"><?= e(abs_url(url('sitemap.php?type=news'))) ?></code></p>
  <div class="btn-row">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="test_email"><button class="btn btn-gold" type="submit">إرسال رسالة تجريبية لبريدي</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="flush_cache"><button class="btn btn-soft" type="submit">تفريغ الكاش الآن</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="backup_db"><button class="btn btn-ghost" type="submit"><?= icon('download', 17) ?> تنزيل نسخة احتياطية (SQL)</button></form>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="prune_logs"><button class="btn btn-warn" type="submit" data-confirm="حذف سجلات النشاط الأقدم من 90 يوماً؟">تنظيف السجلات القديمة</button></form>
  </div>
</section>

<?php if ($hasDemo): ?>
<section class="panel-card danger-zone" data-stab="maintenance"<?= $stHide('maintenance') ?>>
  <div class="card-head"><h3>المحتوى التجريبي</h3></div>
  <p>أُضيف محتوى تجريبي أثناء التثبيت (أخبار وصور وألبومات). احذفه قبل الإطلاق الفعلي للموقع.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_demo">
    <button class="btn btn-danger" type="submit" data-confirm="سيتم حذف الأخبار والصور والألبومات التجريبية فقط. متابعة؟"><?= icon('trash', 17) ?> حذف المحتوى التجريبي</button></form>
</section>
<?php endif; ?>