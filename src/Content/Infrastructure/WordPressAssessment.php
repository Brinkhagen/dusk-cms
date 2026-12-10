<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use DOMDocument;
use DOMElement;
use Dusk\Content\Domain\ContentBlocks;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\PageDraft;
use InvalidArgumentException;

/**
 * @phpstan-type WordPressDraft array{kind: ContentKind, draft: PageDraft, blocks: ContentBlocks}
 * @phpstan-type WordPressReport array{reportVersion: 1, wxrVersion: string, pages: int, posts: int, attachments: int,
 *     skipped: int, unsupportedType: int, unsupportedStatus: int, protectedContent: int, layoutReview: int,
 *     draftsReady: int, manualReview: int}
 */
final class WordPressAssessment
{
    public const int MAX_BYTES = 4 * 1024 * 1024;
    public const int MAX_DRAFTS = 100;
    public const int MAX_COVERS = 20;
    private const int MAX_ITEMS = 5000;
    private const string CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    private const array CANDIDATE_STATUSES = ['publish', 'draft', 'pending', 'private', 'future'];
    private const array LAYOUT_KEYS = [
        '_elementor_data', '_fl_builder_data', '_et_pb_use_builder', '_wpb_vc_js_status',
    ];

    /** @return WordPressReport */
    public static function inspect(string $export): array
    {
        return self::plan($export)['report'];
    }

    /**
     * @return array{report: WordPressReport, drafts: list<WordPressDraft>, covers: array<int, string>}
     */
    public static function plan(string $export): array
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
            'draftsReady' => 0,
            'manualReview' => 0,
        ];
        $drafts = [];
        $thumbnails = [];
        $attachments = [];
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
            $thumbnail = null;
            foreach ($item->childNodes as $metadata) {
                if (
                    !$metadata instanceof DOMElement || $metadata->namespaceURI !== $namespace
                    || $metadata->localName !== 'postmeta'
                ) {
                    continue;
                }
                $key = trim(self::field($metadata, $namespace, 'meta_key'));
                $knownLayout = $knownLayout || in_array($key, self::LAYOUT_KEYS, true);
                if ($key === '_thumbnail_id') {
                    if ($thumbnail !== null) {
                        throw new InvalidArgumentException('Ambiguous WordPress cover reference.');
                    }
                    $thumbnail = trim(self::field($metadata, $namespace, 'meta_value'));
                }
            }

            if ($type === 'attachment') {
                ++$report['attachments'];
                $attachment = trim(self::field($item, $namespace, 'post_id'));
                if (preg_match('/\A[1-9][0-9]{0,18}\z/', $attachment) === 1) {
                    $attachments[$attachment] = true;
                }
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
                ++$report['manualReview'];
                continue;
            }

            $title = self::field($item, null, 'title');
            $slug = trim(self::field($item, $namespace, 'post_name'));
            $body = self::field($item, self::CONTENT, 'encoded');
            try {
                $draft = new PageDraft($slug, $title, '');
                $blocks = WordPressText::blocks($body);
            } catch (InvalidArgumentException) {
                ++$report['manualReview'];
                continue;
            }
            if (++$report['draftsReady'] <= self::MAX_DRAFTS) {
                if ($thumbnail !== null && count($blocks->items) < ContentBlocks::MAX_BLOCKS) {
                    $thumbnails[count($drafts)] = $thumbnail;
                }
                $drafts[] = ['kind' => ContentKind::from($type), 'draft' => $draft, 'blocks' => $blocks];
            }
        }

        $report['skipped'] = $report['unsupportedType'] + $report['unsupportedStatus'] + $report['protectedContent'];

        $covers = [];
        foreach ($thumbnails as $index => $attachment) {
            if (isset($attachments[$attachment])) {
                $covers[$index] = $drafts[$index]['draft']->title;
            }
        }

        return ['report' => $report, 'drafts' => $drafts, 'covers' => $covers];
    }

    private static function field(DOMElement $element, ?string $namespace, string $name): string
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
