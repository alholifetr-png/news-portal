<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/updates.php
 *  Description : صفحة التحديثات والنسخ الاحتياطي وحماية التخصيصات
 *  Version     : 2.0.9 (Hooks API 1)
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

$action = panel_post_action();
$checkInfo = null;

/** يضيف تنبيهاً واضحاً إن حُفظت نسخ من ملفات نظام عدّلها العميل يدوياً قبل استبدالها. */
function updates_flash_preserved(array $res): void
{
    if (!empty($res['preserved_files'])) {
        flash('warn', 'تنبيه: ' . count($res['preserved_files']) . ' من ملفات النظام كنت قد عدّلتها يدوياً، وقد حُفظت نسخها في custom/_modified_core/' . $res['preserved_dir'] . ' قبل الاستبدال (وفي النسخة الاحتياطية أيضاً). انقل تعديلاتك إلى custom/ عبر الخطافات.');
    }
}

if ($action === 'save_token') {
    $tok = trim(post_str('github_token'));
    if ($tok !== '') {
        set_setting('github_token', mb_substr($tok, 0, 250));
    } elseif (isset($_POST['clear_token'])) {
        set_setting('github_token', '');
    }
    updater_check(true);
    flash('success', 'تم تحديث إعداد التوكن.');
    redirect(panel_url('updates.php'));
}

if ($action === 'check_now') {
    $checkInfo = updater_check(true);
    if (!$checkInfo) {
        flash('warn', 'المستودع غير محدد في includes/version.php.');
    } elseif (!empty($checkInfo['ok'])) {
        flash('success', !empty($checkInfo['has_update']) ? 'يوجد إصدار جديد متاح: ' . $checkInfo['tag'] : 'أنت تستخدم أحدث إصدار بالفعل (v' . APP_VERSION . ').');
    } else {
        flash('error', (string)($checkInfo['error'] ?? 'فشل فحص التحديثات.'));
    }
    redirect(panel_url('updates.php'));
}

if ($action === 'update_github') {
    $info = updater_check(true);
    if (!$info || empty($info['ok']) || empty($info['download_url'])) {
        flash('error', (string)($info['error'] ?? 'تعذّر العثور على رابط حزمة الإصدار في GitHub.'));
        redirect(panel_url('updates.php'));
    }
    if (empty($info['has_update'])) {
        flash('warn', 'لا يوجد إصدار أحدث من الحالي.');
        redirect(panel_url('updates.php'));
    }
    $tmp = '';
    try {
        $tmp = updater_download_github((string)$info['download_url']);
        $sig = !empty($info['sig_url']) ? updater_download_github((string)$info['sig_url'], true) : null;
        $res = updater_apply_zip($tmp, $sig);
        log_activity('system.update', 'system', null, 'تحديث من GitHub إلى ' . $info['tag'] . ' (نسخة احتياطية: ' . $res['backup'] . ')');
        flash('success', "تم التحديث بنجاح إلى {$info['tag']} ({$res['files_updated']} ملف). تم أخذ نسخة احتياطية باسم: {$res['backup']}");
        updates_flash_preserved($res);
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    } finally {
        if ($tmp && is_file($tmp)) {
            @unlink($tmp);
        }
    }
    redirect(panel_url('updates.php'));
}

if ($action === 'update_manual') {
    $f = $_FILES['package'] ?? [];
    if (empty($f['tmp_name']) || (int)($f['error'] ?? 4) !== UPLOAD_ERR_OK) {
        flash('error', 'اختر ملف ZIP صالحاً للتحديث اليدوي.');
        redirect(panel_url('updates.php'));
    }
    if (!preg_match('/\.zip$/i', (string)($f['name'] ?? ''))) {
        flash('error', 'الملف المرفوع يجب أن يكون بصيغة ZIP.');
        redirect(panel_url('updates.php'));
    }
    $sigContent = null;
    if (!empty($_FILES['sig']['tmp_name']) && (int)($_FILES['sig']['error'] ?? 4) === UPLOAD_ERR_OK) {
        $sigContent = (string)file_get_contents((string)$_FILES['sig']['tmp_name']);
    }
    try {
        $res = updater_apply_zip((string)$f['tmp_name'], $sigContent);
        log_activity('system.update', 'system', null, 'تحديث يدوي عبر ZIP (' . $f['name'] . ') — نسخة احتياطية: ' . $res['backup']);
        flash('success', "تم تطبيق التحديث اليدوي بنجاح ({$res['files_updated']} ملف). تم أخذ نسخة احتياطية باسم: {$res['backup']}");
        updates_flash_preserved($res);
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }
    redirect(panel_url('updates.php'));
}

