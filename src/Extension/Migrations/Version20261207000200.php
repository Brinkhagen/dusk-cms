<?php

declare(strict_types=1);

namespace Dusk\Extension\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261207000200 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $this->table('extension_catalog');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $table (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                revision INT UNSIGNED NOT NULL,
                packages MEDIUMTEXT NOT NULL,
                notices TEXT NOT NULL
            ) ENGINE=InnoDB
            SQL);
        $this->addSql("INSERT INTO $table (id, revision, packages, notices) VALUES (1, 0, '[]', '[]')
            ON DUPLICATE KEY UPDATE id = 1");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
