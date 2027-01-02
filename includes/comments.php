<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/comments.php
 *  Description : التعليقات والردود على الأخبار والصور والفيديو + الموافقة
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

const COMMENT_MAX_CHARS = 3000;
const COMMENT_MIN_CHARS = 2;
const COMMENT_MAX_LINKS = 3;

function comment_types(): array
{
    return [
        'news'  => ['label' => 'الأخبار', 'one' => 'خبر', 'setting' => 'comments_news'],
        'media' => ['label' => 'الصور', 'one' => 'صورة', 'setting' => 'comments_media'],
        'video' => ['label' => 'الفيديو', 'one' => 'فيديو', 'setting' => 'comments_video'],
        'audio' => ['label' => 'الصوتيات', 'one' => 'مقطع صوتي', 'setting' => 'comments_audio'],
    ];
}

function comments_enabled(string $type): bool
{
    $t = comment_types()[$type] ?? null;
    return $t !== null && setting($t['setting'], '1') === '1';
}

function comment_moderation_mode(): string
{
    $m = (string)setting('comments_moderation', 'all');
    return in_array($m, ['off', 'new', 'all'], true) ? $m : 'all';
}

function comment_status_label(string $s): string
{
    return ['approved' => 'معتمد', 'pending' => 'بانتظار الموافقة', 'rejected' => 'مرفوض'][$s] ?? $s;
}

function comment_status_class(string $s): string
{
    return ['approved' => 'b-green', 'pending' => 'b-amber', 'rejected' => 'b-red'][$s] ?? 'b-gray';
}

function comment_entity_url(string $type, int $id): ?string
{
    if ($type === 'news') {
        $n = db_row('SELECT id, slug FROM news WHERE id = ?', [$id]);
        return $n ? news_url($n) : null;
    }
    if ($type === 'media') {
        return db_val('SELECT COUNT(*) FROM media WHERE id = ?', [$id]) ? photo_url(['id' => $id]) : null;
    }
    if ($type === 'video') {
        return db_val('SELECT COUNT(*) FROM videos WHERE id = ?', [$id]) ? video_url(['id' => $id]) : null;
    }
    if ($type === 'audio') {
        return db_val('SELECT COUNT(*) FROM audios WHERE id = ?', [$id]) ? audio_url(['id' => $id]) : null;
    }
    return null;
}

function comment_target(string $type, int $id): ?array
{
    if ($id <= 0 || !comments_enabled($type)) {
        return null;
    }
    if ($type === 'news') {
        $n = db_row('SELECT id, slug, title, status, published_at FROM news WHERE id = ?', [$id]);
        if (!$n || $n['status'] !== 'published' || strtotime((string)$n['published_at']) > time()) {
            return null;
        }
        return ['url' => news_url($n), 'title' => (string)$n['title']];
    }
    if ($type === 'media') {
        $m = db_row('SELECT id, title FROM media WHERE id = ?', [$id]);
        return $m ? ['url' => photo_url($m), 'title' => (string)$m['title']] : null;
    }
    if ($type === 'video') {
        $v = db_row('SELECT id, title, status, published_at, created_at FROM videos WHERE id = ?', [$id]);
        if (!$v || $v['status'] !== 'published' || strtotime((string)($v['published_at'] ?: $v['created_at'])) > time()) {
            return null;
        }
        return ['url' => video_url($v), 'title' => (string)$v['title']];
    }
    if ($type === 'audio') {
        $a = db_row('SELECT id, title, status, published_at, created_at FROM audios WHERE id = ?', [$id]);
        if (!$a || $a['status'] !== 'published' || strtotime((string)($a['published_at'] ?: $a['created_at'])) > time()) {
            return null;
        }
        return ['url' => audio_url($a), 'title' => (string)$a['title']];
    }
    return null;
}

function comment_entity_title(string $type, int $id): string
{
    $sql = ['news' => 'SELECT title FROM news WHERE id = ?', 'media' => 'SELECT title FROM media WHERE id = ?', 'video' => 'SELECT title FROM videos WHERE id = ?', 'audio' => 'SELECT title FROM audios WHERE id = ?'][$type] ?? '';
    $t = $sql ? (string)db_val($sql, [$id]) : '';
    return $t !== '' ? $t : '(محذوف)';
}