if ($action === 'backup_now') {
    try {
        $name = updater_create_backup();
        flash('success', 'تم إنشاء نسخة احتياطية كاملة بنجاح: ' . $name);
        if (r2_backup_on()) {
            $st = r2_backup_status();
            if (!empty($st['ok']) && ($st['name'] ?? '') === $name) {
                flash('success', 'ورُفعت نسخة منها إلى Cloudflare R2.');
                r2_backup_local_cleanup($name);
            } else {
                flash('warn', 'النسخة المحلية جاهزة لكن رفعها إلى R2 فشل: ' . (string)($st['error'] ?? 'سبب غير معروف'));
            }
        }
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }
    redirect(panel_url('updates.php'));
}

if ($action === 'download_backup') {
    $name = basename(post_str('name'));
    $path = updater_backups_dir() . '/' . $name;
    if (!preg_match('/^backup_[A-Za-z0-9_.\-]+\.zip$/', $name) || !is_file($path)) {
        flash('error', 'ملف النسخة الاحتياطية غير موجود.');
        redirect(panel_url('updates.php'));
    }
    log_activity('system.update', 'system', null, 'تنزيل نسخة احتياطية: ' . $name);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

if ($action === 'restore_backup') {
    $name = basename(post_str('name'));
    $path = updater_backups_dir() . '/' . $name;
    if (!preg_match('/^backup_[A-Za-z0-9_.\-]+\.zip$/', $name) || !is_file($path)) {
        flash('error', 'ملف النسخة الاحتياطية غير موجود.');
        redirect(panel_url('updates.php'));
    }
    try {
        updater_restore_from_zip($path);
        cache_flush();
        log_activity('system.update', 'system', null, 'استعادة نسخة احتياطية: ' . $name);
        flash('success', 'تم استرجاع النسخة الاحتياطية بالكامل بنجاح.');
    } catch (Throwable $e) {
        flash('error', 'فشل الاسترجاع: ' . $e->getMessage());
    }
    redirect(panel_url('updates.php'));
}

/* ---------- النسخ الاحتياطية على Cloudflare R2 ---------- */
if (strncmp($action, 'r2_', 3) === 0) {
    $name = basename(post_str('name'));
    if (!r2_backup_on() || !r2_valid_backup_name($name)) {
        flash('error', 'النسخ الاحتياطي إلى R2 غير مفعّل أو اسم النسخة غير صالح.');
        redirect(panel_url('updates.php'));
    }
    try {
        if ($action === 'r2_download_backup') {
            log_activity('system.update', 'system', null, 'تنزيل نسخة احتياطية من R2: ' . $name);
            redirect(r2_presign_get(r2_conf()['backup_bucket'], r2_backup_folder() . $name, 300, $name));
        }
        if ($action === 'r2_restore_backup') {
            $path = r2_backup_fetch($name);
            updater_restore_from_zip($path);
            cache_flush();
            log_activity('system.update', 'system', null, 'استعادة نسخة احتياطية من R2: ' . $name);
            flash('success', 'تم استرجاع النسخة الاحتياطية من R2 بالكامل بنجاح.');
        }
        if ($action === 'r2_delete_backup') {
            r2_delete(r2_conf()['backup_bucket'], r2_backup_folder() . $name);
            flash('success', 'تم حذف النسخة من R2.');
        }
        if ($action === 'r2_push_backup') {
            $path = updater_backups_dir() . '/' . $name;
            if (!is_file($path)) {
                throw new RuntimeException('النسخة المحلية غير موجودة.');
            }
            if (!r2_backup_push($path, $name)) {
                $st = r2_backup_status();
                throw new RuntimeException((string)($st['error'] ?? 'فشل الرفع إلى R2.'));
            }
            flash('success', 'تم رفع النسخة إلى R2.');
        }
    } catch (Throwable $e) {
        flash('error', ($action === 'r2_restore_backup' ? 'فشل الاسترجاع: ' : '') . $e->getMessage());
    }
    redirect(panel_url('updates.php'));
}

if ($action === 'delete_backup') {
    $name = basename(post_str('name'));
    $path = updater_backups_dir() . '/' . $name;
    if (preg_match('/^backup_[A-Za-z0-9_.\-]+\.zip$/', $name) && is_file($path)) {
        @unlink($path);
        flash('success', 'تم حذف ملف النسخة الاحتياطية.');
    }
    redirect(panel_url('updates.php'));
}

$info = $checkInfo ?? updater_check(false);
$backups = updater_list_backups();
$r2Backups = [];
$r2BackupError = '';
if (r2_backup_on()) {
    try {
        $r2Backups = r2_backup_list();
    } catch (Throwable $e) {
        $r2BackupError = $e->getMessage();
    }
}
$r2Names = array_column($r2Backups, 'name');
$repo = updater_repo();
$hasTok = trim((string)setting('github_token', '')) !== '';
$hasValidPubKey = updater_pubkey_bytes() !== null;
$modCore = updater_modified_core_files();
$hasIntegrity = updater_local_integrity() !== null;
$lastPreserved = json_decode((string)setting('update_preserved', ''), true);
$custFiles = 0;
if (is_dir(custom_dir())) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(custom_dir(), FilesystemIterator::SKIP_DOTS)) as $cf) {
        if ($cf->isFile() && !in_array($cf->getFilename(), ['index.html', '.htaccess', 'README.md'], true)) {
            $custFiles++;
        }
    }
}

