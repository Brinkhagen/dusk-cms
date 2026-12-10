<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use UnexpectedValueException;

/**
 * Read-only public post listing. The caller owns the database connection.
 */
final class PublishedPostQuery
{
    /**
     * @return list<array{id: string, slug: string, title: string, summary: string, category: string,
     *     cover: array{id: string, alt: string, width: int, height: int}|null}>
     */
    public static function fetch(
        Connection $database,
        DatabaseConfig $config,
        string $before,
        string $category,
        string $tag,
        ContentLanguage $language = ContentLanguage::English,
    ): array {
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $links = $config->table('content_revision_terms');
        $terms = $config->table('content_terms');
        $blocks = $config->table('content_revision_blocks');
        $assets = $config->table('media_assets');
        $rows = $database->fetchAllAssociative(
            "SELECT p.public_id id, p.slug, r.title, LEFT(r.body, 240) summary,
                    (SELECT tc.slug FROM $links lc JOIN $terms tc ON tc.id = lc.term_id
                     WHERE lc.revision_id = r.id AND tc.taxonomy = 'category' ORDER BY tc.slug LIMIT 1) topic,
                    a.public_id cover, a.alt, a.width, a.height
             FROM (
                 SELECT i.public_id, t.slug, r.id revision_id
                 FROM $items i JOIN $translations t ON t.item_id = i.id
                 JOIN $revisions r ON r.translation_id = t.id AND r.id = t.published_revision_id
                 LEFT JOIN $trash x ON x.translation_id = t.id
                 WHERE i.content_type = ? AND t.locale = ? AND i.public_id < ? AND x.translation_id IS NULL
                 AND (? = 0 OR EXISTS (SELECT 1 FROM $links lc JOIN $terms tc ON tc.id = lc.term_id
                      WHERE lc.revision_id = r.id AND tc.taxonomy = 'category'
                        AND tc.slug = CONVERT(? USING ascii) COLLATE ascii_bin))
                 AND (? = 0 OR EXISTS (SELECT 1 FROM $links lt JOIN $terms tt ON tt.id = lt.term_id
                      WHERE lt.revision_id = r.id AND tt.taxonomy = 'tag'
                        AND tt.slug = CONVERT(? USING ascii) COLLATE ascii_bin))
                 ORDER BY i.public_id DESC LIMIT 51
             ) p
             JOIN $revisions r ON r.id = p.revision_id
             LEFT JOIN $assets a ON a.id = (
                 SELECT b.asset_id FROM $blocks b
                 WHERE b.revision_id = r.id AND b.kind = 'image' ORDER BY b.block_order LIMIT 1
             )
             ORDER BY p.public_id DESC",
            [
                ContentKind::Post->value, $language->value, $before === '' ? '~' : $before,
                $category === '' ? 0 : 1, $category, $tag === '' ? 0 : 1, $tag,
            ],
        );

        return array_map(static fn (array $row): array => [
            'id' => self::text($row['id']),
            'slug' => self::text($row['slug']),
            'title' => self::text($row['title']),
            'summary' => trim(self::text($row['summary'])),
            'category' => $row['topic'] === null ? '' : self::text($row['topic']),
            'cover' => $row['cover'] === null ? null : [
                'id' => self::text($row['cover']),
                'alt' => self::text($row['alt']),
                'width' => is_numeric($row['width']) ? (int) $row['width'] : 0,
                'height' => is_numeric($row['height']) ? (int) $row['height'] : 0,
            ],
        ], $rows);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new UnexpectedValueException('Invalid content column.');
    }
}
