<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : account.php
 *  Description : حساب العضو: بياناته وكلمة المرور وتعليقاته
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if (!$user) {
    $_SESSION['intended'] = '/' . ltrim(url('account.php'), '/');
    redirect('login.php');
}
if (is_staff_role((string)$user['role'])) {
    redirect(home_for_user($user)); // الفريق يستخدم ملفه الشخصي في اللوحة
}
$uid = (int)$user['id'];

if (is_post()) {
    csrf_guard();
    $action = post_str('action');
    if ($action === 'export') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="my-data.json"');
        header('Cache-Control: no-store');
        echo json_encode([
            'account' => db_row('SELECT name, email, created_at, last_login_at FROM users WHERE id = ?', [$uid]),
            'comments' => db_all('SELECT entity_type, entity_id, body, status, ip, created_at FROM comments WHERE user_id = ? ORDER BY id', [$uid]),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    if ($action === 'delete_account') {
        $row = db_row('SELECT email, password_hash FROM users WHERE id = ?', [$uid]);
        if (login_locked('pw_' . $uid) || !$row || !password_verify((string)($_POST['current'] ?? ''), (string)$row['password_hash'])) {
            record_failed_login('pw_' . $uid);
            flash('error', 'تعذّر الحذف: كلمة المرور غير صحيحة أو المحاولات كثيرة.');
            redirect('account.php');
        }
        db_delete('subscribers', 'email = ?', [$row['email']]);
        db_delete('password_resets', 'user_id = ?', [$uid]);
        db_delete('email_verifications', 'user_id = ?', [$uid]);
        db_delete('comment_reactions', 'user_id = ?', [$uid]);
        db_update('comments', ['ip' => null], 'user_id = ?', [$uid]);
        // إخفاء الهوية بدل حذف السجل حتى لا تنكسر سلاسل الردود
        db_update('users', [
            'name' => 'حساب محذوف', 'username' => 'deleted_' . $uid, 'email' => 'deleted_' . $uid . '@invalid.invalid',
            'password_hash' => hash_password(bin2hex(random_bytes(24))), 'is_active' => 0,
            'google_id' => null, 'avatar_path' => null, 'bio' => null, 'job_title' => null,
        ], 'id = ?', [$uid]);
        logout_user();
        redirect('');
    }
    if ($action === 'info') {
        $name = mb_substr(post_str('name'), 0, 60);
        if (mb_strlen($name) < 2) {
            flash('error', 'الاسم مطلوب (حرفان على الأقل).');
        } else {
            db_update('users', ['name' => $name], 'id = ?', [$uid]);
            flash('success', 'تم تحديث اسمك.');
        }
    } elseif ($action === 'password') {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $new2 = (string)($_POST['new2'] ?? '');
        $row = db_row('SELECT password_hash FROM users WHERE id = ?', [$uid]);
        if (login_locked('pw_' . $uid)) {
            flash('error', 'محاولات كثيرة. انتظر 15 دقيقة ثم أعد المحاولة.');
        } elseif (!$row || !password_verify($cur, (string)$row['password_hash'])) {
            record_failed_login('pw_' . $uid);
            flash('error', 'كلمة المرور الحالية غير صحيحة.');
        } elseif (strlen($new) < 8 || strlen($new) > 200) {
            flash('error', 'كلمة المرور الجديدة يجب أن تكون بين 8 و200 حرف.');
        } elseif ($new !== $new2) {
            flash('error', 'كلمتا المرور الجديدتان غير متطابقتين.');
        } else {
            $hash = hash_password($new);
            db_update('users', ['password_hash' => $hash], 'id = ?', [$uid]);
            $_SESSION['pwv'] = password_fingerprint($hash); // تبقى هذه الجلسة وتسقط الجلسات الأخرى
            clear_failed_logins('pw_' . $uid);
            db_delete('password_resets', 'user_id = ?', [$uid]);
            flash('success', 'تم تغيير كلمة المرور.');
        }
    }
    redirect('account.php');
}

$my = db_all("SELECT * FROM comments WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 30", [$uid]);
$row = db_row('SELECT name, email, created_at FROM users WHERE id = ?', [$uid]);

$page_title = 'حسابي';
$nav_active = '';
require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>حسابي</span></nav>
    <h1>أهلاً، <?= e($row['name']) ?></h1>
    <p><span dir="ltr"><?= e($row['email']) ?></span> · عضو منذ <?= e(ar_date($row['created_at'])) ?></p>
  </div>
</div>
<div class="container page-pad acct">
    <details>
      <summary>حذف حسابي نهائياً</summary>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete_account">
        <p>تبقى تعليقاتك باسم «حساب محذوف». لا يمكن التراجع. (إن سجّلت بحساب Google فأنشئ كلمة مرور أولاً عبر «نسيت كلمة المرور».)</p>
        <input type="password" name="current" placeholder="كلمة المرور" required>
        <button type="submit" class="btn btn-danger">تأكيد الحذف</button>
      </form>
    </details>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="export">
      <button type="submit" class="btn">تنزيل نسخة من بياناتي (JSON)</button>
    </form>
  <div class="acct-grid">
    <section class="acct-card">
      <h2><?= icon('user', 20) ?> بياناتي</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="info">
        <label for="a-name">الاسم الظاهر مع تعليقاتك</label>
        <input id="a-name" name="name" value="<?= e($row['name']) ?>" maxlength="60" required>
        <label>البريد الإلكتروني</label>
        <input value="<?= e($row['email']) ?>" dir="ltr" disabled>
        <button class="btn btn-primary" type="submit">حفظ</button>
      </form>
    </section>
    <section class="acct-card">
      <h2><?= icon('lock', 20) ?> تغيير كلمة المرور</h2>
      <?php if (!empty(db_val('SELECT google_id FROM users WHERE id = ?', [$uid]))): ?><p class="cmt-note">سجّلت عبر جوجل؛ إن لم تضع كلمة مرور بعد فاستخدم <a href="<?= e(url('forgot.php')) ?>">استعادة كلمة المرور</a> لتعيين واحدة.</p><?php endif; ?>
      <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="password">
        <label for="a-cur">كلمة المرور الحالية</label>
        <input id="a-cur" type="password" name="current" dir="ltr" autocomplete="current-password" required>
        <label for="a-new">كلمة المرور الجديدة <small>(8 أحرف على الأقل)</small></label>
        <input id="a-new" type="password" name="new" dir="ltr" minlength="8" autocomplete="new-password" required>
        <label for="a-new2">تأكيد كلمة المرور الجديدة</label>
        <input id="a-new2" type="password" name="new2" dir="ltr" minlength="8" autocomplete="new-password" required>
        <button class="btn btn-primary" type="submit">تغيير كلمة المرور</button>
      </form>
    </section>
  </div>

  <section class="acct-card acct-wide">
    <h2><?= icon('message', 20) ?> تعليقاتي (<?= count($my) ?>)</h2>
    <?php if (!$my): ?>
      <p class="cmt-empty"><?= icon('message', 22) ?> لم تكتب أي تعليق بعد.</p>
    <?php else: ?>
      <ul class="acct-comments">
        <?php foreach ($my as $c): $eu = comment_entity_url((string)$c['entity_type'], (int)$c['entity_id']); ?>
          <li>
            <div class="acct-c-top">
              <span class="badge <?= e(comment_status_class((string)$c['status'])) ?>"><?= e(comment_status_label((string)$c['status'])) ?></span>
              <span class="muted"><?= e(comment_types()[$c['entity_type']]['one'] ?? '') ?>:
                <?php if ($eu): ?><a href="<?= e($eu . ($c['status'] === 'approved' ? '#comment-' . (int)$c['id'] : '#comments')) ?>"><?= e(str_limit(comment_entity_title((string)$c['entity_type'], (int)$c['entity_id']), 70)) ?></a><?php else: ?>(محذوف)<?php endif; ?>
              </span>
              <time><?= e(time_ago($c['created_at'])) ?></time>
            </div>
            <div class="cmt-body"><?= $c['body'] ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <form method="post" action="<?= e(url('logout.php')) ?>" class="acct-logout"><?= csrf_field() ?><button class="btn btn-ghost" type="submit"><?= icon('logout', 17) ?> تسجيل الخروج</button></form>
</div>
<?php require ext_partial('front_footer.php'); ?>
