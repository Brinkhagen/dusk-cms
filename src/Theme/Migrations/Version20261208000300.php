<?php

declare(strict_types=1);

namespace Dusk\Theme\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261208000300 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $this->table('theme_identity');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $table (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                revision INT UNSIGNED NOT NULL,
                settings TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4
            SQL);
        $this->addSql("INSERT INTO $table (id, revision, settings) VALUES (1, 0, '[]')
            ON DUPLICATE KEY UPDATE id = 1");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
