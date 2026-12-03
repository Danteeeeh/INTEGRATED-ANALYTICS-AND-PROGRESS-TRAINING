<?php

namespace App\Services;

/**
 * Allowlist HTML cleaner for question, choice and explanation rich text.
 *
 * Those fields are rendered with {!! !!} so instructors can use basic
 * formatting, which also means a stored <script> or onerror= would execute
 * in every student's browser. This keeps the formatting tags and drops
 * everything executable. Applied where questions are saved AND where they
 * are rendered, so rows stored before this existed are cleaned too.
 *
 * Uses DOMDocument (ext-dom, already required by Laravel) — no new package.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr', 'b', 'strong', 'i', 'em', 'u', 's', 'strike',
        'sub', 'sup', 'ul', 'ol', 'li', 'span', 'div', 'blockquote',
        'pre', 'code', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'small', 'mark',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'caption',
        'a', 'img', 'figure', 'figcaption',
    ];

    /** Removed together with their contents, not unwrapped. */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'select', 'textarea', 'option',
        'meta', 'link', 'base', 'noscript', 'template', 'svg', 'math',
    ];

    private const ALLOWED_ATTRIBUTES = [
        'href', 'src', 'alt', 'title', 'width', 'height', 'style', 'class',
        'colspan', 'rowspan', 'start', 'type', 'target', 'rel', 'align',
    ];

    public function clean(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '' || ! str_contains($html, '<')) {
            return $html;
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<!DOCTYPE html><html><body>'.$this->encodeUtf8($html).'</body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($doc);
        foreach (iterator_to_array($xpath->query('//comment()')) as $comment) {
            $comment->parentNode?->removeChild($comment);
        }

        foreach (iterator_to_array($doc->getElementsByTagName('*')) as $element) {
            if ($element->parentNode === null) {
                continue; // already removed together with a parent
            }

            $tag = strtolower($element->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $element->parentNode->removeChild($element);
                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                $this->unwrap($element);
                continue;
            }

            $this->cleanAttributes($element, $tag);
        }

        $body = $doc->getElementsByTagName('body')->item(0);
        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    /** Keep the children of an unknown tag, drop the tag itself. */
    private function unwrap(\DOMElement $element): void
    {
        $parent = $element->parentNode;

        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private function cleanAttributes(\DOMElement $element, string $tag): void
    {
        foreach (iterator_to_array($element->attributes) as $attr) {
            $name = strtolower($attr->name);

            if (str_starts_with($name, 'on') || ! in_array($name, self::ALLOWED_ATTRIBUTES, true)) {
                $element->removeAttribute($attr->name);
                continue;
            }

            if ($name === 'href' || $name === 'src') {
                if (! $this->safeUrl($attr->value, $tag === 'img' && $name === 'src')) {
                    $element->removeAttribute($attr->name);
                }
                continue;
            }

            if ($name === 'target' && $attr->value !== '_blank') {
                $element->removeAttribute($attr->name);
                continue;
            }

            if ($name === 'style') {
                $clean = $this->cleanStyle($attr->value);
                if ($clean === '') {
                    $element->removeAttribute('style');
                } else {
                    $element->setAttribute('style', $clean);
                }
            }
        }

        if ($tag === 'a' && $element->hasAttribute('href')) {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private function safeUrl(string $url, bool $allowDataImage): bool
    {
        // Browsers ignore control characters inside schemes ("java\tscript:").
        $probe = strtolower(preg_replace('/[\x00-\x20]+/', '', $url) ?? '');

        if ($allowDataImage && preg_match('/^data:image\/(png|jpe?g|gif|webp);base64,/', $probe)) {
            return true;
        }

        if (preg_match('/^(https?:|mailto:|tel:)/', $probe)) {
            return true;
        }

        // Relative URLs and fragments carry no scheme.
        return ! preg_match('/^[a-z][a-z0-9+.-]*:/', $probe);
    }

    private function cleanStyle(string $style): string
    {
        // Comments and CSS escapes can hide keywords from the checks below.
        $style = preg_replace('/\/\*.*?\*\//s', '', $style) ?? '';
        $style = str_replace('\\', '', $style);

        $style = preg_replace('/expression\s*\([^)]*\)/i', '', $style) ?? '';
        $style = preg_replace('/(javascript|vbscript|data)\s*:/i', '', $style) ?? '';
        $style = preg_replace('/(behavior|-moz-binding)\s*:[^;]*/i', '', $style) ?? '';
        $style = str_ireplace('@import', '', $style);

        // url() only towards http(s); anything else (data:, javascript:) goes.
        $style = preg_replace_callback('/url\s*\(\s*([\'"]?)(.*?)\1\s*\)/i', function ($m) {
            return preg_match('/^https?:\/\//i', trim($m[2])) ? $m[0] : '';
        }, $style) ?? '';

        return trim($style);
    }

    /**
     * loadHTML assumes Latin-1 unless told otherwise; numeric entities keep
     * UTF-8 (e.g. Filipino/Chinese question text) intact without the deprecated
     * mb_convert_encoding('HTML-ENTITIES') trick.
     */
    private function encodeUtf8(string $html): string
    {
        return mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
    }
}