<?php
declare(strict_types=1);

/**
 * أيقونات SVG مضمّنة + شعار الموقع.
 * إن رُفع شعار من الإعدادات يُستخدم، وإلا يُرسم شعار عام بألوان الهوية.
 */
function brand_crest_svg(int $size = 44): string
{
    $logo = trim((string)setting('logo_url', ''));
    if ($logo !== '') {
        $src = preg_match('~^https?://~i', $logo) ? $logo : url($logo);
        return '<img class="brand-logo-img" src="' . e($src) . '" alt="" width="' . $size . '" height="' . $size . '" style="object-fit:contain;border-radius:10px">';
    }
    static $n = 0;
    $n++;
    $g = 'bc-g' . $n;
    $d = 'bc-d' . $n;
    return '<svg class="brand-crest-svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 64 64" fill="none" aria-hidden="true">'
        . '<defs>'
        . '<linearGradient id="' . $g . '" x1="8" y1="4" x2="56" y2="60" gradientUnits="userSpaceOnUse"><stop stop-color="var(--g-500)"/><stop offset="1" stop-color="var(--g-900)"/></linearGradient>'
        . '<linearGradient id="' . $d . '" x1="12" y1="6" x2="52" y2="58" gradientUnits="userSpaceOnUse"><stop stop-color="var(--gold-light)"/><stop offset=".55" stop-color="var(--gold)"/><stop offset="1" stop-color="var(--gold-dark)"/></linearGradient>'
        . '</defs>'
        . '<rect x="6" y="6" width="52" height="52" rx="15" fill="url(#' . $g . ')" stroke="url(#' . $d . ')" stroke-width="2.4"/>'
        . '<path d="M18 22h28M18 32h28M18 42h17" stroke="#fff" stroke-width="4.2" stroke-linecap="round"/>'
        . '<circle cx="45" cy="42" r="4" fill="url(#' . $d . ')"/>'
        . '</svg>';
}

function icon(string $name, int $size = 20, string $class = ''): string
{
    static $paths = null;
    if ($paths === null) {
        $paths = [
            'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
            'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'close'    => '<path d="M6 6l12 12M18 6 6 18"/>',
            'play'     => '<path d="M8 5v14l11-7z" fill="currentColor"/>',
            'image'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-8 8"/>',
            'video'    => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
            'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
            'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.3c2.2.7 3.5 2.7 3.5 5.7"/>',
            'share'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/>',
            'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
            'trash'    => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m6 6 1 14h10l1-14"/><path d="M10 11v6M14 11v6"/>',
            'check'    => '<path d="m5 12 5 5 9-10"/>',
            'plus'     => '<path d="M12 5v14M5 12h14"/>',
            'home'     => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/>',
            'news'     => '<rect x="3" y="4" width="15" height="16" rx="2"/><path d="M18 8h3v10a2 2 0 0 1-2 2"/><path d="M7 8h7M7 12h7M7 16h4"/>',
            'settings' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
            'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
            'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
            'folder'   => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
            'upload'   => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
            'star'     => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
            'bolt'     => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
            'chevron-right' => '<path d="m9 6 6 6-6 6"/>',
            'chevron-left'  => '<path d="m15 6-6 6 6 6"/>',
            'chevron-down'  => '<path d="m6 9 6 6 6-6"/>',
            'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
            'shield'   => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
            'link'     => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 18.7l1-1"/>',
            'rss'      => '<path d="M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16"/><circle cx="5" cy="19" r="1.5"/>',
            'external' => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
            'tag'      => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
            'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
            'send'     => '<path d="m22 2-9 20-3-8-8-3z"/><path d="m22 2-12 12"/>',
            'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
            'bell'     => '<path d="M6 9a6 6 0 0 1 12 0c0 6 2 7 2 8H4c0-1 2-2 2-8z"/><path d="M10 21h4"/>',
            'list'     => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>',
            'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
            'album'    => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M3 15l5-4 4 3 3-2 6 4"/><circle cx="15.5" cy="8.5" r="1.5"/>',
            'inbox'    => '<path d="M3 13h5l1 3h6l1-3h5"/><path d="M5 5h14l2 8v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-6z"/>',
            'alert'    => '<path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17.5v.01"/>',
            'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.01"/>',
            'undo'     => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>',
            'archive'  => '<rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8M10 12h4"/>',
            'bold'     => '<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z"/>',
            'italic'   => '<path d="M14 5h-4M14 19h-4M15 5 9 19"/>',
            'underline' => '<path d="M7 4v7a5 5 0 0 0 10 0V4M5 21h14"/>',
            'quote'    => '<path d="M5 18v-5a5 5 0 0 1 5-5M14 18v-5a5 5 0 0 1 5-5"/><path d="M5 18h5v-5H5zM14 18h5v-5h-5z"/>',
            'ul'       => '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1.2"/><circle cx="4" cy="12" r="1.2"/><circle cx="4" cy="18" r="1.2"/>',
            'ol'       => '<path d="M10 6h11M10 12h11M10 18h11M4 5l1-1v4M3.5 13h2l-2 3h2.5M3.5 19.5h2.5l-1.5 1.5"/>',
            'align-right'  => '<path d="M3 6h18M9 12h12M5 18h16"/>',
            'align-center' => '<path d="M3 6h18M7 12h10M5 18h14"/>',
            'align-left'   => '<path d="M3 6h18M3 12h12M3 18h16"/>',
            'eraser'   => '<path d="m7 21-4-4 10-11 7 7-6 8z"/><path d="M10 21h11"/>',
            'youtube'  => '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z" fill="currentColor"/>',
            'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/>',
            'facebook' => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z"/>',
            'x'        => '<path d="M4 4l16 16M20 4 4 20"/>',
            'telegram' => '<path d="m21 4-3 16-6-5-3 3v-5L21 4z"/><path d="m9 13 12-9"/>',
            'whatsapp' => '<path d="M21 12a9 9 0 0 1-13.4 7.8L3 21l1.3-4.4A9 9 0 1 1 21 12z"/><path d="M9 9c0 3 3 6 6 6l1-2-2-1-1 1c-1-.5-2-1.5-2.5-2.5l1-1-1-2z"/>',
            'maximize' => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
            'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
            'moon'     => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
            'download' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M5 20h14"/>',
            'history'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
            'tiktok'   => '<path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"/>',
            'snapchat' => '<path d="M12 3c-2.8 0-4.5 2-4.5 4.8 0 1 .2 2-.2 2.7-.4.5-1.1.7-1.6.9-.4.1-.5.6-.1.9.6.5 1.3.7 1.4 1.3.1.8-.8 1.9-2.2 2.5-.5.2-.4.8.1.9 1.2.3 2.1.7 2.8 1.5.5.6 1.1.5 1.7.3.8-.3 1.7-.3 2.6-.3s1.8 0 2.6.3c.6.2 1.2.3 1.7-.3.7-.8 1.6-1.2 2.8-1.5.5-.1.6-.7.1-.9-1.4-.6-2.3-1.7-2.2-2.5.1-.6.8-.8 1.4-1.3.4-.3.3-.8-.1-.9-.5-.2-1.2-.4-1.6-.9-.4-.7-.2-1.7-.2-2.7C16.5 5 14.8 3 12 3z"/>',
            'linkedin' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 11v5M8 8v.01M12 16v-5M16 16v-3a2 2 0 0 0-4 0"/>',
        ];
    }
    $p = $paths[$name] ?? $paths['info'];
    return '<svg class="i ' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
}