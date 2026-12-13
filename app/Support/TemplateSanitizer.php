<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Allow-list sanitiser for email template bodies (D-004, F-03). Keeps what the Quill
 * editor produces (paragraphs, inline formatting, lists as real ul/ol, links, headings, quotes) and
 * {{ tokens }} (plain text). Harmless pasted tags (h4-h6, sub/sup, code, tables…) are
 * unwrapped so their text survives; scripts, event handlers, javascript: URLs, iframes,
 * inline styles and non-Quill classes are removed.
 */
class TemplateSanitizer
{
    /** Longest body accepted; also the sanitiser's input cap, so nothing is cut silently. */
    public const MAX_LENGTH = 100_000;

    /** Disallowed but harmless elements whose text is kept (the tag itself is removed). */
    private const UNWRAPPED_ELEMENTS = [
        'h4', 'h5', 'h6', 'sub', 'sup', 'small', 'big', 'mark', 'abbr', 'cite', 'q', 'dfn', 'kbd', 'samp', 'var',
        'code', 'pre', 'tt', 'del', 'ins', 'strike', 'font', 'center', 'div', 'section', 'article', 'header',
        'footer', 'main', 'aside', 'nav', 'address', 'figure', 'figcaption', 'dl', 'dt', 'dd',
        'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'label', 'time', 'o:p',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(mixed $html): string
    {
        if (! is_string($html) || $html === '') {
            return '';
        }

        // Normalise first so the sanitiser sees (and has the final say on) the rebuilt
        // markup, and a second clean() is a no-op.
        $clean = self::sanitizer()->sanitize(QuillListNormalizer::normalize($html));

        // Link fixes run on the sanitised markup (so they see which hrefs survived) and the
        // result is sanitised once more. Nothing to fix means no extra work and no change.
        $fixed = LinkTokenNormalizer::normalize($clean);

        return $fixed === $clean ? $clean : self::sanitizer()->sanitize($fixed);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(self::MAX_LENGTH)
            // Same schemes as the editor's link format (resources/js/template-editor.js).
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks(false)
            ->withAttributeSanitizer(self::quillClassesOnly());

        foreach (['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'h1', 'h2', 'h3', 'blockquote', 'ol', 'ul'] as $element) {
            $config = $config->allowElement($element);
        }

        // Harmless containers that pasted content (Word, web pages) brings in: remove the
        // tag but keep its text, so "1<sup>st</sup>" saves as "1st", not "1". Anything not
        // listed here or allowed above (script, style, iframe, object, form, svg…) is
        // dropped together with its contents, which is the sanitiser's default.
        foreach (self::UNWRAPPED_ELEMENTS as $element) {
            $config = $config->blockElement($element);
        }

        $config = $config
            // Quill's flat data-list lists are rebuilt as nested ul/ol by QuillListNormalizer
            // before this runs, so list items need no attributes of their own.
            ->allowElement('li')
            ->allowElement('a', ['href', 'target', 'rel'])
            ->allowElement('span')
            ->allowAttribute('class', ['p', 'li', 'span', 'h1', 'h2', 'h3', 'blockquote']);

        return self::$sanitizer = new HtmlSanitizer($config);
    }

    /**
     * Class tokens are kept only when they are Quill's own (ql-indent-1, ql-align-center…),
     * so a body can't pull in layout-breaking app classes such as position-fixed or d-none.
     */
    private static function quillClassesOnly(): AttributeSanitizerInterface
    {
        return new class implements AttributeSanitizerInterface
        {
            public function getSupportedElements(): ?array
            {
                return null;
            }

            public function getSupportedAttributes(): ?array
            {
                return ['class'];
            }

            public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
            {
                $kept = array_filter(
                    preg_split('/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY),
                    fn (string $class) => preg_match('/^ql-[a-z0-9-]+$/', $class) === 1,
                );

                return $kept ? implode(' ', $kept) : null;
            }
        };
    }
}
