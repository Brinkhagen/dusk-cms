<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\ContentBlocks;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use InvalidArgumentException;
use UnexpectedValueException;

final class RevisionBlocks
{
    public static function assign(
        Connection $database,
        DatabaseConfig $config,
        mixed $revision,
        ContentBlocks $content,
    ): void {
        $blocks = $config->table('content_revision_blocks');
        $assets = $config->table('media_assets');
        foreach ($content->items as $order => $block) {
            $asset = null;
            if ($block['type'] === 'image') {
                $asset = $database->fetchOne("SELECT id FROM $assets WHERE public_id = ?", [$block['value']]);
                if ($asset === false) {
                    throw new InvalidArgumentException('Unknown image.');
                }
            }
            $database->insert($blocks, [
                'revision_id' => $revision,
                'block_order' => $order,
                'kind' => $block['type'],
                'text_value' => $asset === null ? $block['value'] : null,
                'asset_id' => $asset,
            ]);
        }
    }

    public static function copy(Connection $database, DatabaseConfig $config, mixed $source, mixed $target): void
    {
        $blocks = $config->table('content_revision_blocks');
        $database->executeStatement(
            "INSERT INTO $blocks (revision_id, block_order, kind, text_value, asset_id)
             SELECT ?, block_order, kind, text_value, asset_id FROM $blocks WHERE revision_id = ?",
            [$target, $source],
        );
    }

    /** @return list<array{type: string, value: string, alt: string}> */
    public static function read(Connection $database, DatabaseConfig $config, mixed $revision): array
    {
        $blocks = $config->table('content_revision_blocks');
        $assets = $config->table('media_assets');
        $rows = $database->fetchAllAssociative(
            "SELECT b.kind, b.text_value, a.public_id, a.alt FROM $blocks b
             LEFT JOIN $assets a ON a.id = b.asset_id
             WHERE b.revision_id = ? ORDER BY b.block_order",
            [$revision],
        );

        return array_map(static function (array $row): array {
            $type = $row['kind'];
            $value = $type === 'image' ? $row['public_id'] : $row['text_value'];
            $alt = $type === 'image' ? $row['alt'] : '';
            if (!is_string($type) || !is_string($value) || !is_string($alt)) {
                throw new UnexpectedValueException('Invalid stored content block.');
            }
            if ($type === 'link' && !ContentBlocks::isPublicLink($value)) {
                throw new UnexpectedValueException('Invalid stored link.');
            }

            return ['type' => $type, 'value' => $value, 'alt' => $alt];
        }, $rows);
    }
}
