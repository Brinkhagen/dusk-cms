<?php

declare(strict_types=1);

namespace Dusk\Audit\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261204000300 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $this->table('audit_events');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $table (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                event VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                actor CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                target CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                occurred_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
