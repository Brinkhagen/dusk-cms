<?php

declare(strict_types=1);

namespace Dusk\Tests\Database;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204000100 extends AbstractMigration
{
    public const string CREATE_FIXTURE = <<<'SQL'
        CREATE TABLE IF NOT EXISTS dusk_test_fixture (
            id INT NOT NULL PRIMARY KEY,
            label VARCHAR(100) NOT NULL,
            occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
        SQL;

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql(self::CREATE_FIXTURE);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
