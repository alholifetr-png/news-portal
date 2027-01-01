<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/db.php
 *  Description : قاعدة البيانات (MySQL/SQLite) والإعدادات
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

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

function db_safe_ident(string $name): string
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
        throw new InvalidArgumentException('Invalid SQL identifier.');
    }
    return $name;
}

function cache_flush_for_table(string $table, ?array $data = null): void
{
    // دخول الأعضاء وتسجيلهم لا يغيّر الصفحات العامة، فلا يستدعي مسح الكاش
    if ($table === 'users' && $data !== null && !array_intersect(array_keys($data), ['name', 'avatar_path', 'job_title', 'bio', 'role', 'is_active', 'username'])) {
        return;
    }
    if (function_exists('cache_flush') && in_array($table, ['news', 'categories', 'media', 'albums', 'videos', 'video_albums', 'audios', 'audio_albums', 'settings', 'tags', 'news_tags', 'users'], true)) {
        cache_flush();
    }
}

function db_insert(string $table, array $data): int
{
    $table = db_safe_ident($table);
    $colsArr = array_map('db_safe_ident', array_keys($data));
    $cols = implode(', ', $colsArr);
    $ph = implode(', ', array_fill(0, count($data), '?'));
    dbq("INSERT INTO {$table} ({$cols}) VALUES ({$ph})", array_values($data));
    $id = (int)db()->lastInsertId();
    if ($table === 'media' && function_exists('cache_flush_prefix')) {
        cache_flush_prefix('home_photos_'); // رفع صورة جديدة لا يستدعي مسح كاش الموقع كله
    } else {
        cache_flush_for_table($table, $data);
    }
    do_action('db_inserted', $table, $id, $data);
    return $id;
}

function db_update(string $table, array $data, string $where, array $params = []): int
{
    $table = db_safe_ident($table);
    $set = implode(', ', array_map(fn($c) => db_safe_ident((string)$c) . ' = ?', array_keys($data)));
    $n = dbq("UPDATE {$table} SET {$set} WHERE {$where}", array_merge(array_values($data), $params))->rowCount();
    cache_flush_for_table($table, $data);
    do_action('db_updated', $table, $data, $where, $params);
    return $n;
}

/** حذف المحتوى يحذف تعليقاته حتى لا تبقى يتيمة */
function db_delete_orphans(string $table, string $where, array $params): void
{
    $type = ['news' => 'news', 'media' => 'media', 'videos' => 'video', 'audios' => 'audio'][$table] ?? null;
    if ($type !== null && $where === 'id = ?') {
        dbq('DELETE FROM comments WHERE entity_type = ? AND entity_id = ?', [$type, $params[0]]);
    }
}

