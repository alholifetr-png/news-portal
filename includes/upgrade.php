<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/upgrade.php
 *  Description : ترقية هيكل قاعدة البيانات تلقائياً
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

function schema_col_exists(string $table, string $col): bool
{
    if (db_driver() === 'sqlite') {
        foreach (db_all("PRAGMA table_info({$table})") as $r) {
            if (($r['name'] ?? '') === $col) {
                return true;
            }
        }
        return false;
    }
    return (int)db_val(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $col]
    ) > 0;
}

function maybe_upgrade_schema(): void
{
    if (defined('APP_INSTALLING') || !is_file(APP_ROOT . '/includes/config.php')) {
        return;
    }
    $ver = (int)setting('schema_version', '1');
    if ($ver >= 23) {
        return;
    }
    try {
        $pdo = db();
        $sqlite = db_driver() === 'sqlite';
        $pk = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
        $eng = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $longText = $sqlite ? 'TEXT' : 'MEDIUMTEXT';

        if ($ver < 2) {
            if (!schema_col_exists('users', 'job_title')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN job_title VARCHAR(120) NULL");
            }
            if (!schema_col_exists('users', 'bio')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN bio TEXT NULL");
            }
            if (!schema_col_exists('news', 'album_id')) {
                $pdo->exec("ALTER TABLE news ADD COLUMN album_id INT NULL");
            }

            $pdo->exec("CREATE TABLE IF NOT EXISTS tags (id {$pk}, name VARCHAR(80) NOT NULL, slug VARCHAR(90) NOT NULL UNIQUE, created_at DATETIME NOT NULL){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS news_tags (news_id INT NOT NULL, tag_id INT NOT NULL, PRIMARY KEY (news_id, tag_id)){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS news_revisions (id {$pk}, news_id INT NOT NULL, user_id INT NULL, title VARCHAR(255) NOT NULL, summary TEXT NULL, body {$longText} NOT NULL, created_at DATETIME NOT NULL){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS daily_stats (stat_date DATE PRIMARY KEY, views INT NOT NULL DEFAULT 0){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (id {$pk}, user_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL){$eng}");

            if ($sqlite) {
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_nt_tag ON news_tags (tag_id)");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rev_news ON news_revisions (news_id)");
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pr_tok ON password_resets (token_hash)");
            } else {
                try { $pdo->exec("CREATE INDEX idx_nt_tag ON news_tags (tag_id)"); } catch (Throwable $e) {}
                try { $pdo->exec("CREATE INDEX idx_rev_news ON news_revisions (news_id)"); } catch (Throwable $e) {}
                try { $pdo->exec("CREATE INDEX idx_pr_tok ON password_resets (token_hash)"); } catch (Throwable $e) {}
                $hasFt = (int)db_val("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'news' AND INDEX_NAME = 'ft_news_search'") > 0;
                if (!$hasFt) {
                    try {
                        $pdo->exec("ALTER TABLE news ADD FULLTEXT INDEX ft_news_search (title, summary, body)");
                        set_setting('has_fulltext', '1');
                    } catch (Throwable $e) {
                        set_setting('has_fulltext', '0');
                    }
                } else {
                    set_setting('has_fulltext', '1');
                }
            }
        }

        if ($ver < 3) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS login_codes (id {$pk}, user_id INT NOT NULL, code_hash VARCHAR(64) NOT NULL, attempts INT NOT NULL DEFAULT 0, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL){$eng}");
            if ($sqlite) {
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_lc_user ON login_codes (user_id)");
            } else {
                try { $pdo->exec("CREATE INDEX idx_lc_user ON login_codes (user_id)"); } catch (Throwable $e) {}
            }
        }

        if ($ver < 4) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS video_albums (id {$pk}, name VARCHAR(160) NOT NULL, slug VARCHAR(180) NOT NULL, description TEXT NULL, cover_thumb VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL){$eng}");
            if (!schema_col_exists('videos', 'album_id')) {
                $pdo->exec("ALTER TABLE videos ADD COLUMN album_id INT NULL");
            }
            if ($sqlite) {
                $pdo->exec("CREATE INDEX IF NOT EXISTS idx_vid_album ON videos (album_id)");
            } else {
                try { $pdo->exec("CREATE INDEX idx_vid_album ON videos (album_id)"); } catch (Throwable $e) {}
                try { $pdo->exec("ALTER TABLE videos MODIFY COLUMN source VARCHAR(20) NOT NULL DEFAULT 'youtube'"); } catch (Throwable $e) {}
            }
        }

        if ($ver < 5) {
            $indexes = [
                'idx_news_feat'         => 'news (status, is_featured, published_at)',
                'idx_news_break'        => 'news (status, is_breaking, published_at)',
                'idx_news_cat_pub'      => 'news (status, category_id, published_at)',
                'idx_news_status_views' => 'news (status, views, published_at)',
                'idx_cat_active_sort'   => 'categories (is_active, sort_order)',
            ];
            foreach ($indexes as $name => $def) {
                try {
                    $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE INDEX {$name} ON {$def}");
                } catch (Throwable $e) {
                }
            }
        }

        // (الخطوة 6 كانت لجدول تصويت قديم وأُلغيت)

        if ($ver < 7) {
            if (!schema_col_exists('categories', 'link_url')) {
                $pdo->exec("ALTER TABLE categories ADD COLUMN link_url VARCHAR(500) NULL");
            }
        }

        if ($ver < 8) {
            // فهارس لاستعلامات الحماية (قفل الدخول/استعادة كلمة المرور) + تنظيف الرموز المنتهية
            $idx8 = [
                'idx_pr_user'    => 'password_resets (user_id)',
                'idx_la_ip_user' => 'login_attempts (ip, username, created_at)',
            ];
            foreach ($idx8 as $name => $def) {
                try {
                    $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE INDEX {$name} ON {$def}");
                } catch (Throwable $e) {
                }
            }
            try {
                dbq('DELETE FROM password_resets WHERE expires_at < ?', [now()]);
                dbq('DELETE FROM login_codes WHERE expires_at < ?', [now()]);
                dbq('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
            } catch (Throwable $e) {
            }
        }

        if ($ver < 9) {
            // الأعضاء والتعليقات (v1.5.0): تأكيد البريد، جدول التعليقات، رموز التفعيل
            if (!schema_col_exists('users', 'email_verified_at')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL");
                // كل الحسابات الحالية (مدير/محرر/مراسل) تُعدّ مؤكَّدة البريد
                try {
                    dbq('UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL');
                } catch (Throwable $e) {
                }
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS comments (id {$pk}, entity_type VARCHAR(10) NOT NULL, entity_id INT NOT NULL, parent_id INT NULL, reply_to INT NULL, user_id INT NOT NULL, body TEXT NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', ip VARCHAR(45) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, moderated_by INT NULL, moderated_at DATETIME NULL){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS email_verifications (id {$pk}, user_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL){$eng}");
            $idx9 = [
                'idx_cmt_entity' => 'comments (entity_type, entity_id, status, created_at)',
                'idx_cmt_parent' => 'comments (parent_id)',
                'idx_cmt_user'   => 'comments (user_id, created_at)',
                'idx_cmt_status' => 'comments (status, created_at)',
                'idx_ev_tok'     => 'email_verifications (token_hash)',
                'idx_ev_user'    => 'email_verifications (user_id)',
            ];
            foreach ($idx9 as $name => $def) {
                try {
                    $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE INDEX {$name} ON {$def}");
                } catch (Throwable $e) {
                }
            }
        }

        if ($ver < 10) {
            // تسجيل الدخول بجوجل (v1.5.1)
            if (!schema_col_exists('users', 'google_id')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN google_id VARCHAR(64) NULL");
            }
            try {
                $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS idx_users_google ON users (google_id)" : "CREATE INDEX idx_users_google ON users (google_id)");
            } catch (Throwable $e) {
            }
        }

        if ($ver < 11) {
            // صور الغلاف لا تظهر في مكتبة الصور (v1.5.2)
            if (!schema_col_exists('media', 'is_cover')) {
                $pdo->exec("ALTER TABLE media ADD COLUMN is_cover TINYINT NOT NULL DEFAULT 0");
            }
        }

        if ($ver < 12) {
            // النشرة البريدية + مشاهدات كل خبر يومياً (v1.7.1)
            $pdo->exec("CREATE TABLE IF NOT EXISTS subscribers (id {$pk}, email VARCHAR(190) NOT NULL UNIQUE, token VARCHAR(40) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', ip VARCHAR(45) NULL, last_campaign INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, confirmed_at DATETIME NULL){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS news_views_daily (stat_date DATE NOT NULL, news_id INT NOT NULL, views INT NOT NULL DEFAULT 0, PRIMARY KEY (stat_date, news_id)){$eng}");
            try {
                $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS idx_sub_token ON subscribers (token)" : "CREATE INDEX idx_sub_token ON subscribers (token)");
            } catch (Throwable $e) {
            }
        }

        if ($ver < 13) {
            // صورة شخصية اختيارية لفريق التحرير
            if (!schema_col_exists('users', 'avatar_path')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL");
            }
        }

        if ($ver < 14) {
            // v1.8.7: فهارس أداء + جدول إشعارات اللوحة + جدولة النشر
            if (!schema_col_exists('news', 'scheduled_at')) {
                try {
                    $pdo->exec("ALTER TABLE news ADD COLUMN scheduled_at DATETIME NULL");
                } catch (Throwable $e) {
                }
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS panel_notifications (
                id {$pk},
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
            ){$eng}");
            $indexes = [
                'idx_news_status_pub' => 'news (status, published_at)',
                'idx_news_cat_status' => 'news (category_id, status, published_at)',
                'idx_news_scheduled'  => 'news (scheduled_at)',
                'idx_comments_entity' => 'comments (entity_type, entity_id, status)',
                'idx_comments_status' => 'comments (status, created_at)',
                'idx_activity_created'=> 'activity_log (created_at)',
                'idx_notif_user'      => 'panel_notifications (user_id, is_read, created_at)',
                'idx_notif_role'      => 'panel_notifications (role_target, is_read)',
            ];
            foreach ($indexes as $name => $def) {
                try {
                    $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE INDEX {$name} ON {$def}");
                } catch (Throwable $e) {
                }
            }
        }

        if ($ver < 15) {
            // v1.8.8: TOTP للمصادقة الثنائية
            if (!schema_col_exists('users', 'totp_secret')) {
                try { $pdo->exec("ALTER TABLE users ADD COLUMN totp_secret VARCHAR(64) NULL"); } catch (Throwable $e) {}
            }
            if (!schema_col_exists('users', 'totp_enabled')) {
                try { $pdo->exec("ALTER TABLE users ADD COLUMN totp_enabled TINYINT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
            }
        }

        if ($ver < 16) {
            // v2.1.0: مكتبة الصوتيات وألبوماتها
            $pdo->exec("CREATE TABLE IF NOT EXISTS audio_albums (id {$pk}, name VARCHAR(160) NOT NULL, slug VARCHAR(180) NOT NULL, description TEXT NULL, cover_thumb VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS audios (id {$pk}, title VARCHAR(190) NOT NULL, description TEXT NULL, source VARCHAR(20) NOT NULL DEFAULT 'file', file_path VARCHAR(255) NULL, external_url VARCHAR(500) NULL, thumb_path VARCHAR(255) NULL, duration VARCHAR(12) NULL, status VARCHAR(12) NOT NULL DEFAULT 'draft', is_featured INT NOT NULL DEFAULT 0, views INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL, published_at DATETIME NULL, album_id INT NULL){$eng}");
            foreach (['audio_id', 'audio_album_id'] as $col) {
                if (!schema_col_exists('news', $col)) {
                    $pdo->exec("ALTER TABLE news ADD COLUMN {$col} INT NULL");
                }
            }
            foreach (['idx_audios_status' => 'audios (status, published_at)', 'idx_audios_album' => 'audios (album_id)'] as $name => $def) {
                try {
                    $pdo->exec($sqlite ? "CREATE INDEX IF NOT EXISTS {$name} ON {$def}" : "CREATE INDEX {$name} ON {$def}");
                } catch (Throwable $e) {
                }
            }
        }

        if ($ver < 17) {
            // v2.1.1+: دعم روابط الفيديو المباشرة على سيرفر داخل مكتبة الفيديو
            if (!schema_col_exists('videos', 'external_url')) {
                try {
                    $pdo->exec("ALTER TABLE videos ADD COLUMN external_url VARCHAR(500) NULL");
                } catch (Throwable $e) {
                }
            }
        }

        if ($ver < 18) {
            // v2.2.0: توسيع عمود سر TOTP ليتسع للقيمة المشفرة (SQLite لا يقيّد الطول)
            if (!$sqlite) {
                $pdo->exec('ALTER TABLE users MODIFY totp_secret VARCHAR(255) NULL');
            }
        }

        if ($ver < 19) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS pages (id {$pk}, slug VARCHAR(120) NOT NULL UNIQUE, title VARCHAR(200) NOT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL){$eng}");
            $pdo->exec("CREATE TABLE IF NOT EXISTS contact_messages (id {$pk}, name VARCHAR(100) NOT NULL, email VARCHAR(190) NOT NULL, subject VARCHAR(200) NOT NULL, message TEXT NOT NULL, created_at DATETIME NOT NULL){$eng}");
        }

        if ($ver < 20) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS comment_reactions (comment_id INT NOT NULL, user_id INT NOT NULL, kind VARCHAR(8) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (comment_id, user_id, kind)){$eng}");
        }

        if ($ver < 21) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS ad_clicks (stat_date DATE NOT NULL, slot VARCHAR(30) NOT NULL, clicks INT NOT NULL DEFAULT 0, PRIMARY KEY (stat_date, slot)){$eng}");
        }

        if ($ver < 22) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS wp_redirects (old_key CHAR(32) NOT NULL PRIMARY KEY, news_id INT NOT NULL){$eng}");
        }

        if ($ver < 23 && db_driver() !== 'sqlite') {
            // جداول أُنشئت سابقاً بترميز الخادم الافتراضي
            foreach (['pages', 'contact_messages'] as $tbl) {
                $pdo->exec("ALTER TABLE {$tbl} CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            }
        }

        set_setting('schema_version', '23');
    } catch (Throwable $e) {
        error_log('Schema upgrade failed: ' . $e->getMessage());
    }
}