<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

/** البطولات تُدار من الإعدادات: سطر لكل بطولة بالصيغة «الاسم|العدد|وصف اختياري». */
$trophies = [];
foreach (preg_split('/\R/u', (string)setting('trophies_text', '')) ?: [] as $line) {
    $p = array_map('trim', explode('|', $line, 3));
    if ($p[0] === '') continue;
    $trophies[] = [$p[0], $p[1] ?? '', $p[2] ?? ''];
}
if (!$trophies) {
    http_response_code(404);
}

$teamName = trim((string)setting('team_name', ''));
$page_title = 'البطولات' . ($teamName !== '' ? ' — ' . $teamName : '');
$meta_desc = 'سجل البطولات والإنجازات' . ($teamName !== '' ? ' — ' . $teamName : '');
$nav_active = 'trophies';
require APP_ROOT . '/includes/partials/front_header.php';
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>البطولات</span></nav>
    <h1>خزانة البطولات</h1>
    <p>سجل البطولات والإنجازات<?= $teamName !== '' ? ' — ' . e($teamName) : '' ?>.</p>
  </div>
</div>

<div class="container page-pad">
  <?php if ($trophies): ?>
  <div class="trophy-grid">
    <?php foreach ($trophies as [$name, $cnt, $desc]): ?>
      <article class="trophy-card">
        <?php if ($cnt !== ''): ?><div class="trophy-cnt"><?= e($cnt) ?></div><?php endif; ?>
        <h3><?= e($name) ?></h3>
        <?php if ($desc !== ''): ?><p><?= e($desc) ?></p><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
    <?= empty_state('لم تُضف بطولات بعد. أضفها من لوحة التحكم ← الإعدادات ← الفريق والبطولات.', 'star') ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/partials/front_footer.php'; ?>
