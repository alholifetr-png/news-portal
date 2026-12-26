<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/plugins.php
 *  Description : صفحة الإضافات: رفع/تفعيل/حذف وتحديد المواضع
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

if ($action === 'upload_plugin') {
    if (!plugin_upload_enabled()) {
        flash('error', 'رفع الإضافات معطَّل على هذا الموقع (plugin_upload في config.php، أو إضافة ZipArchive غير متوفرة).');
        redirect(panel_url('plugins.php'));
    }
    // الإضافة شيفرة PHP بكامل الصلاحيات: نطلب كلمة مرور المدير مجدداً (يمنع الاستغلال بجلسة مفتوحة/مسروقة)
    $pwRow = db_row('SELECT password_hash FROM users WHERE id = ?', [(int)$user['id']]);
    if (login_locked('pw_' . (int)$user['id'])) {
        flash('error', 'محاولات كثيرة. انتظر 15 دقيقة ثم أعد المحاولة.');
        redirect(panel_url('plugins.php'));
    }
    if (!$pwRow || !password_verify((string)($_POST['confirm_password'] ?? ''), (string)$pwRow['password_hash'])) {
        record_failed_login('pw_' . (int)$user['id']);
        flash('error', 'كلمة المرور غير صحيحة — لم يتم رفع الإضافة.');
        redirect(panel_url('plugins.php'));
    }
    $f = $_FILES['plugin_zip'] ?? [];
    $code = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        flash('error', plugin_upload_error_message($code));
    } elseif (!preg_match('/\.zip$/i', (string)($f['name'] ?? '')) || !is_uploaded_file((string)$f['tmp_name'])) {
        flash('error', 'الملف المرفوع يجب أن يكون بصيغة ZIP.');
    } else {
        try {
            $r = plugin_install_from_zip((string)$f['tmp_name'], (string)$f['name'], trim(post_str('plugin_slug')), isset($_POST['allow_replace']));
            log_activity('plugin.upload', 'plugin', null, $r['slug'] . ' v' . $r['version'] . ($r['replaced'] ? ' (استبدال v' . ($r['old_version'] ?: '?') . ')' : ''));
            flash('success', ($r['replaced'] ? 'تم تحديث الإضافة «' : 'تم رفع الإضافة «') . $r['name'] . '» (v' . $r['version'] . ') — ' . ($r['replaced'] ? 'النسخة السابقة محفوظة في مجلد النسخ الاحتياطي. ' : 'ثُبّتت في ' . $r['path'] . ' — فعّلها من القائمة أدناه. ') . 'لم تُفعَّل تلقائياً' . ($r['replaced'] ? ' إن كانت معطّلة.' : '.'));
            if ($r['warning']) {
                flash('warn', 'تنبيه توافق: ' . $r['warning']);
            }
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
    }
    redirect(panel_url('plugins.php'));
}

if ($action === 'remove_plugin') {
    $slug = post_str('slug');
    $res = plugin_uninstall_full($slug);
    if (is_string($res)) {
        flash('error', $res);
    } else {
        log_activity('plugin.remove', 'plugin', null, $slug);
        flash('success', "تم حذف الإضافة «{$slug}» بالكامل: الملفات، و{$res['tables']} جدول، و{$res['settings']} إعداد" . ($res['widgets'] ? '، ومواضعها في الرئيسية' : '') . '. (نسخة أمان من ملفاتها في مجلد النسخ الاحتياطي.)');
    }
    redirect(panel_url('plugins.php'));
}

if ($action === 'save_placement') {
    $in = [];
    foreach ((array)($_POST['zone'] ?? []) as $id => $zone) {
        if (is_string($id) && isset($GLOBALS['__ext_widgets'][$id])) {
            $in[$id] = ['zone' => is_string($zone) ? $zone : '', 'order' => (int)(((array)($_POST['order'] ?? []))[$id] ?? 10)];
        }
    }
    ext_widget_save_placements($in);
    log_activity('plugin.placement', 'plugin', null, 'تحديث مواضع الإضافات في الصفحة الرئيسية');
    flash('success', 'تم حفظ مواضع الإضافات. حدّث الصفحة الرئيسية لرؤية النتيجة.');
    redirect(panel_url('plugins.php') . '#placement');
}

