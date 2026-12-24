<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : api/panel_notifications.php
 *  Description : واجهة إشعارات لوحة التحكم (قائمة + تعليم كمقروء)
 *  Version     : 1.8.9 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

$u = require_staff_json();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? post_str('action', 'list') : get_str('action', 'list');

if ($action === 'mark_read') {
    csrf_guard(true);
    $id = post_int('id');
    panel_notifications_mark_read($id > 0 ? $id : null);
    json_out(['ok' => true, 'count' => panel_notifications_count()]);
}

if ($action === 'list') {
    $items = panel_notifications_unread(25);
    // إن قلّت غير المقروءة، نعرض آخر الإشعارات عموماً
    if (count($items) < 5) {
        $role = (string)$u['role'];
        $extra = db_all(
            'SELECT * FROM panel_notifications
             WHERE user_id = ? OR role_target = ? OR role_target = ?
             ORDER BY created_at DESC LIMIT 15',
            [(int)$u['id'], $role, 'staff']
        );
        $seen = [];
        $merged = [];
        foreach (array_merge($items, $extra) as $row) {
            $id = (int)$row['id'];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $merged[] = $row;
            if (count($merged) >= 20) {
                break;
            }
        }
        $items = $merged;
    }
    $out = [];
    foreach ($items as $r) {
        $out[] = [
            'id'      => (int)$r['id'],
            'type'    => (string)$r['type'],
            'title'   => (string)$r['title'],
            'body'    => (string)($r['body'] ?? ''),
            'link'    => (string)($r['link'] ?? ''),
            'is_read' => (int)$r['is_read'] === 1,
            'time'    => (string)$r['created_at'],
        ];
    }
    json_out(['ok' => true, 'count' => panel_notifications_count(), 'items' => $out]);
}

json_out(['ok' => false, 'error' => 'إجراء غير معروف.'], 400);