panel_begin('التحديثات والنسخ الاحتياطي', 'updates');
?>
<div class="grid-2">
  <section class="panel-card">
    <div class="card-head"><h3><?= e(APP_NAME) ?> — التحديث عبر GitHub</h3><span class="badge b-green">v<?= e(APP_VERSION) ?></span></div>
    <p class="hint" style="margin-bottom:12px">المستودع: <strong dir="ltr"><?= e($repo ?: 'غير محدد') ?></strong> · التوقيع الرقمي: <?= $hasValidPubKey ? '<span style="color:var(--g-600);font-weight:700">مفعّل (Ed25519)</span>' : '<span style="color:var(--amber)">المفتاح العام أو إضافة sodium غير متوفرة — سيُرفض أي تحديث حتى يُضبط</span>' ?></p>

    <?php if (trim((string)cfg('backup_dir', '')) === ''): ?>
      <div class="flash flash-warn" style="margin-bottom:14px"><?= icon('alert', 18) ?><span><b>تنبيه أمني:</b> النسخ الاحتياطية تُحفظ داخل مجلد الموقع (<code dir="ltr">cache/backups</code>) وهي تحوي قاعدة البيانات كاملة (هاشات كلمات المرور ومفاتيح الخدمات). يعتمد منع تنزيلها على أن يطبّق سيرفرك ملف <code dir="ltr">.htaccess</code>؛ وعلى OpenLiteSpeed قد لا يحدث ذلك. الأفضل ضبط <code dir="ltr">'backup_dir' =&gt; '/مسار/خارج/مجلد/الويب'</code> في <code dir="ltr">includes/config.php</code>.</span></div>
    <?php endif; ?>
    <?php if ($info && !empty($info['ok'])): ?>
      <?php if (!empty($info['has_update'])): ?>
        <div class="flash flash-warn" style="margin-bottom:14px">
          <?= icon('bolt', 18) ?>
          <span>يتوفر إصدار جديد: <strong><?= e($info['tag'] ?? '') ?></strong> (الحالي: v<?= e(APP_VERSION) ?>)</span>
        </div>
        <?php if (!empty($info['notes'])): ?>
          <p class="hint" style="white-space:pre-line;margin-bottom:14px"><?= e(str_limit((string)$info['notes'], 500)) ?></p>
        <?php endif; ?>
        <div class="btn-row">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="update_github">
            <button class="btn btn-primary" type="submit" data-confirm="سيتم أخذ نسخة احتياطية كاملة (ملفات + قاعدة بيانات) ثم التحديث إلى <?= e($info['tag'] ?? '') ?>. متابعة؟"><?= icon('download', 17) ?> تحديث تلقائي الآن</button>
          </form>
          <?php if (!empty($info['html_url'])): ?><a class="btn btn-ghost" href="<?= e($info['html_url']) ?>" target="_blank" rel="noopener">عرض في GitHub</a><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="flash flash-success" style="margin-bottom:14px"><?= icon('check', 18) ?><span>أنت على أحدث إصدار متوفر (<?= e($info['tag'] ?? '') ?>).</span></div>
      <?php endif; ?>
    <?php elseif ($info && empty($info['ok'])): ?>
      <div class="flash flash-error" style="margin-bottom:14px"><?= icon('alert', 18) ?><span><?= e($info['error']) ?></span></div>
    <?php endif; ?>

    <form method="post" style="margin-top:16px">
      <?= csrf_field() ?>
      <div class="btn-row">
        <button class="btn btn-soft" type="submit" name="action" value="check_now"><?= icon('history', 17) ?> فحص التحديثات الآن</button>
      </div>
    </form>

    <details style="margin-top:16px">
      <summary class="hint" style="cursor:pointer">خيار للمستودعات الخاصة (GitHub Token)</summary>
      <form method="post" style="margin-top:10px">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_token">
        <input class="in" dir="ltr" type="password" name="github_token" autocomplete="new-password" placeholder="<?= $hasTok ? 'محفوظ حالياً — أدخل توكناً جديداً لتغييره' : 'ghp_...' ?>">
        <?php if ($hasTok): ?><label class="chk"><input type="checkbox" name="clear_token" value="1"><span>حذف التوكن المحفوظ</span></label><?php endif; ?>
        <div class="btn-row" style="margin-top:10px"><button class="btn btn-ghost" type="submit">حفظ التوكن</button></div>
      </form>
    </details>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>التحديث اليدوي (رفع ملف ZIP)</h3></div>
    <p class="hint" style="margin-bottom:14px">ارفع ملف التحديث بصيغة <code>.zip</code> مباشرة. سيتم تلقائياً أخذ نسخة احتياطية كاملة للملفات وقاعدة البيانات قبل الاستبدال، واسترجاع كل شيء فوراً إذا حدث أي خطأ، مع الحفاظ على <code>config.php</code> ومجلد <code>uploads/</code>.</p>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="update_manual">
      <label class="lbl">ملف التحديث (ZIP)</label>
      <input class="in" type="file" name="package" accept=".zip,application/zip" required>
      <?php if ($hasValidPubKey): ?>
        <label class="lbl">ملف التوقيع الرقمي (.sig) <small>(مطلوب لوجود مفتاح Ed25519)</small></label>
        <input class="in" type="file" name="sig" accept=".sig,.txt" required>
      <?php endif; ?>
      <div class="btn-row" style="margin-top:16px">
        <button class="btn btn-gold" type="submit" data-confirm="سيتم أخذ نسخة احتياطية كاملة ثم تثبيت التحديث المرفوع. متابعة؟"><?= icon('upload', 17) ?> رفع وتثبيت التحديث</button>
      </div>
    </form>
  </section>
