<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/home.php
 *  Description : الصفحة الرئيسية: قوالب الأقسام والمخصّص، تبويبات الشريط الجانبي، الكتّاب والآراء
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
defined('APP_ROOT') || exit;

function home_templates(): array
{
    return [
        'split'    => 'كبير + قائمة',
        'grid'     => 'شبكة 3 بطاقات',
        'featured' => 'مميّز عريض + 3',
        'list'     => 'قائمة عمودية',
        'compact'  => 'عناوين مختصرة',
    ];
}

/** أقسام التصنيفات في الرئيسية: [[category, template], ...] بحسب المخصّص أو افتراضياً أول 6 بقوالب متنوعة. */
function home_sections_config(array $cats): array
{
    $byId = [];
    foreach ($cats as $c) {
        $byId[(int)$c['id']] = $c;
    }
    $cfg = json_decode((string)setting('home_sections', ''), true);
    $tpls = array_keys(home_templates());
    $out = [];
    if (is_array($cfg) && $cfg) {
        foreach ($cfg as $r) {
            $id = (int)($r['c'] ?? 0);
            if (!isset($byId[$id]) || empty($r['s'])) {
                continue;
            }
            $out[] = [$byId[$id], in_array($r['t'] ?? '', $tpls, true) ? $r['t'] : 'split'];
            unset($byId[$id]);
        }
        return $out;
    }
    $rot = ['split', 'grid', 'featured', 'list', 'split', 'compact'];
    foreach (array_slice($cats, 0, 6) as $i => $c) {
        $out[] = [$c, $rot[$i % count($rot)]];
    }
    return $out;
}

function home_template_limit(string $tpl): int
{
    return ['split' => 5, 'grid' => 3, 'featured' => 4, 'list' => 5, 'compact' => 8][$tpl] ?? 5;
}

function home_section_html(array $c, array $items, string $tpl): string
{
    if (!$items) {
        return '';
    }
    $h = '<section class="section sec-' . e($tpl) . '">' . section_head((string)$c['name'], category_url($c), 'المزيد', $c['color'] ?? null);
    if (count($items) === 1) {
        return $h . '<div class="cat-single">' . news_card($items[0], 'is-large') . '</div></section>';
    }
    switch ($tpl) {
        case 'grid':
            $h .= '<div class="news-grid news-grid-3">';
            foreach (array_slice($items, 0, 3) as $n) {
                $h .= news_card($n);
            }
            $h .= '</div>';
            break;
        case 'featured':
            $h .= '<div class="sec-feat">' . news_overlay($items[0], 'is-main', 'full') . '<div class="sec-feat-row">';
            foreach (array_slice($items, 1, 3) as $n) {
                $h .= news_card($n);
            }
            $h .= '</div></div>';
            break;
        case 'list':
            $h .= '<div class="sec-list">';
            foreach (array_slice($items, 0, 5) as $n) {
                $h .= news_row($n);
            }
            $h .= '</div>';
            break;
        case 'compact':
            $h .= '<ul class="sec-compact">';
            foreach (array_slice($items, 0, 8) as $n) {
                $h .= '<li><a href="' . e(news_url($n)) . '">' . e($n['title']) . '</a><time>' . e(time_ago((string)$n['published_at'])) . '</time></li>';
            }
            $h .= '</ul>';
            break;
        default:
            $h .= '<div class="cat-block"><div>' . news_card($items[0], 'is-large') . '</div><div class="cat-block-list">';
            foreach (array_slice($items, 1) as $n) {
                $h .= news_row($n);
            }
            $h .= '</div></div>';
    }
    return $h . '</section>';
}

/** تبويبات الشريط الجانبي: $tabs = [ ['id'=>..,'label'=>..,'html'=>..], ... ] (الفارغ يُحذف). */
function sidebar_tabs(array $tabs): string
{
    $tabs = array_values(array_filter($tabs, fn($t) => trim((string)$t['html']) !== ''));
    if (!$tabs) {
        return '';
    }
    $uid = 'st' . substr(md5(json_encode(array_column($tabs, 'id'))), 0, 5);
    $h = '<div class="widget side-tabs" data-tabs><div class="st-list" role="tablist">';
    foreach ($tabs as $i => $t) {
        $h .= '<button type="button" role="tab" class="st-tab' . ($i ? '' : ' is-active') . '" id="' . $uid . '-t' . $i . '" aria-controls="' . $uid . '-p' . $i . '" aria-selected="' . ($i ? 'false' : 'true') . '" tabindex="' . ($i ? '-1' : '0') . '">' . e($t['label']) . '</button>';
    }
    $h .= '</div>';
    foreach ($tabs as $i => $t) {
        $h .= '<div class="st-panel" role="tabpanel" id="' . $uid . '-p' . $i . '" aria-labelledby="' . $uid . '-t' . $i . '"' . ($i ? ' hidden' : '') . '>' . $t['html'] . '</div>';
    }
    return $h . '</div>';
}

function rank_rows(array $items): string
{
    $h = '';
    foreach ($items as $i => $r) {
        $h .= news_row($r, $i + 1);
    }
    return $h;
}

