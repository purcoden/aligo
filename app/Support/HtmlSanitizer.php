<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Sanitizer HTML berbasis allowlist untuk isi artikel (editor WYSIWYG admin).
 *
 * Isi artikel dirender mentah ke halaman publik yang satu origin dengan panel
 * admin, jadi HTML dari editor tidak boleh dipercaya begitu saja: satu
 * <script>/onerror dari akun editor berhak rendah = eskalasi ke sesi admin.
 * Tag dan atribut di luar allowlist dibuang; elemen berbahaya (script, style,
 * iframe, object, dst.) dibuang BESERTA isinya; URL hanya boleh http(s),
 * mailto, tel, atau relatif.
 */
class HtmlSanitizer
{
    /** Tag yang dipertahankan. Selain ini di-unwrap (isi teksnya tetap). */
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr', 'div', 'span',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup', 'mark', 'small',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'a', 'img', 'figure', 'figcaption',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
    ];

    /** Dibuang beserta seluruh isinya. */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'link', 'meta', 'base', 'form', 'input', 'button', 'textarea', 'select',
        'svg', 'math', 'noscript', 'template', 'audio', 'video', 'source', 'canvas',
    ];

    /** Atribut per tag; '*' berlaku untuk semua tag yang diizinkan. */
    private const ALLOWED_ATTRIBUTES = [
        '*'   => ['class', 'title', 'dir', 'lang'],
        'a'   => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height'],
        'td'  => ['colspan', 'rowspan'],
        'th'  => ['colspan', 'rowspan', 'scope'],
    ];

    public static function clean(?string $html): string
    {
        $html = (string) $html;

        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        // Prefix XML supaya libxml membaca input sebagai UTF-8; <body> dibungkus
        // sendiri agar fragmen tanpa root tetap terurai utuh.
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><body>' . $html . '</body>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $dom->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return '';
        }

        self::sanitizeChildren($body);

        $out = '';
        foreach (iterator_to_array($body->childNodes) as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_COMMENT_NODE || $node->nodeType === XML_PI_NODE
                || $node->nodeType === XML_CDATA_SECTION_NODE) {
                $parent->removeChild($node);

                continue;
            }

            if (!$node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $parent->removeChild($node);

                continue;
            }

            self::sanitizeChildren($node);

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                // Tag tak dikenal: buang pembungkusnya, pertahankan isinya.
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            self::sanitizeAttributes($node, $tag);
        }
    }

    private static function sanitizeAttributes(DOMElement $el, string $tag): void
    {
        $allowed = array_merge(self::ALLOWED_ATTRIBUTES['*'], self::ALLOWED_ATTRIBUTES[$tag] ?? []);

        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);

            if (!in_array($name, $allowed, true)) {
                $el->removeAttribute($attr->name);

                continue;
            }

            if (in_array($name, ['href', 'src'], true) && !self::safeUrl($attr->value, $tag === 'img')) {
                $el->removeAttribute($attr->name);
            }
        }

        if ($tag === 'a') {
            if ($el->getAttribute('target') !== '' && $el->getAttribute('target') !== '_blank') {
                $el->removeAttribute('target');
            }

            if ($el->getAttribute('target') === '_blank') {
                $el->setAttribute('rel', 'noopener noreferrer');
            }
        }

        if ($tag === 'img') {
            $el->setAttribute('loading', 'lazy');
        }
    }

    private static function safeUrl(string $url, bool $isImage): bool
    {
        // Buang karakter kontrol/spasi yang dipakai menyamarkan "java\tscript:".
        $clean = preg_replace('/[\x00-\x20\x7F]+/u', '', $url) ?? '';

        if ($clean === '') {
            return false;
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $clean, $m)) {
            $scheme = strtolower($m[1]);

            return $isImage
                ? in_array($scheme, ['http', 'https'], true)
                : in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
        }

        // Tanpa skema: URL relatif / protocol-relative diterima.
        return true;
    }
}