if ($action === 'enable' || $action === 'disable' || $action === 'clear_error') {
    $slug = post_str('slug');
    if (!plugin_valid_slug($slug)) {
        deny('اسم إضافة غير صالح.');
    }
    if ($action === 'enable') {
        $err = plugin_enable($slug);
        if ($err) {
            flash('error', $err);
        } else {
            log_activity('plugin.enable', 'plugin', null, $slug);
            flash('success', 'تم تفعيل الإضافة. قد تحتاج لتحديث الصفحة لرؤية أثرها.');
        }
    } elseif ($action === 'disable') {
        plugin_disable($slug);
        log_activity('plugin.disable', 'plugin', null, $slug);
        flash('success', 'تم تعطيل الإضافة.');
    } else {
        plugin_clear_error($slug);
        flash('success', 'تم مسح تنبيه الخطأ.');
    }
    redirect(panel_url('plugins.php'));
}

$plugins = plugin_discover(true);
$active = plugin_active_list();
$overrides = ext_view_overrides();
$hasFunctions = is_file(custom_dir() . '/functions.php');
$hasCss = is_file(custom_dir() . '/assets/custom.css') || is_file(APP_ROOT . '/assets/css/custom.css');
$hasJs = is_file(custom_dir() . '/assets/custom.js');
$uploadOn = plugin_upload_enabled();
$widgets = $GLOBALS['__ext_widgets'];
$zones = ext_zones();
$maxUp = (string)ini_get('upload_max_filesize');

panel_begin('الإضافات والتخصيص', 'plugins');
?>
<?php if (ext_safe_mode()): ?>
  <div class="flash flash-warn"><?= icon('alert', 18) ?><span><b>الوضع الآمن مفعّل:</b> جميع الإضافات وملف <code dir="ltr">custom/functions.php</code> متوقفة حالياً (من <code dir="ltr">plugins_disabled</code> في config.php أو وجود الملف <code dir="ltr">custom/DISABLE_PLUGINS</code>).</span></div>
<?php endif; ?>

