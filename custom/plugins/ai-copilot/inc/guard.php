<?php
/**
 * المراقب الذكي (Guard):
 * 1. فحص التعليقات الجديدة بالذكاء الاصطناعي (SPAM / TOXIC / OK)
 * 2. كشف تشابه وتكرار الأخبار قبل النشر
 * 3. مراقبة الأمان وأداء الموقع وتكامل الإعدادات (admin_health_checks)
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/* ============================================================
 *  1) الإشراف الذكي على تعليقات الأعضاء
 * ============================================================ */
$GLOBALS['__aic_cmt_verdict'] = null;

add_filter('comment_initial_status', function (string $status, array $user): string {
    $GLOBALS['__aic_cmt_verdict'] = null;
    if (!aic_ready() || plugin_option(AIC_SLUG, 'auto_mod', '1') !== '1') {
        return $status;
    }
    if (is_staff_role((string)($user['role'] ?? ''))) {
        return 'approved';
    }
    $plain = trim(plain_text((string)($_POST['body'] ?? '')));
    if (mb_strlen($plain) < 3) {
        return $status;
    }

    try {
        $res = aic_call_json(
            'أنت مشرف تعليقات في موقع إخباري عربي. قيّم التعليق بدقة وأعد JSON: '
            . '{"verdict":"OK|SPAM|TOXIC|REVIEW","reason":"سبب مختصر بالعربية أقل من 12 كلمة"}. '
            . 'SPAM = إعلان، روابط ترويجية، احتيال. TOXIC = سب، قذف، كراهية، ألفاظ بذيئة. OK = تعليق طبيعي محترم.',
            mb_substr($plain, 0, 1200),
            180
        );
        $v = strtoupper(trim((string)($res['verdict'] ?? 'REVIEW')));
        $reason = mb_substr(trim((string)($res['reason'] ?? '')), 0, 140);
        $GLOBALS['__aic_cmt_verdict'] = ['verdict' => $v, 'reason' => $reason, 'snippet' => mb_substr($plain, 0, 120)];

        if ($v === 'SPAM' || $v === 'TOXIC') {
            return plugin_option(AIC_SLUG, 'auto_reject_spam', '0') === '1' ? 'rejected' : 'pending';
        }
        if ($v === 'OK' && plugin_option(AIC_SLUG, 'auto_approve_clean', '0') === '1') {
            return 'approved';
        }
    } catch (Throwable $e) {
        error_log('ai-copilot guard comment: ' . $e->getMessage());
    }
    return $status;
}, 10, 2);

add_action('comment_created', function (int $cid, string $type, int $entityId, string $status): void {
    $info = $GLOBALS['__aic_cmt_verdict'] ?? null;
    $GLOBALS['__aic_cmt_verdict'] = null;
    if (!is_array($info)) {
        return;
    }
    $v = $info['verdict'];
    if ($v === 'SPAM' || $v === 'TOXIC') {
        $lbl = $v === 'SPAM' ? 'سبام/ترويج' : 'محتوى مسيء';
        aic_log('comment_mod', "تعليق #{$cid} ({$lbl})", $info['reason'] . ' — «' . $info['snippet'] . '»', 'warn');
        if (function_exists('notify_panel')) {
            $link = panel_url('comments.php?status=' . ($status === 'rejected' ? 'rejected' : 'pending'));
            notify_panel('ai.comment', "مراقب التعليقات: {$lbl}", $info['reason'], $link, null, 'editor', 'comment', $cid);
            notify_panel('ai.comment', "مراقب التعليقات: {$lbl}", $info['reason'], $link, null, 'admin', 'comment', $cid);
        }
    }
}, 10, 4);

/* ============================================================
 *  2) كاشف تكرار الأخبار (يُستدعى من المحرر أو عند التدقيق)
 * ============================================================ */
