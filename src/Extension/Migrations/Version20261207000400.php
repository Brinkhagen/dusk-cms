<?php

declare(strict_types=1);

namespace Dusk\Extension\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261207000400 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $this->table('extension_catalog');
        if (!isset($this->connection->createSchemaManager()->listTableColumns($table)['theme_profile'])) {
            $this->addSql("ALTER TABLE $table ADD theme_profile VARCHAR(20) NULL");
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
