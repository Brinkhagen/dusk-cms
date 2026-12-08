<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\SeoFields;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;

final class RevisionSeo
{
    public static function read(Connection $database, DatabaseConfig $config, mixed $revision): SeoFields
    {
        $table = $config->table('content_revision_seo');
        $row = $database->fetchAssociative(
            "SELECT meta_title, meta_description, allow_indexing FROM $table WHERE revision_id = ?",
            [$revision],
        );

        return $row === false
            ? new SeoFields()
            : SeoFields::parse([
                'title' => $row['meta_title'],
                'description' => $row['meta_description'],
                'index' => (bool) $row['allow_indexing'],
            ]);
    }

    public static function assign(Connection $database, DatabaseConfig $config, mixed $revision, SeoFields $seo): void
    {
        if ($seo->title !== '' || $seo->description !== '' || !$seo->index) {
            $database->insert($config->table('content_revision_seo'), [
                'revision_id' => $revision,
                'meta_title' => $seo->title,
                'meta_description' => $seo->description,
                'allow_indexing' => $seo->index ? 1 : 0,
            ]);
        }
    }
}
