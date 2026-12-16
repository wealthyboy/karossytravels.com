<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

final class InboundEmailMarkup
{
    private const TAGS = [
        'a', 'address', 'b', 'big', 'blockquote', 'br', 'caption', 'center', 'cite', 'code',
        'col', 'colgroup', 'dd', 'del', 'div', 'dl', 'dt', 'em', 'font', 'h1', 'h2', 'h3',
        'h4', 'h5', 'h6', 'hr', 'i', 'img', 'ins', 'li', 'ol', 'p', 'pre', 's', 'small',
        'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th',
        'thead', 'tr', 'tt', 'u', 'ul',
    ];

    private const ATTRIBUTES = [
        'align', 'alt', 'bgcolor', 'border', 'cellpadding', 'cellspacing', 'class',
        'color', 'colspan', 'dir', 'face', 'height', 'id', 'lang', 'rowspan', 'size',
        'style', 'title', 'valign', 'width',
    ];

    public static function document(string $html, string $text, bool $showImages): string
    {
        $markup = '';
        $styles = '';
        $bodyAttributes = '';
        if (trim($html) !== '' && strlen($html) <= 2000000) {
            $document = new DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $body = $document->getElementsByTagName('body')->item(0);
            if ($body) {
                $markup = self::children($body, $showImages);
                $bodyAttributes = self::attributes($body);
            }
            foreach ($document->getElementsByTagName('style') as $style) {
                if (! str_contains($style->textContent, '<')) {
                    $styles .= $style->textContent."\n";
                }
            }
        }

        return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<style>html{color-scheme:light}body{margin:0;font:15px/1.55 Arial,sans-serif;color:#222;overflow-wrap:anywhere}'
            .'img{max-width:100%}.email-plain-text{white-space:pre-wrap}</style>'
            .'<style>'.$styles.'</style></head><body'.$bodyAttributes.'>'
            .(trim($markup) !== '' ? $markup : '<div class="email-plain-text">'.e($text).'</div>')
            .'</body></html>';
    }

    private static function children(DOMNode $node, bool $showImages): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= self::render($child, $showImages);
        }

        return $html;
    }

    private static function render(DOMNode $node, bool $showImages): string
    {
        if ($node instanceof DOMText) {
            return e($node->data);
        }
        if (! $node instanceof DOMElement || in_array($node->tagName, [
            'script', 'style', 'head', 'title', 'noscript', 'iframe', 'object', 'embed',
            'svg', 'math', 'template', 'form', 'textarea', 'select', 'button',
        ], true)) {
            return '';
        }
        $tag = $node->tagName;
        if (! in_array($tag, self::TAGS, true)) {
            return self::children($node, $showImages);
        }
        $attributes = self::attributes($node);
        if ($tag === 'img') {
            $src = trim($node->getAttribute('src'));
            if (preg_match('~^data:image/(?:png|gif|jpeg|webp);base64,[a-z0-9+/=\r\n]+$~iD', $src)
                || ($showImages && str_starts_with(strtolower($src), 'https://') && filter_var($src, FILTER_VALIDATE_URL))) {
                return '<img'.$attributes.' src="'.e($src).'" referrerpolicy="no-referrer">';
            }

            return e($node->getAttribute('alt'));
        }

        $content = self::children($node, $showImages);
        if ($tag === 'a') {
            $href = trim($node->getAttribute('href'));
            if (! ((preg_match('~^https?://~i', $href) && filter_var($href, FILTER_VALIDATE_URL))
                || (strncasecmp($href, 'mailto:', 7) === 0 && filter_var(substr($href, 7), FILTER_VALIDATE_EMAIL)))) {
                return $content;
            }
            $attributes .= ' href="'.e($href).'" target="_blank" rel="noopener noreferrer"';
        }
        if (in_array($tag, ['br', 'col', 'hr'], true)) {
            return '<'.$tag.$attributes.'>';
        }

        return '<'.$tag.$attributes.'>'.$content.'</'.$tag.'>';
    }

    private static function attributes(DOMElement $node): string
    {
        $attributes = '';
        foreach (self::ATTRIBUTES as $attribute) {
            if ($node->hasAttribute($attribute)) {
                $attributes .= ' '.$attribute.'="'.e($node->getAttribute($attribute)).'"';
            }
        }

        return $attributes;
    }
}
