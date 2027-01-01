<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/pages/news.php
 *  Description : صفحة قائمة الأخبار
 *  Version     : 2.7.2 (Hooks API 1)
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
$seeAll = can('news.view_all');
$hasScheduledCol = (int)setting('schema_version', '1') >= 14;

/* ---------- الإجراءات ---------- */
$action = panel_post_action();

if ($action === 'quick') {
    $qid = post_int('id');
    $qn = db_row('SELECT * FROM news WHERE id = ?', [$qid]);
    if (!$qn || !can('news.edit', $qn)) {
        deny();
    }
    $qt = mb_substr(post_str('title'), 0, 255);
    if (mb_strlen($qt) < 5) {
        flash('error', 'العنوان قصير جداً (5 أحرف على الأقل).');
        panel_back('news.php');
    }
    $qc = post_int('category_id');
    $upd = ['title' => $qt, 'category_id' => ($qc && category_by_id($qc)) ? $qc : null, 'updated_at' => now()];
    $qs = trim(post_str('slug'));
    $upd['slug'] = slugify($qs !== '' ? $qs : $qt);
    if (can('news.publish')) {
        $upd['is_featured'] = isset($_POST['is_featured']) ? 1 : 0;
        $upd['is_breaking'] = isset($_POST['is_breaking']) ? 1 : 0;
    }
    if ($qn['title'] !== $qt) {
        save_news_revision($qn, $uid);
    }
    db_update('news', $upd, 'id = ?', [$qid]);
    if (($upd['status'] ?? '') === 'published') {
        announce_news($qid);
    }
    log_activity('news.update', 'news', $qid, 'تعديل سريع: ' . $qt);
    flash('success', 'تم حفظ التعديل السريع.');
    panel_back('news.php');
}

