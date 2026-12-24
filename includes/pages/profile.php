<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/profile.php
 *  Description : صفحة الملف الشخصي
 *  Version     : 1.8.6 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
$user = require_panel(PANEL);
$uid = (int)$user['id'];

$action = panel_post_action();
if ($action === 'info') {
    $name = mb_substr(post_str('name'), 0, 120);
    $email = post_str('email');
    $jobTitle = mb_substr(post_str('job_title'), 0, 120) ?: null;
    $bio = mb_substr(post_str('bio'), 0, 600) ?: null;
    $err = [];
    if (mb_strlen($name) < 2) {
        $err[] = 'الاسم مطلوب.';
    }
    $curRow = db_row('SELECT email, password_hash FROM users WHERE id = ?', [$uid]);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err[] = 'البريد غير صحيح.';
    } elseif ((int)db_val('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $uid])) {
        $err[] = 'البريد مستخدم من قبل.';
    } elseif ($curRow && strcasecmp((string)$curRow['email'], $email) !== 0) {
        // تغيير البريد يتطلب كلمة المرور الحالية (يمنع الاستيلاء على الحساب بجلسة مسروقة عبر «نسيت كلمة المرور»)
        if (!password_verify((string)($_POST['confirm_password'] ?? ''), (string)$curRow['password_hash'])) {
            $err[] = 'لتغيير البريد أدخل كلمة المرور الحالية بشكل صحيح.';
        }
    }
    if ($err) {
        foreach ($err as $x) {
            flash('error', $x);
        }
    } else {
        db_update('users', ['name' => $name, 'email' => $email, 'job_title' => $jobTitle, 'bio' => $bio], 'id = ?', [$uid]);
        log_activity('profile.update', 'user', $uid, 'تحديث البيانات');
        flash('success', 'تم تحديث بياناتك.');
    }
    redirect(panel_url('profile.php'));
}

if ($action === 'avatar') {
    require_once APP_ROOT . '/includes/upload.php';
    if (isset($_POST['remove_avatar'])) {
        $cur = (string)($user['avatar_path'] ?? '');
        if ($cur !== '') {
            delete_upload($cur);
            db_update('users', ['avatar_path' => null], 'id = ?', [$uid]);
            log_activity('profile.avatar', 'user', $uid, 'حذف الصورة الشخصية');
            flash('success', 'تم حذف الصورة الشخصية.');
        }
        redirect(panel_url('profile.php'));
    }
    $f = $_FILES['avatar'] ?? null;
    if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        flash('error', 'اختر صورة للرفع.');
        redirect(panel_url('profile.php'));
    }
    try {
        $up = save_uploaded_image($f);
        $oldPath = (string)(db_val('SELECT avatar_path FROM users WHERE id = ?', [$uid]) ?: '');
        db_update('users', ['avatar_path' => $up['path']], 'id = ?', [$uid]);
        if ($oldPath !== '' && $oldPath !== $up['path']) {
            delete_upload($oldPath);
        }
        log_activity('profile.avatar', 'user', $uid, 'تحديث الصورة الشخصية');
        flash('success', 'تم تحديث الصورة الشخصية.');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }
    redirect(panel_url('profile.php'));
}
if ($action === 'password') {
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $new2 = (string)($_POST['new2'] ?? '');
    $row = db_row('SELECT password_hash FROM users WHERE id = ?', [$uid]);
    if (!$row || !password_verify($cur, $row['password_hash'])) {
        flash('error', 'كلمة المرور الحالية غير صحيحة.');
    } elseif (strlen($new) < 8 || strlen($new) > 200) {
        flash('error', 'كلمة المرور الجديدة يجب أن تكون بين 8 و200 حرف.');
    } elseif ($new !== $new2) {
        flash('error', 'كلمتا المرور الجديدتان غير متطابقتين.');
    } else {
        $newHash = hash_password($new);
        db_update('users', ['password_hash' => $newHash], 'id = ?', [$uid]);
        db_delete('login_codes', 'user_id = ?', [$uid]);
        session_regenerate_id(true);
        $_SESSION['pwv'] = password_fingerprint($newHash); // تبقى هذه الجلسة، وتسقط بقية الجلسات
        log_activity('profile.update', 'user', $uid, 'تغيير كلمة المرور');
        flash('success', 'تم تغيير كلمة المرور.');
    }
    redirect(panel_url('profile.php'));
}

