<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/icons.php
 *  Description : مكتبة الأيقونات SVG
 *  Version     : 2.7.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

function brand_crest_svg(int $size = 44): string
{
    // شعار افتراضي محايد (جريدة داخل مربع مدوّر). يمكن استبداله من الإعدادات برفع شعار الموقع.
    $w = $size;
    return '<svg class="brand-crest-svg" width="' . $w . '" height="' . $w . '" viewBox="0 0 64 64" fill="none" aria-hidden="true">'
        . '<defs><linearGradient id="np-bg" x1="6" y1="4" x2="58" y2="60" gradientUnits="userSpaceOnUse"><stop stop-color="#008a4c"/><stop offset="1" stop-color="#004d2a"/></linearGradient></defs>'
        . '<rect x="3" y="3" width="58" height="58" rx="15" fill="url(#np-bg)"/>'
        . '<rect x="3" y="3" width="58" height="58" rx="15" stroke="rgba(255,255,255,0.22)" stroke-width="1.5"/>'
        . '<path d="M17 19h24v26a3 3 0 003 3H20a3 3 0 01-3-3V19z" fill="#fff"/>'
        . '<path d="M41 27h6v18a3 3 0 01-3 3" stroke="#fff" stroke-width="3" stroke-linecap="round"/>'
        . '<rect x="21" y="23" width="16" height="5" rx="1.2" fill="#00693a"/>'
        . '<path d="M21 33h16M21 38h16M21 43h10" stroke="#00693a" stroke-width="2.2" stroke-linecap="round"/>'
        . '</svg>';
}