if ($action === 'bulk') {
    $bulkAct = post_str('bulk_action');
    $allowedBulk = ['publish', 'unpublish', 'archive', 'submit', 'delete', 'unfeature', 'unbreaking'];
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($x) => $x > 0)));
    if (!in_array($bulkAct, $allowedBulk, true)) {
        flash('error', 'اختر إجراءً جماعياً صحيحاً.');
        panel_back('news.php');
    }
    if (!$ids) {
        flash('error', 'حدّد خبراً واحداً على الأقل.');
        panel_back('news.php');
    }
    if (count($ids) > 100) {
        flash('error', 'الحد الأقصى 100 خبر في العملية الواحدة.');
        panel_back('news.php');
    }
    $done = 0;
    $skipped = 0;
    foreach (db_all('SELECT * FROM news WHERE id IN (' . in_placeholders($ids) . ')', $ids) as $bn) {
        $bid = (int)$bn['id'];
        $isOwn = (int)$bn['author_id'] === $uid;
        $ok = ($seeAll || $isOwn);
        $upd = null;
        switch ($bulkAct) {
            case 'publish':
                $ok = $ok && can('news.publish') && $bn['status'] !== 'published';
                $upd = ['status' => 'published', 'published_at' => ($bn['published_at'] && strtotime((string)$bn['published_at'])) ? $bn['published_at'] : now(), 'reject_note' => null];
                if ($hasScheduledCol) {
                    $upd['scheduled_at'] = null;
                }
                break;
            case 'unpublish':
                $ok = $ok && can('news.publish') && $bn['status'] === 'published';
                $upd = ['status' => 'draft'];
                break;
            case 'archive':
                $ok = $ok && can('news.publish') && $bn['status'] !== 'archived';
                $upd = ['status' => 'archived'];
                break;
            case 'submit':
                $ok = $ok && $isOwn && $bn['status'] === 'draft';
                $upd = ['status' => 'pending', 'reject_note' => null];
                break;
            case 'unfeature':
                $ok = $ok && can('news.publish') && (int)$bn['is_featured'] === 1;
                $upd = ['is_featured' => 0];
                break;
            case 'unbreaking':
                $ok = $ok && can('news.publish') && (int)$bn['is_breaking'] === 1;
                $upd = ['is_breaking' => 0];
                break;
            case 'delete':
                $ok = $ok && can('news.delete', $bn);
                break;
        }
        if (!$ok) {
            $skipped++;
            continue;
        }
        if ($bulkAct === 'delete') {
            db_delete('news', 'id = ?', [$bid]);
        } else {
            db_update('news', $upd + ['updated_at' => now()], 'id = ?', [$bid]);
        }
        log_activity('news.bulk_' . $bulkAct, 'news', $bid, (string)$bn['title']);
        $done++;
    }
    $bulkLbl = ['publish' => 'نشر', 'unpublish' => 'إلغاء نشر', 'archive' => 'أرشفة', 'submit' => 'إرسال للمراجعة', 'delete' => 'حذف', 'unfeature' => 'إلغاء تمييز', 'unbreaking' => 'إلغاء عاجل'][$bulkAct];
    if ($done) {
        flash('success', 'تم ' . $bulkLbl . ' ' . $done . ' خبر' . ($skipped ? ' (تخطّي ' . $skipped . ' لا ينطبق عليها الإجراء أو لا تملك صلاحيتها)' : '') . '.');
    } else {
        flash('warn', 'لم يُنفَّذ أي تغيير: الأخبار المحددة لا ينطبق عليها الإجراء أو لا تملك صلاحيتها.');
    }
    panel_back('news.php');
}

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
        case 'duplicate':
            if (!can('news.create')) {
                deny();
            }
            $copy = $n;
            unset($copy['id']);
            $copy['title'] = 'نسخة من ' . $t;
            $copy['slug'] = unique_slug('news', 'slug', (string)$copy['title']);
            $copy['status'] = 'draft';
            $copy['is_featured'] = 0;
            $copy['is_breaking'] = 0;
            $copy['views'] = 0;
            $copy['reject_note'] = null;
            $copy['published_at'] = null;
            if ($hasScheduledCol) {
                $copy['scheduled_at'] = null;
            }
            $copy['author_id'] = $uid;
            $copy['created_at'] = $copy['updated_at'] = now();
            $newId = db_insert('news', $copy);
            foreach (db_all('SELECT tag_id FROM news_tags WHERE news_id = ?', [$id]) as $tg) {
                db_insert('news_tags', ['news_id' => $newId, 'tag_id' => (int)$tg['tag_id']]);
            }
            log_activity('news.create', 'news', $newId, 'تكرار: ' . $t);
            flash('success', 'تم إنشاء نسخة مسودة من الخبر.');
            redirect(panel_url('news_edit.php?id=' . $newId));
        case 'delete':
            if (!can('news.delete', $n)) {
                deny();
            }
            db_delete('news', 'id = ?', [$id]);
            log_activity('news.delete', 'news', $id, $t);
            flash('success', 'تم حذف الخبر.');
            break;
        case 'submit':
            if (!($isOwner && in_array($n['status'], ['draft'], true))) {
                deny();
            }
            db_update('news', ['status' => 'pending', 'reject_note' => null, 'updated_at' => now()], 'id = ?', [$id]);
            log_activity('news.submit', 'news', $id, $t);
            flash('success', 'أُرسل الخبر للمراجعة.');
            break;
        case 'publish':
            if (!can('news.publish')) {
                deny();
            }
            $pub = $n['published_at'] && strtotime((string)$n['published_at']) ? $n['published_at'] : now();
            $upd = ['status' => 'published', 'published_at' => $pub, 'reject_note' => null, 'updated_at' => now()];
            if ($hasScheduledCol) {
                $upd['scheduled_at'] = null;
            }
            db_update('news', $upd, 'id = ?', [$id]);
            if (($upd['status'] ?? '') === 'published') {
                announce_news($id);
            }
            log_activity('news.publish', 'news', $id, $t);
            flash('success', 'تم نشر الخبر.');
            break;
        case 'unpublish':
            if (!can('news.publish')) {
                deny();
            }
            db_update('news', ['status' => 'draft', 'updated_at' => now()], 'id = ?', [$id]);
            log_activity('news.unpublish', 'news', $id, $t);
            flash('success', 'تم إلغاء نشر الخبر وإعادته كمسودة.');
            break;
        case 'return':
            if (!can('news.publish')) {
                deny();
            }
            $note = mb_substr(post_str('note'), 0, 500);
            $noteFinal = $note !== '' ? $note : 'يرجى مراجعة الخبر وتعديله.';
            db_update('news', ['status' => 'draft', 'reject_note' => $noteFinal, 'updated_at' => now()], 'id = ?', [$id]);
            if (function_exists('notify_panel') && !empty($n['author_id'])) {
                notify_panel('news.return', 'أُعيد خبرك للتعديل: ' . mb_substr($t, 0, 70), $noteFinal, panel_url('news_edit.php?id=' . $id), (int)$n['author_id'], null, 'news', $id);
            }
            log_activity('news.return', 'news', $id, $t);
            flash('success', 'أُعيد الخبر للكاتب مع الملاحظة.');
            break;
        case 'archive':
            if (!can('news.publish')) {
                deny();
            }
            db_update('news', ['status' => 'archived', 'updated_at' => now()], 'id = ?', [$id]);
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
    $where[] = "(n.status = 'scheduled' OR (n.status = 'published' AND n.published_at > ?))";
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
$authors = $seeAll ? db_all("SELECT id, name FROM users WHERE role <> 'member' ORDER BY name") : [];