$u = db_row('SELECT * FROM users WHERE id = ?', [$uid]);
$mine = [
    'news' => (int)db_val('SELECT COUNT(*) FROM news WHERE author_id = ?', [$uid]),
    'published' => (int)db_val("SELECT COUNT(*) FROM news WHERE author_id = ? AND status = 'published'", [$uid]),
    'views' => (int)db_val('SELECT COALESCE(SUM(views),0) FROM news WHERE author_id = ?', [$uid]),
];
panel_begin('ملفي الشخصي', 'profile');
?>
<section class="stats stats-3">
  <?= stat_card('خبر كتبته', $mine['news'], 'news', 'green') ?>
  <?= stat_card('خبر منشور', $mine['published'], 'check', 'blue') ?>
  <?= stat_card('مشاهدات أخباري', $mine['views'], 'eye', 'gold') ?>
</section>
<div class="grid-2">
  <section class="panel-card">
    <div class="card-head"><h3>الصورة الشخصية</h3></div>
    <div class="avatar-edit">
      <?php if (!empty($u['avatar_path'])): ?>
        <img class="avatar-preview" src="<?= e(upload_url($u['avatar_path'])) ?>" alt="">
      <?php else: ?>
        <span class="avatar-preview av-fallback" style="<?= e(avatar_style((string)$u['name'])) ?>"><?= e(mb_substr((string)$u['name'], 0, 1)) ?></span>
      <?php endif; ?>
      <div>
        <p class="hint">اختيارية — تظهر بجانب مقالاتك واسمك في التعليقات وصفحة الكاتب. JPG أو PNG أو WEBP.</p>
        <form method="post" enctype="multipart/form-data" class="avatar-form"><?= csrf_field() ?><input type="hidden" name="action" value="avatar">
          <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required>
          <button class="btn btn-soft" type="submit"><?= icon('upload', 16) ?> رفع صورة</button>
        </form>
        <?php if (!empty($u['avatar_path'])): ?>
        <form method="post" class="avatar-form" style="margin-top:6px"><?= csrf_field() ?><input type="hidden" name="action" value="avatar">
          <button class="btn btn-ghost" type="submit" name="remove_avatar" value="1" data-confirm="حذف الصورة الشخصية؟"><?= icon('trash', 16) ?> حذف الصورة</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <section class="panel-card">
    <div class="card-head"><h3>البيانات الشخصية</h3><span class="badge b-green"><?= e(role_label($u['role'])) ?></span></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="info">
      <label class="lbl">الاسم</label><input class="in" name="name" value="<?= e($u['name']) ?>" maxlength="120" required>
      <label class="lbl">اسم المستخدم</label><input class="in" dir="ltr" value="<?= e($u['username']) ?>" disabled>
      <label class="lbl">البريد الإلكتروني</label><input class="in" dir="ltr" type="email" name="email" value="<?= e($u['email']) ?>" required>
      <label class="lbl">كلمة المرور الحالية <small>(مطلوبة فقط عند تغيير البريد)</small></label><input class="in" dir="ltr" type="password" name="confirm_password" autocomplete="current-password">
      <label class="lbl">المسمى الوظيفي / التحريري</label><input class="in" name="job_title" value="<?= e($u['job_title'] ?? '') ?>" maxlength="120" placeholder="مثال: محرر رياضي">
      <label class="lbl">نبذة تعريفية <small>(تظهر أسفل مقالاتك)</small></label><textarea class="in" name="bio" rows="3" maxlength="600"><?= e($u['bio'] ?? '') ?></textarea>
      <div class="btn-row" style="margin-top:16px"><button class="btn btn-primary" type="submit">حفظ</button></div>
    </form>
  </section>
  <section class="panel-card">
    <div class="card-head"><h3>تغيير كلمة المرور</h3></div>
    <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <label class="lbl">كلمة المرور الحالية</label><input class="in" dir="ltr" type="password" name="current" autocomplete="current-password" required>
      <label class="lbl">كلمة المرور الجديدة</label><input class="in" dir="ltr" type="password" name="new" autocomplete="new-password" minlength="8" required>
      <label class="lbl">تأكيد كلمة المرور الجديدة</label><input class="in" dir="ltr" type="password" name="new2" autocomplete="new-password" minlength="8" required>
      <div class="btn-row" style="margin-top:16px"><button class="btn btn-primary" type="submit">تغيير كلمة المرور</button></div>
    </form>
  </section>
</div>
<?php panel_end(); ?>