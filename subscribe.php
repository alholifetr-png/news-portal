<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : subscribe.php
 *  Description : الاشتراك في النشرة البريدية وتأكيده وإلغاؤه
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    [$lim, $win] = rate_limit_for('subscribe');
    rate_limit_guard('subscribe', $lim, $win);
}

if (!newsletter_enabled()) {
    render_404('النشرة البريدية غير مفعّلة.');
}
$title = 'النشرة البريدية';
$msg = '';
$ok = true;
if (is_post()) {
    csrf_guard();
    if (trim(post_str('website')) !== '') { // فخّ للبوتات
        $ok = true;
        $msg = 'شكراً لك.';
    } else {
        [$ok, $msg] = newsletter_subscribe(post_str('email'), client_ip());
    }
} elseif (get_str('confirm') !== '') {
    $ok = newsletter_confirm(get_str('confirm'));
    $title = 'تأكيد الاشتراك';
    $msg = $ok ? 'تم تأكيد اشتراكك بنجاح. شكراً لك!' : 'رابط التأكيد غير صالح أو منتهٍ. اشترك من جديد.';
} elseif (get_str('unsub') !== '') {
    $ok = newsletter_unsub(get_str('unsub'));
    $title = 'إلغاء الاشتراك';
    $msg = $ok ? 'تم إلغاء اشتراكك ولن تصلك رسائل أخرى.' : 'رابط الإلغاء غير صالح.';
} else {
    redirect(url(''));
}

$page_title = $title;
$meta_noindex = true;
$nav_active = 'newsletter';
require ext_partial('front_header.php');
?>
<div class="container page-pad">
  <div class="nl-result <?= $ok ? 'is-ok' : 'is-bad' ?>">
    <h1><?= e($title) ?></h1>
    <p><?= e($msg) ?></p>
    <a class="btn btn-primary" href="<?= e(url('')) ?>">العودة للرئيسية</a>
  </div>
</div>
<?php require ext_partial('front_footer.php'); ?>
