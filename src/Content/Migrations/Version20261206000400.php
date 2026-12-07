<?php

declare(strict_types=1);

namespace Dusk\Content\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261206000400 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $blocks = $this->table('content_revision_blocks');
        $revisions = $this->table('content_revisions');
        $media = $this->table('media_assets');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $blocks (
                revision_id BIGINT UNSIGNED NOT NULL,
                block_order SMALLINT UNSIGNED NOT NULL,
                kind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                text_value TEXT NULL,
                asset_id BIGINT UNSIGNED NULL,
                PRIMARY KEY (revision_id, block_order),
                FOREIGN KEY (revision_id) REFERENCES $revisions(id),
                FOREIGN KEY (asset_id) REFERENCES $media(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
