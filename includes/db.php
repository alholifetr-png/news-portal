<?php
declare(strict_types=1);

function db_driver(): string
{
    $c = cfg('db', []);
    return ($c['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = cfg('db', []);
    try {
        if (db_driver() === 'sqlite') {
            $path = $c['sqlite_path'] ?? (APP_ROOT . '/database/data.sqlite');
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $c['host'] ?? 'localhost',
                (int)($c['port'] ?? 3306),
                $c['name'] ?? ''
            );
            $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }
    } catch (PDOException $e) {
        error_log('DB connection failed: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;text-align:center;padding:60px;direction:rtl">'
            . '<h2>تعذّر الاتصال بقاعدة البيانات</h2><p>يرجى التحقق من إعدادات الاتصال في الملف includes/config.php</p></body>';
        exit;
    }
    return $pdo;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function dbq(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function db_all(string $sql, array $params = []): array
{
    return dbq($sql, $params)->fetchAll();
}

function db_row(string $sql, array $params = []): ?array
{
    $r = dbq($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function db_val(string $sql, array $params = [])
{
    $r = dbq($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

function cache_flush_for_table(string $table): void
{
    if (function_exists('cache_flush') && in_array($table, ['news', 'categories', 'media', 'albums', 'videos', 'video_albums', 'settings', 'tags', 'news_tags', 'users'], true)) {
        cache_flush();
    }
}

function db_insert(string $table, array $data): int
{
    $cols = implode(', ', array_keys($data));
    $ph = implode(', ', array_fill(0, count($data), '?'));
    dbq("INSERT INTO {$table} ({$cols}) VALUES ({$ph})", array_values($data));
    $id = (int)db()->lastInsertId();
    cache_flush_for_table($table);
    return $id;
}

function db_update(string $table, array $data, string $where, array $params = []): int
{
    $set = implode(', ', array_map(fn($c) => "{$c} = ?", array_keys($data)));
    $n = dbq("UPDATE {$table} SET {$set} WHERE {$where}", array_merge(array_values($data), $params))->rowCount();
    cache_flush_for_table($table);
    return $n;
}

function db_delete(string $table, string $where, array $params = []): int
{
    $n = dbq("DELETE FROM {$table} WHERE {$where}", $params)->rowCount();
    cache_flush_for_table($table);
    return $n;
}

function in_placeholders(array $values): string
{
    return implode(',', array_fill(0, max(1, count($values)), '?'));
}

function like_escape(string $s): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
}

/* ---------- الإعدادات ---------- */

function settings_defaults(): array
{
    return [
        'site_name'        => 'بوابتي الإخبارية',
        'site_tagline'     => 'الخبر أولاً بمصداقية واحترافية',
        'site_description' => 'بوابة إخبارية تقدم آخر الأخبار والصور والفيديوهات.',
        'site_url'         => '',
        'footer_about'     => 'نقدّم لكم تغطية شاملة وموثوقة لآخر الأخبار والمستجدات.',
        'footer_text'      => '',
        'contact_email'    => '',
        'social_x'         => '',
        'social_instagram' => '',
        'social_youtube'   => '',
        'social_facebook'  => '',
        'social_telegram'  => '',
        'social_whatsapp'  => '',
        'social_tiktok'    => '',
        'social_snapchat'  => '',
        'social_linkedin'  => '',
        'per_page'         => '12',
        'ticker_enabled'   => '1',
        'matches_enabled'  => '0',
        'team_name'        => '',
        'team_keywords'    => '',
        'team_search'      => '',
        'goal_api_league_id' => '',
        'league_names'     => '',
        'trophies_text'    => '',
        'squad_title'      => 'قائمة الفريق',
        'theme_primary'    => '',
        'theme_accent'     => '',
        'logo_url'         => '',
        'show_credit'      => '1',
        'goal_api_key'     => '',
        'goal_api_url'     => '',
        'goal_api_team_id' => '',
        'max_image_mb'     => '8',
        'max_video_mb'     => '200',
        'ads_enabled'      => '0',
        'ad_header'        => '',
        'ad_home_mid'      => '',
        'ad_article_top'   => '',
        'ad_article_mid'   => '',
        'ad_sidebar'       => '',
        'onesignal_app_id' => '',
        'schema_version'   => '1',
        'has_fulltext'     => '0',
    ];
}

function settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        try {
            foreach (db_all('SELECT skey, svalue FROM settings') as $r) {
                $cache[$r['skey']] = (string)$r['svalue'];
            }
        } catch (Throwable $e) {
        }
    }
    return $cache;
}

function setting(string $key, $default = null)
{
    $all = settings_all();
    if (array_key_exists($key, $all)) {
        return $all[$key];
    }
    $d = settings_defaults();
    return $d[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    $exists = db_val('SELECT COUNT(*) FROM settings WHERE skey = ?', [$key]);
    if ((int)$exists > 0) {
        db_update('settings', ['svalue' => $value], 'skey = ?', [$key]);
    } else {
        db_insert('settings', ['skey' => $key, 'svalue' => $value]);
    }
    settings_all(true);
}