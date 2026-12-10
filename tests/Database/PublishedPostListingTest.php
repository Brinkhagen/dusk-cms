<?php

declare(strict_types=1);

namespace Dusk\Tests\Database;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Infrastructure\PublishedPostQuery;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Shared\Infrastructure\Database\MigrationRunner;
use PHPUnit\Framework\TestCase;

final class PublishedPostListingTest extends TestCase
{
    private const array TABLES = [
        'content_revision_blocks', 'content_revision_terms', 'content_revision_seo', 'content_trash',
        'content_revisions', 'content_translations', 'content_items', 'content_terms', 'media_assets',
        'schema_migrations',
    ];

    public function testListsOnlyPublicSnapshotsWithStableCursorTaxonomyAndCover(): void
    {
        $environment = DatabaseConfig::fromEnvironment();
        self::assertSame('127.0.0.1', $environment->host);
        self::assertSame('dusk_test', $environment->name);
        self::assertSame('dusk_test', $environment->user);
        $config = new DatabaseConfig(
            $environment->host,
            $environment->port,
            $environment->name,
            $environment->user,
            $environment->password,
            'listing_' . bin2hex(random_bytes(5)) . '_',
        );
        $connection = DatabaseConnection::open($config);
        try {
            /** @var array<class-string<AbstractMigration>, string> $versions */
            $versions = require __DIR__ . '/../../migrations/versions.php';
            $chosen = array_filter(
                $versions,
                static fn (string $class): bool => str_contains($class, '\\Content\\')
                    || str_contains($class, '\\Media\\'),
                ARRAY_FILTER_USE_KEY,
            );
            new MigrationRunner()->migrate($config, $chosen);
            $this->seed($connection, $config);

            $listing = PublishedPostQuery::fetch($connection, $config, '', '', '');
            self::assertCount(51, $listing);
            self::assertSame(self::id(56), $listing[0]['id']);
            self::assertSame(self::id(6), $listing[50]['id']);
            self::assertSame('Published Post 56', $listing[0]['title']);
            self::assertSame('Published body', $listing[0]['summary']);
            self::assertSame([
                'id' => self::id(401), 'alt' => 'First cover', 'width' => 640, 'height' => 480,
            ], $listing[0]['cover']);
            self::assertNull($listing[1]['cover']);

            $rest = PublishedPostQuery::fetch($connection, $config, $listing[50]['id'], '', '');
            self::assertSame(array_map(self::id(...), [5, 4, 3, 2, 1]), array_column($rest, 'id'));
            $categories = PublishedPostQuery::fetch($connection, $config, '', 'news', '');
            self::assertSame(array_map(self::id(...), [56, 55]), array_column($categories, 'id'));
            $tags = PublishedPostQuery::fetch($connection, $config, '', '', 'featured');
            self::assertSame(array_map(self::id(...), [56, 54]), array_column($tags, 'id'));
            $both = PublishedPostQuery::fetch($connection, $config, '', 'news', 'featured');
            self::assertSame([self::id(56)], array_column($both, 'id'));
            self::assertSame([], PublishedPostQuery::fetch($connection, $config, '', '', 'private-draft'));
            $german = PublishedPostQuery::fetch($connection, $config, '', '', '', ContentLanguage::German);
            self::assertSame(['translated'], array_column($german, 'slug'));
            self::assertSame(['Published translation'], array_column($german, 'title'));
        } finally {
            try {
                foreach (self::TABLES as $table) {
                    $connection->executeStatement('DROP TABLE IF EXISTS ' . $config->table($table));
                }
            } finally {
                $connection->close();
            }
        }
    }

    private function seed(Connection $db, DatabaseConfig $config): void
    {
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $actor = self::id(400);
        $now = '2026-01-01 00:00:00';
        $db->transactional(static function (Connection $session) use (
            $config,
            $items,
            $translations,
            $revisions,
            $actor,
            $now,
        ): void {
            for ($n = 1; $n <= 59; ++$n) {
                $session->insert($items, [
                    'id' => $n, 'public_id' => self::id($n), 'content_type' => $n === 59 ? 'page' : 'post',
                    'author' => $actor, 'created_at' => $now,
                ]);
                $session->insert($translations, [
                    'id' => $n, 'item_id' => $n, 'locale' => 'en', 'slug' => 'post-' . $n,
                    'draft_revision_id' => $n === 56 ? 156 : $n,
                    'published_revision_id' => $n === 57 ? null : $n,
                ]);
                $session->insert($revisions, [
                    'id' => $n, 'translation_id' => $n, 'public_id' => self::id(100 + $n),
                    'author' => $actor, 'title' => 'Published Post ' . $n, 'body' => 'Published body',
                    'created_at' => $now,
                ]);
            }
            $session->insert($revisions, [
                'id' => 156, 'translation_id' => 56, 'public_id' => self::id(256), 'author' => $actor,
                'title' => 'Private replacement draft', 'body' => 'Unpublished body', 'created_at' => $now,
            ]);
            $session->insert($translations, [
                'id' => 60, 'item_id' => 56, 'locale' => 'de', 'slug' => 'translated',
                'draft_revision_id' => 60, 'published_revision_id' => 60,
            ]);
            $session->insert($revisions, [
                'id' => 60, 'translation_id' => 60, 'public_id' => self::id(160), 'author' => $actor,
                'title' => 'Published translation', 'body' => '', 'created_at' => $now,
            ]);
            $session->insert($config->table('content_trash'), [
                'translation_id' => 58, 'actor' => $actor, 'trashed_at' => $now,
            ]);
            $session->insert($config->table('content_terms'), ['id' => 1, 'taxonomy' => 'category', 'slug' => 'news']);
            $session->insert($config->table('content_terms'), ['id' => 2, 'taxonomy' => 'tag', 'slug' => 'featured']);
            $session->insert($config->table('content_terms'), [
                'id' => 3, 'taxonomy' => 'tag', 'slug' => 'private-draft',
            ]);
            foreach ([[56, 1], [55, 1], [56, 2], [54, 2], [58, 2], [156, 3]] as [$revision, $term]) {
                $session->insert($config->table('content_revision_terms'), [
                    'revision_id' => $revision, 'term_id' => $term,
                ]);
            }
            foreach ([1 => 'First cover', 2 => 'Second cover', 3 => 'Private cover'] as $image => $alt) {
                $session->insert($config->table('media_assets'), [
                    'id' => $image, 'public_id' => self::id(400 + $image), 'actor' => $actor, 'mime' => 'image/png',
                    'checksum' => str_repeat('0', 64), 'byte_size' => 100, 'width' => 640, 'height' => 480,
                    'alt' => $alt, 'created_at' => $now,
                ]);
                $session->insert($config->table('content_revision_blocks'), [
                    'revision_id' => $image === 3 ? 156 : 56, 'block_order' => $image, 'kind' => 'image',
                    'text_value' => null, 'asset_id' => $image,
                ]);
            }
        });
    }

    private static function id(int $id): string
    {
        return sprintf('00000000-0000-7000-8000-%012d', $id);
    }
}
