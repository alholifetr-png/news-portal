<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : page.php
 *  Description : عرض صفحة ثابتة
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$p = db_all('SELECT * FROM pages WHERE slug = ?', [get_str('slug')])[0] ?? null;
if (!$p) {
    render_404('الصفحة غير موجودة.');
}
$page_title = $p['title'];
$meta_desc = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$p['body']))), 0, 160);
$meta_canonical = abs_url(url('page.php?slug=' . rawurlencode((string)$p['slug'])));
$nav_active = '';
require ext_partial('front_header.php');
?>
<div class="container page-pad">
  <h1><?= e($p['title']) ?></h1>
  <div class="article-body"><?= clean_html($p['body']) ?></div>
</div>
<?php require ext_partial('front_footer.php'); ?>
