<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/users.php
 *  Description : صفحة المستخدمين
 *  Version     : 1.4.0 (Hooks API 1)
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
if ($user['role'] !== 'admin') {
    deny();
}
$me = (int)$user['id'];

function active_admins_count(?int $except = null): int
{
    return (int)db_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1" . ($except ? ' AND id <> ' . (int)$except : ''));
}

$action = panel_post_action();
if ($action !== '') {
    $id = post_int('id');
    if ($action === 'save') {
        $name = mb_substr(post_str('name'), 0, 120);
        $username = post_str('username');
        $email = post_str('email');
        $jobTitle = mb_substr(post_str('job_title'), 0, 120) ?: null;
        $bio = mb_substr(post_str('bio'), 0, 600) ?: null;
        $role = in_array(post_str('role'), ['admin', 'editor', 'reporter'], true) ? post_str('role') : 'reporter';
        $active = isset($_POST['is_active']) ? 1 : 0;
        $pass = (string)($_POST['password'] ?? '');
        $errs = [];
        $old = $id ? db_row('SELECT * FROM users WHERE id = ?', [$id]) : null;

        if (mb_strlen($name) < 2) {
            $errs[] = 'الاسم مطلوب.';
        }
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $username)) {
            $errs[] = 'اسم المستخدم: 3–40 حرفاً إنجليزياً أو أرقاماً (يُسمح بـ . _ -).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errs[] = 'البريد الإلكتروني غير صحيح.';
        }
        if (!$old && (strlen($pass) < 8 || strlen($pass) > 200)) {
            $errs[] = 'كلمة المرور يجب أن تكون بين 8 و200 حرف.';
        }
        if ($old && $pass !== '' && (strlen($pass) < 8 || strlen($pass) > 200)) {
            $errs[] = 'كلمة المرور الجديدة يجب أن تكون بين 8 و200 حرف.';
        }
        $dupU = (int)db_val('SELECT COUNT(*) FROM users WHERE username = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$username, $id] : [$username]);
        $dupE = (int)db_val('SELECT COUNT(*) FROM users WHERE email = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$email, $id] : [$email]);
        if ($dupU) {
            $errs[] = 'اسم المستخدم مستخدم من قبل.';
        }
        if ($dupE) {
            $errs[] = 'البريد مستخدم من قبل.';
        }
        if ($old && $old['role'] === 'admin' && ($role !== 'admin' || !$active) && active_admins_count($id) === 0) {
            $errs[] = 'لا يمكن تعطيل أو تخفيض آخر مدير نشط في النظام.';
        }
        if ($old && $id === $me && !$active) {
            $errs[] = 'لا يمكنك تعطيل حسابك الخاص.';
        }

        if ($errs) {
            foreach ($errs as $er) {
                flash('error', $er);
            }
            redirect(panel_url('users.php' . ($id ? '?edit=' . $id : '?new=1')));
        }
        $data = ['name' => $name, 'username' => $username, 'email' => $email, 'job_title' => $jobTitle, 'bio' => $bio, 'role' => $role, 'is_active' => $active];
        if ($pass !== '') {
            $data['password_hash'] = hash_password($pass);
        }
        if ($old) {
            db_update('users', $data, 'id = ?', [$id]);
            if ($pass !== '') {
                db_delete('login_codes', 'user_id = ?', [$id]);
                if ($id === $me) {
                    $_SESSION['pwv'] = password_fingerprint($data['password_hash']);
                }
            }
            log_activity('user.update', 'user', $id, $username);
            flash('success', 'تم تحديث المستخدم.');
        } else {
            $data['created_at'] = now();
            $nid = db_insert('users', $data);
            log_activity('user.create', 'user', $nid, $username);
            flash('success', 'تمت إضافة المستخدم.');
        }
        redirect(panel_url('users.php'));
    }

    if ($action === 'delete') {
        $u = db_row('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$u) {
            flash('error', 'المستخدم غير موجود.');
        } elseif ($id === $me) {
            flash('error', 'لا يمكنك حذف حسابك.');
        } elseif ($u['role'] === 'admin' && active_admins_count($id) === 0) {
            flash('error', 'لا يمكن حذف آخر مدير.');
        } else {
            $hasNews = (int)db_val('SELECT COUNT(*) FROM news WHERE author_id = ?', [$id]);
            if ($hasNews > 0) {
                db_update('users', ['is_active' => 0], 'id = ?', [$id]);
                log_activity('user.update', 'user', $id, 'تعطيل (له أخبار): ' . $u['username']);
                flash('warn', 'للمستخدم ' . $hasNews . ' خبر، لذلك تم تعطيل حسابه بدلاً من حذفه للحفاظ على أخباره.');
            } else {
                db_update('media', ['uploaded_by' => null], 'uploaded_by = ?', [$id]);
                db_update('videos', ['created_by' => null], 'created_by = ?', [$id]);
                db_update('albums', ['created_by' => null], 'created_by = ?', [$id]);
                db_delete('users', 'id = ?', [$id]);
                log_activity('user.delete', 'user', $id, (string)$u['username']);
                flash('success', 'تم حذف المستخدم.');
            }
        }
    }
    panel_back('users.php');
}

