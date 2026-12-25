<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/categories.php
 *  Description : صفحة التصنيفات
 *  Version     : 1.10.0 (Hooks API 1)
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
if ($action !== '') {
    $id = post_int('id');
    if ($action === 'save') {
        $name = mb_substr(post_str('name'), 0, 120);
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', post_str('color')) ? post_str('color') : '#0c7048';
        if ($name === '') {
            flash('error', 'اسم التصنيف مطلوب.');
            panel_back('categories.php');
        }
        $rawLink = (string)preg_replace('/[\x00-\x20\x7F]+/', '', post_str('link_url'));
        $linkUrl = null;
        if ($rawLink !== '') {
            $okLink = preg_match('~^https?://~i', $rawLink) || (strpos($rawLink, '..') === false && !preg_match('~^(javascript|data|vbscript):~i', $rawLink));
            if (!$okLink) {
                flash('error', 'الرابط المخصّص غير صالح.');
                panel_back('categories.php');
            }
            $linkUrl = mb_substr($rawLink, 0, 500);
        }

        $data = [
            'name'        => $name,
            'description' => mb_substr(post_str('description'), 0, 250) ?: null,
            'link_url'    => $linkUrl,
            'color'       => $color,
            'sort_order'  => post_int('sort_order'),
            'is_active'   => isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($id && db_val('SELECT COUNT(*) FROM categories WHERE id = ?', [$id])) {
            $data['slug'] = unique_slug('categories', 'slug', $name, $id);
            db_update('categories', $data, 'id = ?', [$id]);
            log_activity('category.update', 'category', $id, $name);
            flash('success', 'تم تحديث التصنيف.');
        } else {
            $data['slug'] = unique_slug('categories', 'slug', $name);
            $data['created_at'] = now();
            $nid = db_insert('categories', $data);
            log_activity('category.create', 'category', $nid, $name);
            flash('success', 'تمت إضافة التصنيف.');
        }
    } elseif ($action === 'delete') {
        $c = category_by_id($id);
        if ($c) {
            db_update('news', ['category_id' => null], 'category_id = ?', [$id]);
            db_delete('categories', 'id = ?', [$id]);
            log_activity('category.delete', 'category', $id, (string)$c['name']);
            flash('success', 'حُذف التصنيف، وأصبحت أخباره بدون تصنيف.');
        }
    }
    panel_back('categories.php');
}

$editId = get_int('edit');
$edit = $editId ? category_by_id($editId) : null;
$cats = db_all('SELECT c.*, (SELECT COUNT(*) FROM news n WHERE n.category_id = c.id) AS news_count FROM categories c ORDER BY c.sort_order, c.id');

panel_begin('التصنيفات', 'categories');
?>
<div class="grid-side">
  <section class="panel-card">
    <div class="card-head"><h3><?= $edit ? 'تعديل التصنيف' : 'تصنيف جديد' ?></h3><?php if ($edit): ?><a href="<?= e(panel_url('categories.php')) ?>">إلغاء</a><?php endif; ?></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <label class="lbl">اسم التصنيف</label><input class="in" name="name" value="<?= e($edit['name'] ?? '') ?>" maxlength="120" required>
      <label class="lbl">الوصف <small>(اختياري)</small></label><input class="in" name="description" value="<?= e($edit['description'] ?? '') ?>" maxlength="250">
      <label class="lbl">رابط مخصّص <small>(اختياري — اتركه فارغاً للتصنيف الإخباري العادي)</small></label>
      <input class="in" dir="ltr" name="link_url" value="<?= e($edit['link_url'] ?? '') ?>" maxlength="500" placeholder="https://... أو /page.php">
      <div class="form-grid">
        <div><label class="lbl">اللون</label><input class="in in-color" type="color" name="color" value="<?= e($edit['color'] ?? '#0c7048') ?>"></div>
        <div><label class="lbl">الترتيب</label><input class="in" type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? count($cats) + 1) ?>"></div>
      </div>
      <label class="chk"><input type="checkbox" name="is_active" value="1" <?= !$edit || $edit['is_active'] ? 'checked' : '' ?>><span>ظاهر في قائمة الموقع</span></label>
      <div class="btn-row" style="margin-top:14px"><button class="btn btn-primary" type="submit"><?= $edit ? 'حفظ' : 'إضافة' ?></button></div>
    </form>
  </section>

  <section class="panel-card flush">
    <div class="table-wrap"><table class="table">
      <thead><tr><th>التصنيف</th><th>الأخبار</th><th>الترتيب</th><th>الحالة</th><th class="t-end">إجراءات</th></tr></thead>
      <tbody>
      <?php foreach ($cats as $c): ?>
        <tr>
          <td>
            <span class="cat-dot" style="--c:<?= e($c['color']) ?>"></span><b><?= e($c['name']) ?></b>
            <?php if (!empty($c['link_url'])): ?><span class="mini mini-gold" style="margin-inline-start:6px"><?= icon('link', 11) ?> رابط</span><?php endif; ?>
            <?php if ($c['description']): ?><small class="t-sub"><?= e($c['description']) ?></small><?php endif; ?>
            <?php if (!empty($c['link_url'])): ?><small class="t-sub" dir="ltr" style="text-align:right"><?= e($c['link_url']) ?></small><?php endif; ?>
          </td>
          <td><?= (int)$c['news_count'] ?></td>
          <td><?= (int)$c['sort_order'] ?></td>
          <td><?= $c['is_active'] ? '<span class="badge b-green">ظاهر</span>' : '<span class="badge b-gray">مخفي</span>' ?></td>
          <td class="t-end"><div class="row-actions">
            <a class="ib" title="تعديل" href="<?= e(panel_url('categories.php?edit=' . (int)$c['id'])) ?>"><?= icon('edit', 16) ?></a>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button class="ib danger" type="submit" title="حذف" data-confirm="حذف التصنيف؟ ستبقى أخباره بدون تصنيف."><?= icon('trash', 16) ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$cats): ?><tr><td colspan="5" class="muted-center">لا توجد تصنيفات.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php panel_end(); ?>