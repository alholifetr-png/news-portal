<?php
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

$plugins = plugins_discover();
$active = active_plugins();

$action = panel_post_action();
if ($action !== '') {
    if ($action === 'upload') {
        $f = $_FILES['plugin_file'] ?? [];
        if (empty($f['tmp_name']) || (int)($f['error'] ?? 4) !== UPLOAD_ERR_OK) {
            flash('error', 'اختر ملف إضافة صالح (.php أو .zip).');
            redirect(panel_url('plugins.php'));
        }
        $origName = (string)($f['name'] ?? '');
        $size = (int)($f['size'] ?? 0);
        if ($size < 10 || $size > 5 * 1048576) {
            flash('error', 'حجم ملف الإضافة يجب ألا يتجاوز 5 م.ب.');
            redirect(panel_url('plugins.php'));
        }

        plugins_ensure_dirs();
        $pDir = plugins_dir();

        try {
            if (preg_match('/\.php$/i', $origName)) {
                $base = trim((string)preg_replace('/[^A-Za-z0-9_\-]+/', '-', pathinfo($origName, PATHINFO_FILENAME)), '-');
                if ($base === '') {
                    throw new RuntimeException('اسم ملف الإضافة غير صالح (استخدم أحرفاً إنجليزية وأرقاماً).');
                }
                $head = (string)file_get_contents((string)$f['tmp_name'], false, null, 0, 4096);
                if (stripos($head, 'Plugin Name:') === false) {
                    throw new RuntimeException('ملف PHP لا يحتوي على ترويسة التعريف (Plugin Name:).');
                }
                $dest = $pDir . '/' . $base . '.php';
                if (!@move_uploaded_file((string)$f['tmp_name'], $dest)) {
                    throw new RuntimeException('تعذّر حفظ ملف الإضافة في مجلد plugins/.');
                }
                @chmod($dest, 0644);
                log_activity('settings.update', 'plugin', null, 'رفع إضافة: ' . $base . '.php');
                flash('success', 'تم رفع الإضافة (' . $base . '.php) بنجاح. يمكنك تفعيلها الآن.');
            } elseif (preg_match('/\.zip$/i', $origName)) {
                if (!class_exists('ZipArchive')) {
                    throw new RuntimeException('إضافة ZipArchive غير مفعّلة على السيرفر.');
                }
                $zip = new ZipArchive();
                if ($zip->open((string)$f['tmp_name']) !== true) {
                    throw new RuntimeException('ملف ZIP غير صالح أو تالف.');
                }
                if ($zip->numFiles > 300) {
                    $zip->close();
                    throw new RuntimeException('عدد الملفات داخل الحزمة كبير جداً.');
                }
                $total = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $nm = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                    if ($nm === '' || $nm[0] === '/' || preg_match('~(^|/)\.\.(/|$)~', $nm) || strpos($nm, "\0") !== false || preg_match('~^[A-Za-z]:~', $nm)) {
                        $zip->close();
                        throw new RuntimeException('الحزمة تحتوي على مسار غير آمن.');
                    }
                    $st = $zip->statIndex($i);
                    $total += (int)($st['size'] ?? 0);
                    if ($total > 10 * 1048576) {
                        $zip->close();
                        throw new RuntimeException('حجم الإضافة بعد فك الضغط كبير جداً.');
                    }
                }
                $stage = APP_ROOT . '/cache/stage_pl_' . bin2hex(random_bytes(5));
                if (!@mkdir($stage, 0755, true) || !$zip->extractTo($stage)) {
                    $zip->close();
                    updater_rrmdir($stage);
                    throw new RuntimeException('فشل فك ضغط حزمة الإضافة.');
                }
                $zip->close();

                try {
                    $entries = array_values(array_diff(scandir($stage) ?: [], ['.', '..']));
                    $installedName = '';
                    if (count($entries) === 1 && is_dir($stage . '/' . $entries[0]) && is_file($stage . '/' . $entries[0] . '/plugin.php')) {
                        $folder = preg_replace('/[^A-Za-z0-9_\-]/', '-', $entries[0]);
                        $head = (string)file_get_contents($stage . '/' . $entries[0] . '/plugin.php', false, null, 0, 4096);
                        if ($folder === '' || stripos($head, 'Plugin Name:') === false) {
                            throw new RuntimeException('ملف plugin.php داخل المجلد لا يحتوي على Plugin Name:.');
                        }
                        $destDir = $pDir . '/' . $folder;
                        if (is_dir($destDir)) {
                            updater_rrmdir($destDir);
                        }
                        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage . '/' . $entries[0], FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
                        $baseNorm = str_replace('\\', '/', (string)realpath($stage . '/' . $entries[0]));
                        foreach ($it as $item) {
                            if (!$item->isFile()) continue;
                            $rel = ltrim(substr(str_replace('\\', '/', $item->getPathname()), strlen($baseNorm)), '/');
                            $d = dirname($destDir . '/' . $rel);
                            if (!is_dir($d)) @mkdir($d, 0755, true);
                            @copy($item->getPathname(), $destDir . '/' . $rel);
                        }
                        $installedName = $folder . '/plugin.php';
                    } elseif (count($entries) === 1 && is_file($stage . '/' . $entries[0]) && preg_match('/\.php$/i', $entries[0])) {
                        $base = trim((string)preg_replace('/[^A-Za-z0-9_\-]+/', '-', pathinfo($entries[0], PATHINFO_FILENAME)), '-');
                        $head = (string)file_get_contents($stage . '/' . $entries[0], false, null, 0, 4096);
                        if ($base === '' || stripos($head, 'Plugin Name:') === false) {
                            throw new RuntimeException('ملف PHP داخل الحزمة لا يحتوي على Plugin Name:.');
                        }
                        @copy($stage . '/' . $entries[0], $pDir . '/' . $base . '.php');
                        $installedName = $base . '.php';
                    } else {
                        throw new RuntimeException('صيغة الحزمة غير مدعومة: يجب أن تحتوي على ملف .php واحد أو مجلد واحد بداخله plugin.php.');
                    }
                    log_activity('settings.update', 'plugin', null, 'رفع إضافة ZIP: ' . $installedName);
                    flash('success', 'تم رفع الإضافة (' . $installedName . ') بنجاح. يمكنك تفعيلها الآن.');
                } finally {
                    updater_rrmdir($stage);
                }
            } else {
                throw new RuntimeException('يُسمح برفع ملفات .php أو .zip فقط.');
            }
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect(panel_url('plugins.php'));
    }

    $slug = post_str('slug');
    if (!isset($plugins[$slug])) {
        flash('error', 'الإضافة غير موجودة في مجلد plugins/.');
        redirect(panel_url('plugins.php'));
    }

    if ($action === 'activate') {
        if (!in_array($slug, $active, true)) {
            $active[] = $slug;
            set_active_plugins($active);
            try {
                require_once $plugins[$slug]['file'];
                do_action('plugin.activated:' . $slug);
                do_action('plugin.activated', $slug);
            } catch (Throwable $e) {
                error_log("Plugin activate [{$slug}] error: " . $e->getMessage());
            }
            log_activity('settings.update', 'plugin', null, 'تفعيل إضافة: ' . $plugins[$slug]['name']);
            flash('success', 'تم تفعيل الإضافة: ' . $plugins[$slug]['name']);
        }
    } elseif ($action === 'deactivate') {
        $active = array_values(array_filter($active, fn($s) => $s !== $slug));
        set_active_plugins($active);
        do_action('plugin.deactivated:' . $slug);
        do_action('plugin.deactivated', $slug);
        log_activity('settings.update', 'plugin', null, 'تعطيل إضافة: ' . $plugins[$slug]['name']);
        flash('success', 'تم تعطيل الإضافة: ' . $plugins[$slug]['name']);
    }
    redirect(panel_url('plugins.php'));
}

