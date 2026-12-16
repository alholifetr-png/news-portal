<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

function goal_api_base(): string
{
    $u = rtrim(trim((string)setting('goal_api_url', '')), '/');
    return $u !== '' ? $u : 'https://api.goal-api.com/v1';
}

function goal_api_key(): string
{
    return trim((string)setting('goal_api_key', ''));
}

function goal_track_quota(int $count = 1): int
{
    cache_ready();
    $f = APP_ROOT . '/cache/goal_quota_' . date('Y-m-d') . '.txt';
    $cur = is_file($f) ? (int)@file_get_contents($f) : 0;
    if ($count > 0) {
        $cur += $count;
        @file_put_contents($f, (string)$cur, LOCK_EX);
    }
    return $cur;
}

function goal_curl_handle(string $url, string $apiKey, int $timeout = 10)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_ENCODING       => '',
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => ['Accept: application/json, text/plain, */*', 'Authorization: Bearer ' . $apiKey],
    ]);
    return $ch;
}

function goal_probe(string $path, string $apiKey, int $timeout = 10): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'code' => 0, 'json' => null, 'date_ts' => 0];
    }
    goal_track_quota(1);
    $dateTs = 0;
    $ch = goal_curl_handle(goal_api_base() . '/' . ltrim($path, '/'), $apiKey, $timeout);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $header) use (&$dateTs): int {
        if (stripos($header, 'Date:') === 0 && ($t = strtotime(trim(substr($header, 5))))) {
            $dateTs = $t;
        }
        return strlen($header);
    });
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = $res ? json_decode((string)$res, true) : null;
    return ['ok' => is_array($json) && $code < 400 && ($json['success'] ?? true) !== false, 'code' => $code, 'json' => is_array($json) ? $json : null, 'date_ts' => $dateTs];
}

