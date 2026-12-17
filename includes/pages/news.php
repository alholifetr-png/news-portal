<?php
declare(strict_types=1);
if (!defined('PANEL')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';
$user = require_panel(PANEL);
$uid = (int)$user['id'];
$seeAll = can('news.view_all');

/* ---------- الإجراءات ---------- */
$action = panel_post_action();
if ($action !== '') {
    $id = post_int('id');
    $n = db_row('SELECT * FROM news WHERE id = ?', [$id]);
    if (!$n) {
        flash('error', 'الخبر غير موجود.');
        panel_back('news.php');
    }
    $isOwner = (int)$n['author_id'] === $uid;
    if (!$seeAll && !$isOwner) {
        deny();
    }
    $t = (string)$n['title'];

    switch ($action) {
        case 'delete':
            if (!can('news.delete', $n)) {
                deny();
            }
            db_delete('news_tags', 'news_id = ?', [$id]);
            db_delete('news_revisions', 'news_id = ?', [$id]);
            db_delete('news', 'id = ?', [$id]);
            do_action('news.deleted', $id, $n);
            log_activity('news.delete', 'news', $id, $t);
            flash('success', 'تم حذف الخبر.');
            break;
        case 'submit':
            if (!($isOwner && in_array($n['status'], ['draft'], true))) {
                deny();
            }
            db_update('news', ['status' => 'pending', 'reject_note' => null, 'updated_at' => now()], 'id = ?', [$id]);
            do_action('news.status_changed', $id, 'submit', $n);
            log_activity('news.submit', 'news', $id, $t);
            flash('success', 'أُرسل الخبر للمراجعة.');
            break;
        case 'publish':
            if (!can('news.publish')) {
                deny();
            }
            $pub = $n['published_at'] && strtotime((string)$n['published_at']) ? $n['published_at'] : now();
            db_update('news', ['status' => 'published', 'published_at' => $pub, 'reject_note' => null, 'updated_at' => now()], 'id = ?', [$id]);
            do_action('news.status_changed', $id, 'publish', $n);
            log_activity('news.publish', 'news', $id, $t);
            flash('success', 'تم نشر الخبر.');
            break;
        case 'unpublish':
            if (!can('news.publish')) {
                deny();
            }
            db_update('news', ['status' => 'draft', 'updated_at' => now()], 'id = ?', [$id]);
            do_action('news.status_changed', $id, 'unpublish', $n);
            log_activity('news.unpublish', 'news', $id, $t);
            flash('success', 'تم إلغاء نشر الخبر وإعادته كمسودة.');
            break;
        case 'return':
            if (!can('news.publish')) {
                deny();
            }
            $note = mb_substr(post_str('note'), 0, 500);
            db_update('news', ['status' => 'draft', 'reject_note' => $note !== '' ? $note : 'يرجى مراجعة الخبر وتعديله.', 'updated_at' => now()], 'id = ?', [$id]);
            do_action('news.status_changed', $id, 'return', $n);
            log_activity('news.return', 'news', $id, $t);
            flash('success', 'أُعيد الخبر للكاتب مع الملاحظة.');
            break;
        case 'archive':
            if (!can('news.publish')) {
                deny();
            }
            db_update('news', ['status' => 'archived', 'updated_at' => now()], 'id = ?', [$id]);
            do_action('news.status_changed', $id, 'archive', $n);
            log_activity('news.archive', 'news', $id, $t);
            flash('success', 'تمت أرشفة الخبر.');
            break;
        case 'feature':
        case 'breaking':
            if (!can('news.publish')) {
                deny();
            }
            $col = $action === 'feature' ? 'is_featured' : 'is_breaking';
            db_update('news', [$col => (int)$n[$col] ? 0 : 1], 'id = ?', [$id]);
            log_activity('news.feature', 'news', $id, ($action === 'feature' ? 'تمييز: ' : 'عاجل: ') . $t);
            flash('success', 'تم تحديث الخبر.');
            break;
    }
    panel_back('news.php');
}

/* ---------- القائمة ---------- */
$status = get_str('status');
$catId = get_int('cat');
$q = mb_substr(get_str('q'), 0, 80);
$authorId = get_int('author');

$where = [];
$params = [];
if (!$seeAll) {
    $where[] = 'n.author_id = ?';
    $params[] = $uid;
} elseif ($authorId) {
    $where[] = 'n.author_id = ?';
    $params[] = $authorId;
}
if ($status === 'scheduled') {
    $where[] = "n.status = 'published' AND n.published_at > ?";
    $params[] = now();
} elseif ($status === 'published') {
    $where[] = "n.status = 'published' AND n.published_at <= ?";
    $params[] = now();
} elseif (in_array($status, ['draft', 'pending', 'archived'], true)) {
    $where[] = 'n.status = ?';
    $params[] = $status;
} else {
    $status = '';
}
if ($catId) {
    $where[] = 'n.category_id = ?';
    $params[] = $catId;
}
if ($q !== '') {
    $where[] = "n.title LIKE ? ESCAPE '!'";
    $params[] = '%' . like_escape($q) . '%';
}
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$total = (int)db_val('SELECT COUNT(*) FROM news n' . $w, $params);
$pg = paginate($total, 15, get_int('page', 1));
$rows = db_all(news_list_sql() . $w . ' ORDER BY n.updated_at DESC, n.id DESC LIMIT 15 OFFSET ' . $pg['offset'], $params);
$cats = all_categories();
$authors = $seeAll ? db_all('SELECT id, name FROM users ORDER BY name') : [];

$tabs = ['' => 'الكل', 'published' => 'منشور', 'pending' => 'بانتظار المراجعة', 'draft' => 'مسودات', 'scheduled' => 'مجدول', 'archived' => 'مؤرشف'];

panel_begin($seeAll ? 'إدارة الأخبار' : 'أخباري', 'news');
?>
<div class="toolbar">
  <div class="tabs">
    <?php foreach ($tabs as $k => $lbl): $qs = $_GET; unset($qs['page']); $k ? $qs['status'] = $k : $qs = array_diff_key($qs, ['status' => 1]); ?>
      <a class="tab <?= $status === $k ? 'is-active' : '' ?>" href="?<?= e(http_build_query($qs)) ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>
  <a class="btn btn-primary" href="<?= e(panel_url('news_edit.php')) ?>"><?= icon('plus', 18) ?> خبر جديد</a>
</div>

<form class="filters" method="get">
  <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <div class="input-ic"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="ابحث في عناوين الأخبار..."></div>
  <select name="cat" aria-label="التصنيف">
    <option value="0">كل التصنيفات</option>
    <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
  </select>
  <?php if ($authors): ?>
  <select name="author" aria-label="الكاتب">
    <option value="0">كل الكتّاب</option>
    <?php foreach ($authors as $a): ?><option value="<?= (int)$a['id'] ?>" <?= $authorId === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
  </select>
  <?php endif; ?>
  <button class="btn btn-soft" type="submit">تصفية</button>
</form>

<section class="panel-card flush">
<?php if ($rows): ?>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th>الخبر</th><th>التصنيف</th><?php if ($seeAll): ?><th>الكاتب</th><?php endif; ?><th>الحالة</th><th>المشاهدات</th><th>آخر تحديث</th><th class="t-end">إجراءات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $n): $ds = news_display_status($n); $own = (int)$n['author_id'] === $uid; ?>
      <tr>
        <td class="t-main">
          <div class="t-thumb"><?= cover_img($n, 'thumb', '') ?></div>
          <div>
            <a class="t-title" href="<?= e(panel_url('news_edit.php?id=' . (int)$n['id'])) ?>"><?= e(str_limit((string)$n['title'], 80)) ?></a>
            <div class="t-sub">
              <?php if ($n['is_featured']): ?><span class="mini mini-gold"><?= icon('star', 12) ?> مميز</span><?php endif; ?>
              <?php if ($n['is_breaking']): ?><span class="mini mini-red"><?= icon('bolt', 12) ?> عاجل</span><?php endif; ?>
              <?php if ($n['status'] === 'draft' && $n['reject_note']): ?><span class="mini mini-amber" title="<?= e($n['reject_note']) ?>">أُعيد للتعديل</span><?php endif; ?>
            </div>
          </div>
        </td>
        <td><?= $n['category_name'] ? '<span class="cat-dot" style="--c:' . e($n['category_color']) . '"></span>' . e($n['category_name']) : '<span class="muted">—</span>' ?></td>
        <?php if ($seeAll): ?><td><?= e($n['author_name']) ?></td><?php endif; ?>
        <td><?= status_badge($ds) ?></td>
        <td><?= e(number_format((int)$n['views'])) ?></td>
        <td class="nowrap"><?= e(time_ago($n['updated_at'])) ?></td>
        <td class="t-end">
          <div class="row-actions">
            <?php if (can('news.edit', $n)): ?><a class="ib" title="تعديل" href="<?= e(panel_url('news_edit.php?id=' . (int)$n['id'])) ?>"><?= icon('edit', 17) ?></a><?php endif; ?>
            <a class="ib" title="معاينة" target="_blank" rel="noopener" href="<?= e(news_url($n)) ?>"><?= icon('eye', 17) ?></a>
            <?php $postBtn = function (string $act, string $title, string $ic, string $cls = '', string $confirm = '') use ($n) {
                echo '<form method="post" class="inline">' . csrf_field() . back_field() . '<input type="hidden" name="id" value="' . (int)$n['id'] . '"><input type="hidden" name="action" value="' . e($act) . '">'
                    . '<button class="ib ' . e($cls) . '" type="submit" title="' . e($title) . '"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . icon($ic, 17) . '</button></form>';
            };
            if ($own && $n['status'] === 'draft') { $postBtn('submit', 'إرسال للمراجعة', 'send'); }
            if (can('news.publish')) {
                if ($n['status'] === 'published') {
                    $postBtn('feature', $n['is_featured'] ? 'إلغاء التمييز' : 'تمييز', 'star', $n['is_featured'] ? 'on' : '');
                    $postBtn('breaking', $n['is_breaking'] ? 'إلغاء العاجل' : 'جعله عاجلاً', 'bolt', $n['is_breaking'] ? 'on' : '');
                    $postBtn('unpublish', 'إلغاء النشر', 'undo', '', 'سيعود الخبر إلى المسودات ولن يراه الزوار. متابعة؟');
                } else {
                    $postBtn('publish', 'نشر الآن', 'check', 'ok');
                }
                if ($n['status'] !== 'archived') { $postBtn('archive', 'أرشفة', 'archive', '', 'أرشفة هذا الخبر؟'); }
            }
            if (can('news.delete', $n)) { $postBtn('delete', 'حذف', 'trash', 'danger', 'حذف الخبر نهائياً؟ لا يمكن التراجع.'); }
            ?>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="table-foot"><span><?= number_format($total) ?> خبر</span><?= pagination($pg) ?></div>
<?php else: ?>
  <div class="empty-p"><?= icon('news', 44) ?><p>لا توجد أخبار مطابقة.</p><a class="btn btn-primary" href="<?= e(panel_url('news_edit.php')) ?>">اكتب خبراً جديداً</a></div>
<?php endif; ?>
</section>
<?php panel_end(); ?>