function aic_find_similar_news(string $title, int $excludeId = 0): array
{
    $norm = static function (string $s): array {
        $s = (string)preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', mb_strtolower($s));
        $s = (string)preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s);
        $stop = ['في' => 1, 'من' => 1, 'على' => 1, 'إلى' => 1, 'عن' => 1, 'مع' => 1, 'بعد' => 1, 'قبل' => 1, 'أن' => 1, 'إن' => 1, 'هذا' => 1, 'هذه' => 1];
        $words = array_filter(preg_split('/\s+/u', trim($s)) ?: [], fn($w) => mb_strlen($w) >= 3 && !isset($stop[$w]));
        return array_values(array_unique($words));
    };

    $target = $norm($title);
    if (count($target) < 2) {
        return [];
    }

    $recent = db_all(
        'SELECT id, title, status, published_at, created_at FROM news WHERE id <> ? ORDER BY id DESC LIMIT 120',
        [$excludeId]
    );
    $matches = [];
    foreach ($recent as $row) {
        $cand = $norm((string)$row['title']);
        if (!$cand) {
            continue;
        }
        $common = count(array_intersect($target, $cand));
        $ratio = $common / max(1, min(count($target), count($cand)));
        if ($common >= 3 && $ratio >= 0.55) {
            $matches[] = [
                'id'     => (int)$row['id'],
                'title'  => (string)$row['title'],
                'status' => status_label((string)$row['status']),
                'score'  => (int)round($ratio * 100),
                'url'    => panel_url('news_edit.php?id=' . (int)$row['id']),
            ];
        }
    }
    usort($matches, fn($a, $b) => $b['score'] <=> $a['score']);
    return array_slice($matches, 0, 5);
}

/* ============================================================
 *  3) فحوصات المراقب الذكي في بطاقة «الأمان والجاهزية»
 * ============================================================ */
add_filter('admin_health_checks', function (array $items): array {
    if (!aic_ready()) {
        $items[] = ['info', 'المدير الذكي مثبّت، فعّل الذكاء الاصطناعي وأدخل المفتاح من الإعدادات لتشغيل كامل المهام.', panel_url('settings.php?tab=ai')];
    }

    // 1. أخبار منشورة بدون ملخص أو غلاف (آخر 7 أيام)
    $since = date('Y-m-d H:i:s', strtotime('-7 day'));
    $noCover = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'published' AND published_at >= ? AND (cover_id IS NULL OR cover_id = 0)", [$since]);
    if ($noCover > 0) {
        $items[] = ['info', "يوجد {$noCover} خبر منشور خلال 7 أيام بدون صورة غلاف (يضعف المشاركة وSEO).", panel_url('news.php?status=published')];
    }

    // 2. أخبار معلّقة منذ أكثر من 24 ساعة
    $stale = (int)db_val("SELECT COUNT(*) FROM news WHERE status = 'pending' AND updated_at <= ?", [date('Y-m-d H:i:s', time() - 86400)]);
    if ($stale > 0) {
        $items[] = ['warn', "يوجد {$stale} خبر بانتظار المراجعة منذ أكثر من 24 ساعة.", panel_url('news.php?status=pending')];
    }

    // 3. تصنيفات مفعّلة وفارغة تماماً
    $emptyCats = (int)db_val('SELECT COUNT(*) FROM categories c WHERE c.is_active = 1 AND (c.link_url IS NULL OR c.link_url = \'\') AND NOT EXISTS (SELECT 1 FROM news n WHERE n.category_id = c.id AND n.status = \'published\')');
    if ($emptyCats > 0) {
        $items[] = ['info', "يوجد {$emptyCats} تصنيف ظاهر في القائمة ولا يحتوي أخباراً منشورة بعد.", panel_url('categories.php')];
    }

    // 4. أخطاء Cloudflare R2 الأخيرة
    $r2Err = json_decode((string)setting('r2_last_error', ''), true);
    if (is_array($r2Err) && !empty($r2Err['msg']) && strtotime((string)($r2Err['at'] ?? '')) > time() - 3 * 86400) {
        $items[] = ['warn', 'تنبيه تخزين R2: ' . e(mb_substr((string)$r2Err['msg'], 0, 120)), panel_url('settings.php?tab=storage')];
    }

    return $items;
});