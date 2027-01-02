<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : admin/import_wp.php
 *  Description : صفحة استيراد WordPress
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
define('PANEL', 'admin');
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/wp_import.php';
$user = require_panel('admin');
if (($user['role'] ?? '') !== 'admin') {
    deny();
}

if (panel_post_action() === 'import') {
    $f = $_FILES['wxr'] ?? null;
    if (!$f || (int)$f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        flash('error', 'لم يُرفع الملف. تأكد أن حجمه لا يتجاوز حد الرفع في الخادم: ' . ini_get('upload_max_filesize'));
    } else {
        @set_time_limit(280);
        try {
            $r = wp_import($f['tmp_name'], (int)$user['id'], isset($_POST['publish']));
            flash('success', 'أُضيف ' . $r['added'] . ' مقالاً، وتُخطّي ' . $r['skipped'] . '.');
        } catch (Throwable $e) {
            error_log('wp_import: ' . $e->getMessage());
            flash('error', 'توقف الاستيراد. يمكنك إعادة رفع الملف وسيكمل دون تكرار.');
        }
    }
    redirect('admin/import_wp.php');
}

panel_begin('استيراد من WordPress', 'import_wp');
?>
<section class="panel-card">
  <p>من لوحة WordPress: أدوات ← تصدير ← «المقالات»، ثم ارفع ملف XML هنا. تُنقل العناوين والنصوص والتصنيفات والتواريخ وصور الغلاف (أبقِ الموقع القديم يعمل أثناء الاستيراد، وأعد الرفع لإكمال ما نقص). الصور داخل النص تبقى روابط، ولا تُنقل التعليقات والوسوم والكتّاب.</p>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="import">
    <input class="in" type="file" name="wxr" accept=".xml" required>
    <label class="chk"><input type="checkbox" name="publish" value="1"><span>انشر المقالات المنشورة في WordPress (وإلا تُحفظ مسودات)</span></label>
    <button class="btn btn-primary" type="submit">استيراد</button>
  </form>
</section>
<?php panel_end(); ?>
