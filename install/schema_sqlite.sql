-- ==============================================================
-- News Portal | نيوز بورتال
-- --------------------------------------------------------------
-- File        : install/schema_sqlite.sql
-- Description : هيكل قاعدة بيانات SQLite
-- Version     : 2.7.1 (Hooks API 1)
-- Author      : خضر الحليفي — https://alrase.site
-- Copyright   : © alrase.site — جميع الحقوق محفوظة
-- ==============================================================
-- News Portal — SQLite schema (schema_version 19) — بنية فقط بدون بيانات
CREATE TABLE activity_log (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT NULL, action VARCHAR(60) NOT NULL, entity VARCHAR(40) NULL, entity_id INT NULL, details VARCHAR(500) NULL, ip VARCHAR(45) NULL, created_at DATETIME NOT NULL);
CREATE INDEX idx_activity_created ON activity_log (created_at);
CREATE INDEX idx_activity_user ON activity_log (user_id);
CREATE TABLE albums (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(160) NOT NULL, slug VARCHAR(190) NOT NULL, description VARCHAR(500) NULL, cover_media_id INT NULL, sort_order INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL);
CREATE TABLE categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(120) NOT NULL, slug VARCHAR(160) NOT NULL, description VARCHAR(255) NULL, color VARCHAR(9) NOT NULL DEFAULT '#0c7048', sort_order INT NOT NULL DEFAULT 0, is_active INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, link_url VARCHAR(500) NULL);
CREATE INDEX idx_categories_sort ON categories (sort_order);
CREATE INDEX idx_cat_active_sort ON categories (is_active, sort_order);
CREATE TABLE comments (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_type VARCHAR(10) NOT NULL, entity_id INT NOT NULL, parent_id INT NULL, reply_to INT NULL, user_id INT NOT NULL, body TEXT NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', ip VARCHAR(45) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, moderated_by INT NULL, moderated_at DATETIME NULL);
CREATE INDEX idx_cmt_entity ON comments (entity_type, entity_id, status, created_at);
CREATE INDEX idx_cmt_parent ON comments (parent_id);
CREATE INDEX idx_cmt_user ON comments (user_id, created_at);
CREATE INDEX idx_cmt_status ON comments (status, created_at);
CREATE TABLE email_verifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL);
CREATE INDEX idx_ev_tok ON email_verifications (token_hash);
CREATE INDEX idx_ev_user ON email_verifications (user_id);
CREATE TABLE daily_stats (stat_date DATE PRIMARY KEY, views INT NOT NULL DEFAULT 0);
CREATE TABLE login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, ip VARCHAR(45) NOT NULL, username VARCHAR(60) NOT NULL DEFAULT '', created_at DATETIME NOT NULL);
CREATE INDEX idx_login_attempts_ip ON login_attempts (ip, created_at);
CREATE INDEX idx_la_ip_user ON login_attempts (ip, username, created_at);
CREATE TABLE login_codes (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT NOT NULL, code_hash VARCHAR(64) NOT NULL, attempts INT NOT NULL DEFAULT 0, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL);
CREATE INDEX idx_lc_user ON login_codes (user_id);
CREATE TABLE media (id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(190) NOT NULL DEFAULT '', alt VARCHAR(255) NULL, caption VARCHAR(500) NULL, path VARCHAR(255) NOT NULL, thumb_path VARCHAR(255) NOT NULL, width INT NOT NULL DEFAULT 0, height INT NOT NULL DEFAULT 0, size INT NOT NULL DEFAULT 0, mime VARCHAR(60) NOT NULL, album_id INT NULL, uploaded_by INT NULL, is_cover TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL);
CREATE INDEX idx_media_album ON media (album_id);
CREATE INDEX idx_media_created ON media (created_at);
CREATE TABLE news (id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL DEFAULT '', summary TEXT NULL, body TEXT NULL, category_id INT NULL, cover_id INT NULL, video_id INT NULL, author_id INT NOT NULL, source VARCHAR(190) NULL, status VARCHAR(12) NOT NULL DEFAULT 'draft', is_featured INT NOT NULL DEFAULT 0, is_breaking INT NOT NULL DEFAULT 0, views INT NOT NULL DEFAULT 0, reject_note TEXT NULL, published_at DATETIME NULL, scheduled_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, album_id INT NULL);
CREATE INDEX idx_news_status ON news (status, published_at);
CREATE INDEX idx_news_category ON news (category_id);
CREATE INDEX idx_news_author ON news (author_id);
CREATE INDEX idx_news_views ON news (views);
CREATE INDEX idx_news_album ON news (album_id);
CREATE INDEX idx_news_feat ON news (status, is_featured, published_at);
CREATE INDEX idx_news_break ON news (status, is_breaking, published_at);
CREATE INDEX idx_news_cat_pub ON news (status, category_id, published_at);
CREATE INDEX idx_news_status_views ON news (status, views, published_at);
CREATE TABLE news_revisions (id INTEGER PRIMARY KEY AUTOINCREMENT, news_id INT NOT NULL, user_id INT NULL, title VARCHAR(255) NOT NULL, summary TEXT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL);
CREATE INDEX idx_rev_news ON news_revisions (news_id);
CREATE TABLE news_tags (news_id INT NOT NULL, tag_id INT NOT NULL, PRIMARY KEY (news_id, tag_id));
CREATE INDEX idx_nt_tag ON news_tags (tag_id);
CREATE TABLE password_resets (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL);
CREATE INDEX idx_pr_tok ON password_resets (token_hash);
CREATE INDEX idx_pr_user ON password_resets (user_id);
CREATE TABLE settings (skey VARCHAR(100) PRIMARY KEY, svalue TEXT NULL);
CREATE TABLE tags (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(80) NOT NULL, slug VARCHAR(90) NOT NULL UNIQUE, created_at DATETIME NOT NULL);
CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(120) NOT NULL, username VARCHAR(60) NOT NULL, email VARCHAR(190) NOT NULL, password_hash VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'reporter', is_active INT NOT NULL DEFAULT 1, last_login_at DATETIME NULL, created_at DATETIME NOT NULL, job_title VARCHAR(120) NULL, bio TEXT NULL, email_verified_at DATETIME NULL, google_id VARCHAR(64) NULL, avatar_path VARCHAR(255) NULL, totp_secret VARCHAR(255) NULL, totp_enabled INT NOT NULL DEFAULT 0);
CREATE INDEX idx_users_google ON users (google_id);
CREATE UNIQUE INDEX uq_users_username ON users (username);
CREATE UNIQUE INDEX uq_users_email ON users (email);
CREATE TABLE videos (id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(190) NOT NULL, description TEXT NULL, source VARCHAR(20) NOT NULL DEFAULT 'youtube', file_path VARCHAR(255) NULL, external_id VARCHAR(64) NULL, thumb_path VARCHAR(255) NULL, duration VARCHAR(12) NULL, status VARCHAR(12) NOT NULL DEFAULT 'draft', is_featured INT NOT NULL DEFAULT 0, views INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL, published_at DATETIME NULL, album_id INT NULL);
CREATE INDEX idx_videos_status ON videos (status, published_at);
CREATE INDEX idx_vid_album ON videos (album_id);
CREATE TABLE video_albums (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(160) NOT NULL, slug VARCHAR(180) NOT NULL, description TEXT NULL, cover_thumb VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL);

