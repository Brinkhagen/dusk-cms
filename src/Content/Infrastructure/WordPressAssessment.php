<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

final class WordPressAssessment
{
    public const int MAX_BYTES = 4 * 1024 * 1024;
    private const int MAX_ITEMS = 5000;
    private const array CANDIDATE_STATUSES = ['publish', 'draft', 'pending', 'private', 'future'];
    private const array LAYOUT_KEYS = [
        '_elementor_data', '_fl_builder_data', '_et_pb_use_builder', '_wpb_vc_js_status',
    ];

    /** @return array{pages: int, posts: int, attachments: int, skipped: int, layoutReview: int} */
    public static function inspect(string $export): array
    {
        if ($export === '' || strlen($export) > self::MAX_BYTES || !mb_check_encoding($export, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid WordPress export.');
        }

        $document = new DOMDocument();
        if (
            !$document->loadXML($export, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null
        ) {
            throw new InvalidArgumentException('Invalid WordPress XML.');
        }

        $root = $document->documentElement;
        $channel = $root?->getElementsByTagName('channel')->item(0);
        $version = $channel?->getElementsByTagNameNS('*', 'wxr_version')->item(0);
        $namespace = $version->namespaceURI ?? '';
        if (
            $root?->tagName !== 'rss' || !$channel instanceof DOMElement || $channel->parentNode !== $root
            || !$version instanceof DOMElement || $version->parentNode !== $channel
            || preg_match('~\Ahttps?://wordpress\.org/export/(1\.[012])/\z~', $namespace, $match) !== 1
            || trim($version->textContent) !== $match[1]
        ) {
            throw new InvalidArgumentException('Unsupported WordPress export version.');
        }
        $report = ['pages' => 0, 'posts' => 0, 'attachments' => 0, 'skipped' => 0, 'layoutReview' => 0];
        $items = 0;
        foreach ($channel->childNodes as $item) {
            if (!$item instanceof DOMElement || $item->tagName !== 'item') {
                continue;
            }

            if (++$items > self::MAX_ITEMS) {
                throw new InvalidArgumentException('The WordPress export has too many items.');
            }

            $type = self::field($item, $namespace, 'post_type');
            if ($type === 'attachment') {
                ++$report['attachments'];
                continue;
            }
            if (
                !in_array($type, ['page', 'post'], true)
                || !in_array(self::field($item, $namespace, 'status'), self::CANDIDATE_STATUSES, true)
                || self::field($item, $namespace, 'post_password') !== ''
            ) {
                ++$report['skipped'];
                continue;
            }

            ++$report[$type === 'page' ? 'pages' : 'posts'];
            foreach ($item->getElementsByTagNameNS($namespace, 'postmeta') as $metadata) {
                if (in_array(self::field($metadata, $namespace, 'meta_key'), self::LAYOUT_KEYS, true)) {
                    ++$report['layoutReview'];
                    break;
                }
            }
        }

        return $report;
    }

    private static function field(DOMElement $element, string $namespace, string $name): string
    {
        return trim($element->getElementsByTagNameNS($namespace, $name)->item(0)->textContent ?? '');
    }
}
