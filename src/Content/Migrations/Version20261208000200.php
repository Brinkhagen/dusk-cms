<?php

declare(strict_types=1);

namespace Dusk\Content\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261208000200 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $seo = $this->table('content_revision_seo');
        $revisions = $this->table('content_revisions');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $seo (
                revision_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                meta_title VARCHAR(120) NOT NULL,
                meta_description VARCHAR(320) NOT NULL,
                allow_indexing TINYINT UNSIGNED NOT NULL,
                FOREIGN KEY (revision_id) REFERENCES $revisions (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
