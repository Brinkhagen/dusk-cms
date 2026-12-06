<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\PostTerms;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use UnexpectedValueException;

final readonly class RevisionTerms
{
    public static function assign(
        Connection $database,
        DatabaseConfig $config,
        mixed $revision,
        PostTerms $classification,
    ): void {
        $terms = $config->table('content_terms');
        $links = $config->table('content_revision_terms');
        $groups = ['category' => $classification->category === '' ? [] : [$classification->category],
            'tag' => $classification->tags];
        foreach ($groups as $taxonomy => $slugs) {
            foreach ($slugs as $slug) {
                $database->executeStatement(
                    "INSERT INTO $terms (taxonomy, slug) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
                    [$taxonomy, $slug],
                );
                $database->insert($links, ['revision_id' => $revision, 'term_id' => $database->lastInsertId()]);
            }
        }
    }

    public static function copy(Connection $database, DatabaseConfig $config, mixed $source, mixed $target): void
    {
        $links = $config->table('content_revision_terms');
        $database->executeStatement(
            "INSERT INTO $links (revision_id, term_id) SELECT ?, term_id FROM $links WHERE revision_id = ?",
            [$target, $source],
        );
    }

    public static function read(Connection $database, DatabaseConfig $config, mixed $revision): PostTerms
    {
        $terms = $config->table('content_terms');
        $links = $config->table('content_revision_terms');
        $rows = $database->fetchAllAssociative(
            "SELECT t.taxonomy, t.slug FROM $links l JOIN $terms t ON t.id = l.term_id
             WHERE l.revision_id = ? ORDER BY t.taxonomy, t.slug",
            [$revision],
        );
        $category = '';
        $tags = [];
        foreach ($rows as $row) {
            if (!is_string($row['slug'])) {
                throw new UnexpectedValueException('Invalid post classification.');
            }
            if ($row['taxonomy'] === 'category') {
                $category = $row['slug'];
            } elseif ($row['taxonomy'] === 'tag') {
                $tags[] = $row['slug'];
            }
        }

        return new PostTerms($category, implode(',', $tags));
    }
}
