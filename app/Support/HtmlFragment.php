<?php

namespace App\Support;

use DOMDocument;
use DOMElement;

/** Parse and serialise an HTML body fragment (UTF-8) with DOMDocument. */
class HtmlFragment
{
    private const ROOT_ID = 'fragment-root';

    /** @return array{0: DOMDocument, 1: DOMElement}|null null if the markup could not be parsed */
    public static function load(string $html): ?array
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="'.self::ROOT_ID.'">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $doc->getElementById(self::ROOT_ID) : null;

        return $root ? [$doc, $root] : null;
    }

    public static function save(DOMDocument $doc, DOMElement $root): string
    {
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}
