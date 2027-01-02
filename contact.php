<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : contact.php
 *  Description : نموذج اتصل بنا
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$msg = '';
$ok = false;
if (is_post()) {
    rate_limit_guard('contact', 5, 3600);
    csrf_guard();
    $d = [
        'name' => mb_substr(trim(post_str('name')), 0, 100),
        'email' => mb_substr(trim(post_str('email')), 0, 190),
        'subject' => mb_substr(trim(post_str('subject')), 0, 200),
        'message' => mb_substr(trim(post_str('message')), 0, 5000),
    ];
    if (trim(post_str('website')) !== '') {
        $ok = true;
    } elseif ($d['name'] === '' || $d['subject'] === '' || $d['message'] === '' || !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $msg = 'أكمل جميع الحقول وتأكد من صحة البريد.';
    } elseif (!turnstile_ok()) {
        $msg = 'تعذّر التحقق من أنك لست روبوتاً. أعد المحاولة.';
    } else {
        db_insert('contact_messages', $d + ['created_at' => now()]);
        notify_panel('contact', 'رسالة جديدة: ' . mb_substr($d['subject'], 0, 80), $d['name'], url('admin/pages.php'), null, 'admin');
        $ok = true;
    }
    if ($ok) {
        $msg = 'وصلت رسالتك، شكراً لك.';
    }
}
$page_title = 'اتصل بنا';
$meta_desc = 'تواصل معنا أو أرسل خبراً.';
$meta_canonical = abs_url(url('contact.php'));
$nav_active = '';
require ext_partial('front_header.php');
?>
<div class="container page-pad">
  <h1>اتصل بنا / أرسل خبراً</h1>
  <?php if ($msg): ?><p role="alert"><strong><?= e($msg) ?></strong></p><?php endif; ?>
  <form method="post" style="display:grid;gap:12px;max-width:560px">
    <?= csrf_field() ?>
    <input name="website" tabindex="-1" autocomplete="off" style="display:none">
    <?php foreach (['name' => ['الاسم', 'text'], 'email' => ['البريد الإلكتروني', 'email'], 'subject' => ['الموضوع', 'text']] as $k => [$l, $t]): ?>
      <label><?= e($l) ?><input class="in" type="<?= $t ?>" name="<?= $k ?>" required style="width:100%" value="<?= $ok ? '' : e(post_str($k)) ?>"></label>
    <?php endforeach; ?>
    <label>الرسالة<textarea class="in" name="message" rows="7" required style="width:100%"><?= $ok ? '' : e(post_str('message')) ?></textarea></label>
    <?= turnstile_field() ?>
    <button class="btn btn-primary">إرسال</button>
  </form>
</div>
<?php require ext_partial('front_footer.php'); ?>
