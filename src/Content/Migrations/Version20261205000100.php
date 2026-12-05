<?php

declare(strict_types=1);

namespace Dusk\Content\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Dusk\Shared\Infrastructure\Database\PrefixedMigration;

final class Version20261205000100 extends PrefixedMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $items = $this->table('content_items');
        $translations = $this->table('content_translations');
        $revisions = $this->table('content_revisions');
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
                content_type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                author CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                created_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB
            SQL);
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $translations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                item_id BIGINT UNSIGNED NOT NULL,
                locale VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                slug VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                draft_revision_id BIGINT UNSIGNED NULL,
                published_revision_id BIGINT UNSIGNED NULL,
                UNIQUE (item_id, locale),
                UNIQUE (locale, slug),
                FOREIGN KEY (item_id) REFERENCES $items(id)
            ) ENGINE=InnoDB
            SQL);
        $this->addSql(<<<SQL
            CREATE TABLE IF NOT EXISTS $revisions (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                translation_id BIGINT UNSIGNED NOT NULL,
                public_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
                author CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                title VARCHAR(200) NOT NULL,
                body TEXT NOT NULL,
                created_at DATETIME(6) NOT NULL,
                FOREIGN KEY (translation_id) REFERENCES $translations(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