function most_commented_news(int $limit = 5, int $days = 30): array
{
    return cache_remember('most_commented_' . $limit, 300, function () use ($limit, $days) {
        $rows = db_all("SELECT entity_id, COUNT(*) AS c FROM comments WHERE entity_type = 'news' AND status = 'approved' AND created_at >= ? GROUP BY entity_id ORDER BY c DESC LIMIT " . (int)$limit, [date('Y-m-d H:i:s', strtotime("-{$days} days"))]);
        if (!$rows) {
            return [];
        }
        $ids = array_map(fn($r) => (int)$r['entity_id'], $rows);
        $news = db_all(news_list_sql() . " WHERE n.status = 'published' AND n.published_at <= ? AND n.id IN (" . in_placeholders($ids) . ')', array_merge([now()], $ids));
        $map = [];
        foreach ($news as $n) {
            $map[(int)$n['id']] = $n;
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($map[$id])) {
                $out[] = $map[$id];
            }
        }
        return $out;
    });
}

function home_authors(int $limit = 8): array
{
    return cache_remember('home_authors', 600, fn() => db_all("SELECT u.id, u.name, u.job_title, u.avatar_path, COUNT(n.id) AS c FROM users u JOIN news n ON n.author_id = u.id AND n.status = 'published' AND n.published_at <= ? WHERE u.is_active = 1 GROUP BY u.id, u.name, u.job_title, u.avatar_path ORDER BY c DESC, u.id ASC LIMIT " . (int)$limit, [now()]));
}

function home_authors_html(): string
{
    $authors = home_authors(8);
    $opCat = (int)setting('home_opinion_cat', '0');
    $op = ($opCat && setting('home_show_opinion', '1') === '1') ? cache_remember('home_opinion_' . $opCat, 300, fn() => public_news(['category_id' => $opCat, 'limit' => 4])) : [];
    $showAuth = setting('home_show_authors', '1') === '1' && count($authors) >= 2;
    if (!$showAuth && !$op) {
        return '';
    }
    $h = '<section class="band band-authors"><div class="container">';
    if ($op) {
        $name = (string)(db_val('SELECT name FROM categories WHERE id = ?', [$opCat]) ?: 'آراء ومقالات');
        $h .= section_head($name, category_url(['id' => $opCat, 'slug' => (string)db_val('SELECT slug FROM categories WHERE id = ?', [$opCat])]), 'المزيد') . '<div class="op-grid">';
        foreach ($op as $n) {
            $nm = (string)($n['author_name'] ?: 'التحرير');
            $h .= '<a class="op-card" href="' . e(news_url($n)) . '"><span class="op-av" style="' . e(avatar_style($nm)) . '">' . e(mb_substr($nm, 0, 1)) . '</span><span class="op-by">' . e($nm) . '</span><strong>' . e($n['title']) . '</strong></a>';
        }
        $h .= '</div>';
    }
    if ($showAuth) {
        $h .= section_head('كتّاب الموقع') . '<div class="au-strip">';
        foreach ($authors as $a) {
            $h .= '<a class="au-chip" href="' . e(author_url($a)) . '">' . avatar_html((string)$a['name'], $a['avatar_path'] ?? null, 'op-av') . '<span><strong>' . e($a['name']) . '</strong><small>' . e((string)($a['job_title'] ?: (int)$a['c'] . ' خبر')) . '</small></span></a>';
        }
        $h .= '</div>';
    }
    return $h . '</div></section>';
}


/** ينشر الأخبار المجدولة التي حان وقتها (يُستدعى عند الإقلاع بشكل خفيف). */
function publish_due_news(): void
{
    // لا يعمل أكثر من مرة كل 60 ثانية لكل سيرفر (قفل ملف خفيف)
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $lock = (function_exists('cache_dir') ? cache_dir() : (APP_ROOT . '/cache')) . '/publish_due.lock';
    if (is_file($lock) && (time() - (int)@filemtime($lock)) < 60) {
        return;
    }
    @file_put_contents($lock, (string)time(), LOCK_EX);

    
    try {
        $rows = db_all(
            "SELECT id, title, author_id FROM news
             WHERE status = 'published' AND published_at IS NOT NULL AND published_at <= ? AND published_at > ?
             LIMIT 20",
            [now(), date('Y-m-d H:i:s', time() - 86400)]
        );
        // الأخبار المجدولة تُحفظ status=published مع published_at مستقبلي — لا حاجة لتحديث status.
        // نستخدم scheduled_at إن وُجد:
        if (function_exists('schema_col_exists') && schema_col_exists('news', 'scheduled_at')) {
            $due = db_all(
                "SELECT id, title, author_id FROM news
                 WHERE status = 'scheduled' AND scheduled_at IS NOT NULL AND scheduled_at <= ?
                 LIMIT 30",
                [now()]
            );
            foreach ($due as $r) {
                db_update('news', [
                    'status' => 'published',
                    'published_at' => (string)(db_val('SELECT scheduled_at FROM news WHERE id = ?', [(int)$r['id']]) ?: now()),
                ], 'id = ?', [(int)$r['id']]);
                if (function_exists('notify_panel')) {
                    notify_panel(
                        'news.published',
                        'نُشر خبر مجدول: ' . mb_substr((string)$r['title'], 0, 80),
                        null,
                        panel_url('news_edit.php?id=' . (int)$r['id']),
                        (int)($r['author_id'] ?? 0) ?: null,
                        'editor',
                        'news',
                        (int)$r['id']
                    );
                }
                do_action('news_auto_published', (int)$r['id']);
            }
        }
    } catch (Throwable $e) {
        error_log('publish_due_news: ' . $e->getMessage());
    }

}
