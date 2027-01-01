-- ==============================================================
-- News Portal | نيوز بورتال
-- --------------------------------------------------------------
-- File        : database/schema.sql
-- Description : هيكل قاعدة بيانات MySQL/MariaDB
-- Version     : 2.7.2 (Hooks API 1)
-- Author      : خضر الحليفي — https://alrase.site
-- Copyright   : © alrase.site — جميع الحقوق محفوظة
-- ==============================================================
-- News Portal — database schema (structure only, schema_version 19)
-- لا يحتوي على أي بيانات. التنصيب عبر install/ يضيف التصنيفات الافتراضية والإعدادات والمدير الأول.

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- --------------------------------------------------------

--
-- بنية الجدول `activity_log`
--

CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `entity` varchar(40) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `details` varchar(500) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `albums`
--

CREATE TABLE `albums` (
  `id` int(11) NOT NULL,
  `name` varchar(160) NOT NULL,
  `slug` varchar(190) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `cover_media_id` int(11) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `name` varchar(120) NOT NULL,
  `slug` varchar(160) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `color` varchar(9) NOT NULL DEFAULT '#0c7048',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `link_url` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `comments`
--

CREATE TABLE `comments` (
  `id` int(11) NOT NULL,
  `entity_type` varchar(10) NOT NULL,
  `entity_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `reply_to` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `body` text NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `moderated_by` int(11) DEFAULT NULL,
  `moderated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `daily_stats`
--

CREATE TABLE `daily_stats` (
  `stat_date` date NOT NULL,
  `views` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `email_verifications`
--

CREATE TABLE `email_verifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token_hash` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `username` varchar(60) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `login_codes`
--

CREATE TABLE `login_codes` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `code_hash` varchar(64) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

-- --------------------------------------------------------

--
-- بنية الجدول `media`
--

CREATE TABLE `media` (
  `id` int(11) NOT NULL,
  `title` varchar(190) NOT NULL DEFAULT '',
  `alt` varchar(255) DEFAULT NULL,
  `caption` varchar(500) DEFAULT NULL,
  `path` varchar(255) NOT NULL,
  `thumb_path` varchar(255) NOT NULL,
  `width` int(11) NOT NULL DEFAULT 0,
  `height` int(11) NOT NULL DEFAULT 0,
  `size` int(11) NOT NULL DEFAULT 0,
  `mime` varchar(60) NOT NULL,
  `album_id` int(11) DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `is_cover` tinyint(4) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `news`
--

CREATE TABLE `news` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL DEFAULT '',
  `summary` text DEFAULT NULL,
  `body` mediumtext DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `cover_id` int(11) DEFAULT NULL,
  `video_id` int(11) DEFAULT NULL,
  `author_id` int(11) NOT NULL,
  `source` varchar(190) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'draft',
  `is_featured` int(11) NOT NULL DEFAULT 0,
  `is_breaking` int(11) NOT NULL DEFAULT 0,
  `views` int(11) NOT NULL DEFAULT 0,
  `reject_note` text DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `album_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `news_revisions`
--

CREATE TABLE `news_revisions` (
  `id` int(11) NOT NULL,
  `news_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `summary` text DEFAULT NULL,
  `body` mediumtext NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `news_tags`
--

CREATE TABLE `news_tags` (
  `news_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token_hash` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `settings`
--

CREATE TABLE `settings` (
  `skey` varchar(100) NOT NULL,
  `svalue` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `tags`
--

CREATE TABLE `tags` (
  `id` int(11) NOT NULL,
  `name` varchar(80) NOT NULL,
  `slug` varchar(90) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(120) NOT NULL,
  `username` varchar(60) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'reporter',
  `is_active` int(11) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `job_title` varchar(120) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `email_verified_at` datetime DEFAULT NULL,
  `google_id` varchar(64) DEFAULT NULL,
  `avatar_path` varchar(255) DEFAULT NULL,
  `totp_secret` varchar(255) DEFAULT NULL,
  `totp_enabled` tinyint(4) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `videos`
--

CREATE TABLE `videos` (
  `id` int(11) NOT NULL,
  `title` varchar(190) NOT NULL,
  `description` text DEFAULT NULL,
  `source` varchar(20) NOT NULL DEFAULT 'youtube',
  `file_path` varchar(255) DEFAULT NULL,
  `external_id` varchar(64) DEFAULT NULL,
  `thumb_path` varchar(255) DEFAULT NULL,
  `duration` varchar(12) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'draft',
  `is_featured` int(11) NOT NULL DEFAULT 0,
  `views` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `published_at` datetime DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `album_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------

--
-- بنية الجدول `video_albums`
--

CREATE TABLE `video_albums` (
  `id` int(11) NOT NULL,
  `name` varchar(160) NOT NULL,
  `slug` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `cover_thumb` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


--
-- Indexes for dumped tables
--

--
-- فهارس للجدول `activity_log`
--
ALTER TABLE `activity_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_activity_created` (`created_at`),
  ADD KEY `idx_activity_user` (`user_id`);

--
-- فهارس للجدول `albums`
--
ALTER TABLE `albums`
  ADD PRIMARY KEY (`id`);

--
-- فهارس للجدول `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_categories_sort` (`sort_order`),
  ADD KEY `idx_cat_active_sort` (`is_active`,`sort_order`);

--
-- فهارس للجدول `comments`
--
ALTER TABLE `comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cmt_entity` (`entity_type`,`entity_id`,`status`,`created_at`),
  ADD KEY `idx_cmt_parent` (`parent_id`),
  ADD KEY `idx_cmt_user` (`user_id`,`created_at`),
  ADD KEY `idx_cmt_status` (`status`,`created_at`);

--
-- فهارس للجدول `daily_stats`
--
ALTER TABLE `daily_stats`
  ADD PRIMARY KEY (`stat_date`);

--
-- فهارس للجدول `email_verifications`
--
ALTER TABLE `email_verifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ev_tok` (`token_hash`),
  ADD KEY `idx_ev_user` (`user_id`);

--
-- فهارس للجدول `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_login_attempts_ip` (`ip`,`created_at`),
  ADD KEY `idx_la_ip_user` (`ip`,`username`,`created_at`);

--
-- فهارس للجدول `login_codes`
--
ALTER TABLE `login_codes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lc_user` (`user_id`);

--
-- فهارس للجدول `media`
--
ALTER TABLE `media`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_media_album` (`album_id`),
  ADD KEY `idx_media_created` (`created_at`);

--
-- فهارس للجدول `news`
--
ALTER TABLE `news`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_news_status` (`status`,`published_at`),
  ADD KEY `idx_news_category` (`category_id`),
  ADD KEY `idx_news_author` (`author_id`),
  ADD KEY `idx_news_views` (`views`),
  ADD KEY `idx_news_album` (`album_id`),
  ADD KEY `idx_news_feat` (`status`,`is_featured`,`published_at`),
  ADD KEY `idx_news_break` (`status`,`is_breaking`,`published_at`),
  ADD KEY `idx_news_cat_pub` (`status`,`category_id`,`published_at`),
  ADD KEY `idx_news_status_views` (`status`,`views`,`published_at`);
ALTER TABLE `news` ADD FULLTEXT KEY `ft_news_search` (`title`,`summary`,`body`);

--
-- فهارس للجدول `news_revisions`
--
ALTER TABLE `news_revisions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rev_news` (`news_id`);

--
-- فهارس للجدول `news_tags`
--
ALTER TABLE `news_tags`
  ADD PRIMARY KEY (`news_id`,`tag_id`),
  ADD KEY `idx_nt_tag` (`tag_id`);

--
-- فهارس للجدول `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pr_tok` (`token_hash`),
  ADD KEY `idx_pr_user` (`user_id`);

--
-- فهارس للجدول `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`skey`);

--
-- فهارس للجدول `tags`
--
ALTER TABLE `tags`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- فهارس للجدول `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD KEY `idx_users_google` (`google_id`);

--
-- فهارس للجدول `videos`
--
ALTER TABLE `videos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_videos_status` (`status`,`published_at`),
  ADD KEY `idx_vid_album` (`album_id`);

--
-- فهارس للجدول `video_albums`
--
ALTER TABLE `video_albums`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_log`
--
ALTER TABLE `activity_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `albums`
--
ALTER TABLE `albums`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `comments`
--
ALTER TABLE `comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `email_verifications`
--
ALTER TABLE `email_verifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_codes`
--
ALTER TABLE `login_codes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `media`
--
ALTER TABLE `media`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `news`
--
ALTER TABLE `news`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `news_revisions`
--
ALTER TABLE `news_revisions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tags`
--
ALTER TABLE `tags`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `videos`
--
ALTER TABLE `videos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `video_albums`
--
ALTER TABLE `video_albums`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- بنية الجدول `subscribers` و `news_views_daily` (v1.7.1)
--

CREATE TABLE `subscribers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `token` varchar(40) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `ip` varchar(45) DEFAULT NULL,
  `last_campaign` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_sub_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `news_views_daily` (
  `stat_date` date NOT NULL,
  `news_id` int(11) NOT NULL,
  `views` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`stat_date`,`news_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;


-- --------------------------------------------------------
-- إشعارات اللوحة (v1.8.7 / schema 14)
CREATE TABLE IF NOT EXISTS `panel_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `role_target` varchar(20) DEFAULT NULL,
  `type` varchar(40) NOT NULL,
  `title` varchar(200) NOT NULL,
  `body` varchar(500) DEFAULT NULL,
  `link` varchar(300) DEFAULT NULL,
  `entity` varchar(40) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `is_read` tinyint(4) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user` (`user_id`,`is_read`,`created_at`),
  KEY `idx_notif_role` (`role_target`,`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- مكتبة الصوتيات (schema 16)
CREATE TABLE `audio_albums` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, `name` varchar(160) NOT NULL, `slug` varchar(180) NOT NULL, `description` text DEFAULT NULL, `cover_thumb` varchar(255) DEFAULT NULL, `sort_order` int(11) NOT NULL DEFAULT 0, `created_by` int(11) DEFAULT NULL, `created_at` datetime NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `audios` (`id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, `title` varchar(190) NOT NULL, `description` text DEFAULT NULL, `source` varchar(20) NOT NULL DEFAULT 'file', `file_path` varchar(255) DEFAULT NULL, `external_url` varchar(500) DEFAULT NULL, `thumb_path` varchar(255) DEFAULT NULL, `duration` varchar(12) DEFAULT NULL, `status` varchar(12) NOT NULL DEFAULT 'draft', `is_featured` int(11) NOT NULL DEFAULT 0, `views` int(11) NOT NULL DEFAULT 0, `created_by` int(11) DEFAULT NULL, `created_at` datetime NOT NULL, `published_at` datetime DEFAULT NULL, `album_id` int(11) DEFAULT NULL, KEY `idx_audios_status` (`status`,`published_at`), KEY `idx_audios_album` (`album_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE `news` ADD COLUMN `audio_id` int(11) DEFAULT NULL, ADD COLUMN `audio_album_id` int(11) DEFAULT NULL;

CREATE TABLE pages (id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, slug varchar(120) NOT NULL UNIQUE, title varchar(200) NOT NULL, body text NOT NULL, created_at datetime NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE contact_messages (id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, name varchar(100) NOT NULL, email varchar(190) NOT NULL, subject varchar(200) NOT NULL, message text NOT NULL, created_at datetime NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