$safeMode = cfg('disable_plugins', false) === true;
$hasHooksFile = is_file(custom_dir() . '/hooks.php');
$hasCustomCss = is_file(APP_ROOT . '/assets/css/custom.css');
$hasCustomJs = is_file(APP_ROOT . '/assets/js/custom.js');

panel_begin('الإضافات والخطافات', 'plugins');
?>
<?php if ($safeMode): ?>
  <div class="flash flash-warn"><?= icon('alert', 18) ?><span>وضع الطوارئ مفعّل حالياً (<code dir="ltr">disable_plugins = true</code> في <code dir="ltr">config.php</code>) — جميع الإضافات والخطافات متوقفة مؤقتاً.</span></div>
<?php endif; ?>

<section class="panel-card">
  <div class="card-head"><h3>رفع إضافة جديدة</h3></div>
  <form method="post" enctype="multipart/form-data" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <input class="in" type="file" name="plugin_file" accept=".php,.zip,application/zip" style="max-width:420px" required>
    <button class="btn btn-primary" type="submit"><?= icon('upload', 17) ?> رفع الإضافة</button>
    <small class="hint" style="margin:0">ارفع ملف <code>.php</code> واحد أو حزمة <code>.zip</code> تحتوي على الإضافة.</small>
  </form>
</section>