</div>

<section class="panel-card">
  <div class="card-head"><h3>حماية تخصيصاتك أثناء التحديث</h3><span class="badge b-green">محميّة</span></div>
  <p class="hint" style="margin-bottom:12px">التحديث لا يستبدل ولا يحذف أي مما يلي، وكلها تدخل في النسخة الاحتياطية قبل كل تحديث:</p>
  <ul class="timeline">
    <li><span class="dot"></span><div><b>مجلد custom/</b> (الإضافات، functions.php، الأنماط والسكربتات المخصّصة، تجاوز القوالب) — <?= (int)$custFiles ?> ملف مخصّص حالياً</div></li>
    <li><span class="dot"></span><div><b>الإعدادات وقاعدة البيانات</b> (إعدادات الموقع، مواضع الإضافات في الرئيسية، جداول الإضافات plg_* وإعداداتها) — لا يُعاد كتابتها؛ الترقية تضيف فقط</div></li>
    <li><span class="dot"></span><div><b>includes/config.php</b> و<b>uploads/</b> و<b>cache/</b> و<b>assets/css/custom.css</b> وملف <b>.htaccess</b> الجذر وملف SQLite</div></li>
    <?php $extraProt = array_filter((array)cfg('update_protect', []), 'is_string'); ?>
    <li><span class="dot"></span><div><b>مسارات إضافية تحميها أنت</b> (<code dir="ltr">'update_protect'</code> في config.php) — <?= $extraProt ? '<span dir="ltr">' . e(implode(' ، ', $extraProt)) . '</span>' : 'لا يوجد' ?></div></li>
  </ul>
  <?php if ($modCore): ?>
    <div class="flash flash-warn" style="margin-top:12px"><?= icon('alert', 18) ?><span><b>ملفات نظام معدَّلة يدوياً (<?= count($modCore) ?>):</b> <span dir="ltr"><?= e(implode(' ، ', array_slice($modCore, 0, 12))) ?><?= count($modCore) > 12 ? ' …' : '' ?></span><br>سيستبدلها التحديث بنسخة الإصدار الجديد، لكن يُحفظ نسخ منها تلقائياً في <code dir="ltr">custom/_modified_core/</code> قبل ذلك. الأفضل نقل تعديلاتك إلى <code dir="ltr">custom/</code> (انظر docs/EXTENDING.md).</span></div>
  <?php elseif ($hasIntegrity): ?>
    <div class="flash flash-success" style="margin-top:12px"><?= icon('check', 18) ?><span>لم يُكتشف أي تعديل يدوي على ملفات النظام — تحديثك آمن.</span></div>
  <?php else: ?>
    <p class="hint" style="margin-top:12px">لا تتوفر بصمات سلامة لهذا الإصدار (تتوفر ابتداءً من 1.4.0)؛ تُنشأ بعد هذا التحديث. النسخة الاحتياطية الكاملة تُؤخذ قبل كل تحديث في كل الأحوال.</p>
  <?php endif; ?>
  <?php if (is_array($lastPreserved) && !empty($lastPreserved['dir'])): ?>
    <p class="hint" style="margin-top:10px">آخر تحديث حفظ نسخاً من <?= count((array)($lastPreserved['files'] ?? [])) ?> ملف معدَّل في <code dir="ltr">custom/_modified_core/<?= e((string)$lastPreserved['dir']) ?></code> (<?= e(time_ago((string)($lastPreserved['at'] ?? ''))) ?>).</p>
  <?php endif; ?>
