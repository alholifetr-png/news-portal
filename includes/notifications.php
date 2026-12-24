<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/notifications.php
 *  Description : إشعارات لوحة التحكم
 *  Version     : 1.8.7 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit;

/** إنشاء إشعار للوحة (لمستخدم محدد أو لدور كامل مثل admin/editor). */
function notify_panel(
    string $type,
    string $title,
    ?string $body = null,
    ?string $link = null,
    ?int $userId = null,
    ?string $roleTarget = null,
    ?string $entity = null,
    ?int $entityId = null
): void {
    try {
        db_insert('panel_notifications', [
            'user_id'     => $userId,
            'role_target' => $roleTarget,
            'type'        => mb_substr($type, 0, 40),
            'title'       => mb_substr($title, 0, 200),
            'body'        => $body !== null ? mb_substr($body, 0, 500) : null,
            'link'        => $link !== null ? mb_substr($link, 0, 300) : null,
            'entity'      => $entity,
            'entity_id'   => $entityId,
            'is_read'     => 0,
            'created_at'  => now(),
        ]);
    } catch (Throwable $e) {
        error_log('notify_panel: ' . $e->getMessage());
    }
}

/** إشعارات غير المقروءة للمستخدم الحالي (خاصة + حسب الدور). */
function panel_notifications_unread(int $limit = 20): array
{
    $u = current_user();
    if (!$u) {
        return [];
    }
    $role = (string)$u['role'];
    return db_all(
        'SELECT * FROM panel_notifications
         WHERE is_read = 0 AND (user_id = ? OR role_target = ? OR role_target = ?)
         ORDER BY created_at DESC LIMIT ' . max(1, min(50, $limit)),
        [(int)$u['id'], $role, 'staff']
    );
}

function panel_notifications_count(): int
{
    $u = current_user();
    if (!$u) {
        return 0;
    }
    $role = (string)$u['role'];
    return (int)db_val(
        'SELECT COUNT(*) FROM panel_notifications
         WHERE is_read = 0 AND (user_id = ? OR role_target = ? OR role_target = ?)',
        [(int)$u['id'], $role, 'staff']
    );
}

function panel_notifications_mark_read(?int $id = null): void
{
    $u = current_user();
    if (!$u) {
        return;
    }
    $role = (string)$u['role'];
    if ($id) {
        db_update('panel_notifications', ['is_read' => 1], 'id = ? AND (user_id = ? OR role_target = ? OR role_target = ?)', [$id, (int)$u['id'], $role, 'staff']);
    } else {
        dbq(
            'UPDATE panel_notifications SET is_read = 1
             WHERE is_read = 0 AND (user_id = ? OR role_target = ? OR role_target = ?)',
            [(int)$u['id'], $role, 'staff']
        );
    }
}
