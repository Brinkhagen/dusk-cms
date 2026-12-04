<?php

declare(strict_types=1);

namespace Dusk\Installer\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261204000100 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $users = $this->table('users');
        $owner = $this->table('installation_owner');

        // Each statement can be retried after DDL commits without a ledger update.
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $users (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
                email VARCHAR(254) COLLATE utf8mb4_bin NOT NULL UNIQUE,
                password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                created_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $owner (
                singleton_id TINYINT UNSIGNED NOT NULL PRIMARY KEY CHECK (singleton_id = 1),
                user_id BIGINT UNSIGNED NOT NULL UNIQUE,
                attempt CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                FOREIGN KEY (user_id) REFERENCES $users (id)
            ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