$editId = get_int('edit');
$edit = $editId ? db_row('SELECT * FROM users WHERE id = ?', [$editId]) : null;
$showForm = $edit || get_str('new') === '1';
$users = db_all('SELECT u.*, (SELECT COUNT(*) FROM news n WHERE n.author_id = u.id) AS news_count FROM users u ORDER BY u.role = \'admin\' DESC, u.id ASC');

panel_begin('المستخدمون', 'users');
?>
<?php if ($showForm): ?>
<section class="panel-card">
  <div class="card-head"><h3><?= $edit ? 'تعديل مستخدم' : 'مستخدم جديد' ?></h3><a href="<?= e(panel_url('users.php')) ?>">إلغاء</a></div>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label class="lbl">الاسم الكامل</label><input class="in" name="name" value="<?= e($edit['name'] ?? '') ?>" maxlength="120" required></div>
      <div><label class="lbl">اسم المستخدم</label><input class="in" dir="ltr" name="username" value="<?= e($edit['username'] ?? '') ?>" maxlength="40" required></div>
      <div><label class="lbl">البريد الإلكتروني</label><input class="in" dir="ltr" type="email" name="email" value="<?= e($edit['email'] ?? '') ?>" required></div>
      <div><label class="lbl">كلمة المرور <?= $edit ? '<small>(اتركها فارغة للإبقاء على الحالية)</small>' : '' ?></label><input class="in" dir="ltr" type="password" name="password" autocomplete="new-password" <?= $edit ? '' : 'required' ?>></div>
      <div><label class="lbl">المسمى التحريري <small>(مثال: محرر رياضي)</small></label><input class="in" name="job_title" value="<?= e($edit['job_title'] ?? '') ?>" maxlength="120"></div>
      <div>
        <label class="lbl">الدور</label>
        <select class="in" name="role">
          <?php foreach (['reporter' => 'مراسل — يكتب أخباره ويرسلها للمراجعة', 'editor' => 'محرر — يراجع وينشر ويدير المكتبات', 'admin' => 'مدير — صلاحيات كاملة'] as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= ($edit['role'] ?? 'reporter') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="span-2"><label class="lbl">نبذة تعريفية <small>(تظهر أسفل مقالات الكاتب)</small></label><textarea class="in" name="bio" rows="2" maxlength="600"><?= e($edit['bio'] ?? '') ?></textarea></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="is_active" value="1" <?= !$edit || $edit['is_active'] ? 'checked' : '' ?>><span>الحساب مفعّل</span></label></div>
    </div>
    <div class="btn-row" style="margin-top:18px"><button class="btn btn-primary" type="submit">حفظ المستخدم</button></div>
  </form>
</section>
<?php else: ?>
<div class="toolbar"><div class="role-legend"><span class="badge b-green">مدير</span> كل الصلاحيات &nbsp; <span class="badge b-blue">محرر</span> مراجعة ونشر &nbsp; <span class="badge b-gray">مراسل</span> كتابة وإرسال</div>
  <a class="btn btn-primary" href="<?= e(panel_url('users.php?new=1')) ?>"><?= icon('plus', 18) ?> مستخدم جديد</a></div>
<section class="panel-card flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>المستخدم</th><th>الدور</th><th>الأخبار</th><th>آخر دخول</th><th>الحالة</th><th class="t-end">إجراءات</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td class="t-main"><span class="avatar"><?= e(mb_substr((string)$u['name'], 0, 1)) ?></span><div><b><?= e($u['name']) ?></b><small class="t-sub" dir="ltr" style="text-align:right"><?= e($u['username']) ?> · <?= e($u['email']) ?></small></div></td>
        <td><span class="badge <?= $u['role'] === 'admin' ? 'b-green' : ($u['role'] === 'editor' ? 'b-blue' : 'b-gray') ?>"><?= e(role_label($u['role'])) ?></span></td>
        <td><?= (int)$u['news_count'] ?></td>
        <td class="nowrap"><?= $u['last_login_at'] ? e(time_ago($u['last_login_at'])) : '<span class="muted">لم يدخل</span>' ?></td>
        <td><?= $u['is_active'] ? '<span class="badge b-green">نشط</span>' : '<span class="badge b-red">معطّل</span>' ?></td>
        <td class="t-end"><div class="row-actions">
          <a class="ib" title="تعديل" href="<?= e(panel_url('users.php?edit=' . (int)$u['id'])) ?>"><?= icon('edit', 16) ?></a>
          <?php if ((int)$u['id'] !== $me): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="ib danger" type="submit" title="حذف" data-confirm="حذف المستخدم؟ إن كان له أخبار فسيتم تعطيله بدلاً من حذفه."><?= icon('trash', 16) ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
<?php panel_end(); ?>