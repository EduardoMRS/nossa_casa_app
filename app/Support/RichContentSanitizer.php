<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class RichContentSanitizer
{
    /** @var array<int, string> */
    private const DROP_WITH_CONTENT = [
        'script',
        'style',
        'object',
        'embed',
        'applet',
        'form',
        'input',
        'button',
        'textarea',
        'select',
        'option',
        'meta',
        'link',
        'base',
        'head',
        'title',
        'svg',
        'math',
    ];

    /** @var array<string, array<int, string>> */
    private const ALLOWED_TAGS = [
        'p' => ['class', 'style'],
        'br' => [],
        'hr' => ['class'],
        'h1' => ['class', 'style'],
        'h2' => ['class', 'style'],
        'h3' => ['class', 'style'],
        'h4' => ['class', 'style'],
        'h5' => ['class', 'style'],
        'h6' => ['class', 'style'],
        'strong' => ['class', 'style'],
        'b' => ['class', 'style'],
        'em' => ['class', 'style'],
        'i' => ['class', 'style'],
        'u' => ['class', 'style'],
        's' => ['class', 'style'],
        'del' => ['class', 'style'],
        'ins' => ['class', 'style'],
        'mark' => ['class', 'style'],
        'small' => ['class', 'style'],
        'sub' => [],
        'sup' => [],
        'blockquote' => ['class', 'style'],
        'pre' => ['class'],
        'code' => ['class'],
        'ul' => ['class', 'style'],
        'ol' => ['class', 'style', 'start'],
        'li' => ['class', 'style'],
        'dl' => ['class'],
        'dt' => ['class'],
        'dd' => ['class'],
        'table' => ['class', 'style'],
        'thead' => ['class'],
        'tbody' => ['class'],
        'tfoot' => ['class'],
        'tr' => ['class'],
        'th' => ['class', 'style', 'colspan', 'rowspan'],
        'td' => ['class', 'style', 'colspan', 'rowspan'],
        'div' => ['class', 'style'],
        'span' => ['class', 'style'],
        'section' => ['class', 'style'],
        'article' => ['class', 'style'],
        'details' => ['class', 'open'],
        'summary' => ['class'],
        'figure' => ['class', 'style'],
        'figcaption' => ['class', 'style'],
        'a' => ['href', 'title', 'target', 'rel', 'class', 'style'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'loading', 'class', 'style'],
        'video' => ['src', 'controls', 'preload', 'poster', 'width', 'height', 'class', 'style'],
        'audio' => ['src', 'controls', 'preload', 'class'],
        'source' => ['src', 'type'],
        'iframe' => ['src', 'title', 'width', 'height', 'allow', 'allowfullscreen', 'loading', 'referrerpolicy', 'class', 'style'],
    ];

    /** @var array<int, string> */
    private const ALLOWED_IFRAME_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'youtube-nocookie.com',
        'www.youtube-nocookie.com',
        'player.vimeo.com',
        'open.spotify.com',
    ];

    /** @var array<int, string> */
    private const ALLOWED_CSS_PROPERTIES = [
        'color',
        'background-color',
        'text-align',
        'font-size',
        'font-weight',
        'font-style',
        'text-decoration',
        'line-height',
        'letter-spacing',
        'padding',
        'padding-top',
        'padding-right',
        'padding-bottom',
        'padding-left',
        'margin',
        'margin-top',
        'margin-right',
        'margin-bottom',
        'margin-left',
        'border',
        'border-color',
        'border-radius',
        'max-width',
        'width',
        'height',
        'display',
        'gap',
    ];

    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $previousErrorHandling = libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!doctype html><html><body><div id="__rich_root__">'.$html.'</div></body></html>';
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorHandling);

        $root = $dom->getElementById('__rich_root__');
        if (! $root) {
            return '';
        }

        $this->sanitizeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return $output;
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);
                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $parent->removeChild($child);
                continue;
            }

            if (! array_key_exists($tag, self::ALLOWED_TAGS)) {
                $this->sanitizeChildren($child);
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }

            if ($tag === 'iframe') {
                $src = trim($child->getAttribute('src'));
                if (! $this->isAllowedIframeSrc($src)) {
                    $parent->removeChild($child);
                    continue;
                }
            }

            $this->sanitizeAttributes($child, $tag);
            $this->sanitizeChildren($child);
        }
    }

    private function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowed = self::ALLOWED_TAGS[$tag] ?? [];
        $attributes = [];

        foreach ($element->attributes as $attribute) {
            $attributes[] = $attribute->name;
        }

        foreach ($attributes as $attrName) {
            $lower = strtolower($attrName);

            if (str_starts_with($lower, 'on') || ! in_array($lower, $allowed, true)) {
                $element->removeAttribute($attrName);
                continue;
            }

            $value = trim($element->getAttribute($attrName));

            if ($lower === 'href') {
                if (! $this->isSafeUrl($value, allowMailto: true)) {
                    $element->removeAttribute($attrName);
                }
                continue;
            }

            if ($lower === 'src' || $lower === 'poster') {
                if (! $this->isSafeUrl($value, allowMailto: false)) {
                    $element->removeAttribute($attrName);
                }
                continue;
            }

            if ($lower === 'style') {
                $cleanedStyle = $this->sanitizeInlineStyle($value);
                if ($cleanedStyle === '') {
                    $element->removeAttribute($attrName);
                } else {
                    $element->setAttribute($attrName, $cleanedStyle);
                }
                continue;
            }

            if ($lower === 'target') {
                if (! in_array($value, ['_blank', '_self'], true)) {
                    $element->removeAttribute($attrName);
                } elseif ($value === '_blank') {
                    $element->setAttribute('rel', 'noopener noreferrer');
                }
            }
        }
    }

    private function isSafeUrl(string $url, bool $allowMailto): bool
    {
        if ($url === '') {
            return false;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        if (str_starts_with($url, '#')) {
            return true;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $allowedSchemes = $allowMailto ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'];

        return in_array($scheme, $allowedSchemes, true);
    }

    private function isAllowedIframeSrc(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $scheme === 'https' && in_array($host, self::ALLOWED_IFRAME_HOSTS, true);
    }

    private function sanitizeInlineStyle(string $style): string
    {
        $declarations = array_filter(array_map('trim', explode(';', $style)));
        $safe = [];

        foreach ($declarations as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);

            if (! in_array($property, self::ALLOWED_CSS_PROPERTIES, true)) {
                continue;
            }

            if (preg_match('/url\s*\(|expression\s*\(|javascript:|@import/i', $value)) {
                continue;
            }

            $safe[] = "{$property}: {$value}";
        }

        return implode('; ', $safe);
    }
}
