<?php

declare(strict_types=1);

namespace Dusk\Theme\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261208000400 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $this->table('theme_collection');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $table (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                revision INT UNSIGNED NOT NULL,
                active_theme VARCHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                settings TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4
            SQL);
        $this->addSql("INSERT INTO $table (id, revision, active_theme, settings)
            VALUES (1, 0, 'brinkhagen.default', '{\"schema\":1,\"themes\":[]}') ON DUPLICATE KEY UPDATE id = 1");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
