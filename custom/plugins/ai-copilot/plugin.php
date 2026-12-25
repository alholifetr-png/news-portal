<?php
/**
 * Plugin Name: المساعد الذكي الشامل — مدير الموقع (AI Copilot Pro)
 * Description: مدير موقع ذكي متكامل: تدقيق إملائي وأسلوبي، تقييم جودة المقال، كشف التكرار، باقة SEO، سوشيال، مراقبة التعليقات والأمان، تذكيرات ذكية، رادار أخبار الأهلي السعودي، ومساعد تنفيذي.
 * Version: 2.1.0
 * Author: alrase.site
 * Requires API: 1
 * Requires Core: 1.8.7
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

const AIC_SLUG = 'ai-copilot';
const AIC_DIR  = __DIR__;

/* ============================================================
 *  ترحيلات قاعدة البيانات الخاصة بالمساعد (MySQL + SQLite)
 * ============================================================ */
plugin_migrate(AIC_SLUG, [
    1 => function (PDO $pdo, bool $sqlite): void {
        $pk = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
        $eng = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 1) جدول التذكيرات والمهام (شخصية أو موجهة لدور)
        $tTasks = plugin_table(AIC_SLUG, 'tasks');
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$tTasks} (
            id {$pk},
            user_id INT NOT NULL,
            role_target VARCHAR(20) NULL,
            title VARCHAR(200) NOT NULL,
            note VARCHAR(500) NULL,
            repeat_mode VARCHAR(20) NOT NULL DEFAULT 'none',
            remind_at DATETIME NOT NULL,
            notified TINYINT NOT NULL DEFAULT 0,
            is_done TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL
        ){$eng}");

        // 2) جدول سجل المراقبة الذكية والتنبيهات
        $tLogs = plugin_table(AIC_SLUG, 'logs');
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$tLogs} (
            id {$pk},
            kind VARCHAR(30) NOT NULL,
            severity VARCHAR(15) NOT NULL DEFAULT 'info',
            summary VARCHAR(255) NOT NULL,
            details TEXT NULL,
            created_at DATETIME NOT NULL
        ){$eng}");

        // 3) ذاكرة المحادثات مع المساعد لكل مستخدم
        $tChats = plugin_table(AIC_SLUG, 'chats');
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$tChats} (
            id {$pk},
            user_id INT NOT NULL,
            session_key VARCHAR(40) NOT NULL,
            role VARCHAR(15) NOT NULL,
            content TEXT NOT NULL,
            meta TEXT NULL,
            created_at DATETIME NOT NULL
        ){$eng}");

        // 4) التقارير التنفيذية اليومية المحفوظة
        $tReports = plugin_table(AIC_SLUG, 'reports');
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$tReports} (
            id {$pk},
            report_date DATE NOT NULL,
            title VARCHAR(200) NOT NULL,
            body TEXT NOT NULL,
            metrics TEXT NULL,
            created_at DATETIME NOT NULL
        ){$eng}");

        $idx = [
            "idx_aic_task_due"   => "{$tTasks} (is_done, notified, remind_at)",
            "idx_aic_chat_user"  => "{$tChats} (user_id, session_key, id)",
            "idx_aic_rep_date"   => "{$tReports} (report_date)",
        ];
        foreach ($idx as $name => $def) {
            try {
                $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE INDEX {$name} ON {$def}");
            } catch (Throwable $e) {
            }
        }
    },

    2 => function (PDO $pdo, bool $sqlite): void {
        $pk = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
        $eng = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 5) جدول أخبار النادي الأهلي السعودي المجلوبة من الصحافة السعودية والعالمية ووسائل الإعلام
        $tAhli = plugin_table(AIC_SLUG, 'ahli_news');
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$tAhli} (
            id {$pk},
            item_hash VARCHAR(64) NOT NULL,
            region VARCHAR(20) NOT NULL DEFAULT 'saudi',
            lang VARCHAR(10) NOT NULL DEFAULT 'ar',
            source_name VARCHAR(150) NOT NULL,
            title VARCHAR(350) NOT NULL,
            summary TEXT NULL,
            url VARCHAR(700) NOT NULL,
            image_url VARCHAR(700) NULL,
            published_at DATETIME NULL,
            fetched_at DATETIME NOT NULL,
            is_saved_draft TINYINT NOT NULL DEFAULT 0,
            news_id INT NULL
        ){$eng}");

        $idx = [
            "uniq_aic_ahli_hash" => [$tAhli . ' (item_hash)', true],
            "idx_aic_ahli_reg"   => [$tAhli . ' (region, published_at)', false],
            "idx_aic_ahli_fetch" => [$tAhli . ' (fetched_at)', false],
        ];
        foreach ($idx as $name => [$def, $unique]) {
            try {
                if ($unique) {
                    $pdo->exec($sqlite ? "CREATE UNIQUE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE UNIQUE INDEX {$name} ON {$def}");
                } else {
                    $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE INDEX {$name} ON {$def}");
                }
            } catch (Throwable $e) {
            }
        }
    },
]);

/* ============================================================
 *  تحميل الوحدات البرمجية للإضافة
 * ============================================================ */
require_once AIC_DIR . '/inc/engine.php';
require_once AIC_DIR . '/inc/ahli_news.php';
require_once AIC_DIR . '/inc/tools.php';
require_once AIC_DIR . '/inc/guard.php';
require_once AIC_DIR . '/inc/scheduler.php';
require_once AIC_DIR . '/inc/editor.php';
require_once AIC_DIR . '/inc/ui.php';

/* ============================================================
 *  تحميل ملفات التنسيق والسكربت في لوحات التحكم فقط
 * ============================================================ */
enqueue_style('ai-copilot', plugin_asset_url(AIC_SLUG, 'copilot.css'), 'panel');
enqueue_script('ai-copilot', plugin_asset_url(AIC_SLUG, 'copilot.js'), 'panel');
enqueue_script('ai-copilot-editor', plugin_asset_url(AIC_SLUG, 'editor-ai.js'), 'panel');
enqueue_script('ai-copilot-ahli', plugin_asset_url(AIC_SLUG, 'ahli-radar.js'), 'panel');