$tabs = ['' => 'الكل', 'published' => 'منشور', 'pending' => 'بانتظار المراجعة', 'draft' => 'مسودات', 'scheduled' => 'مجدول', 'archived' => 'مؤرشف'];

// عدّاد لكل تبويب (ضمن صلاحية المستخدم)
$own = $seeAll ? '1=1' : 'author_id = ' . $uid;
$tabCount = [
    '' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$own}"),
    'published' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$own} AND status = 'published' AND published_at <= ?", [now()]),
    'pending' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$own} AND status = 'pending'"),
    'draft' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$own} AND status = 'draft'"),
    'scheduled' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$own} AND (status = 'scheduled' OR (status = 'published' AND published_at > ?))", [now()]),
    'archived' => (int)db_val("SELECT COUNT(*) FROM news WHERE {$own} AND status = 'archived'"),
];

panel_begin($seeAll ? 'إدارة الأخبار' : 'أخباري', 'news');
?>
<div class="toolbar">
  <div class="tabs">
    <?php foreach ($tabs as $k => $lbl): $qs = $_GET; unset($qs['page']); $k ? $qs['status'] = $k : $qs = array_diff_key($qs, ['status' => 1]); ?>
      <a class="tab <?= $status === $k ? 'is-active' : '' ?>" href="?<?= e(http_build_query($qs)) ?>"><?= e($lbl) ?> <em class="tab-n"><?= number_format($tabCount[$k]) ?></em></a>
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

<form id="bulk-form" method="post" hidden><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="bulk"></form>
<?php
$bulkOpts = [];
if (can('news.publish')) {
    $bulkOpts += ['publish' => 'نشر المحدد', 'unpublish' => 'إلغاء نشر المحدد', 'archive' => 'أرشفة المحدد', 'unfeature' => 'إلغاء التمييز', 'unbreaking' => 'إلغاء «عاجل»'];
}
$bulkOpts += ['submit' => 'إرسال للمراجعة', 'delete' => 'حذف المحدد نهائياً'];
?>
<div class="bulk-bar" id="bulk-bar" hidden>
  <span class="bulk-count"><b id="bulk-n">0</b> محدد</span>
  <select name="bulk_action" form="bulk-form" id="bulk-select" aria-label="الإجراء الجماعي">
    <option value="">— اختر إجراءً —</option>
    <?php foreach ($bulkOpts as $bk => $bl): ?><option value="<?= e($bk) ?>"><?= e($bl) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-primary" type="submit" form="bulk-form" id="bulk-go" disabled>تنفيذ</button>
  <button class="btn btn-ghost" type="button" id="bulk-clear">إلغاء التحديد</button>