</section>

<section class="panel-card flush">
  <div style="padding:20px 24px 12px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div class="card-head" style="margin:0"><h3>النسخ الاحتياطية الكاملة (ملفات + قاعدة بيانات)</h3></div>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="backup_now">
      <button class="btn btn-primary" type="submit"><?= icon('archive', 17) ?> إنشاء نسخة احتياطية الآن</button></form>
  </div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>اسم النسخة</th><th>الحجم</th><th>التاريخ</th><th class="t-end">إجراءات</th></tr></thead>
    <tbody>
    <?php foreach ($backups as $b): ?>
      <tr>
        <td dir="ltr" style="text-align:right"><b><?= e($b['name']) ?></b><?php if (in_array($b['name'], $r2Names, true)): ?> <span class="badge b-green">R2</span><?php endif; ?></td>
        <td><?= e(format_bytes($b['size'])) ?></td>
        <td class="nowrap"><?= e($b['date']) ?></td>
        <td class="t-end"><div class="row-actions">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="download_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
            <button class="ib" type="submit" title="تنزيل"><?= icon('download', 16) ?></button></form>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="restore_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
            <button class="ib ok" type="submit" title="استرجاع" data-confirm="استرجاع الملفات وقاعدة البيانات من هذه النسخة؟"><?= icon('undo', 16) ?></button></form>
          <?php if (r2_backup_on() && !$r2BackupError && !in_array($b['name'], $r2Names, true)): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="r2_push_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
            <button class="ib" type="submit" title="رفع إلى R2"><?= icon('upload', 16) ?></button></form>
          <?php endif; ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
            <button class="ib danger" type="submit" title="حذف" data-confirm="حذف هذه النسخة الاحتياطية؟"><?= icon('trash', 16) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$backups): ?><tr><td colspan="4" class="muted-center">لا توجد نسخ احتياطية محفوظة بعد.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php if (r2_backup_on()): ?>
<section class="panel-card flush" id="r2backups">
  <div style="padding:20px 24px 12px">
    <div class="card-head" style="margin:0"><h3>النسخ الاحتياطية على Cloudflare R2</h3><span class="badge b-green"><?= count($r2Backups) ?> نسخة · تُحفظ آخر <?= (int)r2_conf()['backup_keep'] ?></span></div>
  </div>
  <?php if ($r2BackupError): ?>
    <div class="flash flash-error" style="margin:0 24px 14px"><?= icon('alert', 18) ?><span><?= e($r2BackupError) ?></span></div>
  <?php endif; ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>اسم النسخة</th><th>الحجم</th><th>التاريخ</th><th class="t-end">إجراءات</th></tr></thead>
    <tbody>
    <?php foreach ($r2Backups as $b): ?>
      <tr>
        <td dir="ltr" style="text-align:right"><b><?= e($b['name']) ?></b></td>
        <td><?= e(format_bytes((int)$b['size'])) ?></td>
        <td class="nowrap"><?= e(date('Y-m-d H:i:s', (int)$b['time'])) ?></td>
        <td class="t-end"><div class="row-actions">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="r2_download_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
            <button class="ib" type="submit" title="تنزيل"><?= icon('download', 16) ?></button></form>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="r2_restore_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
            <button class="ib ok" type="submit" title="استرجاع" data-confirm="تنزيل هذه النسخة من R2 واسترجاع الملفات وقاعدة البيانات منها؟"><?= icon('undo', 16) ?></button></form>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="r2_delete_backup"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
            <button class="ib danger" type="submit" title="حذف من R2" data-confirm="حذف هذه النسخة من R2 نهائياً؟"><?= icon('trash', 16) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$r2Backups && !$r2BackupError): ?><tr><td colspan="4" class="muted-center">لا توجد نسخ على R2 بعد. أي نسخة جديدة (يدوية أو قبل التحديث أو تلقائية) تُرفع إليها.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
<?php panel_end(); ?>