<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

final class EmailReplyMarkup
{
    private const TAGS = [
        'p' => 'p', 'div' => 'div', 'br' => 'br', 'b' => 'strong', 'strong' => 'strong',
        'i' => 'em', 'em' => 'em', 'u' => 'u', 's' => 's', 'strike' => 's',
        'ul' => 'ul', 'ol' => 'ol', 'li' => 'li', 'blockquote' => 'blockquote', 'a' => 'a',
    ];

    public static function clean(string $source): string
    {
        if (trim($source) === '') {
            return '';
        }

        $document = new DOMDocument();
        $document->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$source.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $document->getElementsByTagName('body')->item(0);

        return $body ? self::children($body) : '';
    }

    public static function text(string $markup): string
    {
        $withLines = str_replace(['<br>', '</p>', '</div>', '</li>', '</blockquote>'], "\n", $markup);

        return preg_replace('/^[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+$/u', '',
            html_entity_decode(strip_tags($withLines), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
    }

    private static function children(DOMNode $parent): string
    {
        $markup = '';
        foreach ($parent->childNodes as $node) {
            $markup .= self::node($node);
        }

        return $markup;
    }

    private static function node(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return e($node->data);
        }
        if (! $node instanceof DOMElement || in_array($node->tagName, [
            'script', 'style', 'svg', 'math', 'iframe', 'object', 'embed', 'template',
            'title', 'textarea', 'noscript',
        ], true)) {
            return '';
        }
        $content = self::children($node);
        $tag = self::TAGS[$node->tagName] ?? null;

        return match ($tag) {
            null => $content,
            'br' => '<br>',
            'a' => self::link($node, $content),
            default => '<'.$tag.'>'.$content.'</'.$tag.'>',
        };
    }

    private static function link(DOMElement $node, string $content): string
    {
        $url = trim($node->getAttribute('href'));
        $isWebLink = preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL);
        $isEmailLink = strncasecmp($url, 'mailto:', 7) === 0 && filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL);

        return $isWebLink || $isEmailLink
            ? '<a href="'.e($url).'" target="_blank" rel="noopener noreferrer">'.$content.'</a>'
            : $content;
    }
}
