<?php

declare(strict_types=1);

namespace Dusk\Extension\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261207000300 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $this->table('extension_trusted_reference');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $table (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                revision INT UNSIGNED NOT NULL,
                approved_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL
            ) ENGINE=InnoDB
            SQL);
        $this->addSql("INSERT INTO $table (id, revision, approved_digest) VALUES (1, 0, NULL)
            ON DUPLICATE KEY UPDATE id = 1");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
