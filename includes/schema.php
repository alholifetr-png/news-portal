<?php
declare(strict_types=1);

/**
 * مخطط قاعدة البيانات الكامل (أحدث إصدار). يُستخدم في التثبيت الجديد فقط؛
 * أما الترقية فتتولاها migrations في includes/upgrade.php.
 * مُولَّد آلياً — عدّل upgrade.php وهذا الملف معاً عند إضافة جداول.
 */
const SCHEMA_VERSION = 6;

function schema_statements(string $driver): array
{
    $sqlite = $driver === 'sqlite';
    $st = [];
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `activity_log` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `user_id` INTEGER DEFAULT NULL, `action` TEXT NOT NULL, `entity` TEXT DEFAULT NULL, `entity_id` INTEGER DEFAULT NULL, `details` TEXT DEFAULT NULL, `ip` TEXT DEFAULT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `activity_log` (`id` int(11) NOT NULL AUTO_INCREMENT, `user_id` int(11) DEFAULT NULL, `action` varchar(60) NOT NULL, `entity` varchar(40) DEFAULT NULL, `entity_id` int(11) DEFAULT NULL, `details` varchar(500) DEFAULT NULL, `ip` varchar(45) DEFAULT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_activity_created` ON `activity_log` (`created_at`)'
        : 'CREATE INDEX `idx_activity_created` ON `activity_log` (`created_at`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_activity_user` ON `activity_log` (`user_id`)'
        : 'CREATE INDEX `idx_activity_user` ON `activity_log` (`user_id`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `albums` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT NOT NULL, `slug` TEXT NOT NULL, `description` TEXT DEFAULT NULL, `cover_media_id` INTEGER DEFAULT NULL, `sort_order` INTEGER NOT NULL DEFAULT 0, `created_by` INTEGER DEFAULT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `albums` (`id` int(11) NOT NULL AUTO_INCREMENT, `name` varchar(160) NOT NULL, `slug` varchar(190) NOT NULL, `description` varchar(500) DEFAULT NULL, `cover_media_id` int(11) DEFAULT NULL, `sort_order` int(11) NOT NULL DEFAULT 0, `created_by` int(11) DEFAULT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `categories` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT NOT NULL, `slug` TEXT NOT NULL, `description` TEXT DEFAULT NULL, `color` TEXT NOT NULL DEFAULT \'#0c7048\', `sort_order` INTEGER NOT NULL DEFAULT 0, `is_active` INTEGER NOT NULL DEFAULT 1, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `categories` (`id` int(11) NOT NULL AUTO_INCREMENT, `name` varchar(120) NOT NULL, `slug` varchar(160) NOT NULL, `description` varchar(255) DEFAULT NULL, `color` varchar(9) NOT NULL DEFAULT \'#0c7048\', `sort_order` int(11) NOT NULL DEFAULT 0, `is_active` int(11) NOT NULL DEFAULT 1, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_categories_sort` ON `categories` (`sort_order`)'
        : 'CREATE INDEX `idx_categories_sort` ON `categories` (`sort_order`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_cat_active_sort` ON `categories` (`is_active`,`sort_order`)'
        : 'CREATE INDEX `idx_cat_active_sort` ON `categories` (`is_active`,`sort_order`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `daily_stats` (`stat_date` TEXT NOT NULL, `views` INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (`stat_date`))'
        : 'CREATE TABLE IF NOT EXISTS `daily_stats` (`stat_date` date NOT NULL, `views` int(11) NOT NULL DEFAULT 0, PRIMARY KEY (`stat_date`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `login_attempts` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `ip` TEXT NOT NULL, `username` TEXT NOT NULL DEFAULT \'\', `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `login_attempts` (`id` int(11) NOT NULL AUTO_INCREMENT, `ip` varchar(45) NOT NULL, `username` varchar(60) NOT NULL DEFAULT \'\', `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_login_attempts_ip` ON `login_attempts` (`ip`,`created_at`)'
        : 'CREATE INDEX `idx_login_attempts_ip` ON `login_attempts` (`ip`,`created_at`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `login_codes` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `user_id` INTEGER NOT NULL, `code_hash` TEXT NOT NULL, `attempts` INTEGER NOT NULL DEFAULT 0, `expires_at` TEXT NOT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `login_codes` (`id` int(11) NOT NULL AUTO_INCREMENT, `user_id` int(11) NOT NULL, `code_hash` varchar(64) NOT NULL, `attempts` int(11) NOT NULL DEFAULT 0, `expires_at` datetime NOT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_lc_user` ON `login_codes` (`user_id`)'
        : 'CREATE INDEX `idx_lc_user` ON `login_codes` (`user_id`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `match_votes` (`match_id` TEXT NOT NULL, `home_votes` INTEGER NOT NULL DEFAULT 0, `draw_votes` INTEGER NOT NULL DEFAULT 0, `away_votes` INTEGER NOT NULL DEFAULT 0, `updated_at` TEXT NOT NULL, PRIMARY KEY (`match_id`))'
        : 'CREATE TABLE IF NOT EXISTS `match_votes` (`match_id` varchar(64) NOT NULL, `home_votes` int(11) NOT NULL DEFAULT 0, `draw_votes` int(11) NOT NULL DEFAULT 0, `away_votes` int(11) NOT NULL DEFAULT 0, `updated_at` datetime NOT NULL, PRIMARY KEY (`match_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `media` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `title` TEXT NOT NULL DEFAULT \'\', `alt` TEXT DEFAULT NULL, `caption` TEXT DEFAULT NULL, `path` TEXT NOT NULL, `thumb_path` TEXT NOT NULL, `width` INTEGER NOT NULL DEFAULT 0, `height` INTEGER NOT NULL DEFAULT 0, `size` INTEGER NOT NULL DEFAULT 0, `mime` TEXT NOT NULL, `album_id` INTEGER DEFAULT NULL, `uploaded_by` INTEGER DEFAULT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `media` (`id` int(11) NOT NULL AUTO_INCREMENT, `title` varchar(190) NOT NULL DEFAULT \'\', `alt` varchar(255) DEFAULT NULL, `caption` varchar(500) DEFAULT NULL, `path` varchar(255) NOT NULL, `thumb_path` varchar(255) NOT NULL, `width` int(11) NOT NULL DEFAULT 0, `height` int(11) NOT NULL DEFAULT 0, `size` int(11) NOT NULL DEFAULT 0, `mime` varchar(60) NOT NULL, `album_id` int(11) DEFAULT NULL, `uploaded_by` int(11) DEFAULT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_media_album` ON `media` (`album_id`)'
        : 'CREATE INDEX `idx_media_album` ON `media` (`album_id`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_media_created` ON `media` (`created_at`)'
        : 'CREATE INDEX `idx_media_created` ON `media` (`created_at`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `news` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `title` TEXT NOT NULL, `slug` TEXT NOT NULL DEFAULT \'\', `summary` TEXT DEFAULT NULL, `body` TEXT DEFAULT NULL, `category_id` INTEGER DEFAULT NULL, `cover_id` INTEGER DEFAULT NULL, `video_id` INTEGER DEFAULT NULL, `author_id` INTEGER NOT NULL, `source` TEXT DEFAULT NULL, `status` TEXT NOT NULL DEFAULT \'draft\', `is_featured` INTEGER NOT NULL DEFAULT 0, `is_breaking` INTEGER NOT NULL DEFAULT 0, `views` INTEGER NOT NULL DEFAULT 0, `reject_note` TEXT DEFAULT NULL, `published_at` TEXT DEFAULT NULL, `created_at` TEXT NOT NULL, `updated_at` TEXT NOT NULL, `album_id` INTEGER DEFAULT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `news` (`id` int(11) NOT NULL AUTO_INCREMENT, `title` varchar(255) NOT NULL, `slug` varchar(255) NOT NULL DEFAULT \'\', `summary` text DEFAULT NULL, `body` mediumtext DEFAULT NULL, `category_id` int(11) DEFAULT NULL, `cover_id` int(11) DEFAULT NULL, `video_id` int(11) DEFAULT NULL, `author_id` int(11) NOT NULL, `source` varchar(190) DEFAULT NULL, `status` varchar(12) NOT NULL DEFAULT \'draft\', `is_featured` int(11) NOT NULL DEFAULT 0, `is_breaking` int(11) NOT NULL DEFAULT 0, `views` int(11) NOT NULL DEFAULT 0, `reject_note` text DEFAULT NULL, `published_at` datetime DEFAULT NULL, `created_at` datetime NOT NULL, `updated_at` datetime NOT NULL, `album_id` int(11) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_status` ON `news` (`status`,`published_at`)'
        : 'CREATE INDEX `idx_news_status` ON `news` (`status`,`published_at`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_category` ON `news` (`category_id`)'
        : 'CREATE INDEX `idx_news_category` ON `news` (`category_id`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_author` ON `news` (`author_id`)'
        : 'CREATE INDEX `idx_news_author` ON `news` (`author_id`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_views` ON `news` (`views`)'
        : 'CREATE INDEX `idx_news_views` ON `news` (`views`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_album` ON `news` (`album_id`)'
        : 'CREATE INDEX `idx_news_album` ON `news` (`album_id`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_feat` ON `news` (`status`,`is_featured`,`published_at`)'
        : 'CREATE INDEX `idx_news_feat` ON `news` (`status`,`is_featured`,`published_at`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_break` ON `news` (`status`,`is_breaking`,`published_at`)'
        : 'CREATE INDEX `idx_news_break` ON `news` (`status`,`is_breaking`,`published_at`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_cat_pub` ON `news` (`status`,`category_id`,`published_at`)'
        : 'CREATE INDEX `idx_news_cat_pub` ON `news` (`status`,`category_id`,`published_at`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_news_status_views` ON `news` (`status`,`views`,`published_at`)'
        : 'CREATE INDEX `idx_news_status_views` ON `news` (`status`,`views`,`published_at`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `news_revisions` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `news_id` INTEGER NOT NULL, `user_id` INTEGER DEFAULT NULL, `title` TEXT NOT NULL, `summary` TEXT DEFAULT NULL, `body` TEXT NOT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `news_revisions` (`id` int(11) NOT NULL AUTO_INCREMENT, `news_id` int(11) NOT NULL, `user_id` int(11) DEFAULT NULL, `title` varchar(255) NOT NULL, `summary` text DEFAULT NULL, `body` mediumtext NOT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_rev_news` ON `news_revisions` (`news_id`)'
        : 'CREATE INDEX `idx_rev_news` ON `news_revisions` (`news_id`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `news_tags` (`news_id` INTEGER NOT NULL, `tag_id` INTEGER NOT NULL, PRIMARY KEY (`news_id`,`tag_id`))'
        : 'CREATE TABLE IF NOT EXISTS `news_tags` (`news_id` int(11) NOT NULL, `tag_id` int(11) NOT NULL, PRIMARY KEY (`news_id`,`tag_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_nt_tag` ON `news_tags` (`tag_id`)'
        : 'CREATE INDEX `idx_nt_tag` ON `news_tags` (`tag_id`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `password_resets` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `user_id` INTEGER NOT NULL, `token_hash` TEXT NOT NULL, `expires_at` TEXT NOT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `password_resets` (`id` int(11) NOT NULL AUTO_INCREMENT, `user_id` int(11) NOT NULL, `token_hash` varchar(64) NOT NULL, `expires_at` datetime NOT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_pr_tok` ON `password_resets` (`token_hash`)'
        : 'CREATE INDEX `idx_pr_tok` ON `password_resets` (`token_hash`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `settings` (`skey` TEXT NOT NULL, `svalue` TEXT DEFAULT NULL, PRIMARY KEY (`skey`))'
        : 'CREATE TABLE IF NOT EXISTS `settings` (`skey` varchar(100) NOT NULL, `svalue` text DEFAULT NULL, PRIMARY KEY (`skey`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `tags` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT NOT NULL, `slug` TEXT NOT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `tags` (`id` int(11) NOT NULL AUTO_INCREMENT, `name` varchar(80) NOT NULL, `slug` varchar(90) NOT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE UNIQUE INDEX IF NOT EXISTS `slug` ON `tags` (`slug`)'
        : 'CREATE UNIQUE INDEX `slug` ON `tags` (`slug`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `users` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT NOT NULL, `username` TEXT NOT NULL, `email` TEXT NOT NULL, `password_hash` TEXT NOT NULL, `role` TEXT NOT NULL DEFAULT \'reporter\', `is_active` INTEGER NOT NULL DEFAULT 1, `last_login_at` TEXT DEFAULT NULL, `created_at` TEXT NOT NULL, `job_title` TEXT DEFAULT NULL, `bio` TEXT DEFAULT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `users` (`id` int(11) NOT NULL AUTO_INCREMENT, `name` varchar(120) NOT NULL, `username` varchar(60) NOT NULL, `email` varchar(190) NOT NULL, `password_hash` varchar(255) NOT NULL, `role` varchar(20) NOT NULL DEFAULT \'reporter\', `is_active` int(11) NOT NULL DEFAULT 1, `last_login_at` datetime DEFAULT NULL, `created_at` datetime NOT NULL, `job_title` varchar(120) DEFAULT NULL, `bio` text DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE UNIQUE INDEX IF NOT EXISTS `uq_users_username` ON `users` (`username`)'
        : 'CREATE UNIQUE INDEX `uq_users_username` ON `users` (`username`)';
    $st[] = $sqlite
        ? 'CREATE UNIQUE INDEX IF NOT EXISTS `uq_users_email` ON `users` (`email`)'
        : 'CREATE UNIQUE INDEX `uq_users_email` ON `users` (`email`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `videos` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `title` TEXT NOT NULL, `description` TEXT DEFAULT NULL, `source` TEXT NOT NULL DEFAULT \'youtube\', `file_path` TEXT DEFAULT NULL, `external_id` TEXT DEFAULT NULL, `thumb_path` TEXT DEFAULT NULL, `duration` TEXT DEFAULT NULL, `status` TEXT NOT NULL DEFAULT \'draft\', `is_featured` INTEGER NOT NULL DEFAULT 0, `views` INTEGER NOT NULL DEFAULT 0, `created_by` INTEGER DEFAULT NULL, `created_at` TEXT NOT NULL, `published_at` TEXT DEFAULT NULL, `album_id` INTEGER DEFAULT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `videos` (`id` int(11) NOT NULL AUTO_INCREMENT, `title` varchar(190) NOT NULL, `description` text DEFAULT NULL, `source` varchar(20) NOT NULL DEFAULT \'youtube\', `file_path` varchar(255) DEFAULT NULL, `external_id` varchar(64) DEFAULT NULL, `thumb_path` varchar(255) DEFAULT NULL, `duration` varchar(12) DEFAULT NULL, `status` varchar(12) NOT NULL DEFAULT \'draft\', `is_featured` int(11) NOT NULL DEFAULT 0, `views` int(11) NOT NULL DEFAULT 0, `created_by` int(11) DEFAULT NULL, `created_at` datetime NOT NULL, `published_at` datetime DEFAULT NULL, `album_id` int(11) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_videos_status` ON `videos` (`status`,`published_at`)'
        : 'CREATE INDEX `idx_videos_status` ON `videos` (`status`,`published_at`)';
    $st[] = $sqlite
        ? 'CREATE INDEX IF NOT EXISTS `idx_vid_album` ON `videos` (`album_id`)'
        : 'CREATE INDEX `idx_vid_album` ON `videos` (`album_id`)';
    $st[] = $sqlite
        ? 'CREATE TABLE IF NOT EXISTS `video_albums` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT NOT NULL, `slug` TEXT NOT NULL, `description` TEXT DEFAULT NULL, `cover_thumb` TEXT DEFAULT NULL, `sort_order` INTEGER NOT NULL DEFAULT 0, `created_by` INTEGER DEFAULT NULL, `created_at` TEXT NOT NULL)'
        : 'CREATE TABLE IF NOT EXISTS `video_albums` (`id` int(11) NOT NULL AUTO_INCREMENT, `name` varchar(160) NOT NULL, `slug` varchar(180) NOT NULL, `description` text DEFAULT NULL, `cover_thumb` varchar(255) DEFAULT NULL, `sort_order` int(11) NOT NULL DEFAULT 0, `created_by` int(11) DEFAULT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    if (!$sqlite) {
        $st[] = 'CREATE FULLTEXT INDEX `ft_news_search` ON `news` (`title`,`summary`,`body`)';
    }
    return $st;
}
