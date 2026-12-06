<?php

declare(strict_types=1);

namespace Dusk\Content\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261206000200 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $terms = $this->table('content_terms');
        $links = $this->table('content_revision_terms');
        $revisions = $this->table('content_revisions');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $terms (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                taxonomy VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                slug VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                UNIQUE (taxonomy, slug)
            ) ENGINE=InnoDB
            SQL);
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $links (
                revision_id BIGINT UNSIGNED NOT NULL,
                term_id BIGINT UNSIGNED NOT NULL,
                PRIMARY KEY (revision_id, term_id),
                FOREIGN KEY (revision_id) REFERENCES $revisions(id),
                FOREIGN KEY (term_id) REFERENCES $terms(id)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