<section class="panel-card flush">
  <div style="padding:20px 24px 12px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div class="card-head" style="margin:0"><h3>الإضافات المثبتة في <code dir="ltr">plugins/</code></h3></div>
    <span class="badge b-green"><?= count($active) ?> مفعّلة من <?= count($plugins) ?></span>
  </div>
  <?php if ($plugins): ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>الإضافة</th><th>الوصف</th><th>الإصدار</th><th>الحالة</th><th class="t-end">إجراء</th></tr></thead>
    <tbody>
    <?php foreach ($plugins as $slug => $p): $isOn = in_array($slug, $active, true); ?>
      <tr>
        <td>
          <b><?= e($p['name']) ?></b>
          <small class="t-sub" dir="ltr" style="text-align:right"><?= e($slug) ?><?= $p['author'] ? ' · ' . e($p['author']) : '' ?></small>
        </td>
        <td><?= e($p['description'] ?: '—') ?></td>
        <td dir="ltr" style="text-align:right"><?= e($p['version']) ?></td>
        <td><?= $isOn ? '<span class="badge b-green">مفعّلة</span>' : '<span class="badge b-gray">معطّلة</span>' ?></td>
        <td class="t-end">
          <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="slug" value="<?= e($slug) ?>">
            <?php if ($isOn): ?>
              <input type="hidden" name="action" value="deactivate">
              <button class="btn btn-warn" style="padding:6px 14px;font-size:13px" type="submit">تعطيل</button>
            <?php else: ?>
              <input type="hidden" name="action" value="activate">
              <button class="btn btn-primary" style="padding:6px 14px;font-size:13px" type="submit">تفعيل</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?>
    <div class="empty-p"><?= icon('grid', 44) ?><p>لا توجد إضافات داخل المجلد <code dir="ltr">plugins/</code> بعد.</p></div>
  <?php endif; ?>
</section>

<div class="grid-2">
  <section class="panel-card">
    <div class="card-head"><h3>ملفات التخصيص المحمية من التحديث</h3></div>
    <table class="table table-compact">
      <tbody>
        <tr><td><code dir="ltr">plugins/</code></td><td>مجلد الإضافات المستقلة</td><td class="t-end"><span class="badge b-green">محمي</span></td></tr>
        <tr><td><code dir="ltr">custom/hooks.php</code></td><td>ملف الخطافات السريع</td><td class="t-end"><?= $hasHooksFile ? '<span class="badge b-green">موجود</span>' : '<span class="badge b-gray">غير منشأ</span>' ?></td></tr>
        <tr><td><code dir="ltr">assets/css/custom.css</code></td><td>تنسيقات CSS المخصصة</td><td class="t-end"><?= $hasCustomCss ? '<span class="badge b-green">موجود</span>' : '<span class="badge b-gray">غير منشأ</span>' ?></td></tr>
        <tr><td><code dir="ltr">assets/js/custom.js</code></td><td>أكواد JS المخصصة للواجهة</td><td class="t-end"><?= $hasCustomJs ? '<span class="badge b-green">موجود</span>' : '<span class="badge b-gray">غير منشأ</span>' ?></td></tr>
      </tbody>
    </table>
    <p class="hint" style="margin-top:12px">جميع المسارات أعلاه لا تُمس عند تثبيت تحديثات النظام، وتدخل تلقائياً في النسخ الاحتياطية.</p>
  </section>

  <section class="panel-card">
    <div class="card-head"><h3>مرجع سريع للمطور</h3></div>
    <p class="hint" style="line-height:1.9">
      • أضف إضافتك برفع ملف <code dir="ltr">.php</code> أو <code dir="ltr">.zip</code> من الأعلى.<br>
      • أضف صفحة عامة عبر <code dir="ltr">addon.php?page=slug</code> وخطاف <code dir="ltr">front.addon_page:slug</code>.<br>
      • أضف صفحة لوحة عبر <code dir="ltr">admin/addon.php?page=slug</code> وخطاف <code dir="ltr">panel.addon_page:slug</code>.<br>
      • في حالات الطوارئ لتعطيل كل الإضافات أضف <code dir="ltr">'disable_plugins' =&gt; true</code> داخل <code dir="ltr">includes/config.php</code>.
    </p>
  </section>
</div>
<?php panel_end(); ?>