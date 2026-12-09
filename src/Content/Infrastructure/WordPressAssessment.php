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

    /**
     * @return array{reportVersion: 1, wxrVersion: string, pages: int, posts: int, attachments: int,
     *     skipped: int, unsupportedType: int, unsupportedStatus: int, protectedContent: int, layoutReview: int}
     */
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
            || trim(self::field($channel, $namespace, 'wxr_version')) !== $match[1]
        ) {
            throw new InvalidArgumentException('Unsupported WordPress export version.');
        }
        $report = [
            'reportVersion' => 1,
            'wxrVersion' => $match[1],
            'pages' => 0,
            'posts' => 0,
            'attachments' => 0,
            'skipped' => 0,
            'unsupportedType' => 0,
            'unsupportedStatus' => 0,
            'protectedContent' => 0,
            'layoutReview' => 0,
        ];
        $items = 0;
        foreach ($channel->childNodes as $item) {
            if (!$item instanceof DOMElement || $item->tagName !== 'item') {
                continue;
            }

            if (++$items > self::MAX_ITEMS) {
                throw new InvalidArgumentException('The WordPress export has too many items.');
            }

            $type = trim(self::field($item, $namespace, 'post_type'));
            $passwordProtected = self::field($item, $namespace, 'post_password') !== '';
            $status = trim(self::field($item, $namespace, 'status'));
            $knownLayout = false;
            foreach ($item->childNodes as $metadata) {
                if (
                    $metadata instanceof DOMElement && $metadata->namespaceURI === $namespace
                    && $metadata->localName === 'postmeta'
                    && in_array(trim(self::field($metadata, $namespace, 'meta_key')), self::LAYOUT_KEYS, true)
                ) {
                    $knownLayout = true;
                }
            }

            if ($type === 'attachment') {
                ++$report['attachments'];
                continue;
            }
            if ($type !== 'page' && $type !== 'post') {
                ++$report['unsupportedType'];
                continue;
            }
            if ($passwordProtected) {
                ++$report['protectedContent'];
                continue;
            }
            if (!in_array($status, self::CANDIDATE_STATUSES, true)) {
                ++$report['unsupportedStatus'];
                continue;
            }

            ++$report[$type === 'page' ? 'pages' : 'posts'];
            if ($knownLayout) {
                ++$report['layoutReview'];
            }
        }

        $report['skipped'] = $report['unsupportedType'] + $report['unsupportedStatus'] + $report['protectedContent'];

        return $report;
    }

    private static function field(DOMElement $element, string $namespace, string $name): string
    {
        $value = null;
        foreach ($element->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->namespaceURI !== $namespace || $child->localName !== $name) {
                continue;
            }
            if ($value !== null || $child->childElementCount > 0) {
                throw new InvalidArgumentException('Ambiguous WordPress export field.');
            }
            $value = $child->textContent;
        }

        return $value ?? '';
    }
}