<section class="panel-card">
  <div class="card-head"><h3>الإضافات المثبّتة (<?= count($plugins) ?>)</h3>
    <span class="muted">واجهة الإضافات: API <?= (int)APP_API_VERSION ?> · النظام v<?= e(APP_VERSION) ?></span>
    <?php if ($uploadOn): ?><button class="btn btn-primary" type="button" data-plg-upload=""><?= icon('upload', 17) ?> رفع إضافة جديدة</button><?php endif; ?>
  </div>
  <?php if (!$uploadOn): ?>
    <p class="hint" style="margin-bottom:12px">رفع الإضافات من اللوحة معطَّل (إعداد <code dir="ltr">plugin_upload</code> في config.php أو إضافة ZipArchive غير متوفرة). انسخ مجلد الإضافة إلى <code dir="ltr">custom/plugins/</code> يدوياً.</p>
  <?php endif; ?>
  <?php foreach (plugin_discover_problems() as $pdir => $pwhy): ?>
    <div class="flash flash-warn" style="margin-bottom:8px"><?= icon('alert', 18) ?><span>المجلد <code dir="ltr">custom/plugins/<?= e($pdir) ?></code> لا يُعرض كإضافة: <?= e($pwhy) ?>.</span></div>
  <?php endforeach; ?>
  <?php if (!$plugins): ?>
    <?= empty_state($uploadOn ? 'لا توجد إضافات بعد. اضغط «رفع إضافة جديدة» وأرفق ملف ZIP للإضافة.' : 'لا توجد إضافات. انسخ مجلد الإضافة إلى custom/plugins/ ثم حدّث هذه الصفحة.', 'inbox') ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>الإضافة</th><th>الإصدار</th><th>الحالة</th><th class="t-end">إجراء</th></tr></thead>
    <tbody>
    <?php foreach ($plugins as $slug => $p):
        $isActive = in_array($slug, $active, true);
        $why = plugin_incompat_reason($p);
        $errInfo = plugin_error_info($slug);
    ?>
      <tr>
        <td>
          <b><?= e($p['name']) ?></b> <small class="muted" dir="ltr">(<?= e($slug) ?>)</small>
          <?php if ($p['description'] !== ''): ?><div class="muted"><?= e($p['description']) ?></div><?php endif; ?>
          <?php if ($p['author'] !== ''): ?><small class="muted">بواسطة <?= e($p['author']) ?></small><?php endif; ?>
          <?php if ($why): ?><div class="flash flash-error" style="margin-top:8px"><span><?= e($why) ?></span></div><?php endif; ?>
          <?php if ($errInfo): ?>
            <div class="flash flash-warn" style="margin-top:8px"><span><b>آخر خطأ (<?= e(time_ago($errInfo['at'] ?? '')) ?>):</b> <span dir="ltr"><?= e((string)($errInfo['msg'] ?? '')) ?></span></span>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="clear_error"><input type="hidden" name="slug" value="<?= e($slug) ?>"><button class="btn btn-ghost" type="submit">مسح</button></form>
            </div>
          <?php endif; ?>
        </td>
        <td dir="ltr"><?= e($p['version']) ?><br><small class="muted">API <?= (int)$p['requires_api'] ?></small></td>
        <td><?= $isActive ? '<span class="badge b-green">مفعّلة</span>' : '<span class="badge b-gray">معطّلة</span>' ?></td>
        <td class="t-end">
          <div class="row-actions">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="slug" value="<?= e($slug) ?>">
            <?php if ($isActive): ?>
              <button class="btn btn-soft" type="submit" name="action" value="disable">تعطيل</button>
            <?php else: ?>
              <button class="btn btn-primary" type="submit" name="action" value="enable"<?= $why ? ' disabled' : '' ?>>تفعيل</button>
            <?php endif; ?>
          </form>
          <?php if ($uploadOn): ?><button class="ib" type="button" title="رفع نسخة محدّثة من هذه الإضافة" aria-label="تحديث الإضافة" data-plg-upload="<?= e($slug) ?>"><?= icon('upload', 16) ?></button><?php endif; ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove_plugin"><input type="hidden" name="slug" value="<?= e($slug) ?>">
            <button class="ib danger" type="submit" title="حذف الإضافة نهائياً" aria-label="حذف الإضافة" data-confirm="حذف الإضافة «<?= e($p['name']) ?>» نهائياً؟ سيُحذف كل شيء: ملفاتها وجداولها وإعداداتها وبياناتها ومواضعها في الرئيسية، ولا يمكن التراجع عن حذف البيانات."><?= icon('trash', 16) ?></button></form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="panel-card" id="placement">
  <div class="card-head"><h3>مواضع الإضافات في الصفحة الرئيسية</h3>
    <a class="btn btn-ghost" href="<?= e(url('index.php') . '?ext_zones=1') ?>" target="_blank" rel="noopener"><?= icon('external', 16) ?> معاينة المواضع على الموقع</a>
  </div>
  <?php if (!$widgets): ?>
    <p class="hint">لا توجد إضافات مفعّلة تعرض ودجتات في الصفحة الرئيسية حالياً. الإضافة التي تسجّل ودجتاً عبر <code dir="ltr">register_widget()</code> تظهر هنا فتختار مكانها وترتيبها دون لمس الكود (انظر <code dir="ltr">docs/HOOKS.md</code>). اختياراتك محفوظة في قاعدة البيانات فلا تضيع عند تحديث النظام أو الإضافة.</p>
  <?php else: ?>
    <?php
      // خريطة مبسّطة للصفحة الرئيسية: مواضع بعرض كامل، ثم عمود أخبار + شريط جانبي، ثم مواضع بعرض كامل
      $zonePlaced = [];
      foreach ($widgets as $wid => $w) {
          $pz = ext_widget_placement($wid)['zone'];
          if ($pz !== '') { $zonePlaced[$pz][] = (string)($w['opts']['title'] ?? $wid); }
      }
      $pre = $main = $side = $post = [];
      $seenCols = false;
      foreach ($zones as $zk => $z) {
          if ($z['area'] === 'main') { $main[$zk] = $z; $seenCols = true; }
          elseif ($z['area'] === 'side') { $side[$zk] = $z; $seenCols = true; }
          elseif ($seenCols) { $post[$zk] = $z; }
          else { $pre[$zk] = $z; }
      }
      $box = function (string $zk, array $z) use ($zonePlaced): string {
          $h = '<div class="zm-box"><b>' . e($z['label']) . '</b><small dir="ltr">' . e($zk) . '</small>';
          foreach ($zonePlaced[$zk] ?? [] as $t) { $h .= '<span class="zm-chip">' . e($t) . '</span>'; }
          return $h . '</div>';
      };
    ?>
    <div class="zone-map" aria-label="خريطة مواضع الصفحة الرئيسية">
      <?php foreach ($pre as $zk => $z) echo $box($zk, $z); ?>
      <?php if ($main || $side): ?>
      <div class="zm-cols">
        <div class="zm-main"><?php foreach ($main as $zk => $z) echo $box($zk, $z); ?></div>
        <div class="zm-side"><?php foreach ($side as $zk => $z) echo $box($zk, $z); ?></div>
      </div>
      <?php endif; ?>
      <?php foreach ($post as $zk => $z) echo $box($zk, $z); ?>
    </div>

    <form method="post" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="action" value="save_placement">
      <div class="table-wrap"><table class="table">
        <thead><tr><th>الودجت</th><th>الموضع في الصفحة الرئيسية</th><th style="width:110px">الترتيب</th></tr></thead>
        <tbody>
        <?php foreach ($widgets as $wid => $w):
            $pl = ext_widget_placement($wid);
            $own = (string)($w['owner'] ?? '');
            $ownName = $own === 'functions.php' ? 'custom/functions.php' : (string)($plugins[$own]['name'] ?? $own);
        ?>
          <tr>
            <td><b><?= e((string)($w['opts']['title'] ?? $wid)) ?></b> <small class="muted" dir="ltr">(<?= e($wid) ?>)</small>
              <?php if (!empty($w['opts']['description'])): ?><div class="muted"><?= e((string)$w['opts']['description']) ?></div><?php endif; ?>
              <small class="muted">من: <?= e($ownName) ?></small></td>
            <td>
              <select class="in" name="zone[<?= e($wid) ?>]" aria-label="الموضع">
                <option value=""<?= $pl['zone'] === '' ? ' selected' : '' ?>>— مخفي (لا يظهر) —</option>
                <?php foreach ($zones as $zk => $z): ?>
                  <option value="<?= e($zk) ?>"<?= $pl['zone'] === $zk ? ' selected' : '' ?>><?= e($z['label']) ?> — <?= e($zk) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($pl['source'] === 'default' && $pl['zone'] !== ''): ?><small class="muted">موضع افتراضي من الإضافة</small><?php endif; ?>
              <?php if ($pl['source'] === 'default' && $pl['zone'] === ''): ?><small class="muted">لم يُحدَّد موضع بعد — الودجت غير ظاهر</small><?php endif; ?>
            </td>
            <td><input class="in" type="number" name="order[<?= e($wid) ?>]" value="<?= (int)$pl['order'] ?>" min="-999" max="999" aria-label="الترتيب"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="hint">الترتيب الأصغر يظهر أولاً داخل الموضع الواحد. اختياراتك تبقى محفوظة حتى لو عطّلت الإضافة مؤقتاً أو حدّثت النظام.</p>
      <div class="btn-row" style="margin-top:12px"><button class="btn btn-primary" type="submit">حفظ المواضع</button></div>
    </form>
  <?php endif; ?>
