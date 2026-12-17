<?php
declare(strict_types=1);

/* ============================================================
 *  محرك الخطافات والإضافات (Hooks, Filters & Plugins Loader)
 * ============================================================ */

$GLOBALS['__hooks'] = [
    'actions' => [],
    'filters' => [],
];

function add_action(string $hook, callable $callback, int $priority = 10): void
{
    $GLOBALS['__hooks']['actions'][$hook][$priority][] = $callback;
}

function add_filter(string $hook, callable $callback, int $priority = 10): void
{
    $GLOBALS['__hooks']['filters'][$hook][$priority][] = $callback;
}

function remove_action(string $hook, callable $callback, int $priority = 10): bool
{
    return hook_remove('actions', $hook, $callback, $priority);
}

function remove_filter(string $hook, callable $callback, int $priority = 10): bool
{
    return hook_remove('filters', $hook, $callback, $priority);
}

function hook_remove(string $type, string $hook, callable $callback, int $priority): bool
{
    if (empty($GLOBALS['__hooks'][$type][$hook][$priority])) {
        return false;
    }
    $removed = false;
    foreach ($GLOBALS['__hooks'][$type][$hook][$priority] as $idx => $cb) {
        if ($cb === $callback) {
            unset($GLOBALS['__hooks'][$type][$hook][$priority][$idx]);
            $removed = true;
        }
    }
    if (empty($GLOBALS['__hooks'][$type][$hook][$priority])) {
        unset($GLOBALS['__hooks'][$type][$hook][$priority]);
    }
    return $removed;
}

function has_action(string $hook): bool
{
    return !empty($GLOBALS['__hooks']['actions'][$hook]);
}

function has_filter(string $hook): bool
{
    return !empty($GLOBALS['__hooks']['filters'][$hook]);
}

function do_action(string $hook, ...$args): void
{
    if (empty($GLOBALS['__hooks']['actions'][$hook])) {
        return;
    }
    $buckets = $GLOBALS['__hooks']['actions'][$hook];
    ksort($buckets, SORT_NUMERIC);
    foreach ($buckets as $callbacks) {
        foreach ($callbacks as $cb) {
            $cb(...$args);
        }
    }
}

function apply_filters(string $hook, $value, ...$args)
{
    if (empty($GLOBALS['__hooks']['filters'][$hook])) {
        return $value;
    }
    $buckets = $GLOBALS['__hooks']['filters'][$hook];
    ksort($buckets, SORT_NUMERIC);
    foreach ($buckets as $callbacks) {
        foreach ($callbacks as $cb) {
            $value = $cb($value, ...$args);
        }
    }
    return $value;
}

/* ---------- إدارة واكتشاف الإضافات ---------- */

function plugins_dir(): string
{
    return APP_ROOT . '/plugins';
}

function custom_dir(): string
{
    return APP_ROOT . '/custom';
}

function plugins_ensure_dirs(): void
{
    $pDir = plugins_dir();
    if (!is_dir($pDir)) {
        @mkdir($pDir, 0755, true);
    }
    if (is_dir($pDir) && is_writable($pDir)) {
        if (!is_file($pDir . '/.htaccess')) {
            @file_put_contents($pDir . '/.htaccess', "<FilesMatch \"\\.php\$\">\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n</FilesMatch>\n");
        }
        if (!is_file($pDir . '/index.html')) {
            @file_put_contents($pDir . '/index.html', '');
        }
    }

    $cDir = custom_dir();
    if (!is_dir($cDir)) {
        @mkdir($cDir, 0755, true);
    }
    if (is_dir($cDir) && is_writable($cDir)) {
        if (!is_file($cDir . '/.htaccess')) {
            @file_put_contents($cDir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
        if (!is_file($cDir . '/index.html')) {
            @file_put_contents($cDir . '/index.html', '');
        }
    }
}

function plugin_valid_slug(string $slug): bool
{
    return preg_match('/^[A-Za-z0-9_\-]+(?:\/plugin)?\.php$/', $slug) === 1;
}

function plugin_parse_meta(string $file, string $slug): array
{
    $head = (string)@file_get_contents($file, false, null, 0, 4096);
    $read = static function (string $key) use ($head): string {
        return preg_match('/^\s*(?:\*\s*)?' . preg_quote($key, '/') . '\s*:\s*(.+)$/mi', $head, $m) ? trim($m[1]) : '';
    };
    return [
        'slug'        => $slug,
        'file'        => $file,
        'name'        => $read('Plugin Name') ?: basename($slug, '.php'),
        'description' => $read('Description'),
        'version'     => $read('Version') ?: '1.0',
        'author'      => $read('Author'),
        'author_url'  => $read('Author URI'),
    ];
}

function plugins_discover(): array
{
    plugins_ensure_dirs();
    $dir = plugins_dir();
    if (!is_dir($dir)) {
        return [];
    }
    $found = [];
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
            continue;
        }
        $full = $dir . '/' . $entry;
        if (is_file($full) && substr($entry, -4) === '.php' && plugin_valid_slug($entry)) {
            $found[$entry] = plugin_parse_meta($full, $entry);
        } elseif (is_dir($full) && is_file($full . '/plugin.php')) {
            $slug = $entry . '/plugin.php';
            if (plugin_valid_slug($slug)) {
                $found[$slug] = plugin_parse_meta($full . '/plugin.php', $slug);
            }
        }
    }
    uasort($found, fn($a, $b) => strcmp($a['name'], $b['name']));
    return $found;
}

function active_plugins(bool $refresh = false): array
{
    static $cached = null;
    if ($cached !== null && !$refresh) {
        return $cached;
    }
    $raw = (string)setting('active_plugins', '[]');
    $list = json_decode($raw, true);
    if (!is_array($list)) {
        return $cached = [];
    }
    return $cached = array_values(array_unique(array_filter($list, fn($s) => is_string($s) && plugin_valid_slug($s))));
}

function set_active_plugins(array $slugs): void
{
    $clean = array_values(array_unique(array_filter($slugs, fn($s) => is_string($s) && plugin_valid_slug($s))));
    set_setting('active_plugins', (string)json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    active_plugins(true);
}

function plugins_boot(): void
{
    if (defined('APP_INSTALLING') || !is_file(APP_ROOT . '/includes/config.php')) {
        return;
    }
    if (cfg('disable_plugins', false) === true) {
        return;
    }

    $customHooks = custom_dir() . '/hooks.php';
    if (is_file($customHooks)) {
        try {
            require_once $customHooks;
        } catch (Throwable $e) {
            error_log('custom/hooks.php error: ' . $e->getMessage());
        }
    }

    $dir = plugins_dir();
    foreach (active_plugins() as $slug) {
        $file = $dir . '/' . $slug;
        if (!is_file($file)) {
            continue;
        }
        try {
            require_once $file;
        } catch (Throwable $e) {
            error_log("Plugin [{$slug}] error: " . $e->getMessage());
        }
    }
}