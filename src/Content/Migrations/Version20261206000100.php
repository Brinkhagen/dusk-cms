<?php

declare(strict_types=1);

namespace Dusk\Content\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261206000100 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $trash = $this->table('content_trash');
        $translations = $this->table('content_translations');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $trash (
                translation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                actor CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                trashed_at DATETIME(6) NOT NULL,
                FOREIGN KEY (translation_id) REFERENCES $translations(id)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