</div>
<section class="panel-card flush">
<?php if ($rows): ?>
  <div class="table-wrap">
  <table class="table table-news">
    <thead><tr><th class="t-chk"><input type="checkbox" id="bulk-all" aria-label="تحديد الكل"></th><th>الخبر</th><th>التصنيف</th><?php if ($seeAll): ?><th>الكاتب</th><?php endif; ?><th>الحالة</th><th>المشاهدات</th><th>آخر تحديث</th><th class="t-end">إجراءات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $n): $ds = news_display_status($n); $own = (int)$n['author_id'] === $uid; ?>
      <tr>
        <td class="t-chk"><input type="checkbox" class="bulk-cb" name="ids[]" value="<?= (int)$n['id'] ?>" form="bulk-form" aria-label="تحديد الخبر"></td>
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
        <td data-l="التصنيف"><?= $n['category_name'] ? '<span class="cat-dot" style="--c:' . e($n['category_color']) . '"></span>' . e($n['category_name']) : '<span class="muted">—</span>' ?></td>
        <?php if ($seeAll): ?><td data-l="الكاتب"><?= e($n['author_name']) ?></td><?php endif; ?>
        <td data-l="الحالة"><?= status_badge($ds) ?></td>
        <td data-l="المشاهدات"><?= e(number_format((int)$n['views'])) ?></td>
        <td class="nowrap" data-l="التحديث"><?= e(time_ago($n['updated_at'])) ?></td>
        <td class="t-end">
          <div class="row-actions">
            <?php if (can('news.edit', $n)): ?><a class="ib" title="تعديل" href="<?= e(panel_url('news_edit.php?id=' . (int)$n['id'])) ?>"><?= icon('edit', 17) ?></a><?php endif; ?>
            <a class="ib" title="معاينة" target="_blank" rel="noopener" href="<?= e(news_url($n)) ?>"><?= icon('eye', 17) ?></a>
            <?php
            $postBtn = function (string $act, string $title, string $ic, string $cls = '', string $confirm = '') use ($n) {
                echo '<form method="post" class="inline">' . csrf_field() . back_field() . '<input type="hidden" name="id" value="' . (int)$n['id'] . '"><input type="hidden" name="action" value="' . e($act) . '">'
                    . '<button class="ib ' . e($cls) . '" type="submit" title="' . e($title) . '"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . icon($ic, 17) . '</button></form>';
            };
            $menuBtn = function (string $act, string $label, string $ic, string $cls = '', string $confirm = '') use ($n) {
                echo '<form method="post" class="menu-item-form">' . csrf_field() . back_field() . '<input type="hidden" name="id" value="' . (int)$n['id'] . '"><input type="hidden" name="action" value="' . e($act) . '">'
                    . '<button class="menu-item ' . e($cls) . '" type="submit"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . icon($ic, 15) . ' ' . e($label) . '</button></form>';
            };
            if (can('news.publish') && $n['status'] !== 'published') {
                $postBtn('publish', 'نشر الآن', 'check', 'ok');
            } elseif (can('news.publish') && $n['status'] === 'published') {
                $postBtn('feature', $n['is_featured'] ? 'إلغاء التمييز' : 'تمييز', 'star', $n['is_featured'] ? 'on' : '');
            }
            ?>
            <div class="more-menu">
              <button type="button" class="ib more-toggle" aria-haspopup="true" aria-expanded="false" title="المزيد">⋮</button>
              <div class="more-dropdown" hidden role="menu">
                <?php if (can('news.edit', $n)): ?>
                  <button type="button" class="menu-item" data-quick="<?= e(json_encode(['id' => (int)$n['id'], 'title' => (string)$n['title'], 'cat' => (int)$n['category_id'], 'slug' => (string)$n['slug'], 'feat' => (int)$n['is_featured'], 'brk' => (int)$n['is_breaking']], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('bolt', 15) ?> تعديل سريع</button>
                <?php endif; ?>
                <?php
                if ($own && $n['status'] === 'draft') { $menuBtn('submit', 'إرسال للمراجعة', 'send'); }
                if (can('news.publish')) {
                    if ($n['status'] === 'published') {
                        $menuBtn('breaking', $n['is_breaking'] ? 'إلغاء العاجل' : 'جعله عاجلاً', 'bolt', $n['is_breaking'] ? 'on' : '');
                        $menuBtn('unpublish', 'إلغاء النشر', 'undo', '', 'سيعود الخبر إلى المسودات ولن يراه الزوار. متابعة؟');
                    }
                    if ($n['status'] !== 'archived') { $menuBtn('archive', 'أرشفة', 'archive', '', 'أرشفة هذا الخبر؟'); }
                }
                if (can('news.create')) { $menuBtn('duplicate', 'تكرار كمسودة', 'copy'); }
                if (can('news.delete', $n)) { $menuBtn('delete', 'حذف نهائياً', 'trash', 'danger', 'حذف الخبر نهائياً؟ لا يمكن التراجع.'); }
                ?>
              </div>
            </div>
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
<div class="qmodal" id="quick-modal" hidden>
  <div class="qcard" role="dialog" aria-modal="true" aria-label="تعديل سريع">
    <div class="qhead"><strong>تعديل سريع</strong><button class="ib" type="button" data-quick-close aria-label="إغلاق"><?= icon('close', 18) ?></button></div>
    <form method="post"><?= csrf_field() ?><?= back_field() ?><input type="hidden" name="action" value="quick"><input type="hidden" name="id" value="0">
      <label class="lbl" for="q-title">العنوان</label><input class="in" id="q-title" name="title" maxlength="255" required>
      <label class="lbl" for="q-cat">التصنيف</label>
      <select class="in" id="q-cat" name="category_id"><option value="0">— بلا تصنيف —</option><?php foreach ($cats as $qc): ?><option value="<?= (int)$qc['id'] ?>"><?= e($qc['name']) ?></option><?php endforeach; ?></select>
      <label class="lbl" for="q-slug">الرابط (Slug)</label><input class="in" id="q-slug" name="slug" dir="ltr" maxlength="120">
      <?php if (can('news.publish')): ?>
      <div class="qchk"><label class="chk"><input type="checkbox" name="is_featured" value="1"><span>مميّز</span></label><label class="chk"><input type="checkbox" name="is_breaking" value="1"><span>عاجل</span></label></div>
      <?php endif; ?>
      <div class="btn-row"><button class="btn btn-primary" type="submit">حفظ</button><button class="btn btn-ghost" type="button" data-quick-close>إلغاء</button></div>
    </form>
  </div>
