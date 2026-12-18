<?php
/**
 * Plugin Name: ملاحظات داخلية للأخبار (مثال متقدم)
 * Description: حقل «ملاحظة داخلية» في محرر الخبر محفوظ في جدول خاص بالإضافة، مع ودجت في لوحة المعلومات. لا يُعدّل أي ملف أصلي.
 * Version: 1.0.0
 * Author: فريق التطوير
 * Requires API: 1
 */
defined('APP_ROOT') or exit;

const NN_SLUG = 'news-notes';

/* جدول خاص بالإضافة (يعمل على MySQL وSQLite) — ينفَّذ مرة واحدة فقط لكل رقم */
plugin_migrate(NN_SLUG, [
    1 => function (PDO $pdo, bool $sqlite) {
        $t = plugin_table(NN_SLUG, 'notes');
        $pk = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
        $eng = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$t} (id {$pk}, news_id INT NOT NULL, note TEXT NOT NULL, created_at DATETIME NOT NULL){$eng}");
    },
]);

/* حقل في الشريط الجانبي لمحرر الخبر */
add_action('news_edit_sidebar', function ($news) {
    $t = plugin_table(NN_SLUG, 'notes');
    $cur = $news ? (string)db_val("SELECT note FROM {$t} WHERE news_id = ? ORDER BY id DESC LIMIT 1", [(int)$news['id']]) : '';
    echo '<div class="panel-card"><div class="side-title">ملاحظة داخلية</div>'
        . '<textarea class="in" name="cn_note" rows="3" maxlength="500" placeholder="لا تظهر للزوار">' . e($cur) . '</textarea></div>';
});

/* الحفظ بعد حفظ الخبر (الـ CSRF مُتحقَّق منه مسبقاً في صفحة المحرر) */
add_action('news_saved', function (int $newsId) {
    $note = mb_substr(post_str('cn_note'), 0, 500);
    $t = plugin_table(NN_SLUG, 'notes');
    if ($note !== '' && $note !== (string)db_val("SELECT note FROM {$t} WHERE news_id = ? ORDER BY id DESC LIMIT 1", [$newsId])) {
        dbq("INSERT INTO {$t} (news_id, note, created_at) VALUES (?, ?, ?)", [$newsId, $note, now()]);
    }
});

/* ودجت في لوحة المعلومات */
add_action('dashboard_widgets', function (array $user) {
    if ($user['role'] === 'reporter') {
        return;
    }
    $t = plugin_table(NN_SLUG, 'notes');
    $rows = db_all("SELECT note, created_at, news_id FROM {$t} ORDER BY id DESC LIMIT 5");
    echo '<section class="panel-card"><div class="card-head"><h3>آخر الملاحظات الداخلية</h3></div>';
    echo $rows ? '<ul class="timeline">' : '<p class="muted-center">لا توجد ملاحظات.</p>';
    foreach ($rows as $r) {
        echo '<li><span class="dot"></span><div>' . e($r['note']) . '<small>' . e(time_ago($r['created_at'])) . '</small></div></li>';
    }
    echo $rows ? '</ul>' : '';
    echo '</section>';
});

/* حذف ملاحظات خبر عند حذفه */
add_action('db_deleted', function (string $table, string $where, array $params) {
    if ($table === 'news' && $where === 'id = ?' && isset($params[0])) {
        dbq('DELETE FROM ' . plugin_table(NN_SLUG, 'notes') . ' WHERE news_id = ?', [(int)$params[0]]);
    }
});
