<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/presets.php
 *  Description : أنواع المواقع ومفاتيح الوحدات
 *  Version     : 2.7.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/** أنواع المواقع الجاهزة ومفاتيح تفعيل الوحدات */
declare(strict_types=1);

function module_on(string $module): bool
{
    return setting('module_' . $module, '1') !== '0';
}

function site_presets(): array
{
    return [
        'news'    => ['label' => 'إخباري', 'primary' => '#006838', 'accent' => '#c8a24a', 'cats' => ['محليات', 'سياسة', 'اقتصاد', 'رياضة', 'مقالات']],
        'sports'  => ['label' => 'رياضي', 'primary' => '#0b4f9c', 'accent' => '#f5a623', 'cats' => ['كرة القدم', 'كرة السلة', 'التنس', 'سباقات', 'تحليلات']],
        'culture' => ['label' => 'ثقافي', 'primary' => '#6d1f3a', 'accent' => '#c9a66b', 'cats' => ['أدب', 'فنون', 'كتب', 'تاريخ', 'مقالات']],
        'tech'    => ['label' => 'تقني', 'primary' => '#1f2a44', 'accent' => '#19b5a5', 'cats' => ['هواتف', 'ذكاء اصطناعي', 'تطبيقات', 'أمن المعلومات', 'مراجعات']],
    ];
}

/** يضبط الألوان ويضيف التصنيفات الناقصة؛ لا يحذف ولا يعدّل تصنيفاً موجوداً */
function apply_preset(string $key): int
{
    $p = site_presets()[$key] ?? null;
    if ($p === null) {
        return 0;
    }
    set_setting('primary_color', $p['primary']);
    set_setting('accent_color', $p['accent']);
    $order = (int)db_val('SELECT COALESCE(MAX(sort_order), 0) FROM categories');
    $added = 0;
    foreach ($p['cats'] as $i => $name) {
        if (db_val('SELECT id FROM categories WHERE name = ?', [$name])) {
            continue;
        }
        db_insert('categories', [
            'name' => $name, 'slug' => $key . '-' . ($i + 1) . '-' . bin2hex(random_bytes(2)),
            'color' => $p['primary'], 'sort_order' => ++$order, 'is_active' => 1, 'created_at' => now(),
        ]);
        $added++;
    }
    return $added;
}
