<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/**
 * Keeps links from swallowing generated content (T-024):
 * - a block token such as {{ volunteer_list }} inside an <a> is moved out of it, so the
 *   generated status headings and names are not all turned into links;
 * - an <a> without an href (e.g. its href was removed by the sanitiser) is unwrapped,
 *   keeping its text.
 * Returns the input unchanged when there is nothing to fix. Run on sanitised markup and
 * sanitise again afterwards (see TemplateSanitizer::clean()).
 */
class LinkTokenNormalizer
{
    public static function normalize(string $html): string
    {
        if (! str_contains($html, '<a')) {
            return $html;
        }

        $parsed = HtmlFragment::load($html);
        if (! $parsed) {
            return $html;
        }
        [$doc, $root] = $parsed;

        $changed = false;
        $pattern = self::blockTokenPattern();

        foreach (iterator_to_array($doc->getElementsByTagName('a')) as $anchor) {
            foreach (self::tokenTextNodes($doc, $anchor, $pattern) as $text) {
                self::moveTokensOut($doc, $anchor, $text, $pattern);
                $changed = true;
            }
        }

        foreach (iterator_to_array($doc->getElementsByTagName('a')) as $anchor) {
            if (trim($anchor->getAttribute('href')) === '') {
                self::unwrap($anchor);
                $changed = true;
            }
        }

        return $changed ? HtmlFragment::save($doc, $root) : $html;
    }

    private static function blockTokenPattern(): string
    {
        $names = implode('|', array_map(fn ($t) => preg_quote($t, '/'), EmailGenerator::BLOCK_TOKENS));

        return '/\{\{\s*(?:'.$names.')\s*\}\}/';
    }

    /** @return list<DOMText> */
    private static function tokenTextNodes(DOMDocument $doc, DOMElement $anchor, string $pattern): array
    {
        $found = [];
        foreach ((new DOMXPath($doc))->query('.//text()', $anchor) as $text) {
            if ($text instanceof DOMText && preg_match($pattern, $text->data)) {
                $found[] = $text;
            }
        }

        return $found;
    }

    /** Split the text around each token and lift every token to just after its link. */
    private static function moveTokensOut(DOMDocument $doc, DOMElement $anchor, DOMText $text, string $pattern): void
    {
        $parts = preg_split('/('.trim($pattern, '/').')/', $text->data, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        // Work from the last token back so each split leaves earlier parts in place.
        $nodes = [];
        foreach ($parts as $part) {
            $node = $doc->createTextNode($part);
            $text->parentNode->insertBefore($node, $text);
            $nodes[] = $node;
        }
        $text->parentNode->removeChild($text);

        foreach (array_reverse($nodes) as $node) {
            if (preg_match($pattern, $node->data)) {
                self::liftAfter($anchor, $node);
            }
        }

        self::removeIfEmpty($anchor);
    }

    /**
     * Move $node out of $anchor: everything after it (up to the anchor) goes into shallow
     * copies of its ancestors placed after the anchor, and the node sits between the two.
     */
    private static function liftAfter(DOMElement $anchor, DOMNode $node): void
    {
        $current = $node;
        while ($current->parentNode !== $anchor->parentNode) {
            $parent = $current->parentNode;
            if ($current->nextSibling) {
                $clone = $parent->cloneNode(false);
                while ($current->nextSibling) {
                    $clone->appendChild($current->nextSibling);
                }
                $parent->parentNode->insertBefore($clone, $parent->nextSibling);
                self::removeIfEmpty($clone);
            }
            $current = $parent;
        }

        $anchor->parentNode->insertBefore($node, $anchor->nextSibling);
    }

    private static function removeIfEmpty(DOMNode $node): void
    {
        if ($node->parentNode && trim($node->textContent) === '') {
            $node->parentNode->removeChild($node);
        }
    }

    private static function unwrap(DOMElement $element): void
    {
        while ($element->firstChild) {
            $element->parentNode->insertBefore($element->firstChild, $element);
        }
        $element->parentNode->removeChild($element);
    }
}
