<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use DOMDocument;
use DOMNode;
use DOMText;
use Dusk\Content\Domain\ContentBlocks;
use InvalidArgumentException;

final class WordPressText
{
    private const array OMIT = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math', 'form'];
    private const array BREAKS = ['p', 'div', 'section', 'article', 'blockquote', 'li', 'br', 'pre',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'caption', 'tr', 'td', 'th'];

    public static function blocks(string $html): ContentBlocks
    {
        if (trim($html) === '') {
            return new ContentBlocks([]);
        }
        $document = new DOMDocument();
        if (
            !$document->loadHTML(
                '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            )
        ) {
            throw new InvalidArgumentException('Unreadable WordPress content.');
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $text = $body === null ? '' : self::text($body);
        if (preg_match('~\[(?:/)?[a-z][a-z0-9_-]*(?:\s+[^\]]*)?/?\]~i', $text) === 1) {
            throw new InvalidArgumentException('WordPress shortcodes require review.');
        }
        $lines = preg_split('/\R/u', $text);
        $blocks = [];
        foreach ($lines ?: [] as $line) {
            $paragraph = trim(preg_replace('/[^\S\r\n]+/u', ' ', $line) ?? '');
            foreach (mb_str_split($paragraph, 2000, 'UTF-8') as $part) {
                if (trim($part) !== '') {
                    $blocks[] = ['type' => 'paragraph', 'value' => $part];
                }
            }
        }
        if ($blocks === []) {
            throw new InvalidArgumentException('This WordPress content needs manual conversion.');
        }

        return new ContentBlocks($blocks);
    }

    private static function text(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return $node->data;
        }
        $tag = $node->nodeName;
        if (in_array($tag, self::OMIT, true)) {
            return '';
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::text($child);
        }

        return in_array($tag, self::BREAKS, true) ? "\n" . $text . "\n" : $text;
    }
}
