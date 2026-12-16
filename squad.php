<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$players = [];
$cacheFile = APP_ROOT . '/cache/goal_squad.json';
if (is_file($cacheFile) && (time() - (int)filemtime($cacheFile) < 86400)) {
    $players = json_decode((string)file_get_contents($cacheFile), true)['players'] ?? [];
}
if (!$players && setting('matches_enabled', '0') === '1') {
    $apiKey = trim((string)setting('goal_api_key', ''));
    $teamId = trim((string)setting('goal_api_team_id', ''));
    $base = rtrim(trim((string)setting('goal_api_url', '')), '/') ?: 'https://api.goal-api.com/v1';
    if ($apiKey !== '' && $teamId !== '' && function_exists('curl_init')) {
        $ch = curl_init($base . '/teams/' . rawurlencode($teamId) . '/players');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_USERAGENT => 'Mozilla/5.0',
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = ($res && $code < 400) ? json_decode((string)$res, true) : null;
        if (!empty($json['data']) && is_array($json['data'])) {
            $players = $json['data'];
            if (cache_ready()) {
                @file_put_contents($cacheFile, json_encode(['players' => $players], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            }
        }
    }
}

$posAr = ['Goalkeeper' => 'حارس مرمى', 'Defender' => 'مدافع', 'Midfielder' => 'لاعب وسط', 'Forward' => 'مهاجم', 'Attacker' => 'مهاجم'];
$squadTitle = trim((string)setting('squad_title', '')) ?: 'قائمة الفريق';
$teamName = trim((string)setting('team_name', ''));
$page_title = $squadTitle . ($teamName !== '' ? ' — ' . $teamName : '');
$meta_desc = 'تشكيلة اللاعبين وأرقام القمصان والمراكز' . ($teamName !== '' ? ' — ' . $teamName : '');
$nav_active = 'squad';
require APP_ROOT . '/includes/partials/front_header.php';
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>الفريق</span></nav>
    <h1><?= e($squadTitle) ?></h1>
    <p>اللاعبون وأرقام القمصان والمراكز<?= $teamName !== '' ? ' — ' . e($teamName) : '' ?>.</p>
    <?php if ($players): ?><span class="count-pill"><?= count($players) ?> لاعب</span><?php endif; ?>
  </div>
</div>

<div class="container page-pad">
  <?php if ($players): ?>
    <div class="squad-grid">
      <?php foreach ($players as $pl):
        $nm = (string)($pl['name'] ?? $pl['playerName'] ?? '');
        if ($nm === '') continue;
        $num = (string)($pl['number'] ?? $pl['shirtNumber'] ?? '—');
        $pos = (string)($pl['position'] ?? '');
        $img = (string)($pl['photo'] ?? $pl['image'] ?? '');
      ?>
        <article class="player-card">
          <div class="player-av">
            <?php if ($img): ?><img src="<?= e($img) ?>" alt="<?= e($nm) ?>" loading="lazy"><?php else: ?><?= e($num) ?><?php endif; ?>
          </div>
          <div class="player-info">
            <b><?= e($nm) ?></b>
            <small><?= e($posAr[$pos] ?? ($pos ?: 'لاعب')) ?><?= $num !== '—' ? ' · #' . e($num) : '' ?></small>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <?= empty_state('ستظهر قائمة اللاعبين تلقائياً بعد إدخال مفتاح GOAL API ومعرّف الفريق في الإعدادات.', 'users') ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/partials/front_footer.php'; ?>