CREATE TABLE subscribers (id INTEGER PRIMARY KEY AUTOINCREMENT, email VARCHAR(190) NOT NULL UNIQUE, token VARCHAR(40) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', ip VARCHAR(45) NULL, last_campaign INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, confirmed_at DATETIME NULL);
CREATE INDEX idx_sub_token ON subscribers (token);
CREATE TABLE news_views_daily (stat_date DATE NOT NULL, news_id INT NOT NULL, views INT NOT NULL DEFAULT 0, PRIMARY KEY (stat_date, news_id));


CREATE TABLE IF NOT EXISTS panel_notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INT NULL,
  role_target VARCHAR(20) NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(200) NOT NULL,
  body VARCHAR(500) NULL,
  link VARCHAR(300) NULL,
  entity VARCHAR(40) NULL,
  entity_id INT NULL,
  is_read TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_notif_user ON panel_notifications (user_id, is_read, created_at);

CREATE TABLE audio_albums (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(160) NOT NULL, slug VARCHAR(180) NOT NULL, description TEXT NULL, cover_thumb VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL);
CREATE TABLE audios (id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(190) NOT NULL, description TEXT NULL, source VARCHAR(20) NOT NULL DEFAULT 'file', file_path VARCHAR(255) NULL, external_url VARCHAR(500) NULL, thumb_path VARCHAR(255) NULL, duration VARCHAR(12) NULL, status VARCHAR(12) NOT NULL DEFAULT 'draft', is_featured INT NOT NULL DEFAULT 0, views INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL, published_at DATETIME NULL, album_id INT NULL);
CREATE INDEX idx_audios_status ON audios (status, published_at);
CREATE INDEX idx_audios_album ON audios (album_id);
ALTER TABLE news ADD COLUMN audio_id INT NULL;
ALTER TABLE news ADD COLUMN audio_album_id INT NULL;

CREATE TABLE pages (id INTEGER PRIMARY KEY AUTOINCREMENT, slug varchar(120) NOT NULL UNIQUE, title varchar(200) NOT NULL, body text NOT NULL, created_at datetime NOT NULL);
CREATE TABLE contact_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, name varchar(100) NOT NULL, email varchar(190) NOT NULL, subject varchar(200) NOT NULL, message text NOT NULL, created_at datetime NOT NULL);
