<?php
/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : includes/sanitize.php
 *  Description : تنقية HTML بقائمة بيضاء
 *  Version     : 1.10.0 (Hooks API 1)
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
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => [], 'td' => [],
    ];
    static $drop = ['script', 'style', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta',
        'svg', 'math', 'noscript', 'template', 'applet', 'base', 'frame', 'frameset', 'audio', 'video', 'source', 'canvas'];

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

        if ($tag === 'iframe') {
            $src = trim($child->getAttribute('src'));
            $okYoutube = preg_match('~^https://(www\.)?(youtube-nocookie\.com|youtube\.com)/embed/[A-Za-z0-9_-]{11}(\?[A-Za-z0-9_=&%.\-]*)?$~', $src);
            $okVimeo = preg_match('~^https://player\.vimeo\.com/video/\d+(\?[A-Za-z0-9_=&%.\-]*)?$~', $src);
            $okDaily = preg_match('~^https://(www\.|geo\.)?dailymotion\.com/embed/video/[A-Za-z0-9]+(\?[A-Za-z0-9_=&%.\-]*)?$~i', $src);
            if (!$okYoutube && !$okVimeo && !$okDaily) {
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