function icon(string $name, int $size = 20, string $class = ''): string
{
    static $brand = null, $paths = null;
    if ($brand === null) {
        $brand = [
            'x'         => '<path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>',
            'instagram' => '<path d="M7.8 2h8.4C19.4 2 22 4.6 22 7.8v8.4a5.8 5.8 0 0 1-5.8 5.8H7.8C4.6 22 2 19.4 2 16.2V7.8A5.8 5.8 0 0 1 7.8 2m-.2 2A3.6 3.6 0 0 0 4 7.6v8.8C4 18.39 5.61 20 7.6 20h8.8a3.6 3.6 0 0 0 3.6-3.6V7.6C20 5.61 18.39 4 16.4 4zm9.65 1.5a1.25 1.25 0 0 1 1.25 1.25A1.25 1.25 0 0 1 17.25 8 1.25 1.25 0 0 1 16 6.75a1.25 1.25 0 0 1 1.25-1.25M12 7a5 5 0 0 1 5 5 5 5 0 0 1-5 5 5 5 0 0 1-5-5 5 5 0 0 1 5-5m0 2a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3"/>',
            'youtube'   => '<path d="M23.5 6.19a3.02 3.02 0 0 0-2.12-2.14C19.5 3.5 12 3.5 12 3.5s-7.5 0-9.38.55A3.02 3.02 0 0 0 .5 6.19C0 8.07 0 12 0 12s0 3.93.5 5.81a3.02 3.02 0 0 0 2.12 2.14c1.88.55 9.38.55 9.38.55s7.5 0 9.38-.55a3.02 3.02 0 0 0 2.12-2.14C24 15.93 24 12 24 12s0-3.93-.5-5.81M9.54 15.57V8.43L15.82 12z"/>',
            'facebook'  => '<path d="M14 13.5h2.5l1-4H14v-2c0-1.03 0-2 2-2h1.5V2.14c-.326-.043-1.557-.14-2.857-.14C11.928 2 10 3.657 10 6.7v2.8H7v4h3V22h4z"/>',
            'telegram'  => '<path d="M21.94 3.45a1.2 1.2 0 0 0-1.23-.21L2.5 10.67a1.1 1.1 0 0 0 .08 2.08l4.53 1.41 1.74 5.56a.9.9 0 0 0 1.49.38l2.53-2.57 4.77 3.5a1.2 1.2 0 0 0 1.88-.73l3.15-15.48a1.2 1.2 0 0 0-.73-1.37M9.67 14.37l-.38 3.24-1.12-3.59L18.42 6.8z"/>',
            'whatsapp'  => '<path d="M12.04 2a9.93 9.93 0 0 0-8.5 15.05L2 22l5.09-1.33A9.93 9.93 0 1 0 12.04 2m5.79 14.13c-.24.69-1.42 1.31-1.96 1.39-.5.08-1.14.11-1.84-.11-.43-.14-.97-.32-1.67-.62-2.94-1.27-4.86-4.24-5.01-4.44-.14-.2-1.19-1.59-1.19-3.03s.75-2.15 1.02-2.44c.27-.29.59-.37.78-.37h.56c.18 0 .42-.07.66.5.24.59.83 2.04.9 2.19.08.15.13.32.03.52-.1.2-.15.32-.3.5-.15.17-.31.39-.44.52-.15.15-.3.31-.13.61.18.29.78 1.29 1.68 2.09 1.16 1.03 2.13 1.35 2.43 1.5.3.15.47.12.64-.07.18-.2.74-.86.93-1.16.2-.29.39-.24.66-.14.27.1 1.72.81 2.02.96.3.15.49.22.56.34.08.12.08.71-.16 1.4"/>',
            'tiktok'    => '<path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1V9.01a6.27 6.27 0 0 0-.79-.05 6.34 6.34 0 0 0-6.34 6.34 6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.33-6.34V8.69a8.18 8.18 0 0 0 4.78 1.52V6.74a4.85 4.85 0 0 1-1.01-.05"/>',
            'snapchat'  => '<path d="M12.2 2c2.95 0 4.95 1.88 4.95 4.84 0 .88-.12 1.74-.12 1.74s.6-.29 1.14-.29c.58 0 .97.37.97.81 0 .51-.5.83-1.16 1.08-.47.18-.79.31-.85.64-.05.29.27.86.99 1.65.87.95 2.06 1.49 2.79 1.75.4.14.6.38.6.67 0 .45-.45.77-1.26.96-.83.2-1.4.43-1.56.92-.12.37-.24.71-.73.71-.31 0-.73-.17-1.24-.3-.56-.14-1.2-.22-1.93-.22-.68 0-1.27.14-1.89.5-.76.44-1.46 1.15-2.61 1.15s-1.85-.71-2.61-1.15c-.62-.36-1.21-.5-1.89-.5-.73 0-1.37.08-1.93.22-.51.13-.93.3-1.24.3-.49 0-.61-.34-.73-.71-.16-.49-.73-.72-1.56-.92-.81-.19-1.26-.51-1.26-.96 0-.29.2-.53.6-.67.73-.26 1.92-.8 2.79-1.75.72-.79 1.04-1.36.99-1.65-.06-.33-.38-.46-.85-.64-.66-.25-1.16-.57-1.16-1.08 0-.44.39-.81.97-.81.54 0 1.14.29 1.14.29s-.12-.86-.12-1.74C7.05 3.88 9.05 2 12 2z"/>',
            'linkedin'  => '<path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93zM6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37z"/>',
        ];
    }
    if (isset($brand[$name])) {
        return '<svg class="i i-brand ' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">' . $brand[$name] . '</svg>';
    }

    if ($paths === null) {
        $paths = [
            'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
            'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'close'    => '<path d="M6 6l12 12M18 6 6 18"/>',
            'play'     => '<path d="M8 5v14l11-7z" fill="currentColor"/>',
            'image'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-8 8"/>',
            'video'    => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
            'music'    => '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
            'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
            'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.3c2.2.7 3.5 2.7 3.5 5.7"/>',
            'share'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/>',
            'sparkles' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
            'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
            'printer'  => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
            'arrow-up' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
            'filter'   => '<path d="M3 5h18l-7 8v6l-4-2v-4z"/>',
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
            'book'     => '<path d="M4 4h6a2 2 0 0 1 2 2v14l-5-2.5L2 20V6a2 2 0 0 1 2-2z"/><path d="M12 6a2 2 0 0 1 2-2h6v14l-5-2.5L12 20z"/>',
            'bookmark' => '<path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1z"/>',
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
            'maximize' => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
            'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
            'moon'     => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
            'download' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M5 20h14"/>',
            'layers'   => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
            'puzzle'   => '<path d="M10 4a2 2 0 114 0v2h4v4h-2a2 2 0 100 4h2v4h-4v-2a2 2 0 10-4 0v2H6v-4h2a2 2 0 100-4H6V6h4z"/>',
            'message'  => '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-5.4A8 8 0 1 1 21 12z"/><path d="M8.5 11h7M8.5 14.5h4"/>',
            'reply'    => '<path d="M9 14 4 9l5-5"/><path d="M4 9h9a7 7 0 0 1 7 7v3"/>',
            'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
            'smile'    => '<circle cx="12" cy="12" r="9"/><path d="M8 14s1.5 2.2 4 2.2 4-2.2 4-2.2M9 9.5v.01M15 9.5v.01"/>',
            'history'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
        ];
    }
    $p = $paths[$name] ?? $paths['info'];
    return '<svg class="i ' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
}