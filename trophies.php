<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$trophies = [];
$raw = trim((string)setting('trophies_list'));
foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }
    $parts = array_map('trim', explode('|', $line, 3));
    if (!empty($parts[0])) {
        $trophies[] = [$parts[0], $parts[1] ?? '1', $parts[2] ?? ''];
    }
}

$page_title = 'خزانة البطولات';
$meta_desc = 'سجل البطولات والإنجازات';
$nav_active = 'trophies';
require APP_ROOT . '/includes/partials/front_header.php';
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>البطولات</span></nav>
    <h1>خزانة البطولات</h1>
    <p>سجل البطولات والإنجازات.</p>
  </div>
</div>

<div class="container page-pad">
  <?php if ($trophies): ?>
    <div class="trophy-grid">
      <?php foreach ($trophies as [$name, $cnt, $desc]): ?>
        <article class="trophy-card">
          <div class="trophy-cnt"><?= e($cnt) ?></div>
          <h3><?= e($name) ?></h3>
          <?php if ($desc !== ''): ?><p><?= e($desc) ?></p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <?= empty_state('لم تُضف البطولات بعد من إعدادات الموقع.', 'star') ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/partials/front_footer.php'; ?>