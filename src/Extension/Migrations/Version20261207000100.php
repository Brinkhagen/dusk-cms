<?php

declare(strict_types=1);

namespace Dusk\Extension\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261207000100 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $state = $this->table('extension_state');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $state (
                extension_id VARCHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                enabled TINYINT UNSIGNED NOT NULL,
                revision INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB
            SQL);
        $this->addSql("INSERT INTO $state (extension_id, enabled, revision) VALUES ('brinkhagen.reading-time', 1, 0)
            ON DUPLICATE KEY UPDATE extension_id = 'brinkhagen.reading-time'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