function db_delete(string $table, string $where, array $params = []): int
{
    db_delete_orphans($table, $where, $params);
    $table = db_safe_ident($table);
    $n = dbq("DELETE FROM {$table} WHERE {$where}", $params)->rowCount();
    cache_flush_for_table($table);
    do_action('db_deleted', $table, $where, $params);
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
        'site_name'                  => 'نيوز بورتال',
        'site_tagline'               => '',
        'site_description'           => '',
        'site_url'                   => '',
        'primary_color'              => '#006838',
        'accent_color'               => '#c8a24a',
        'site_logo'                  => '',
        'site_logo_dark'             => '',
        'night_mode_site'            => '1',
        'night_mode_panel'           => '1',
        'ai_enabled'                 => '0',
        'ai_provider'                => 'gemini',
        'ai_gemini_key'              => '',
        'ai_model_gemini'            => 'gemini-3.8-flash',
        'ai_groq_key'                => '',
        'ai_model_groq'              => 'openai/gpt-oss-120b',
        'ai_openai_key'              => '',
        'ai_model_openai'            => 'gpt-6-luna',
        'ai_api_key'                 => '',
        'ai_model'                   => 'claude-haiku-5-5',
        'ai_failover_enabled'        => '1',
        'ai_failover_providers'      => '1',
        'ai_fallback_order'          => 'gemini,groq,openai,anthropic',
        'ai_cooldown_sec'            => '180',
        'ai_custom_models_gemini'    => '',
        'ai_custom_models_groq'      => '',
        'ai_custom_models_openai'    => '',
        'ai_custom_models_anthropic' => '',
        'ai_reader_summary'          => '1',
        'ai_reader_translate'        => '1',
        'ai_langs'                   => 'en,fr,tr,ur',
        'ai_daily_limit'             => '300',
        'ai_ip_limit'                => '12',
        'logo_display'               => 'both',
        'logo_size'                  => 'md',
        'logo_backdrop'              => 'none',
        'header_theme'               => 'green',
        'header_layout'              => 'row',
        'footer_about'               => '',
        'footer_text'                => '',
        'contact_email'              => '',
        'social_x'                   => '',
        'social_instagram'           => '',
        'social_youtube'             => '',
        'social_facebook'            => '',
        'social_telegram'            => '',
        'social_whatsapp'            => '',
        'social_tiktok'              => '',
        'social_snapchat'            => '',
        'social_linkedin'            => '',
        'per_page'                   => '12',
        'ticker_enabled'             => '1',
        'max_image_mb'               => '8',
        'max_video_mb'               => '200',
        'max_audio_mb'               => '50',
        'av_deep_scan'               => '1',
        'av_clamav_enabled'          => '0',
        'av_clamav_socket'           => '/var/run/clamav/clamd.ctl',
        'av_fail_closed'             => '0',
        'demo_ids'                   => '',
        'ads_enabled'                => '0',
        'ad_header'                  => '',
        'ad_header_on'               => '1',
        'ad_home_mid'                => '',
        'ad_home_mid_on'             => '1',
        'ad_article_top'             => '',
        'ad_article_top_on'          => '1',
        'ad_article_mid'             => '',
        'ad_article_mid_on'          => '1',
        'ad_sidebar'                 => '',
        'ad_sidebar_on'              => '1',
        'onesignal_app_id'           => '',
        'tts_enabled'                => '1',
        'members_register'           => '1',
        'google_login'               => '0',
        'google_client_id'           => '',
        'google_client_secret'       => '',
        'members_verify_email'       => '1',
        'comments_news'              => '1',
        'comments_media'             => '1',
        'comments_video'             => '1',
        'comments_audio'             => '1',
        'comments_moderation'        => 'all',
        'nav_more_after'             => '7',
        'ticker_style'               => 'scroll',
        'home_sections'              => '',
        'home_show_authors'          => '1',
        'home_show_opinion'          => '1',
        'live_search'                => '1',
        'newsletter_enabled'         => '0',
        'newsletter_intro'           => 'اشترك ليصلك ملخص أهم الأخبار على بريدك.',
        'newsletter_batch'           => '40',
        'newsletter_campaign'        => '0',
        'newsletter_subject'         => '',
        'newsletter_news_ids'        => '',
        'breaking_alerts'            => '1',
        'breaking_poll'              => '60',
        'schema_version'             => '1',
        'has_fulltext'               => '0',
    ];
}

function settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        if (cfg('db') === null) {
            return $cache;
        }
        try {
            foreach (db_all('SELECT skey, svalue FROM settings') as $r) {
                $cache[$r['skey']] = in_array($r['skey'], secret_setting_keys(), true)
                    ? secret_decrypt((string)$r['skey'], (string)$r['svalue'])
                    : (string)$r['svalue'];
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
    if (isset($GLOBALS['__settings_batch']) && is_array($GLOBALS['__settings_batch'])) {
        $GLOBALS['__settings_batch'][(string)$key] = (string)$value;
        return;
    }
    set_settings([$key => $value]);
}

function settings_begin_batch(): void
{
    $GLOBALS['__settings_batch'] = [];
}

function settings_end_batch(): void
{
    if (!isset($GLOBALS['__settings_batch']) || !is_array($GLOBALS['__settings_batch'])) {
        return;
    }
    $pairs = $GLOBALS['__settings_batch'];
    unset($GLOBALS['__settings_batch']);
    if ($pairs !== []) {
        set_settings($pairs, true);
    }
}

/**
 * حفظ إعدادات متعددة داخل معاملة واحدة (Transaction) للسرعة ومنع تضارب الذاكرة المؤقتة.
 */
function set_settings(array $pairs, bool $reloadCache = true): void
{
    if ($pairs === []) {
        return;
    }
    $pdo = db();
    $known = settings_all();
    $ownTx = count($pairs) > 1 && !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $stUpd = $pdo->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
        $stIns = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
        foreach ($pairs as $key => $value) {
            $key = (string)$key;
            $value = (string)$value;
            if (in_array($key, secret_setting_keys(), true)) {
                $value = secret_encrypt($key, $value);
            }
            if (array_key_exists($key, $known)) {
                $stUpd->execute([$value, $key]);
            } else {
                try {
                    $stIns->execute([$key, $value]);
                } catch (PDOException $e) {
                    $stUpd->execute([$value, $key]);
                }
            }
        }
        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    if ($reloadCache) {
        settings_all(true);
    }
}