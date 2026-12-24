<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/users.php
 *  Description : صفحة المستخدمين
 *  Version     : 1.8.5 (Hooks API 1)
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
        $role = in_array(post_str('role'), ['admin', 'editor', 'reporter', 'member'], true) ? post_str('role') : 'reporter';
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
        // تأكيد البريد: حسابات الفريق مؤكَّدة دائماً؛ العضو حسب خانة «البريد مؤكَّد»
        if (isset($_POST['email_verified']) || is_staff_role($role)) {
            $data['email_verified_at'] = !empty($old['email_verified_at']) ? $old['email_verified_at'] : now();
        } else {
            $data['email_verified_at'] = null;
        }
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
        // صورة الكاتب: قص مربع وإعادة ترميز JPG
        $av = $_FILES['avatar'] ?? null;
        if ($av && ($av['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
            $tmp = (string)($av['tmp_name'] ?? '');
            $info = $av['error'] === UPLOAD_ERR_OK && is_uploaded_file($tmp) && $av['size'] <= 4194304 ? @getimagesize($tmp) : false;
            $src = $info && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) && $info[0] * $info[1] <= 25000000 && function_exists('imagecreatefromstring')
                ? @imagecreatefromstring((string)file_get_contents($tmp)) : false;
            if ($src) {
                $side = min($info[0], $info[1]);
                $dst = imagecreatetruecolor(240, 240);
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                imagecopyresampled($dst, $src, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), 240, 240, $side, $side);
                ensure_dir(uploads_dir() . '/avatars');
                imagejpeg($dst, uploads_dir() . '/avatars/' . (int)($old ? $id : $nid) . '.jpg', 85);
            } else {
                flash('error', 'تعذّر حفظ الصورة: JPG أو PNG أو WEBP حتى 4 ميجابايت.');
            }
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
                // تعليقات العضو (وردود الآخرين عليها) وبيانات تأكيد بريده
                foreach (db_all('SELECT id FROM comments WHERE user_id = ? AND parent_id IS NULL', [$id]) as $cr) {
                    comment_delete_tree((int)$cr['id']);
                }
                db_delete('comments', 'user_id = ?', [$id]);
                db_delete('email_verifications', 'user_id = ?', [$id]);
                db_delete('users', 'id = ?', [$id]);
                @unlink(uploads_dir() . '/avatars/' . $id . '.jpg');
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
$roleFilter = get_str('role');
if (!in_array($roleFilter, ['admin', 'editor', 'reporter', 'member'], true)) {
    $roleFilter = '';
}
$uq = mb_substr(get_str('q'), 0, 80);
$uWhere = [];
$uParams = [];
if ($roleFilter !== '') {
    $uWhere[] = 'u.role = ?';
    $uParams[] = $roleFilter;
}
if ($uq !== '') {
    $lk = '%' . like_escape($uq) . '%';
    $uWhere[] = "(u.name LIKE ? ESCAPE '!' OR u.username LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
    array_push($uParams, $lk, $lk, $lk);
}
$uW = $uWhere ? ' WHERE ' . implode(' AND ', $uWhere) : '';
$uTotal = (int)db_val('SELECT COUNT(*) FROM users u' . $uW, $uParams);
$upg = paginate($uTotal, 20, get_int('page', 1));
$users = db_all('SELECT u.*, (SELECT COUNT(*) FROM news n WHERE n.author_id = u.id) AS news_count, (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id) AS comments_count FROM users u'
    . $uW . ' ORDER BY u.role = \'admin\' DESC, u.id ASC LIMIT 20 OFFSET ' . $upg['offset'], $uParams);
$memberCount = (int)db_val("SELECT COUNT(*) FROM users WHERE role = 'member'");

panel_begin('المستخدمون', 'users');
?>
<?php if ($showForm): ?>
<section class="panel-card">
  <div class="card-head"><h3><?= $edit ? 'تعديل مستخدم' : 'مستخدم جديد' ?></h3><a href="<?= e(panel_url('users.php')) ?>">إلغاء</a></div>
  <form method="post" autocomplete="off" enctype="multipart/form-data">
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
          <?php foreach (['member' => 'عضو — يعلّق ويردّ في الموقع فقط (بلا لوحة تحكم)', 'reporter' => 'مراسل — يكتب أخباره ويرسلها للمراجعة', 'editor' => 'محرر — يراجع وينشر ويدير المكتبات والتعليقات', 'admin' => 'مدير — صلاحيات كاملة'] as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= ($edit['role'] ?? 'reporter') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="span-2"><label class="lbl">نبذة تعريفية <small>(تظهر أسفل مقالات الكاتب)</small></label><textarea class="in" name="bio" rows="2" maxlength="600"><?= e($edit['bio'] ?? '') ?></textarea></div>
      <div class="span-2"><label class="lbl">صورة الكاتب <small>(تظهر في صفحته)</small></label><input class="in" type="file" name="avatar" accept="image/jpeg,image/png,image/webp"></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="is_active" value="1" <?= !$edit || $edit['is_active'] ? 'checked' : '' ?>><span>الحساب مفعّل</span></label></div>
      <div class="chk-col span-2"><label class="chk"><input type="checkbox" name="email_verified" value="1" <?= !$edit || !empty($edit['email_verified_at']) ? 'checked' : '' ?>><span>البريد الإلكتروني مؤكَّد <small>(للأعضاء: بدونه لا يستطيع الدخول إن كان تأكيد البريد مطلوباً)</small></span></label></div>
    </div>
    <div class="btn-row" style="margin-top:18px"><button class="btn btn-primary" type="submit">حفظ المستخدم</button></div>
  </form>
</section>
<?php else: ?>
<div class="toolbar"><div class="tabs">
    <?php foreach (['' => 'الكل', 'admin' => 'المدراء', 'editor' => 'المحررون', 'reporter' => 'المراسلون', 'member' => 'الأعضاء (' . $memberCount . ')'] as $rk => $rl): ?>
      <a class="tab <?= $roleFilter === $rk ? 'is-active' : '' ?>" href="<?= e(panel_url('users.php' . ($rk !== '' ? '?role=' . $rk : ''))) ?>"><?= e($rl) ?></a>
    <?php endforeach; ?>
  </div>
  <a class="btn btn-primary" href="<?= e(panel_url('users.php?new=1')) ?>"><?= icon('plus', 18) ?> مستخدم جديد</a></div>
<form class="filters" method="get">
  <?php if ($roleFilter !== ''): ?><input type="hidden" name="role" value="<?= e($roleFilter) ?>"><?php endif; ?>
  <div class="input-ic"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($uq) ?>" placeholder="ابحث بالاسم أو اسم المستخدم أو البريد..." maxlength="80"></div>
  <button class="btn btn-soft" type="submit">بحث</button>
  <?php if ($uq !== ''): ?><a class="btn btn-ghost" href="<?= e(panel_url('users.php' . ($roleFilter !== '' ? '?role=' . $roleFilter : ''))) ?>">مسح</a><?php endif; ?>
</form>
<section class="panel-card flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>المستخدم</th><th>الدور</th><th>الأخبار / التعليقات</th><th>آخر دخول</th><th>الحالة</th><th class="t-end">إجراءات</th></tr></thead>
    <tbody>
    <?php if (!$users): ?><tr><td colspan="6"><div class="empty-p"><?= icon('users', 40) ?><p>لا يوجد مستخدمون مطابقون.</p></div></td></tr><?php endif; ?>
    <?php foreach ($users as $u): ?>
      <tr>
        <td class="t-main"><span class="avatar"><?= e(mb_substr((string)$u['name'], 0, 1)) ?></span><div><b><?= e($u['name']) ?></b><small class="t-sub" dir="ltr" style="text-align:right"><?= e($u['username']) ?> · <?= e($u['email']) ?></small></div></td>
        <td><span class="badge <?= $u['role'] === 'admin' ? 'b-green' : ($u['role'] === 'editor' ? 'b-blue' : 'b-gray') ?>"><?= e(role_label($u['role'])) ?></span><?php if (empty($u['email_verified_at'])): ?><br><small class="muted">بريد غير مؤكَّد</small><?php endif; ?></td>
        <td><?= (int)$u['news_count'] ?> / <?= (int)$u['comments_count'] ?></td>
        <td class="nowrap"><?= $u['last_login_at'] ? e(time_ago($u['last_login_at'])) : '<span class="muted">لم يدخل</span>' ?></td>
        <td><?= $u['is_active'] ? '<span class="badge b-green">نشط</span>' : '<span class="badge b-red">معطّل</span>' ?></td>
        <td class="t-end"><div class="row-actions">
          <a class="ib" title="تعديل" href="<?= e(panel_url('users.php?edit=' . (int)$u['id'])) ?>"><?= icon('edit', 16) ?></a>
          <?php if ((int)$u['id'] !== $me): ?>
          <form method="post" class="inline"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="ib danger" type="submit" title="حذف" data-confirm="حذف المستخدم؟ إن كان له أخبار فسيتم تعطيله بدلاً من حذفه."><?= icon('trash', 16) ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="table-foot"><span><?= number_format($uTotal) ?> مستخدم</span><?= pagination($upg) ?></div>
</section>
<?php endif; ?>
<?php panel_end(); ?>