</div>
<?php panel_end(); ?>
<script>
(function(){
  var cbs=[].slice.call(document.querySelectorAll('.bulk-cb')), all=document.getElementById('bulk-all'),
      bar=document.getElementById('bulk-bar'), n=document.getElementById('bulk-n'), sel=document.getElementById('bulk-select'),
      go=document.getElementById('bulk-go'), form=document.getElementById('bulk-form');
  if(!cbs.length||!bar)return;
  var DEST={delete:'سيتم حذف الأخبار المحددة نهائياً ولا يمكن التراجع. متابعة؟',archive:'أرشفة الأخبار المحددة؟',unpublish:'ستعود الأخبار المحددة إلى المسودات ولن يراها الزوار. متابعة؟',publish:'نشر الأخبار المحددة الآن؟'};
  function upd(){
    var c=cbs.filter(function(x){return x.checked;}).length;
    n.textContent=c; bar.hidden=c===0; go.disabled=!(c&&sel.value);
    if(all){all.checked=c===cbs.length;all.indeterminate=c>0&&c<cbs.length;}
    cbs.forEach(function(x){x.closest('tr').classList.toggle('is-sel',x.checked);});
  }
  cbs.forEach(function(x){x.addEventListener('change',upd);});
  if(all)all.addEventListener('change',function(){cbs.forEach(function(x){x.checked=all.checked;});upd();});
  sel.addEventListener('change',upd);
  document.getElementById('bulk-clear').addEventListener('click',function(){cbs.forEach(function(x){x.checked=false;});sel.value='';upd();});
  form.addEventListener('submit',function(e){
    var c=cbs.filter(function(x){return x.checked;}).length;
    if(!c||!sel.value){e.preventDefault();return;}
    var m=DEST[sel.value];
    if(m&&!confirm(c+' خبر: '+m)){e.preventDefault();}
  });
  upd();
})();
</script>