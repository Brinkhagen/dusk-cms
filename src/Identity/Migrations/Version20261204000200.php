<?php

declare(strict_types=1);

namespace Dusk\Identity\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261204000200 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $access = $this->table('user_access');
        $users = $this->table('users');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $access (
                user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                enabled TINYINT UNSIGNED NOT NULL CHECK (enabled IN (0, 1)),
                FOREIGN KEY (user_id) REFERENCES $users (id)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