</section>

<section class="panel-card">
  <div class="card-head"><h3>تخصيصات العميل (محفوظة عند التحديث)</h3></div>
  <ul class="timeline">
    <li><span class="dot"></span><div><b>custom/functions.php</b> — <?= $hasFunctions ? 'موجود ويُحمَّل' : 'غير موجود (اختياري)' ?></div></li>
    <li><span class="dot"></span><div><b>أنماط الموقع</b> (custom/assets/custom.css أو assets/css/custom.css) — <?= $hasCss ? 'موجودة' : 'غير موجودة' ?></div></li>
    <li><span class="dot"></span><div><b>سكربت الموقع</b> (custom/assets/custom.js) — <?= $hasJs ? 'موجود' : 'غير موجود' ?></div></li>
    <li><span class="dot"></span><div><b>تجاوزات القوالب</b> (custom/views/partials/) — <?= $overrides ? e(implode('، ', $overrides)) : 'لا يوجد' ?></div></li>
  </ul>
  <?php if ($overrides): ?>
    <div class="flash flash-warn"><?= icon('alert', 18) ?><span>تجاوز القوالب يعني أن نسختك لا تتلقى تحسينات الأصل تلقائياً. بعد كل تحديث للنظام راجع الفروقات (انظر docs/EXTENDING.md)، أو استبدله بخطافات.</span></div>
  <?php endif; ?>
