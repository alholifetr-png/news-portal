<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$rawPlayers = [];
$cacheFile = APP_ROOT . '/cache/goal_squad.json';
if (is_file($cacheFile) && (time() - (int)filemtime($cacheFile) < 86400)) {
    $rawPlayers = json_decode((string)file_get_contents($cacheFile), true)['players'] ?? [];
}
if (!$rawPlayers) {
    $apiKey = trim((string)setting('goal_api_key', ''));
    $teamId = trim((string)setting('goal_api_team_id', ''));
    $base = rtrim(trim((string)setting('goal_api_url', '')), '/');
    $base = (stripos($base, 'https://') === 0) ? $base : 'https://api.goal-api.com/v1';
    if ($apiKey !== '' && $teamId !== '' && function_exists('curl_init')) {
        $ch = curl_init($base . '/teams/' . rawurlencode($teamId) . '/players');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = ($res && $code < 400) ? json_decode((string)$res, true) : null;
        if (!empty($json['data']) && is_array($json['data'])) {
            $rawPlayers = $json['data'];
            if (cache_ready()) {
                @file_put_contents($cacheFile, json_encode(['players' => $rawPlayers], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            }
        }
    }
}

$unique = [];
$seenNames = [];
foreach ($rawPlayers as $pl) {
    if (!is_array($pl)) continue;
    $nm = trim((string)($pl['name'] ?? ''));
    if ($nm === '') continue;

    $active = !array_key_exists('isActive', $pl) || (bool)$pl['isActive'];
    if (!$active) continue;

    $apiId = trim((string)($pl['apiId'] ?? ''));
    $normName = strtolower((string)preg_replace('/[^a-z0-9\p{L}]/u', '', $nm));
    $key = $apiId !== '' ? 'id_' . $apiId : 'nm_' . $normName;

    // منع تكرار نفس الاسم إذا اختلف apiId
    if (isset($seenNames[$normName]) && $seenNames[$normName] !== $key) {
        $key = $seenNames[$normName];
    } else {
        $seenNames[$normName] = $key;
    }

    $num = trim((string)($pl['number'] ?? ''));
    $pos = trim((string)($pl['type'] ?? $pl['position'] ?? ''));
    $img = trim((string)($pl['image'] ?? $pl['photo'] ?? ''));
    $mp = (int)($pl['matchPlayed'] ?? 0);
    $gl = (int)($pl['goals'] ?? 0);
    $as = (int)($pl['assists'] ?? 0);

    $score = ($img !== '' ? 8 : 0) + ($mp > 0 ? 4 : 0) + (($num !== '' && $num !== '0') ? 2 : 0) + ($pos !== '' ? 1 : 0);
    if (!isset($unique[$key]) || $score > $unique[$key]['_score']) {
        $unique[$key] = [
            'name' => $nm, 'num' => $num, 'pos' => $pos, 'img' => $img,
            'mp' => $mp, 'goals' => $gl, 'assists' => $as, '_score' => $score,
        ];
    }
}

$posOrder = ['Goalkeeper' => 1, 'Goalkeepers' => 1, 'Defender' => 2, 'Defenders' => 2, 'Midfielder' => 3, 'Midfielders' => 3, 'Forward' => 4, 'Forwards' => 4, 'Attacker' => 4, 'Attackers' => 4];
$posAr = ['Goalkeeper' => 'حارس مرمى', 'Goalkeepers' => 'حارس مرمى', 'Defender' => 'مدافع', 'Defenders' => 'مدافع', 'Midfielder' => 'لاعب وسط', 'Midfielders' => 'لاعب وسط', 'Forward' => 'مهاجم', 'Forwards' => 'مهاجم', 'Attacker' => 'مهاجم', 'Attackers' => 'مهاجم', 'Coach' => 'مدرب'];

$players = array_values($unique);
usort($players, function ($a, $b) use ($posOrder) {
    $pa = $posOrder[$a['pos']] ?? 9;
    $pb = $posOrder[$b['pos']] ?? 9;
    if ($pa !== $pb) return $pa <=> $pb;
    if ($a['mp'] !== $b['mp']) return $b['mp'] <=> $a['mp'];
    return ((int)$a['num'] ?: 999) <=> ((int)$b['num'] ?: 999);
});

$page_title = 'قائمة الفريق';
$meta_desc = 'تشكيلة اللاعبين وأرقامهم ومراكزهم';
$nav_active = 'squad';
require APP_ROOT . '/includes/partials/front_header.php';
?>
<div class="page-hero">
  <div class="container">
    <nav class="crumbs crumbs-light"><a href="<?= e(url('')) ?>">الرئيسية</a><?= icon('chevron-left', 14) ?><span>الفريق</span></nav>
    <h1>قائمة الفريق الأول</h1>
    <p>أسماء اللاعبين وأرقام القمصان والإحصائيات.</p>
    <?php if ($players): ?><span class="count-pill"><?= count($players) ?> لاعب</span><?php endif; ?>
  </div>
</div>

<div class="container page-pad">
  <?php if ($players): ?>
    <div class="squad-grid">
      <?php foreach ($players as $pl): ?>
        <article class="player-card">
          <div class="player-av">
            <?php if ($pl['img']): ?><img src="<?= e($pl['img']) ?>" alt="<?= e($pl['name']) ?>" loading="lazy"><?php else: ?><?= e(($pl['num'] !== '' && $pl['num'] !== '0') ? $pl['num'] : mb_substr($pl['name'], 0, 1)) ?><?php endif; ?>
          </div>
          <div class="player-info">
            <b><?= e($pl['name']) ?></b>
            <small>
              <?= e($posAr[$pl['pos']] ?? ($pl['pos'] ?: 'لاعب')) ?>
              <?= ($pl['num'] !== '' && $pl['num'] !== '0') ? ' · #' . e($pl['num']) : '' ?>
              <?= $pl['mp'] > 0 ? ' · ' . $pl['mp'] . ' مباراة' : '' ?>
              <?= $pl['goals'] > 0 ? ' · ⚽ ' . $pl['goals'] : '' ?>
            </small>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <?= empty_state('ستظهر قائمة اللاعبين تلقائياً بمجرد مزامنة بيانات الفريق من GOAL API.', 'users') ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/partials/front_footer.php'; ?>