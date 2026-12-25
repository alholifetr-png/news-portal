<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : search.php
 *  Description : صفحة البحث
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$q = mb_substr(get_str('q'), 0, 80);
$perPage = max(6, (int)setting('per_page', 12));

// التصفية بالتصنيف والترتيب (الأحدث / الأكثر قراءة)
$filterCats = array_values(array_filter(nav_categories(), fn($c) => empty($c['link_url'])));
$catId = get_int('cat');
if (!in_array($catId, array_map('intval', array_column($filterCats, 'id')), true)) {
    $catId = 0;
}
$order = get_str('order') === 'views' ? 'views' : 'latest';
$opts = ['order' => $order];
if ($catId) {
    $opts['category_id'] = $catId;
}
$catName = '';
foreach ($filterCats as $fc) {
    if ((int)$fc['id'] === $catId) {
        $catName = (string)$fc['name'];
    }
}

// عند البحث الفارغ نعرض أحدث الأخبار (أو الأرشيف المصفّى)
$browse = $q === '';
if (!$browse) {
    $opts['q'] = $q;
}
$total = public_news_count($opts);
$pg = paginate($total, $perPage, get_int('page', 1));
$items = $total ? public_news($opts + ['limit' => $perPage, 'offset' => $pg['offset']]) : [];
$hasFilter = $catId > 0 || $order !== 'latest';

$page_title = $browse ? ($catName !== '' ? 'أرشيف ' . $catName : 'كل الأخبار') : 'نتائج البحث: ' . $q;
if ($hasFilter) {
    $meta_noindex = true; // صفحات التصفية لا تُفهرس تفادياً لتكرار المحتوى
}
$nav_active = '';
require ext_partial('front_header.php');
?>
<div class="page-hero">
  <div class="container">
    <h1><?= $browse ? 'أرشيف الأخبار' : 'نتائج البحث' ?></h1>
    <form class="search search-big" action="<?= e(url('search.php')) ?>" method="get" role="search">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="اكتب كلمة للبحث في الأخبار..." aria-label="بحث" maxlength="80" autofocus>
      <?php if ($catId): ?><input type="hidden" name="cat" value="<?= (int)$catId ?>"><?php endif; ?>
      <?php if ($order !== 'latest'): ?><input type="hidden" name="order" value="<?= e($order) ?>"><?php endif; ?>
      <button type="submit"><?= icon('search', 20) ?> بحث</button>
    </form>
    <form class="search-filters" action="<?= e(url('search.php')) ?>" method="get" aria-label="تصفية النتائج">
      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
      <label><span><?= icon('filter', 15) ?> التصنيف</span>
        <select name="cat" data-autosubmit>
          <option value="0">كل التصنيفات</option>
          <?php foreach ($filterCats as $fc): ?><option value="<?= (int)$fc['id'] ?>" <?= (int)$fc['id'] === $catId ? 'selected' : '' ?>><?= e($fc['name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label><span>الترتيب</span>
        <select name="order" data-autosubmit>
          <option value="latest" <?= $order === 'latest' ? 'selected' : '' ?>>الأحدث</option>
          <option value="views" <?= $order === 'views' ? 'selected' : '' ?>>الأكثر قراءة</option>
        </select>
      </label>
      <noscript><button class="btn-filter" type="submit">تطبيق</button></noscript>
      <?php if ($hasFilter): ?><a class="filter-reset" href="<?= e(url('search.php' . ($q !== '' ? '?q=' . rawurlencode($q) : ''))) ?>">إزالة التصفية</a><?php endif; ?>
    </form>
    <?php if (!$browse): ?><span class="count-pill"><?= number_format($total) ?> نتيجة لعبارة «<?= e($q) ?>»<?= $catName !== '' ? ' في ' . e($catName) : '' ?></span>
    <?php elseif ($hasFilter): ?><span class="count-pill"><?= number_format($total) ?> خبر<?= $catName !== '' ? ' في ' . e($catName) : '' ?></span><?php endif; ?>
  </div>
</div>

<div class="container page-pad">
  <?php if ($items): ?>
    <div class="news-grid news-grid-3"><?php foreach ($items as $n): ?><?= news_card($n) ?><?php endforeach; ?></div>
    <?= pagination($pg) ?>
  <?php else: ?>
    <?= empty_state($browse ? 'لا توجد أخبار منشورة بعد.' : 'لم نعثر على نتائج مطابقة. جرّب كلمات مختلفة أو أقل تحديداً.', 'search') ?>
  <?php endif; ?>
</div>
<script>document.querySelectorAll('select[data-autosubmit]').forEach(function(s){s.addEventListener('change',function(){s.form.submit();});});</script>
<?php require ext_partial('front_footer.php'); ?>
