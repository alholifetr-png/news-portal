<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/sanitize.php
 *  Description : تنقية HTML بقائمة بيضاء
 *  Version     : 2.2.1 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
declare(strict_types=1);
defined('APP_ROOT') || exit; // منع تنفيذ الملف مباشرة عبر المتصفح إن لم يطبّق السيرفر .htaccess (مثل OpenLiteSpeed)

function clean_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    $dom = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $dom->loadHTML(
        '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="__root">' . $html . '</div></body></html>',
        LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR
    );
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $root = $dom->getElementById('__root');
    if (!$root) {
        return e(strip_tags($html));
    }
    sanitize_children($root);

    $out = '';
    foreach (iterator_to_array($root->childNodes) as $child) {
        $out .= $dom->saveHTML($child);
    }
    $out = (string)preg_replace('~(<p>(\s|&nbsp;|<br\s*/?>)*</p>\s*){2,}~iu', '<p><br></p>', $out);
    return trim($out);
}

function sanitize_children(DOMNode $parent): void
{
    static $allowed = [
        'p' => ['style'], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'h2' => ['style'], 'h3' => ['style'], 'h4' => ['style'],
        'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [], 'hr' => [],
        'a' => ['href', 'target', 'rel', 'title'],
        'img' => ['src', 'alt', 'width', 'height', 'title'],
        'figure' => [], 'figcaption' => [],
        'div' => ['style'], 'span' => [],
        'iframe' => ['src', 'width', 'height', 'allowfullscreen', 'frameborder', 'title'],
        'video' => ['src', 'controls', 'preload', 'playsinline', 'poster', 'width', 'height'],
        'source' => ['src', 'type'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => [], 'td' => [],
    ];
    static $drop = ['script', 'style', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta',
        'svg', 'math', 'noscript', 'template', 'applet', 'base', 'frame', 'frameset', 'audio', 'canvas'];

    foreach (iterator_to_array($parent->childNodes) as $child) {
        if ($child instanceof DOMText) {
            continue;
        }
        if (!($child instanceof DOMElement)) {
            $parent->removeChild($child);
            continue;
        }
        $tag = strtolower($child->tagName);

        if (in_array($tag, $drop, true)) {
            $parent->removeChild($child);
            continue;
        }

        if (!isset($allowed[$tag])) {
            sanitize_children($child);
            while ($child->firstChild) {
                $parent->insertBefore($child->firstChild, $child);
            }
            $parent->removeChild($child);
            continue;
        }

        foreach (iterator_to_array($child->attributes) as $attr) {
            $name = strtolower($attr->name);
            if (!in_array($name, $allowed[$tag], true)) {
                $child->removeAttribute($attr->name);
            }
        }

        if (in_array($tag, ['p', 'h2', 'h3', 'h4', 'div'], true) && $child->hasAttribute('style')) {
            $style = strtolower($child->getAttribute('style'));
            if (preg_match('/text-align\s*:\s*(right|left|center|justify)/', $style, $m)) {
                $child->setAttribute('style', 'text-align:' . $m[1]);
            } else {
                $child->removeAttribute('style');
            }
        }

        if ($tag === 'a') {
            $href = (string)preg_replace('/[\x00-\x20\x7f]+/', '', $child->getAttribute('href'));
            if ($href === '' || !preg_match('~^(https?://|mailto:|tel:|/(?!/)|#)~i', $href)) {
                sanitize_children($child);
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }
            $child->setAttribute('href', $href);
            $child->setAttribute('rel', 'noopener noreferrer nofollow');
            if (preg_match('~^https?://~i', $href)) {
                $child->setAttribute('target', '_blank');
            } else {
                $child->removeAttribute('target');
            }
        }

        if ($tag === 'img') {
            $src = (string)preg_replace('/[\x00-\x20\x7f]+/', '', $child->getAttribute('src'));
            if ($src === '' || !preg_match('~^(https?://|/(?!/))~i', $src)) {
                $parent->removeChild($child);
                continue;
            }
            $child->setAttribute('src', $src);
            $child->setAttribute('loading', 'lazy');
            foreach (['width', 'height'] as $dim) {
                if ($child->hasAttribute($dim) && !ctype_digit($child->getAttribute($dim))) {
                    $child->removeAttribute($dim);
                }
            }
        }

        if ($tag === 'source') {
            if (!($parent instanceof DOMElement) || strtolower($parent->tagName) !== 'video') {
                $parent->removeChild($child);
                continue;
            }
            $src = (string)preg_replace('/[\x00-\x20\x7f]+/', '', $child->getAttribute('src'));
            if ($src === '' || !preg_match('~^(https?://|/(?!/))~i', $src)) {
                $parent->removeChild($child);
                continue;
            }
            $child->setAttribute('src', $src);
            if ($child->hasAttribute('type')) {
                $t = strtolower(trim($child->getAttribute('type')));
                if (!in_array($t, ['video/mp4', 'video/webm', 'video/ogg'], true)) {
                    $child->removeAttribute('type');
                }
            }
        }

        if ($tag === 'video') {
            if ($child->hasAttribute('src')) {
                $vsrc = (string)preg_replace('/[\x00-\x20\x7f]+/', '', $child->getAttribute('src'));
                if ($vsrc === '' || !preg_match('~^(https?://|/(?!/))~i', $vsrc)) {
                    $child->removeAttribute('src');
                } else {
                    $child->setAttribute('src', $vsrc);
                }
            }
            if ($child->hasAttribute('poster')) {
                $poster = (string)preg_replace('/[\x00-\x20\x7f]+/', '', $child->getAttribute('poster'));
                if ($poster === '' || !preg_match('~^(https?://|/(?!/))~i', $poster)) {
                    $child->removeAttribute('poster');
                } else {
                    $child->setAttribute('poster', $poster);
                }
            }
            $child->setAttribute('controls', 'controls');
            $child->setAttribute('preload', 'metadata');
            $child->setAttribute('playsinline', 'playsinline');
            $child->removeAttribute('width');
            $child->removeAttribute('height');

            sanitize_children($child);
            $hasSource = false;
            foreach ($child->childNodes as $sub) {
                if ($sub instanceof DOMElement && strtolower($sub->tagName) === 'source') {
                    $hasSource = true;
                    break;
                }
            }
            if (!$child->hasAttribute('src') && !$hasSource) {
                $parent->removeChild($child);
            }
            continue;
        }

        if ($tag === 'iframe') {
            $src = trim($child->getAttribute('src'));
            $okYoutube = preg_match('~^https://(www\.)?(youtube-nocookie\.com|youtube\.com)/embed/[A-Za-z0-9_-]{11}(\?[A-Za-z0-9_=&%.\-]*)?$~', $src);
            $okVimeo = preg_match('~^https://player\.vimeo\.com/video/\d+(\?[A-Za-z0-9_=&%.\-]*)?$~', $src);
            $okDaily = preg_match('~^https://(www\.|geo\.)?dailymotion\.com/embed/video/[A-Za-z0-9]+(\?[A-Za-z0-9_=&%.\-]*)?$~i', $src)
                || preg_match('~^https://(www\.|geo\.)?dailymotion\.com/player(\.html)?\?([A-Za-z0-9_=&%.\-]*&)?video=[A-Za-z0-9]+(&[A-Za-z0-9_=&%.\-]*)?$~i', $src);
            $okStreamable = preg_match('~^https://streamable\.com/e/[A-Za-z0-9]+(\?[A-Za-z0-9_=&%.\-]*)?$~i', $src);
            $okGdrive = preg_match('~^https://drive\.google\.com/file/d/[A-Za-z0-9_-]+/preview(\?[A-Za-z0-9_=&%.\-]*)?$~i', $src);
            $okOkru = preg_match('~^https://(www\.)?ok\.ru/videoembed/\d+(\?[A-Za-z0-9_=&%.\-]*)?$~i', $src);
            $okVk = preg_match('~^https://vk\.com/video_ext\.php\?oid=-?\d+&id=\d+(&[A-Za-z0-9_=&%.\-]*)?$~i', $src);

            if (!$okYoutube && !$okVimeo && !$okDaily && !$okStreamable && !$okGdrive && !$okOkru && !$okVk) {
                $parent->removeChild($child);
                continue;
            }
            $child->setAttribute('loading', 'lazy');
            $child->setAttribute('allowfullscreen', 'allowfullscreen');
            $child->removeAttribute('width');
            $child->removeAttribute('height');
            $child->setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
        }

        sanitize_children($child);
    }
}

/**
 * تنقية تعليقات الأعضاء بقائمة بيضاء أضيق بكثير من الأخبار:
 * نص منسّق بسيط وروابط http(s)/mailto فقط؛ بلا صور ولا iframe ولا أنماط ولا جداول.
 * يقبل نصاً عادياً (بلا وسوم) فيحوّله إلى فقرات.
 */
function clean_comment_html(string $raw): string
{
    $raw = trim(str_replace(["\r\n", "\r"], "\n", $raw));
    if ($raw === '') {
        return '';
    }
    if (strpos($raw, '<') === false) {
        $paras = preg_split('/\n{2,}/', $raw) ?: [];
        $out = '';
        foreach ($paras as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out .= '<p>' . nl2br(e($p), false) . '</p>';
            }
        }
        return $out;
    }
    $dom = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $dom->loadHTML(
        '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="__root">' . $raw . '</div></body></html>',
        LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR
    );
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $dom->getElementById('__root');
    if (!$root) {
        return '<p>' . e(strip_tags($raw)) . '</p>';
    }
    sanitize_comment_children($root);
    $out = '';
    foreach (iterator_to_array($root->childNodes) as $child) {
        $out .= $dom->saveHTML($child);
    }
    // تبسيط: إزالة الفقرات الفارغة المتكررة، وإحاطة النص الحر بفقرة
    $out = (string)preg_replace('~(<p>(\s|&nbsp;|<br\s*/?>)*</p>\s*)+~iu', '', $out);
    $out = trim($out);
    if ($out !== '' && !preg_match('~^<(p|ul|ol|blockquote)\b~i', $out)) {
        $out = '<p>' . $out . '</p>';
    }
    return $out;
}