</section>

<?php if (!empty($GLOBALS['__hook_errors'])): ?>
<section class="panel-card">
  <div class="card-head"><h3>أخطاء الخطافات في هذا الطلب</h3></div>
  <ul class="timeline"><?php foreach (array_slice($GLOBALS['__hook_errors'], 0, 10) as $m): ?><li><span class="dot"></span><div dir="ltr"><?= e($m) ?></div></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<section class="panel-card">
  <div class="card-head"><h3>ملاحظات أمنية</h3></div>
  <p class="muted">الإضافة هي شيفرة PHP تعمل بكامل صلاحيات الموقع، فارفع الإضافات من مصدر موثوق فقط. يتطلب الرفع كلمة مرور المدير، ويُفحص الملف (مسارات آمنة، لا روابط رمزية، لا ملفات خادم، وفحص صياغة PHP) ولا تُفعَّل الإضافة تلقائياً بعد الرفع. إن تعطّل الموقع بسبب إضافة، أنشئ ملفاً فارغاً باسم <code dir="ltr">custom/DISABLE_PLUGINS</code> لإيقافها كلها مؤقتاً. الإضافة التي تسبب خطأً قاتلاً تُعطَّل تلقائياً. لمنع الرفع من اللوحة كلياً ضع <code dir="ltr">'plugin_upload' =&gt; false</code> في config.php.</p>
</section>

<?php if ($uploadOn): ?>
<dialog class="modal" id="plg-upload-modal" onclick="if(event.target===this)this.close()">
  <form method="post" enctype="multipart/form-data" class="modal-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload_plugin">
    <div class="modal-head">
      <h3 id="plg-upload-title">رفع إضافة جديدة</h3>
      <button type="button" class="ib" onclick="this.closest('dialog').close()" aria-label="إغلاق"><?= icon('close', 18) ?></button>
    </div>
    <label class="lbl" for="plg-zip">ملف الإضافة (ZIP)</label>
    <input class="in" id="plg-zip" type="file" name="plugin_zip" accept=".zip,application/zip" required>
    <p class="hint">يجب أن يحوي الملف <code dir="ltr">plugin.php</code> بترويسة <code dir="ltr">Plugin Name:</code> في جذره أو داخل مجلد واحد. الحد الأقصى في هذا الخادم: <b dir="ltr"><?= e($maxUp) ?></b>.</p>
    <label class="lbl" for="plg-slug">اسم المجلد <small>(اختياري — يُستنتج من اسم الملف)</small></label>
    <input class="in" id="plg-slug" dir="ltr" type="text" name="plugin_slug" maxlength="50" placeholder="my-plugin" pattern="[A-Za-z0-9_\-]*" autocomplete="off">
    <label class="chk"><input type="checkbox" name="allow_replace" id="plg-replace" value="1"><span>استبدال الإضافة المثبّتة بنفس الاسم (تُحفظ النسخة القديمة احتياطياً وتبقى إعدادات الإضافة وبياناتها)</span></label>
    <label class="lbl" for="plg-pw">كلمة مرور المدير <small>(للتأكيد)</small></label>
    <input class="in" id="plg-pw" type="password" name="confirm_password" autocomplete="current-password" required>
    <div class="modal-foot">
      <button class="btn btn-primary" type="submit"><?= icon('upload', 16) ?> رفع الإضافة</button>
      <button class="btn btn-ghost" type="button" onclick="this.closest('dialog').close()">إلغاء</button>
    </div>
  </form>
</dialog>
<script>
(function () {
  var dlg = document.getElementById('plg-upload-modal');
  if (!dlg) return;
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-plg-upload]');
    if (!b) return;
    var slug = b.getAttribute('data-plg-upload') || '';
    document.getElementById('plg-slug').value = slug;
    document.getElementById('plg-replace').checked = slug !== '';
    document.getElementById('plg-upload-title').textContent = slug ? 'تحديث الإضافة: ' + slug : 'رفع إضافة جديدة';
    dlg.showModal();
  });
})();
</script>
<?php endif; ?>
<?php panel_end(); ?>
