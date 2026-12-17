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
      • أضف إضافتك في <code dir="ltr">plugins/my-addon.php</code> أو <code dir="ltr">plugins/my-addon/plugin.php</code>.<br>
      • أضف صفحة عامة عبر <code dir="ltr">addon.php?page=slug</code> وخطاف <code dir="ltr">front.addon_page:slug</code>.<br>
      • أضف صفحة لوحة عبر <code dir="ltr">admin/addon.php?page=slug</code> وخطاف <code dir="ltr">panel.addon_page:slug</code>.<br>
      • في حالات الطوارئ لتعطيل كل الإضافات أضف <code dir="ltr">'disable_plugins' =&gt; true</code> داخل <code dir="ltr">includes/config.php</code>.
    </p>
  </section>
</div>
<?php panel_end(); ?>