function goal_multi(array $paths, string $apiKey, int $timeout = 10, int &$realNowOut = 0): array
{
    $realNowOut = 0;
    $paths = array_filter($paths, fn($p) => $p !== '');
    if (!$paths) return [];
    if (!function_exists('curl_multi_init')) {
        $out = [];
        foreach ($paths as $k => $p) {
            $r = goal_probe($p, $apiKey, $timeout);
            if ($r['date_ts'] > 0 && !$realNowOut) $realNowOut = $r['date_ts'];
            $out[$k] = $r['ok'] ? $r['json'] : null;
        }
        return $out;
    }

    goal_track_quota(count($paths));
    $mh = curl_multi_init();
    $handles = [];
    $dates = [];
    $base = goal_api_base();
    foreach ($paths as $k => $p) {
        $ch = goal_curl_handle($base . '/' . ltrim($p, '/'), $apiKey, $timeout);
        $dates[$k] = 0;
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $header) use (&$dates, $k): int {
            if (stripos($header, 'Date:') === 0 && ($t = strtotime(trim(substr($header, 5))))) $dates[$k] = $t;
            return strlen($header);
        });
        $handles[$k] = $ch;
        curl_multi_add_handle($mh, $ch);
    }
    $running = null;
    do {
        $mrc = curl_multi_exec($mh, $running);
        if ($running) curl_multi_select($mh, 0.5);
    } while ($running > 0 && $mrc === CURLM_OK);

    $out = [];
    foreach ($handles as $k => $ch) {
        $body = curl_multi_getcontent($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $json = ($body && $code < 400) ? json_decode((string)$body, true) : null;
        $out[$k] = (is_array($json) && ($json['success'] ?? true) !== false) ? $json : null;
        if ($dates[$k] > 0 && !$realNowOut) $realNowOut = $dates[$k];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $out;
}

function write_match_cache(string $filePath, string $content): void
{
    cache_ready();
    $dir = dirname($filePath);
    if (is_writable($dir)) @file_put_contents($filePath, $content, LOCK_EX);
}

function translate_team_ar(string $name): string
{
    static $map = [
        'Al-Hilal' => 'الهلال', 'Al Hilal' => 'الهلال', 'Al-Nassr' => 'النصر', 'Al Nassr' => 'النصر',
        'Al-Ittihad' => 'الاتحاد', 'Al Ittihad' => 'الاتحاد', 'Al-Shabab' => 'الشباب', 'Al Shabab' => 'الشباب',
        'Al-Ettifaq' => 'الاتفاق', 'Al Ettifaq' => 'الاتفاق', 'Al-Fateh' => 'الفتح', 'Al Fateh' => 'الفتح',
        'Al-Taawoun' => 'التعاون', 'Al Taawoun' => 'التعاون', 'Al-Fayha' => 'الفيحاء', 'Al Fayha' => 'الفيحاء',
        'Al-Faisaly' => 'الفيصلي', 'Al Faisaly' => 'الفيصلي', 'Damac' => 'ضمك', 'Damac FC' => 'ضمك',
        'Al-Khaleej' => 'الخليج', 'Al Khaleej' => 'الخليج', 'Al-Raed' => 'الرائد', 'Al Raed' => 'الرائد',
        'Al-Okhdood' => 'الأخدود', 'Al Okhdood' => 'الأخدود', 'Al-Akhdoud' => 'الأخدود', 'Al-Riyadh' => 'الرياض', 'Al Riyadh' => 'الرياض',
        'Al-Qadsiah' => 'القادسية', 'Al Qadsiah' => 'القادسية', 'Al Qadisiyah' => 'القادسية', 'Al-Kholood' => 'الخلود', 'Al Kholood' => 'الخلود',
        'Al-Orobah' => 'العروبة', 'Al Orobah' => 'العروبة', 'Al-Wehda' => 'الوحدة', 'Al Wehda' => 'الوحدة',
        'Al-Hazem' => 'الحزم', 'Al Hazem' => 'الحزم', 'Al-Hazm' => 'الحزم', 'NEOM' => 'نيوم', 'Neom SC' => 'نيوم',
        'Al-Diriyah' => 'الدرعية', 'Al Diriyah' => 'الدرعية', 'Al-Zulfi' => 'الزلفي', 'Al Zulfi' => 'الزلفي',
        'Al-Najma' => 'النجمة', 'Al Najma' => 'النجمة', 'Abha' => 'أبها', 'Al-Tai' => 'الطائي', 'Al Tai' => 'الطائي',
        'Al-Ain' => 'العين', 'Al Ain' => 'العين', 'Al-Sadd' => 'السد', 'Al Sadd' => 'السد',
        'Al-Duhail' => 'الدحيل', 'Al Duhail' => 'الدحيل', 'Al-Rayyan' => 'الريان', 'Al Rayyan' => 'الريان',
        'Al-Gharafa' => 'الغرافة', 'Al Gharafa' => 'الغرافة', 'Al-Wasl' => 'الوصل', 'Al Wasl' => 'الوصل',
        'Shabab Al-Ahli' => 'شباب الأهلي', 'Shabab Al Ahli' => 'شباب الأهلي', 'Al-Shorta' => 'الشرطة', 'Al Shorta' => 'الشرطة',
        'Persepolis' => 'بيرسبوليس', 'Esteghlal' => 'استقلال طهران', 'Pakhtakor' => 'باختاكور',
        'Kawasaki Frontale' => 'كاواساكي فرونتالي', 'Yokohama F. Marinos' => 'يوكوهاما مارينوس',
        'Vissel Kobe' => 'فيسيل كوبي', 'Ulsan HD' => 'أولسان هيونداي', 'Buriram United' => 'بوريرام يونايتد',
    ];
    $clean = trim((string)preg_replace('/\s+(FC|SC|Club)$/i', '', trim($name)));
    foreach ([$name, $clean] as $cand) {
        foreach ($map as $en => $ar) {
            if (strcasecmp($cand, $en) === 0) return $ar;
        }
    }
    return $name;
}

function translate_league_ar(string $name): string
{
    // يمكن للمشرف تعريف ترجمات خاصة في الإعداد league_names (سطر لكل بطولة: English|العربية)
    $custom = (string)setting('league_names', '');
    foreach (preg_split('/\R/u', $custom) ?: [] as $line) {
        $parts = array_map('trim', explode('|', $line, 2));
        if (count($parts) === 2 && $parts[0] !== '' && strcasecmp($parts[0], trim($name)) === 0) return $parts[1];
    }
    return $name;
}

/** كلمات تعريف الفريق (من الإعدادات): team_keywords مفصولة بفاصلة، إضافةً إلى team_name. */
function team_keywords(): array
{
    static $kw = null;
    if ($kw === null) {
        $kw = [];
        foreach (explode(',', (string)setting('team_keywords', '')) as $k) {
            $k = mb_strtolower(trim($k));
            if ($k !== '') $kw[] = $k;
        }
        $tn = mb_strtolower(trim((string)setting('team_name', '')));
        if ($tn !== '') $kw[] = $tn;
        $kw = array_values(array_unique($kw));
    }
    return $kw;
}

function is_my_team(string $name, string $teamId = '', string $knownId = ''): bool
{
    if ($knownId !== '' && $teamId !== '' && $teamId === $knownId) return true;
    $n = mb_strtolower(trim($name));
    if ($n === '') return false;
    foreach (team_keywords() as $k) {
        if (mb_strpos($n, $k) !== false) return true;
    }
    return false;
}

function goal_resolve_team(string $apiKey): array
{
    $id = trim((string)setting('goal_api_team_id', ''));
    $badge = trim((string)setting('goal_api_team_badge', ''));
    if ($id !== '') return [$id, $badge];

    $q = trim((string)setting('team_search', ''));
    if ($q === '') return ['', $badge];
    $r = goal_probe('teams?search=' . rawurlencode($q), $apiKey, 8);
    foreach (($r['json']['data'] ?? []) as $t) {
        $nm = (string)($t['name'] ?? '');
        if ($nm !== '' && (is_my_team($nm) || strcasecmp($nm, $q) === 0)) {
            $id = (string)($t['id'] ?? '');
            $badge = (string)($t['badge'] ?? $t['logo'] ?? '');
            if ($id !== '') {
                set_setting('goal_api_team_id', $id);
                if ($badge !== '') set_setting('goal_api_team_badge', $badge);
                return [$id, $badge];
            }
        }
    }
    return ['', $badge];
}

function parse_goal_timestamp(array $fx, int $refNow): array
{
    $ts = 0; $tbd = false;
    $kickoff = trim((string)($fx['kickoffUtc'] ?? $fx['utcDate'] ?? ''));
    $mDate = trim((string)($fx['matchDate'] ?? $fx['date'] ?? ''));
    $mTime = trim((string)($fx['matchTime'] ?? $fx['time'] ?? ''));
    if ($kickoff !== '') $ts = strtotime($kickoff) ?: 0;
    if (!$ts && $mDate !== '') {
        if ($mTime !== '' && $mTime !== '00:00' && $mTime !== '00:00:00') {
            $ts = strtotime($mDate . ' ' . $mTime . ' UTC') ?: 0;
        } else {
            $tbd = true;
            $ts = strtotime($mDate . ' 17:00:00 UTC') ?: 0;
        }
    }
    if (!$ts) { $ts = $refNow; $tbd = true; }
    return [$ts, $tbd];
}

function parse_goal_scores(array $fx, array $ht, array $at): array
{
    $h = $fx['homeTeamScore'] ?? $fx['homeTeamFtScore'] ?? $fx['homeScore'] ?? $ht['score'] ?? null;
    $a = $fx['awayTeamScore'] ?? $fx['awayTeamFtScore'] ?? $fx['awayScore'] ?? $at['score'] ?? null;
    if (is_numeric($h) && is_numeric($a)) return [(int)$h, (int)$a];
    $sc = $fx['score'] ?? null;
    if (is_string($sc) && preg_match('/^\s*(\d+)\s*[-:]\s*(\d+)\s*$/', $sc, $m)) return [(int)$m[1], (int)$m[2]];
    return [null, null];
}

function map_goal_status(array $fx, $hg, $ag, int $ts, int $refNow): array
{
    $liveFlag = (string)($fx['matchLive'] ?? '0') === '1';
    $rawStatus = $fx['matchStatus'] ?? $fx['matchPeriod'] ?? $fx['status'] ?? '';
    if (is_array($rawStatus)) $rawStatus = (string)($rawStatus['short'] ?? $rawStatus['code'] ?? $rawStatus['name'] ?? '');
    $s = strtoupper(trim((string)$rawStatus));

    if ($liveFlag || in_array($s, ['LIVE', 'IN_PLAY', 'IN PLAY', '1H', '2H', '1ST_HALF', '2ND_HALF', 'HT', 'HALFTIME', 'ET', 'PEN_LIVE', 'IN_PROGRESS'], true)) {
        return [($s === 'HT' || $s === 'HALFTIME') ? 'استراحة' : 'مباشر الآن', 'live'];
    }
    if (in_array($s, ['FINISHED', 'FT', 'AET', 'PEN', 'AFTER_PENALTIES', 'AFTER_EXTRA_TIME', 'COMPLETED', 'ENDED', 'FULL_TIME'], true)
        || ($hg !== null && $ag !== null && $ts < ($refNow - 10800))) {
        return ['انتهت', 'finished'];
    }
    if (strpos($s, 'POSTPONE') !== false) return ['مؤجلة', 'upcoming'];
    if (strpos($s, 'CANCEL') !== false || strpos($s, 'ABANDON') !== false) return ['ملغاة', 'finished'];
    if ($ts < ($refNow - 86400)) return ['انتهت', 'finished'];
    return ['لم تبدأ', 'upcoming'];
}

function parse_goal_fixture(array $fx, string $teamId0, string $teamBadge, int $refNow): ?array
{
    $id = trim((string)($fx['id'] ?? ''));
    if ($id === '') return null;
    $ht = is_array($fx['homeTeam'] ?? null) ? $fx['homeTeam'] : [];
    $at = is_array($fx['awayTeam'] ?? null) ? $fx['awayTeam'] : [];
    $homeRaw = (string)($fx['homeTeamName'] ?? $ht['name'] ?? '');
    $awayRaw = (string)($fx['awayTeamName'] ?? $at['name'] ?? '');
    $homeId = (string)($fx['homeTeamId'] ?? $ht['id'] ?? '');
    $awayId = (string)($fx['awayTeamId'] ?? $at['id'] ?? '');
    if ($homeRaw === '' || $awayRaw === '') return null;

    $teamHome = is_my_team($homeRaw, $homeId, $teamId0);
    $teamAway = is_my_team($awayRaw, $awayId, $teamId0);
    if (!$teamHome && !$teamAway) return null;

    [$ts, $tbd] = parse_goal_timestamp($fx, $refNow);
    [$hg, $ag] = parse_goal_scores($fx, $ht, $at);
    [$statusAr, $bucket] = map_goal_status($fx, $hg, $ag, $ts, $refNow);
    if ($bucket === 'upcoming') { $hg = null; $ag = null; }

    $lgObj = is_array($fx['league'] ?? null) ? $fx['league'] : [];
    $leagueRaw = (string)($fx['leagueName'] ?? $lgObj['name'] ?? 'دوري روشن السعودي');
    $homeLogo = (string)($fx['teamHomeBadge'] ?? $ht['badge'] ?? ($teamHome ? $teamBadge : ''));
    $awayLogo = (string)($fx['teamAwayBadge'] ?? $at['badge'] ?? ($teamAway ? $teamBadge : ''));
    $venue = trim((string)($fx['matchStadium'] ?? $fx['stadium'] ?? ''));
    if ($venue === '' && is_string($fx['venue'] ?? null)) $venue = trim((string)$fx['venue']);

    $elapsed = null;
    if ($bucket === 'live') {
        $el = $fx['matchElapsed'] ?? $fx['matchMinute'] ?? $fx['minute'] ?? null;
        if ($el !== null && !is_array($el) && trim((string)$el) !== '') $elapsed = (string)$el;
    }

    $res = null;
    if ($bucket === 'finished' && $hg !== null && $ag !== null) {
        $res = $hg === $ag ? 'draw' : (($teamHome && $hg > $ag) || ($teamAway && $ag > $hg) ? 'win' : 'loss');
    }

    return [
        'id' => $id, 'timestamp' => $ts, 'date_ar' => date('Y/m/d', $ts),
        'time_ar' => $tbd ? 'يُحدد لاحقاً' : ar_time($ts), 'time_tbd' => $tbd,
        'month_key' => date('Y-m', $ts), 'venue' => $venue !== '' ? $venue : 'يحدد لاحقاً',
        'league' => translate_league_ar($leagueRaw), 'status_ar' => $statusAr, 'bucket' => $bucket, 'elapsed' => $elapsed,
        'home_id' => $homeId, 'away_id' => $awayId,
        'home_name' => translate_team_ar($homeRaw), 'away_name' => translate_team_ar($awayRaw),
        'home_logo' => $homeLogo, 'away_logo' => $awayLogo,
        'home_goals' => $hg, 'away_goals' => $ag,
        'is_team_home' => $teamHome, 'is_team_away' => $teamAway, 'team_result' => $res,
    ];
}

function extract_details_from_fixture(array $d, array $match): array
{
    $events = [];
    foreach (($d['events'] ?? []) as $ev) {
        $hp = trim((string)($ev['homeScorer'] ?? ''));
        $ap = trim((string)($ev['awayScorer'] ?? ''));
        $p = $hp !== '' ? $hp : $ap;
        if ($p === '') continue;
        $events[] = [
            'time' => (string)($ev['time'] ?? '—'), 'team' => $hp !== '' ? $match['home_name'] : $match['away_name'],
            'player' => $p, 'assist' => trim((string)($hp !== '' ? ($ev['homeAssist'] ?? '') : ($ev['awayAssist'] ?? ''))),
            'icon' => '⚽', 'label' => stripos($p, 'o.g.') !== false ? 'هدف بالخطأ' : 'هدف', 'type' => 'goal',
        ];
    }
    foreach (($d['cards'] ?? []) as $c) {
        $hp = trim((string)($c['homeFault'] ?? ''));
        $ap = trim((string)($c['awayFault'] ?? ''));
        $p = $hp !== '' ? $hp : $ap;
        if ($p === '') continue;
        $isRed = stripos((string)($c['card'] ?? ''), 'red') !== false;
        $events[] = [
            'time' => (string)($c['time'] ?? '—'), 'team' => $hp !== '' ? $match['home_name'] : $match['away_name'],
            'player' => $p, 'assist' => '', 'icon' => $isRed ? '🟥' : '🟨',
            'label' => $isRed ? 'بطاقة حمراء' : 'بطاقة صفراء', 'type' => 'card',
        ];
    }
    foreach (($d['substitutions'] ?? []) as $s) {
        $sub = trim((string)($s['substitution'] ?? ''));
        if ($sub === '') continue;
        $events[] = [
            'time' => (string)($s['time'] ?? '—'),
            'team' => strtolower((string)($s['team'] ?? '')) === 'home' ? $match['home_name'] : $match['away_name'],
            'player' => str_replace('|', ' ⇄ ', $sub), 'assist' => '', 'icon' => '🔄', 'label' => 'تبديل', 'type' => 'subst',
        ];
    }
    usort($events, fn($a, $b) => (int)$a['time'] <=> (int)$b['time']);

    $lineups = ['home' => [], 'away' => []];
    foreach (($d['lineups'] ?? []) as $lp) {
        if (($lp['type'] ?? '') !== 'starting_lineups') continue;
        $side = strtolower((string)($lp['team'] ?? '')) === 'home' ? 'home' : 'away';
        $lineups[$side][] = ['name' => (string)($lp['lineupPlayer'] ?? ''), 'number' => (string)($lp['lineupNumber'] ?? '')];
    }

    static $statAr = [
        'Ball Possession' => 'الاستحواذ', 'Shots Total' => 'إجمالي التسديدات', 'Shots On Goal' => 'على المرمى',
        'Corners' => 'الركنيات', 'Fouls' => 'الأخطاء', 'Offsides' => 'التسلل',
        'Yellow Cards' => 'البطاقات الصفراء', 'Saves' => 'التصديات', 'Passes Total' => 'التمريرات',
        'Passes Accurate' => 'التمريرات الصحيحة', 'Dangerous Attacks' => 'الهجمات الخطيرة',
    ];
    $stats = [];
    foreach (($d['statistics'] ?? []) as $st) {
        if (($st['half'] ?? 'full') !== 'full') continue;
        $tp = (string)($st['type'] ?? '');
        if (!isset($statAr[$tp])) continue;
        $stats[$tp] = ['label' => $statAr[$tp], 'home' => (string)($st['home'] ?? '0'), 'away' => (string)($st['away'] ?? '0')];
    }

    return ['events' => $events, 'lineups' => $lineups, 'statistics' => array_values($stats)];
}

function get_goal_match_details(array $match, string $apiKey): array
{
    if (($match['bucket'] ?? '') === 'upcoming') {
        return ['events' => [], 'lineups' => ['home' => [], 'away' => []], 'statistics' => []];
    }
    $id = (string)$match['id'];
    $evCache = APP_ROOT . '/cache/goal_hl_' . sha1($id) . '.json';
    $ttl = ($match['bucket'] ?? '') === 'live' ? 120 : 86400 * 30;
    if (is_file($evCache) && (time() - (int)filemtime($evCache) < $ttl)) {
        $c = json_decode((string)file_get_contents($evCache), true);
        if (is_array($c) && isset($c['events'])) return $c;
    }

    $r = goal_probe('fixtures/' . rawurlencode($id), $apiKey, 8);
    if (!$r['ok'] || empty($r['json']['data'])) {
        return ['events' => [], 'lineups' => ['home' => [], 'away' => []], 'statistics' => []];
    }
    $det = extract_details_from_fixture($r['json']['data'], $match);
    write_match_cache($evCache, (string)json_encode(['ok' => true] + $det, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $det;
}

function get_match_votes(string $matchId): array
{
    $row = db_row('SELECT home_votes, draw_votes, away_votes FROM match_votes WHERE match_id = ?', [$matchId]);
    $h = (int)($row['home_votes'] ?? 0);
    $d = (int)($row['draw_votes'] ?? 0);
    $a = (int)($row['away_votes'] ?? 0);
    return ['home' => $h, 'draw' => $d, 'away' => $a, 'total' => $h + $d + $a, 'user_pick' => (string)($_SESSION['voted_matches'][$matchId] ?? '')];
}

function pick_num(array $arr, array $keys, int $default = 0): int
{
    foreach ($keys as $k) {
        if (isset($arr[$k]) && is_numeric($arr[$k])) {
            return (int)$arr[$k];
        }
    }
    return $default;
}

function fetch_league_standings(string $apiKey): array
{
    $lid = trim((string)setting('goal_api_league_id', ''));
    $rows = [];
    if ($lid === '') return $rows;
    foreach (["standings?leagueId={$lid}", "leagues/{$lid}/standings"] as $ep) {
        $r = goal_probe($ep, $apiKey, 8);
        if ($r['ok'] && !empty($r['json']['data']) && is_array($r['json']['data'])) {
            $raw = $r['json']['data'];
            $list = isset($raw[0]) ? $raw : ($raw['standings'] ?? ($raw['table'] ?? []));
            foreach ($list as $it) {
                $tname = (string)($it['standingTeam'] ?? $it['teamName'] ?? $it['team']['name'] ?? $it['name'] ?? '');
                if ($tname === '') continue;
                $all = is_array($it['all'] ?? null) ? $it['all'] : (is_array($it['stats'] ?? null) ? $it['stats'] : $it);
                $played = pick_num($it, ['standingP', 'standing_P', 'played', 'playedGames', 'gamesPlayed', 'matchesPlayed', 'matches', 'totalPlayed', 'mp', 'MP', 'p']);
                if (!$played && $all !== $it) $played = pick_num($all, ['played', 'games', 'matches']);
                $points = pick_num($it, ['standingPTS', 'standing_PTS', 'points', 'pts', 'PTS', 'totalPoints', 'standingPoints']);
                if (!$points && $all !== $it) $points = pick_num($all, ['points', 'pts']);

                $rows[] = [
                    'rank'    => pick_num($it, ['standingPlace', 'standing_place', 'rank', 'position', 'place'], count($rows) + 1),
                    'team'    => translate_team_ar($tname),
                    'is_team' => is_my_team($tname, (string)($it['teamId'] ?? $it['team']['id'] ?? ''), (string)setting('goal_api_team_id', '')),
                    'played'  => $played,
                    'points'  => $points,
                ];
            }
            if ($rows) break;
        }
    }
    return $rows;
}

/* ---------- تشخيص وتصويت وترتيب ---------- */

if (isset($_GET['diag'])) {
    if (!is_role('admin')) json_out(['ok' => false, 'message' => 'غير مصرّح.'], 403);
    $apiKey = goal_api_key();
    $sampleSt = null;
    $lidDiag = trim((string)setting('goal_api_league_id', ''));
    if ($apiKey !== '' && $lidDiag !== '') {
        $r = goal_probe('standings?leagueId=' . rawurlencode($lidDiag), $apiKey, 8);
        $raw = $r['json']['data'] ?? [];
        $list = isset($raw[0]) ? $raw : ($raw['standings'] ?? ($raw['table'] ?? []));
        $sampleSt = $list[0] ?? null;
    }
    json_out([
        'ok' => true, 'team_id' => (string)setting('goal_api_team_id', ''),
        'api_calls_today' => goal_track_quota(0), 'daily_limit' => 1000,
        'sample_standing' => $sampleSt,
    ]);
}

if (setting('matches_enabled', '0') !== '1') {
    json_out(['ok' => false, 'disabled' => true, 'message' => 'مركز المباريات معطّل.']);
}

if (is_post() && post_str('action') === 'vote') {
    csrf_guard(true);
    $mid = post_str('match_id');
    $pick = post_str('pick');
    if (!preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $mid) || !in_array($pick, ['home', 'draw', 'away'], true)) {
        json_out(['ok' => false, 'message' => 'طلب غير صالح.'], 400);
    }
    if (!empty($_SESSION['voted_matches'][$mid])) {
        json_out(['ok' => true, 'votes' => get_match_votes($mid)]);
    }
    $col = ['home' => 'home_votes', 'draw' => 'draw_votes', 'away' => 'away_votes'][$pick];
    if (db_driver() === 'sqlite') {
        dbq("INSERT INTO match_votes (match_id, {$col}, updated_at) VALUES (?, 1, ?) ON CONFLICT(match_id) DO UPDATE SET {$col} = {$col} + 1, updated_at = ?", [$mid, now(), now()]);
    } else {
        dbq("INSERT INTO match_votes (match_id, {$col}, updated_at) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE {$col} = {$col} + 1, updated_at = ?", [$mid, now(), now()]);
    }
    $_SESSION['voted_matches'][$mid] = $pick;
    json_out(['ok' => true, 'votes' => get_match_votes($mid)]);
}

$apiKey = goal_api_key();
if ($apiKey === '') json_out(['ok' => false, 'message' => 'يرجى إضافة مفتاح GOAL API في إعدادات الموقع.']);

if (isset($_GET['standings'])) {
    $stCache = APP_ROOT . '/cache/goal_standings.json';
    if (is_file($stCache) && (time() - (int)filemtime($stCache) < 21600)) {
        header('Content-Type: application/json; charset=utf-8');
        echo file_get_contents($stCache);
        exit;
    }
    $rows = fetch_league_standings($apiKey);
    $payload = json_encode(['ok' => $rows !== [], 'rows' => array_slice($rows, 0, 18)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($rows) write_match_cache($stCache, (string)$payload);
    header('Content-Type: application/json; charset=utf-8');
    echo $payload;
    exit;
}

/* ---------- نقطة المباريات الرئيسية ---------- */

try {
    $scheduleCache = APP_ROOT . '/cache/goal_api_schedule.json';

    $evId = get_str('events_for');
    if ($evId !== '') {
        if (!preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $evId)) json_out(['ok' => false, 'events' => []], 400);
        $known = json_decode((string)@file_get_contents($scheduleCache), true)['matches'] ?? [];
        $target = null;
        foreach ($known as $km) {
            if ((string)($km['id'] ?? '') === $evId) { $target = $km; break; }
        }
        if (!$target) json_out(['ok' => false, 'events' => []], 404);
        json_out(['ok' => true] + get_goal_match_details($target, $apiKey));
    }

    $forceRefresh = isset($_GET['refresh']) && is_role('admin');
    if ($forceRefresh) {
        @unlink(APP_ROOT . '/cache/goal_standings.json');
    }
    $scheduleData = is_file($scheduleCache) ? json_decode((string)file_get_contents($scheduleCache), true) : null;
    $hasCache = is_array($scheduleData) && !empty($scheduleData['matches']);
    $cacheAge = $hasCache ? (time() - (int)filemtime($scheduleCache)) : PHP_INT_MAX;

    $activeMatchId = '';
    if ($hasCache) {
        $refApprox = (int)($scheduleData['real_now'] ?? time()) + $cacheAge;
        foreach ($scheduleData['matches'] as $cm) {
            $ts = (int)($cm['timestamp'] ?? 0);
            if (($cm['bucket'] ?? '') === 'live' || ($refApprox >= ($ts - 900) && $refApprox <= ($ts + 10800))) {
                $activeMatchId = (string)$cm['id'];
                break;
            }
        }
    }

    $needFullSync = $forceRefresh || !$hasCache || $cacheAge >= 21600;
    $needLiveTick = !$needFullSync && $activeMatchId !== '' && $cacheAge >= 120;

    if ($needFullSync || $needLiveTick) {
        cache_ready();
        $lockFp = @fopen(APP_ROOT . '/cache/goal_api_sync.lock', 'c');
        $gotLock = $lockFp && @flock($lockFp, LOCK_EX | LOCK_NB);

        if ($gotLock) {
            try {
                if ($needLiveTick && !$needFullSync) {
                    $r = goal_probe('fixtures/' . rawurlencode($activeMatchId), $apiKey, 8);
                    $refNow = ($r['date_ts'] > 0) ? $r['date_ts'] : ((int)($scheduleData['real_now'] ?? time()) + $cacheAge);
                    if ($r['ok'] && !empty($r['json']['data']) && is_array($r['json']['data'])) {
                        $updated = parse_goal_fixture($r['json']['data'], (string)setting('goal_api_team_id', ''), (string)setting('goal_api_team_badge', ''), $refNow);
                        if ($updated) {
                            foreach ($scheduleData['matches'] as $idx => $cm) {
                                if ((string)$cm['id'] === $activeMatchId) { $scheduleData['matches'][$idx] = $updated; break; }
                            }
                            $det = extract_details_from_fixture($r['json']['data'], $updated);
                            write_match_cache(APP_ROOT . '/cache/goal_hl_' . sha1($activeMatchId) . '.json', (string)json_encode(['ok' => true] + $det, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                            $scheduleData['synced_at'] = date('Y/m/d H:i', $refNow);
                            $scheduleData['real_now'] = $refNow;
                            write_match_cache($scheduleCache, (string)json_encode($scheduleData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        }
                    }
                } else {
                    [$teamId0, $teamBadge] = goal_resolve_team($apiKey);
                    $tid = rawurlencode($teamId0);
                    $paths = $teamId0 !== '' ? ['fx_p1' => "fixtures?teamId={$tid}&limit=100&page=1", 'res_p1' => "results?teamId={$tid}&limit=100&page=1"] : ['fx_all' => 'fixtures?limit=100'];
                    $realNow = 0;
                    $responses = goal_multi($paths, $apiKey, 10, $realNow);
                    if ($realNow <= 0) $realNow = time();
                    if ($teamId0 !== '' && (int)($responses['fx_p1']['pagination']['totalPages'] ?? 1) >= 2) {
                        $p2 = goal_probe("fixtures?teamId={$tid}&limit=100&page=2", $apiKey, 8);
                        if ($p2['ok']) $responses['fx_p2'] = $p2['json'];
                    }
                    $byId = [];
                    foreach ($responses as $r) {
                        foreach (($r['data'] ?? []) as $fx) {
                            if (!is_array($fx)) continue;
                            $m = parse_goal_fixture($fx, $teamId0, $teamBadge, $realNow);
                            if ($m) {
                                if (isset($byId[$m['id']])) {
                                    $prev = $byId[$m['id']];
                                    if ($prev['home_goals'] !== null && $m['home_goals'] === null) continue;
                                    if ($prev['bucket'] === 'live' && $m['bucket'] !== 'live') continue;
                                }
                                $byId[$m['id']] = $m;
                            }
                        }
                    }
                    $formatted = array_values($byId);
                    usort($formatted, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
                    if ($formatted) {
                        $scheduleData = ['matches' => $formatted, 'synced_at' => date('Y/m/d H:i', $realNow), 'real_now' => $realNow];
                        write_match_cache($scheduleCache, (string)json_encode($scheduleData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    } elseif ($hasCache) {
                        $scheduleData['stale'] = true;
                    }
                }
            } finally {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        } elseif ($hasCache) {
            $scheduleData['stale'] = true;
        }
    }

    if (!$scheduleData) $scheduleData = ['matches' => [], 'synced_at' => date('Y/m/d H:i'), 'real_now' => time()];

    $matches = $scheduleData['matches'] ?? [];
    $refTime = (int)($scheduleData['real_now'] ?? time());
    $currentMonth = date('Y-m', $refTime);

    $liveMatch = null;
    foreach ($matches as $m) {
        if (($m['bucket'] ?? '') === 'live') {
            $det = get_goal_match_details($m, $apiKey);
            $m['events'] = $det['events'];
            $liveMatch = $m;
            break;
        }
    }

    $monthMatches = array_values(array_filter($matches, fn($m) => ($m['month_key'] ?? '') === $currentMonth));
    $upcoming = array_values(array_filter($matches, fn($m) => ($m['bucket'] ?? '') === 'upcoming'));
    $finished = array_values(array_reverse(array_filter($matches, fn($m) => ($m['bucket'] ?? '') === 'finished')));

    $nextMatch = $upcoming[0] ?? null;
    if ($nextMatch) {
        $nextMatch['votes'] = get_match_votes((string)$nextMatch['id']);
    }

    $latestFinished = $finished[0] ?? null;
    if ($latestFinished) {
        $det = get_goal_match_details($latestFinished, $apiKey);
        $latestFinished['events'] = $det['events'];
    }

    json_out([
        'ok' => true, 'source' => 'GOAL API', 'team_id' => (string)setting('goal_api_team_id', ''),
        'synced_at' => $scheduleData['synced_at'] ?? date('Y/m/d H:i', $refTime),
        'stale' => !empty($scheduleData['stale']), 'is_live_now' => $liveMatch !== null,
        'live_match' => $liveMatch, 'latest_finished' => $latestFinished, 'next_match' => $nextMatch,
        'month_matches' => $monthMatches, 'upcoming' => $upcoming, 'finished' => $finished,
    ]);
} catch (Throwable $ex) {
    json_out(['ok' => false, 'message' => $ex->getMessage()]);
}