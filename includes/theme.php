<?php
declare(strict_types=1);

/* ============================================================
 *  الهوية البصرية: توليد لوحة الألوان من لونين يختارهما المدير
 * ============================================================ */

function theme_valid_hex(string $v, string $fallback): string
{
    $v = strtolower(trim($v));
    return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : $fallback;
}

function theme_hex_to_hsl(string $hex): array
{
    $r = hexdec(substr($hex, 1, 2)) / 255;
    $g = hexdec(substr($hex, 3, 2)) / 255;
    $b = hexdec(substr($hex, 5, 2)) / 255;
    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    $l = ($max + $min) / 2;
    if ($max === $min) {
        return [0.0, 0.0, $l];
    }
    $d = $max - $min;
    $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
    $h = match ($max) {
        $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
        $g => ($b - $r) / $d + 2,
        default => ($r - $g) / $d + 4,
    };
    return [$h * 60, $s, $l];
}

function theme_hsl_to_rgb(float $h, float $s, float $l): array
{
    $h = fmod(fmod($h, 360) + 360, 360) / 360;
    if ($s <= 0) {
        $v = (int)round($l * 255);
        return [$v, $v, $v];
    }
    $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
    $p = 2 * $l - $q;
    $f = function (float $t) use ($p, $q): float {
        if ($t < 0) $t += 1;
        if ($t > 1) $t -= 1;
        if ($t < 1 / 6) return $p + ($q - $p) * 6 * $t;
        if ($t < 1 / 2) return $q;
        if ($t < 2 / 3) return $p + ($q - $p) * (2 / 3 - $t) * 6;
        return $p;
    };
    return [(int)round($f($h + 1 / 3) * 255), (int)round($f($h) * 255), (int)round($f($h - 1 / 3) * 255)];
}

function theme_hsl_hex(float $h, float $s, float $l): string
{
    [$r, $g, $b] = theme_hsl_to_rgb($h, max(0, min(1, $s)), max(0, min(1, $l)));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

function theme_colors(): array
{
    return [
        'primary' => theme_valid_hex((string)setting('theme_primary', ''), '#0e5a8a'),
        'accent'  => theme_valid_hex((string)setting('theme_accent', ''), '#c8a24a'),
    ];
}

/** يعيد وسم <style> يعدّل متغيرات الألوان لكل الواجهات (الموقع واللوحة وصفحة الدخول). */
function theme_style_tag(): string
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $c = theme_colors();
    [$h, $s, $l] = theme_hsl_to_arr($c['primary']);
    $s = max(0.35, min(0.85, $s));
    $g600 = $c['primary'];
    $g500 = theme_hsl_hex($h, $s, min(0.52, $l + 0.08));
    $g700 = theme_hsl_hex($h, $s, max(0.18, $l - 0.08));
    $g800 = theme_hsl_hex($h, $s, 0.17);
    $g900 = theme_hsl_hex($h, $s, 0.12);
    $g950 = theme_hsl_hex($h, $s, 0.065);
    $g100 = theme_hsl_hex($h, min($s, 0.55), 0.92);
    $g50  = theme_hsl_hex($h, min($s, 0.55), 0.96);
    $bg   = theme_hsl_hex($h, 0.14, 0.965);
    $ink  = theme_hsl_hex($h, 0.35, 0.09);
    $ink2 = theme_hsl_hex($h, 0.16, 0.26);
    $mut  = theme_hsl_hex($h, 0.10, 0.40);
    $rgb  = fn(string $hex): string => hexdec(substr($hex, 1, 2)) . ',' . hexdec(substr($hex, 3, 2)) . ',' . hexdec(substr($hex, 5, 2));

    [$ah, $as, $al] = theme_hsl_to_arr($c['accent']);
    $gold = $c['accent'];
    $goldL = theme_hsl_hex($ah, $as, min(0.80, $al + 0.14));
    $goldD = theme_hsl_hex($ah, $as, max(0.25, $al - 0.14));

    $dBg = theme_hsl_hex($h, 0.45, 0.045);
    $dCard = theme_hsl_hex($h, 0.38, 0.085);
    $dInk = theme_hsl_hex($h, 0.20, 0.92);
    $dInk2 = theme_hsl_hex($h, 0.14, 0.76);
    $dMut = theme_hsl_hex($h, 0.10, 0.60);

    $out = '<style id="theme-vars">:root{'
        . "--g-950:{$g950};--g-900:{$g900};--g-800:{$g800};--g-700:{$g700};--g-600:{$g600};--g-500:{$g500};--g-100:{$g100};--g-50:{$g50};"
        . "--g5-rgb:" . $rgb($g500) . ";--g6-rgb:" . $rgb($g600) . ";--g9-rgb:" . $rgb($g900) . ";"
        . "--gold:{$gold};--gold-light:{$goldL};--gold-dark:{$goldD};--accent:{$g600};"
        . "--bg:{$bg};--ink:{$ink};--ink-2:{$ink2};--muted:{$mut};"
        . '}[data-theme="dark"]{'
        . "--bg:{$dBg};--card:{$dCard};--ink:{$dInk};--ink-2:{$dInk2};--muted:{$dMut};"
        . "--g-50:rgba(" . $rgb($g500) . ",.13);--g-100:rgba(" . $rgb($g500) . ",.22);"
        . '}</style>';
    return $out;
}

function theme_hsl_to_arr(string $hex): array
{
    return theme_hex_to_hsl($hex);
}
