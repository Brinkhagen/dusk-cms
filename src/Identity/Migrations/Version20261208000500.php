<?php

declare(strict_types=1);

namespace Dusk\Identity\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261208000500 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $this->table('admin_sessions');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $table (
                id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
                account CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                started BIGINT UNSIGNED NOT NULL,
                expires BIGINT UNSIGNED NOT NULL,
                INDEX session_account (account, expires),
                INDEX session_expiry (expires)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