function sanitize_comment_children(DOMNode $parent): void
{
    static $allowed = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [], 'a' => ['href'],
    ];
    static $drop = ['script', 'style', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta',
        'svg', 'math', 'noscript', 'template', 'applet', 'base', 'frame', 'frameset', 'audio', 'video', 'source', 'canvas', 'iframe', 'img', 'table'];
    static $blockAlias = ['div' => 'p', 'h1' => 'p', 'h2' => 'p', 'h3' => 'p', 'h4' => 'p', 'h5' => 'p', 'h6' => 'p'];

    foreach (iterator_to_array($parent->childNodes) as $child) {
        if ($child instanceof DOMText) {
            continue;
        }
        if (!($child instanceof DOMElement)) {
            $parent->removeChild($child);
            continue;
        }
        $tag = strtolower($child->tagName);
        if (in_array($tag, $drop, true)) {
            $parent->removeChild($child);
            continue;
        }
        if (isset($blockAlias[$tag])) {
            // نحوّل div والعناوين إلى فقرة
            $p = $child->ownerDocument->createElement('p');
            while ($child->firstChild) {
                $p->appendChild($child->firstChild);
            }
            $parent->replaceChild($p, $child);
            $child = $p;
            $tag = 'p';
        }
        if (!isset($allowed[$tag])) {
            sanitize_comment_children($child);
            while ($child->firstChild) {
                $parent->insertBefore($child->firstChild, $child);
            }
            $parent->removeChild($child);
            continue;
        }
        foreach (iterator_to_array($child->attributes) as $attr) {
            if (!in_array(strtolower($attr->name), $allowed[$tag], true)) {
                $child->removeAttribute($attr->name);
            }
        }
        if ($tag === 'a') {
            $href = (string)preg_replace('/[\x00-\x20\x7f]+/', '', $child->getAttribute('href'));
            if ($href === '' || !preg_match('~^(https?://|mailto:)~i', $href)) {
                sanitize_comment_children($child);
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }
            $child->setAttribute('href', $href);
            $child->setAttribute('rel', 'noopener noreferrer nofollow ugc');
            if (preg_match('~^https?://~i', $href)) {
                $child->setAttribute('target', '_blank');
            }
        }
        sanitize_comment_children($child);
    }
}