function comments_count(string $type, int $id): int
{
    return (int)db_val("SELECT COUNT(*) FROM comments WHERE entity_type = ? AND entity_id = ? AND status = 'approved'", [$type, $id]);
}

function comments_pending_count(): int
{
    static $n = null;
    if ($n === null) {
        try {
            $n = (int)db_val("SELECT COUNT(*) FROM comments WHERE status = 'pending'");
        } catch (Throwable $e) {
            $n = 0;
        }
    }
    return $n;
}

function comment_initial_status(array $user): string
{
    $status = 'approved';
    if (!in_array($user['role'], ['admin', 'editor'], true)) {
        $mode = comment_moderation_mode();
        if ($mode === 'all') {
            $status = 'pending';
        } elseif ($mode === 'new') {
            $trusted = (int)db_val("SELECT COUNT(*) FROM comments WHERE user_id = ? AND status = 'approved'", [(int)$user['id']]) > 0;
            $status = $trusted ? 'approved' : 'pending';
        }
    }
    return (string)apply_filters('comment_initial_status', $status, $user);
}

function comment_add(array $user, string $type, int $entityId, string $rawBody, int $replyToId = 0): array
{
    $html = clean_comment_html($rawBody);
    $len = mb_strlen(plain_text($html));
    if ($len < COMMENT_MIN_CHARS) {
        return [false, 'اكتب تعليقاً أولاً (حرفان على الأقل).', null, ''];
    }
    if ($len > COMMENT_MAX_CHARS) {
        return [false, 'التعليق طويل جداً (الحد الأقصى ' . COMMENT_MAX_CHARS . ' حرف).', null, ''];
    }
    if (preg_match_all('~<a\s~i', $html) > COMMENT_MAX_LINKS) {
        return [false, 'الحد الأقصى للروابط في التعليق الواحد ' . COMMENT_MAX_LINKS . '.', null, ''];
    }

    $uid = (int)$user['id'];
    $isMod = can('comment.moderate');
    if (!$isMod) {
        $last = (string)db_val('SELECT MAX(created_at) FROM comments WHERE user_id = ?', [$uid]);
        if ($last !== '' && time() - strtotime($last) < 15) {
            return [false, 'يرجى الانتظار قليلاً قبل إرسال تعليق آخر.', null, ''];
        }
        if ((int)db_val('SELECT COUNT(*) FROM comments WHERE user_id = ? AND created_at >= ?', [$uid, date('Y-m-d H:i:s', time() - 3600)]) >= 30) {
            return [false, 'تجاوزت الحد المسموح من التعليقات خلال الساعة. حاول لاحقاً.', null, ''];
        }
    }
    $dup = (int)db_val(
        'SELECT COUNT(*) FROM comments WHERE user_id = ? AND entity_type = ? AND entity_id = ? AND body = ? AND created_at >= ?',
        [$uid, $type, $entityId, $html, date('Y-m-d H:i:s', time() - 600)]
    );
    if ($dup) {
        return [false, 'سبق أن أرسلت هذا التعليق نفسه.', null, ''];
    }

    $parentId = null;
    $replyTo = null;
    if ($replyToId > 0) {
        $p = db_row("SELECT id, parent_id FROM comments WHERE id = ? AND entity_type = ? AND entity_id = ? AND status = 'approved'", [$replyToId, $type, $entityId]);
        if (!$p) {
            return [false, 'التعليق الذي تردّ عليه غير موجود أو لم يعد متاحاً.', null, ''];
        }
        $parentId = $p['parent_id'] ? (int)$p['parent_id'] : (int)$p['id'];
        $replyTo = (int)$p['id'];
    }

    $status = comment_initial_status($user);
    $id = db_insert('comments', [
        'entity_type' => $type,
        'entity_id' => $entityId,
        'parent_id' => $parentId,
        'reply_to' => $replyTo,
        'user_id' => $uid,
        'body' => $html,
        'status' => $status,
        'ip' => client_ip(),
        'created_at' => now(),
    ]);
    log_activity('comment.create', 'comment', $id, $type . '#' . $entityId . ($status === 'pending' ? ' (بانتظار الموافقة)' : ''));
    if ($status === 'pending') {
        notify_panel('comment', 'تعليق جديد بانتظار المراجعة', null, url('admin/comments.php'), null, 'admin', 'comment', $id);
    }
    if ($status === 'approved') {
        comment_notify_reply($id);
    }
    do_action('comment_created', $id, $type, $entityId, $status);
    return [true, $status === 'approved' ? 'تم نشر تعليقك.' : 'تم استلام تعليقك وسيظهر بعد موافقة المشرف.', $id, $status];
}

