<?php

declare(strict_types=1);

namespace Dusk\Theme\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261206000500 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $navigation = $this->table('theme_navigation');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $navigation (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                revision INT UNSIGNED NOT NULL,
                destinations TEXT NOT NULL
            ) ENGINE=InnoDB
            SQL);
        $this->addSql("INSERT INTO $navigation (id, revision, destinations) VALUES (1, 0, '[]')
            ON DUPLICATE KEY UPDATE id = 1");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
