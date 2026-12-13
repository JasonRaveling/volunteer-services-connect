<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Quill 2 stores every list as a flat <ol> whose items carry data-list="bullet|ordered"
 * and a ql-indent-N class for nesting. Mail clients ignore those attributes, so bullets
 * come out numbered. This rewrites such lists as real nested <ul>/<ol> markup, which is
 * also what Quill's clipboard reads back into bullets, numbers and indents when the
 * template is opened in the editor again.
 *
 * Lists without data-list items (already semantic) are left untouched. The output is
 * meant to go through TemplateSanitizer afterwards; this class does no sanitising.
 */
class QuillListNormalizer
{
    private const MAX_INDENT = 8;

    public static function normalize(string $html): string
    {
        // Cheap check first: most bodies have no Quill lists and are returned as-is.
        if (! str_contains($html, 'data-list')) {
            return $html;
        }

        $parsed = HtmlFragment::load($html);
        if (! $parsed) {
            return $html;
        }
        [$doc, $root] = $parsed;

        // Copy the list first: replacing nodes while iterating a live NodeList skips items.
        $lists = iterator_to_array($doc->getElementsByTagName('ol'));
        foreach ($lists as $list) {
            if (self::isQuillList($list)) {
                self::rebuild($doc, $list);
            }
        }

        return HtmlFragment::save($doc, $root);
    }

    private static function isQuillList(DOMElement $list): bool
    {
        foreach ($list->childNodes as $child) {
            if ($child instanceof DOMElement && $child->tagName === 'li' && $child->hasAttribute('data-list')) {
                return true;
            }
        }

        return false;
    }

    /** Replace one flat Quill list with nested ul/ol lists. */
    private static function rebuild(DOMDocument $doc, DOMElement $flat): void
    {
        $fragment = $doc->createDocumentFragment();
        /** @var list<array{list: DOMElement, level: int, tag: string}> $stack */
        $stack = [];

        foreach (iterator_to_array($flat->childNodes) as $item) {
            if (! $item instanceof DOMElement || $item->tagName !== 'li') {
                continue; // whitespace or stray nodes between items
            }

            $tag = $item->getAttribute('data-list') === 'ordered' ? 'ol' : 'ul';
            $level = self::indentOf($item);

            // Close lists that are deeper than this item.
            while ($stack !== [] && end($stack)['level'] > $level) {
                array_pop($stack);
            }

            // Same depth but the other list type: end that list and start a sibling.
            if ($stack !== [] && end($stack)['level'] === $level && end($stack)['tag'] !== $tag) {
                array_pop($stack);
            }

            // Open lists down to this item's depth (intermediate levels take its type).
            while ($stack === [] || end($stack)['level'] < $level) {
                // An indented first item still nests from level 0, so its depth is kept.
                $newLevel = $stack === [] ? 0 : end($stack)['level'] + 1;
                $list = $doc->createElement($tag);
                self::parentFor($doc, $fragment, $stack)->appendChild($list);
                $stack[] = ['list' => $list, 'level' => $newLevel, 'tag' => $tag];

            }

            end($stack)['list']->appendChild(self::cleanItem($item));
        }

        $flat->parentNode->replaceChild($fragment, $flat);
    }

    /** Where a new list goes: inside the last item of the current list, or at the top. */
    private static function parentFor(DOMDocument $doc, DOMNode $fragment, array $stack): DOMNode
    {
        if ($stack === []) {
            return $fragment;
        }

        $current = end($stack)['list'];
        $lastItem = $current->lastChild;

        if (! $lastItem instanceof DOMElement || $lastItem->tagName !== 'li') {
            // Indented with no item above it: hang it off an empty item so nesting holds.
            $lastItem = $current->appendChild($doc->createElement('li'));
        }

        return $lastItem;
    }

    private static function indentOf(DOMElement $item): int
    {
        if (preg_match('/(?:^|\s)ql-indent-(\d+)(?:\s|$)/', $item->getAttribute('class'), $m)) {
            return min((int) $m[1], self::MAX_INDENT);
        }

        return 0;
    }

    /** Strip Quill's list bookkeeping (data-list, ql-indent-N, the ql-ui marker span). */
    private static function cleanItem(DOMElement $item): DOMElement
    {
        $item->removeAttribute('data-list');

        $classes = trim(preg_replace('/(?:^|\s)ql-indent-\d+(?=\s|$)/', ' ', $item->getAttribute('class')));
        $classes === '' ? $item->removeAttribute('class') : $item->setAttribute('class', $classes);

        foreach (iterator_to_array($item->childNodes) as $child) {
            if ($child instanceof DOMElement && $child->tagName === 'span'
                && preg_match('/(?:^|\s)ql-ui(?:\s|$)/', $child->getAttribute('class'))) {
                $item->removeChild($child);
            }
        }

        return $item;
    }
}