function comment_delete_tree(int $id): int
{
    $n = db_delete('comments', 'parent_id = ?', [$id]);
    $n += db_delete('comments', 'id = ?', [$id]);
    do_action('comment_deleted', $id);
    return $n;
}

function comment_set_status(int $id, string $status, int $by): bool
{
    if (!in_array($status, ['approved', 'pending', 'rejected'], true)) {
        return false;
    }
    $c = db_row('SELECT id, status FROM comments WHERE id = ?', [$id]);
    if (!$c) {
        return false;
    }
    db_update('comments', ['status' => $status, 'moderated_by' => $by, 'moderated_at' => now()], 'id = ?', [$id]);
    if ($status === 'approved' && $c['status'] === 'pending') {
        comment_notify_reply($id);
    }
    do_action('comment_status_changed', $id, (string)$c['status'], $status);
    return true;
}

/** بريد إلى صاحب التعليق عند نشر ردّ عليه */
function comment_notify_reply(int $id): void
{
    try {
        $r = db_row('SELECT c.entity_type, c.entity_id, c.user_id, p.user_id AS to_id, u.email FROM comments c
                     JOIN comments p ON p.id = c.reply_to JOIN users u ON u.id = p.user_id
                     WHERE c.id = ? AND u.is_active = 1', [$id]);
        if (!$r || (int)$r['user_id'] === (int)$r['to_id'] || !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $link = comment_entity_url((string)$r['entity_type'], (int)$r['entity_id']);
        if ($link === null) {
            return;
        }
        if (!preg_match('~^https?://~i', $link)) {
            $link = abs_url($link);
        }
        send_site_email((string)$r['email'], 'ردّ جديد على تعليقك', "نُشر ردّ جديد على تعليقك:\n" . $link);
    } catch (Throwable $e) {
        error_log('comment_notify_reply: ' . $e->getMessage());
    }
}

function comment_flash(string $type, string $msg): void
{
    $_SESSION['cmt_flash'] = ['t' => $type, 'm' => $msg];
}

function comment_flash_pull(): ?array
{
    $f = $_SESSION['cmt_flash'] ?? null;
    unset($_SESSION['cmt_flash']);
    return is_array($f) ? $f : null;
}

function comments_page_link(int $page): string
{
    $q = $_GET;
    unset($q['reply']);
    if ($page <= 1) {
        unset($q['cpage']);
    } else {
        $q['cpage'] = $page;
    }
    $path = (string)strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?');
    return $path . ($q ? '?' . http_build_query($q) : '') . '#comments';
}

function comments_reply_link(int $id, int $page): string
{
    $q = $_GET;
    $q['reply'] = $id;
    if ($page <= 1) {
        unset($q['cpage']);
    } else {
        $q['cpage'] = $page;
    }
    $path = (string)strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?');
    return $path . '?' . http_build_query($q) . '#cmt-form';
}

function comments_load(string $type, int $id, int $viewerId, int $page, int $perPage): array
{
    $vis = "(c.status = 'approved' OR (c.status = 'pending' AND c.user_id = ?))";
    $total = (int)db_val("SELECT COUNT(*) FROM comments c WHERE c.entity_type = ? AND c.entity_id = ? AND c.parent_id IS NULL AND {$vis}", [$type, $id, $viewerId]);
    $pg = paginate($total, $perPage, $page);
    $sel = 'SELECT c.*, u.name AS user_name, u.role AS user_role, u.avatar_path AS user_avatar, rc.user_id AS reply_uid, ru.name AS reply_name
            FROM comments c
            LEFT JOIN users u ON u.id = c.user_id
            LEFT JOIN comments rc ON rc.id = c.reply_to
            LEFT JOIN users ru ON ru.id = rc.user_id';
    $tops = $total
        ? db_all($sel . " WHERE c.entity_type = ? AND c.entity_id = ? AND c.parent_id IS NULL AND {$vis} ORDER BY c.created_at DESC, c.id DESC LIMIT {$perPage} OFFSET {$pg['offset']}", [$type, $id, $viewerId])
        : [];
    $replies = [];
    if ($tops) {
        $ids = array_map(fn($r) => (int)$r['id'], $tops);
        $rows = db_all($sel . ' WHERE c.parent_id IN (' . in_placeholders($ids) . ") AND {$vis} ORDER BY c.created_at ASC, c.id ASC", array_merge($ids, [$viewerId]));
        foreach ($rows as $r) {
            $replies[(int)$r['parent_id']][] = $r;
        }
    }
    return ['tops' => $tops, 'replies' => $replies, 'pg' => $pg];
}

/** إعجاب (يُلغى بالضغط ثانية) أو إبلاغ مرة واحدة لكل عضو */
function comment_react(int $commentId, int $userId, string $kind): string
{
    $key = [$commentId, $userId, $kind];
    $has = (int)db_val('SELECT COUNT(*) FROM comment_reactions WHERE comment_id = ? AND user_id = ? AND kind = ?', $key) > 0;
    if ($kind === 'like' && $has) {
        db_delete('comment_reactions', 'comment_id = ? AND user_id = ? AND kind = ?', $key);
        return 'أُلغي إعجابك.';
    }
    if (!$has) {
        db_insert('comment_reactions', ['comment_id' => $commentId, 'user_id' => $userId, 'kind' => $kind, 'created_at' => now()]);
        // إشعار واحد عند أول بلاغ على التعليق
        if ($kind === 'report' && (int)db_val("SELECT COUNT(*) FROM comment_reactions WHERE comment_id = ? AND kind = 'report'", [$commentId]) === 1) {
            notify_panel('comment', 'بلاغ إساءة على تعليق رقم ' . $commentId, null, url('admin/comments.php'), null, 'admin', 'comment', $commentId);
        }
    }
    return $kind === 'like' ? 'سُجّل إعجابك.' : 'وصل بلاغك إلى المشرفين.';
}

function comment_react_buttons(int $id, array $ctx): string
{
    if ((int)setting('schema_version', '1') < 20) {
        return '';
    }
    $likes = (int)db_val("SELECT COUNT(*) FROM comment_reactions WHERE comment_id = ? AND kind = 'like'", [$id]);
    if (!$ctx['user']) {
        return $likes ? '<span class="cmt-act">إعجاب (' . $likes . ')</span>' : '';
    }
    $h = '';
    foreach (['like' => 'إعجاب' . ($likes ? ' (' . $likes . ')' : ''), 'report' => 'إبلاغ'] as $kind => $label) {
        $h .= '<form method="post" action="' . e(url('comment.php')) . '" class="inline">' . csrf_field()
            . '<input type="hidden" name="action" value="' . $kind . '"><input type="hidden" name="comment_id" value="' . $id . '">'
            . '<input type="hidden" name="type" value="' . e($ctx['type']) . '"><input type="hidden" name="id" value="' . (int)$ctx['id'] . '">'
            . '<button class="cmt-act" type="submit">' . $label . '</button></form>';
    }
    return $h;
}

function comment_item_html(array $c, array $replies, array $ctx, bool $isReply = false): string
{
    $id = (int)$c['id'];
    $isStaff = is_staff_role((string)($c['user_role'] ?? ''));
    $name = (string)($c['user_name'] ?? '') !== '' ? (string)$c['user_name'] : 'عضو محذوف';
    $avClass = 'cmt-av' . ($isStaff ? ' cmt-av-staff' : '');
    $avHtml = !empty($c['user_avatar'])
        ? avatar_html($name, (string)$c['user_avatar'], $avClass)
        : '<span class="' . $avClass . '" style="' . ($isStaff ? '' : e(avatar_style($name))) . '" aria-hidden="true">' . e(mb_substr($name, 0, 1)) . '</span>';

    $h = '<li class="cmt' . ($isReply ? ' cmt-is-reply' : '') . ($c['status'] === 'pending' ? ' cmt-pending' : '') . '" id="comment-' . $id . '">'
        . $avHtml
        . '<div class="cmt-main"><div class="cmt-head"><strong>' . e($name) . '</strong>';
    if ($isStaff) {
        $h .= '<span class="cmt-badge cmt-badge-staff">' . icon('shield', 12) . ' ' . e(role_label((string)$c['user_role'])) . '</span>';
    }
    if ($c['status'] === 'pending') {
        $h .= '<span class="cmt-badge cmt-badge-wait">' . icon('clock', 12) . ' بانتظار موافقة المشرف</span>';
    }
    $h .= '<time datetime="' . e(date('c', strtotime((string)$c['created_at']))) . '">' . e(time_ago($c['created_at'])) . '</time></div>';
    if ($isReply && !empty($c['reply_name']) && (int)$c['reply_to'] !== (int)$c['parent_id']) {
        $h .= '<div class="cmt-replyto">' . icon('reply', 13) . ' رداً على <b>' . e($c['reply_name']) . '</b></div>';
    }
    $h .= '<div class="cmt-body">' . $c['body'] . '</div><div class="cmt-actions">';
    if ($c['status'] === 'approved' && $ctx['can_post']) {
        $h .= '<a class="cmt-act cmt-reply" href="' . e(comments_reply_link($id, (int)($ctx['cpage'] ?? 1))) . '" data-reply="' . $id . '" data-name="' . e($name) . '" rel="nofollow">' . icon('reply', 14) . ' رد</a>';
    } elseif ($c['status'] === 'approved' && !$ctx['user']) {
        $h .= '<a class="cmt-act" href="' . e($ctx['login_url']) . '" rel="nofollow">' . icon('reply', 14) . ' سجّل دخولك للرد</a>';
    }
    if ($c['status'] === 'approved') {
        $h .= comment_react_buttons($id, $ctx);
    }
    if ($ctx['user'] && can('comment.delete', $c)) {
        $h .= '<form method="post" action="' . e(url('comment.php')) . '" class="inline">' . csrf_field()
            . '<input type="hidden" name="action" value="delete"><input type="hidden" name="comment_id" value="' . $id . '">'
            . '<input type="hidden" name="type" value="' . e($ctx['type']) . '"><input type="hidden" name="id" value="' . (int)$ctx['id'] . '">'
            . '<button class="cmt-act cmt-del" type="submit" data-confirm="حذف هذا التعليق' . ($isReply ? '' : ' وكل الردود عليه') . '؟">' . icon('trash', 14) . ' حذف</button></form>';
    }
    $h .= '</div>';
    if ($replies) {
        $h .= '<ol class="cmt-replies">';
        foreach ($replies as $r) {
            $h .= comment_item_html($r, [], $ctx, true);
        }
        $h .= '</ol>';
    }
    return $h . '</div></li>';
}

function comments_section(string $type, int $id, string $title = 'التعليقات'): string
{
    if (!comments_enabled($type) || !comment_target($type, $id)) {
        return '';
    }
    $GLOBALS['__comments_js'] = true;
    $user = current_user();
    $canPost = $user && can('comment.post');
    $uid = $user ? (int)$user['id'] : 0;
    $cpage = max(1, get_int('cpage', 1));
    $data = comments_load($type, $id, $uid, $cpage, 15);
    $total = comments_count($type, $id);
    $curUri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $next = safe_next_path((string)strtok($curUri, '?'));
    $loginUrl = url('login.php' . ($next !== '' ? '?next=' . rawurlencode($next . '#comments') : ''));
    $regUrl = url('register.php' . ($next !== '' ? '?next=' . rawurlencode($next . '#comments') : ''));
    $ctx = ['user' => $user, 'can_post' => $canPost, 'type' => $type, 'id' => $id, 'login_url' => $loginUrl, 'cpage' => $data['pg']['page']];

    $replyTo = null;
    $rid = get_int('reply');
    if ($rid > 0 && $canPost) {
        $replyTo = db_row("SELECT c.id, c.parent_id, u.name AS user_name FROM comments c LEFT JOIN users u ON u.id = c.user_id WHERE c.id = ? AND c.entity_type = ? AND c.entity_id = ? AND c.status = 'approved'", [$rid, $type, $id]);
    }

    $o = '<section class="comments" id="comments" aria-label="' . e($title) . '">';
    $o .= '<div class="section-head"><h2><span class="bar"></span>' . icon('message', 20) . ' ' . e($title) . ' <span class="cmt-count" id="cmt-count">' . (int)$total . '</span></h2></div>';

    if ($f = comment_flash_pull()) {
        $o .= '<div class="cmt-alert cmt-alert-' . e($f['t']) . '" role="status">' . icon($f['t'] === 'error' ? 'alert' : ($f['t'] === 'info' ? 'clock' : 'check'), 18) . '<span>' . e($f['m']) . '</span></div>';
    }

    if ($canPost) {
        $whoAv = !empty($user['avatar_path'])
            ? avatar_html((string)$user['name'], (string)$user['avatar_path'], 'cmt-av')
            : '<span class="cmt-av" style="' . e(avatar_style((string)$user['name'])) . '">' . e(mb_substr((string)$user['name'], 0, 1)) . '</span>';
        $o .= '<div class="cmt-form-wrap" id="cmt-form-wrap"><form class="cmt-form" id="cmt-form" method="post" action="' . e(url('comment.php')) . '">'
            . csrf_field()
            . '<input type="hidden" name="action" value="add"><input type="hidden" name="type" value="' . e($type) . '"><input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="reply_to" value="' . (int)($replyTo['id'] ?? 0) . '" data-reply-field>'
            . '<div class="cmt-replying" data-replying' . ($replyTo ? '' : ' hidden') . '>' . icon('reply', 14) . ' ترد على <b data-replying-name>' . e($replyTo['user_name'] ?? '') . '</b>'
            . ' <a href="' . e(comments_page_link($data['pg']['page'])) . '" data-cancel-reply>إلغاء الرد</a></div>'
            . '<div class="cmt-who">' . $whoAv . '<span>تعلّق باسم <b>' . e($user['name']) . '</b></span></div>'
            . '<textarea name="body" id="cmt-body" data-reply-editor rows="4" maxlength="' . (COMMENT_MAX_CHARS * 2) . '" placeholder="اكتب تعليقك هنا..." required></textarea>'
            . '<div class="cmt-form-foot"><small class="cmt-note">'
            . (comment_moderation_mode() === 'off' || can('comment.moderate') ? 'يُنشر تعليقك مباشرة.' : 'تخضع التعليقات لمراجعة المشرفين قبل ظهورها.')
            . '</small>' . (can('comment.moderate') ? '' : turnstile_field()) . '<button class="btn btn-primary cmt-submit" type="submit">' . icon('send', 16) . ' نشر التعليق</button></div>'
            . '</form></div>';
    } else {
        $o .= '<div class="cmt-login"><div>' . icon('lock', 20) . '<span>سجّل دخولك أو أنشئ حساباً مجانياً للمشاركة بالتعليق والرد.</span></div><div class="cmt-login-btns">'
            . '<a class="btn btn-primary" href="' . e($loginUrl) . '" rel="nofollow">تسجيل الدخول</a>'
            . (members_register_enabled() ? '<a class="btn btn-soft" href="' . e($regUrl) . '" rel="nofollow">إنشاء حساب</a>' : '')
            . '</div></div>';
    }

    if ($data['tops']) {
        $o .= '<ol class="cmt-list">';
        foreach ($data['tops'] as $c) {
            $o .= comment_item_html($c, $data['replies'][(int)$c['id']] ?? [], $ctx);
        }
        $o .= '</ol>';
        $pg = $data['pg'];
        if ($pg['pages'] > 1) {
            $o .= '<nav class="pager" aria-label="صفحات التعليقات">';
            if ($pg['page'] > 1) {
                $o .= '<a class="pager-nav" rel="prev" href="' . e(comments_page_link($pg['page'] - 1)) . '">' . icon('chevron-right', 16) . '<span>الأحدث</span></a>';
            }
            $o .= '<span class="pager-num is-current">' . (int)$pg['page'] . ' / ' . (int)$pg['pages'] . '</span>';
            if ($pg['page'] < $pg['pages']) {
                $o .= '<a class="pager-nav" rel="next" href="' . e(comments_page_link($pg['page'] + 1)) . '"><span>الأقدم</span>' . icon('chevron-left', 16) . '</a>';
            }
            $o .= '</nav>';
        }
    } else {
        $o .= '<p class="cmt-empty">' . icon('message', 22) . ' لا توجد تعليقات بعد. كن أول من يعلّق!</p>';
    }
    return $o . '</section>';
}