<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\ContentBlocks;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Domain\PageDraft;
use Dusk\Content\Domain\PostTerms;
use Dusk\Content\Domain\SeoFields;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use OutOfBoundsException;
use UnexpectedValueException;
use Symfony\Component\Uid\Uuid;

/** @phpstan-import-type WordPressDraft from WordPressAssessment */
final readonly class Pages
{
    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return array{pages: int, posts: int} */
    public function publishedCounts(): array
    {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $connection = DatabaseConnection::open($config);
        try {
            $counts = $connection->fetchAllKeyValue(
                "SELECT i.content_type, COUNT(*) FROM $items i
                 WHERE EXISTS (SELECT 1 FROM $translations t
                    JOIN $revisions r ON r.translation_id = t.id AND r.id = t.published_revision_id
                    LEFT JOIN $trash x ON x.translation_id = t.id
                    WHERE t.item_id = i.id AND x.translation_id IS NULL)
                 GROUP BY i.content_type",
            );
            $pages = $counts[ContentKind::Page->value] ?? 0;
            $posts = $counts[ContentKind::Post->value] ?? 0;

            return ['pages' => is_numeric($pages) ? (int) $pages : 0, 'posts' => is_numeric($posts) ? (int) $posts : 0];
        } finally {
            $connection->close();
        }
    }

    public function create(
        PageDraft $draft,
        string $actor,
        ContentKind $kind,
        ?PostTerms $terms = null,
        ?ContentBlocks $blocks = null,
        ?SeoFields $seo = null,
        ContentLanguage $language = ContentLanguage::English,
        ?string $translationOf = null,
        ?Connection $transaction = null,
    ): string {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $id = Uuid::v7()->toRfc4122();
        $database = $transaction ?? DatabaseConnection::open($config);
        $trash = $config->table('content_trash');

        return $database->transactional(static function (Connection $session) use (
            $config,
            $kind,
            $draft,
            $actor,
            $terms,
            $blocks,
            $seo,
            $id,
            $language,
            $translationOf,
            $trash,
            $items,
            $translations,
            $revisions,
        ): string {
            if ($translationOf === null) {
                $session->executeStatement(
                    "INSERT INTO $items (public_id, content_type, author, created_at)
                     VALUES (?, ?, ?, UTC_TIMESTAMP(6))",
                    [$id, $kind->value, $actor],
                );
                $item = $session->lastInsertId();
            } else {
                $item = $session->fetchOne(
                    "SELECT i.id FROM $items i JOIN $translations t ON t.item_id = i.id
                     WHERE i.public_id = ? AND i.content_type = ? AND t.locale = ?
                     AND NOT EXISTS (SELECT 1 FROM $trash x WHERE x.translation_id = t.id) FOR UPDATE",
                    [$translationOf, $kind->value, $language->other()->value],
                );
                if ($item === false) {
                    throw new OutOfBoundsException('The source translation is unavailable.');
                }
                $id = $translationOf;
            }
            $session->insert($translations, ['item_id' => $item, 'locale' => $language->value, 'slug' => $draft->slug]);
            $translation = $session->lastInsertId();
            $session->executeStatement(
                "INSERT INTO $revisions (translation_id, public_id, author, title, body, created_at)
                 VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(6))",
                [$translation, Uuid::v7()->toRfc4122(), $actor, $draft->title, $draft->body],
            );
            $revision = $session->lastInsertId();
            if ($seo !== null) {
                RevisionSeo::assign($session, $config, $revision, $seo);
            }
            if ($terms !== null) {
                RevisionTerms::assign($session, $config, $revision, $terms);
            }
            if ($blocks !== null) {
                RevisionBlocks::assign($session, $config, $revision, $blocks);
            }
            $session->update($translations, ['draft_revision_id' => $revision], ['id' => $translation]);

            return $id;
        });
    }

    /** @return list<array{type: string, value: string, alt: string}> */
    public function previewBlocks(ContentBlocks $blocks): array
    {
        $images = [];
        foreach ($blocks->items as $block) {
            if ($block['type'] === 'image') {
                $images[] = $block['value'];
            }
        }

        $alt = [];
        if ($images !== []) {
            $config = $this->configuration->resolve();
            $assets = $config->table('media_assets');
            $connection = DatabaseConnection::open($config);
            try {
                $alt = $connection->fetchAllKeyValue(
                    "SELECT public_id, alt FROM $assets WHERE public_id IN (?)",
                    [$images],
                    [ArrayParameterType::STRING],
                );
            } finally {
                $connection->close();
            }
        }

        return array_map(static function (array $block) use ($alt): array {
            $text = $block['type'] === 'image' ? $alt[$block['value']] ?? null : '';
            if (!is_string($text)) {
                throw new OutOfBoundsException('Unknown preview image.');
            }

            return $block + ['alt' => $text];
        }, $blocks->items);
    }

    /** @param list<WordPressDraft> $drafts */
    public function importWordPressDrafts(array $drafts, string $actor, ContentLanguage $language): void
    {
        $database = DatabaseConnection::open($this->configuration->resolve());
        try {
            $database->transactional(function (Connection $transaction) use ($drafts, $actor, $language): void {
                foreach ($drafts as $entry) {
                    $this->create(
                        $entry['draft'],
                        $actor,
                        $entry['kind'],
                        blocks: $entry['blocks'],
                        language: $language,
                        transaction: $transaction
                    );
                }
            });
        } finally {
            $database->close();
        }
    }

    /** @return list<array{id: string, slug: string, revision: string, title: string, published: bool, pending: bool, translated: bool}> */
    public function list(
        string $before,
        bool $trashed,
        ContentKind $kind,
        ContentLanguage $language = ContentLanguage::English,
    ): array {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $visibility = $trashed ? 'IS NOT NULL' : 'IS NULL';
        $rows = DatabaseConnection::open($config)->fetchAllAssociative(
            "SELECT i.public_id id, t.slug, r.public_id revision, r.title,
                    t.published_revision_id IS NOT NULL published,
                    COALESCE(t.published_revision_id <> t.draft_revision_id, 0) pending,
                    EXISTS (SELECT 1 FROM $translations other
                            WHERE other.item_id = i.id AND other.locale = ?) translated
             FROM $items i JOIN $translations t ON t.item_id = i.id
             JOIN $revisions r ON r.translation_id = t.id AND r.id = t.draft_revision_id
             LEFT JOIN $trash x ON x.translation_id = t.id
             WHERE i.content_type = ? AND t.locale = ? AND i.public_id < ? AND x.translation_id $visibility
             ORDER BY i.public_id DESC LIMIT 51",
            [$language->other()->value, $kind->value, $language->value, $before === '' ? '~' : $before],
        );

        return array_map(static fn (array $row): array => [
            'id' => self::text($row['id']),
            'slug' => self::text($row['slug']),
            'revision' => self::text($row['revision']),
            'title' => self::text($row['title']),
            'published' => (bool) $row['published'],
            'pending' => (bool) $row['pending'],
            'translated' => (bool) $row['translated'],
        ], $rows);
    }

    /**
     * @return array{slug: string, title: string, body: string, revision: string, category: string, tags: list<string>,
     *     blocks: list<array{type: string, value: string, alt: string}>, seo: SeoFields}|null
     */
    public function draft(
        string $id,
        ContentKind $kind,
        ContentLanguage $language = ContentLanguage::English,
    ): ?array {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $database = DatabaseConnection::open($config);
        $row = $database->fetchAssociative(
            "SELECT t.slug, r.id, r.title, r.body, r.public_id revision
             FROM $items i JOIN $translations t ON t.item_id = i.id
             JOIN $revisions r ON r.translation_id = t.id AND r.id = t.draft_revision_id
             WHERE i.content_type = ? AND i.public_id = ? AND t.locale = ?",
            [$kind->value, $id, $language->value],
        );

        if ($row === false) {
            return null;
        }
        $terms = $kind === ContentKind::Post
            ? RevisionTerms::read($database, $config, $row['id'])
            : new PostTerms('', '');

        return [
            'slug' => self::text($row['slug']),
            'title' => self::text($row['title']),
            'body' => self::text($row['body']),
            'revision' => self::text($row['revision']),
            'category' => $terms->category,
            'tags' => $terms->tags,
            'blocks' => RevisionBlocks::read($database, $config, $row['id']),
            'seo' => RevisionSeo::read($database, $config, $row['id']),
        ];
    }

    /** Null denotes a missing page. False denotes a stale revision. */
    public function edit(
        string $id,
        string $revision,
        string $title,
        string $body,
        string $actor,
        ContentKind $kind,
        ?PostTerms $terms = null,
        ?ContentBlocks $blocks = null,
        ?SeoFields $seo = null,
        ContentLanguage $language = ContentLanguage::English,
    ): ?bool {
        return $this->appendDraft(
            $id,
            $revision,
            $actor,
            $kind,
            title: $title,
            body: $body,
            terms: $terms,
            blocks: $blocks,
            seo: $seo,
            language: $language,
        );
    }

    /**
     * Null denotes a missing page or a revision from outside the page.
     * False denotes a stale current draft.
     */
    public function restore(
        string $id,
        string $expected,
        string $source,
        string $actor,
        ContentKind $kind,
        ContentLanguage $language = ContentLanguage::English,
    ): ?bool {
        return $this->appendDraft($id, $expected, $actor, $kind, source: $source, language: $language);
    }

    /** Null denotes a missing page. False denotes a stale revision. */
    public function setTrashed(
        string $id,
        string $expected,
        string $actor,
        bool $trashed,
        ContentKind $kind,
        ContentLanguage $language = ContentLanguage::English,
    ): ?bool {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');

        return DatabaseConnection::open($config)->transactional(static function (Connection $session) use (
            $kind,
            $language,
            $id,
            $expected,
            $actor,
            $trashed,
            $items,
            $translations,
            $revisions,
            $trash,
        ): ?bool {
            $current = $session->fetchAssociative(
                "SELECT t.id, r.public_id revision FROM $items i JOIN $translations t ON t.item_id = i.id
                 JOIN $revisions r ON r.translation_id = t.id AND r.id = t.draft_revision_id
                 WHERE i.content_type = ? AND i.public_id = ? AND t.locale = ? FOR UPDATE",
                [$kind->value, $id, $language->value],
            );
            if ($current === false) {
                return null;
            }
            if ($current['revision'] !== $expected) {
                return false;
            }
            $key = $current['id'];
            if ($trashed && !self::isTrashed($session, $trash, $key)) {
                $session->executeStatement(
                    "INSERT INTO $trash (translation_id, actor, trashed_at) VALUES (?, ?, UTC_TIMESTAMP(6))",
                    [$key, $actor],
                );
            } elseif (!$trashed) {
                $session->delete($trash, ['translation_id' => $key]);
            }

            return true;
        });
    }

    /**
     * @return list<array{id: string, title: string, createdAt: string, draft: bool, published: bool}>
     */
    public function history(
        string $id,
        string $before,
        ContentKind $kind,
        ContentLanguage $language = ContentLanguage::English,
    ): array {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $rows = DatabaseConnection::open($config)->fetchAllAssociative(
            "SELECT r.public_id id, r.title, r.created_at,
                    r.id = t.draft_revision_id draft, COALESCE(r.id = t.published_revision_id, 0) published
             FROM $items i JOIN $translations t ON t.item_id = i.id
             JOIN $revisions r ON r.translation_id = t.id
             WHERE i.content_type = ? AND i.public_id = ? AND t.locale = ? AND r.public_id < ?
             ORDER BY r.public_id DESC LIMIT 51",
            [$kind->value, $id, $language->value, $before === '' ? '~' : $before],
        );

        return array_map(static fn (array $row): array => [
            'id' => self::text($row['id']),
            'title' => self::text($row['title']),
            'createdAt' => str_replace(' ', 'T', self::text($row['created_at'])) . 'Z',
            'draft' => (bool) $row['draft'],
            'published' => (bool) $row['published'],
        ], $rows);
    }

    private function appendDraft(
        string $id,
        string $revision,
        string $actor,
        ContentKind $kind,
        string $title = '',
        string $body = '',
        ?string $source = null,
        ?PostTerms $terms = null,
        ?ContentBlocks $blocks = null,
        ?SeoFields $seo = null,
        ContentLanguage $language = ContentLanguage::English,
    ): ?bool {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $database = DatabaseConnection::open($config);

        return $database->transactional(static function (Connection $session) use (
            $config,
            $kind,
            $language,
            $id,
            $revision,
            $title,
            $body,
            $source,
            $terms,
            $blocks,
            $seo,
            $actor,
            $items,
            $translations,
            $revisions,
            $trash,
        ): ?bool {
            $current = $session->fetchAssociative(
                "SELECT t.id, t.slug, r.id revision_id, r.public_id revision
                 FROM $items i JOIN $translations t ON t.item_id = i.id
                 JOIN $revisions r ON r.translation_id = t.id AND r.id = t.draft_revision_id
                 WHERE i.content_type = ? AND i.public_id = ? AND t.locale = ? FOR UPDATE",
                [$kind->value, $id, $language->value],
            );
            if ($current === false) {
                return null;
            }
            if (self::isTrashed($session, $trash, $current['id'])) {
                return null;
            }
            if ($revision !== $current['revision']) {
                return false;
            }
            $sourceRevision = $current['revision_id'];
            if ($source !== null) {
                $older = $session->fetchAssociative(
                    "SELECT id, title, body FROM $revisions WHERE translation_id = ? AND public_id = ?",
                    [$current['id'], $source],
                );
                if ($older === false) {
                    return null;
                }
                if ($source === $revision) {
                    return true;
                }
                $title = self::text($older['title']);
                $body = self::text($older['body']);
                $sourceRevision = $older['id'];
            }
            $draft = new PageDraft(self::text($current['slug']), $title, $body);
            $session->executeStatement(
                "INSERT INTO $revisions (translation_id, public_id, author, title, body, created_at)
                 VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(6))",
                [$current['id'], Uuid::v7()->toRfc4122(), $actor, $draft->title, $draft->body],
            );
            $newRevision = $session->lastInsertId();
            $metadata = $seo ?? RevisionSeo::read($session, $config, $sourceRevision);
            RevisionSeo::assign($session, $config, $newRevision, $metadata);
            if ($kind === ContentKind::Post) {
                if ($terms === null) {
                    RevisionTerms::copy($session, $config, $sourceRevision, $newRevision);
                } else {
                    RevisionTerms::assign($session, $config, $newRevision, $terms);
                }
            }
            if ($blocks === null) {
                RevisionBlocks::copy($session, $config, $sourceRevision, $newRevision);
            } else {
                RevisionBlocks::assign($session, $config, $newRevision, $blocks);
            }
            $session->update($translations, ['draft_revision_id' => $newRevision], ['id' => $current['id']]);

            return true;
        });
    }

    public function publish(
        string $id,
        string $revision,
        ContentKind $kind,
        ContentLanguage $language = ContentLanguage::English,
    ): bool {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $database = DatabaseConnection::open($config);

        return $database->transactional(static function (Connection $session) use (
            $kind,
            $language,
            $id,
            $revision,
            $items,
            $translations,
            $revisions,
            $trash,
        ): bool {
            $page = $session->fetchAssociative(
                "SELECT t.id, t.draft_revision_id FROM $items i JOIN $translations t ON t.item_id = i.id
                 JOIN $revisions r ON r.translation_id = t.id AND r.id = t.draft_revision_id
                 WHERE i.content_type = ? AND i.public_id = ? AND t.locale = ? AND r.public_id = ? FOR UPDATE",
                [$kind->value, $id, $language->value, $revision],
            );
            if ($page === false || self::isTrashed($session, $trash, $page['id'])) {
                return false;
            }
            $session->update(
                $translations,
                ['published_revision_id' => $page['draft_revision_id']],
                ['id' => $page['id']],
            );

            return true;
        });
    }

    /**
     * @return array{title: string, body: string, category: string, tags: list<string>, alternateSlug: ?string,
     *     blocks: list<array{type: string, value: string, alt: string}>, seo: SeoFields}|null
     */
    public function published(
        string $slug,
        ContentKind $kind,
        ContentLanguage $language = ContentLanguage::English,
    ): ?array {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $database = DatabaseConnection::open($config);
        $row = $database->fetchAssociative(
            "SELECT r.id, r.title, r.body, (
                 SELECT other.slug FROM $translations other
                 JOIN $revisions published ON published.translation_id = other.id
                                          AND published.id = other.published_revision_id
                 WHERE other.item_id = i.id AND other.locale = ?
                 AND NOT EXISTS (SELECT 1 FROM $trash hidden WHERE hidden.translation_id = other.id)
             ) alternate_slug
             FROM $translations t JOIN $items i ON i.id = t.item_id
             JOIN $revisions r ON r.translation_id = t.id AND r.id = t.published_revision_id
             LEFT JOIN $trash x ON x.translation_id = t.id
             WHERE i.content_type = ? AND t.locale = ? AND t.slug = ? AND x.translation_id IS NULL",
            [$language->other()->value, $kind->value, $language->value, $slug],
        );

        if ($row === false) {
            return null;
        }
        $terms = $kind === ContentKind::Post
            ? RevisionTerms::read($database, $config, $row['id'])
            : new PostTerms('', '');

        return [
            'title' => self::text($row['title']),
            'body' => self::text($row['body']),
            'alternateSlug' => is_string($row['alternate_slug']) ? $row['alternate_slug'] : null,
            'category' => $terms->category,
            'tags' => $terms->tags,
            'blocks' => RevisionBlocks::read($database, $config, $row['id']),
            'seo' => RevisionSeo::read($database, $config, $row['id']),
        ];
    }

    /**
     * @return list<array{id: string, slug: string, title: string, summary: string, category: string,
     *     cover: array{id: string, alt: string, width: int, height: int}|null}>
     */
    public function publishedPosts(
        string $before,
        string $category,
        string $tag,
        ContentLanguage $language = ContentLanguage::English,
    ): array {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $links = $config->table('content_revision_terms');
        $terms = $config->table('content_terms');
        $blocks = $config->table('content_revision_blocks');
        $assets = $config->table('media_assets');
        $rows = DatabaseConnection::open($config)->fetchAllAssociative(
            "SELECT i.public_id id, t.slug, r.title, LEFT(r.body, 240) summary,
                    (SELECT tc.slug FROM $links lc JOIN $terms tc ON tc.id = lc.term_id
                     WHERE lc.revision_id = r.id AND tc.taxonomy = 'category' ORDER BY tc.slug LIMIT 1) topic,
                    a.public_id cover, a.alt, a.width, a.height
             FROM $items i JOIN $translations t ON t.item_id = i.id
             JOIN $revisions r ON r.translation_id = t.id AND r.id = t.published_revision_id
             LEFT JOIN $trash x ON x.translation_id = t.id
             LEFT JOIN $assets a ON a.id = (
                 SELECT b.asset_id FROM $blocks b
                 WHERE b.revision_id = r.id AND b.kind = 'image' ORDER BY b.block_order LIMIT 1
             )
             WHERE i.content_type = ? AND t.locale = ? AND i.public_id < ? AND x.translation_id IS NULL
             AND (? = 0 OR EXISTS (SELECT 1 FROM $links lc JOIN $terms tc ON tc.id = lc.term_id
                  WHERE lc.revision_id = r.id AND tc.taxonomy = 'category'
                    AND tc.slug = CONVERT(? USING ascii) COLLATE ascii_bin))
             AND (? = 0 OR EXISTS (SELECT 1 FROM $links lt JOIN $terms tt ON tt.id = lt.term_id
                  WHERE lt.revision_id = r.id AND tt.taxonomy = 'tag'
                    AND tt.slug = CONVERT(? USING ascii) COLLATE ascii_bin))
             ORDER BY i.public_id DESC LIMIT 51",
            [
                ContentKind::Post->value, $language->value, $before === '' ? '~' : $before,
                $category === '' ? 0 : 1, $category, $tag === '' ? 0 : 1, $tag,
            ],
        );

        return array_map(static fn (array $row): array => [
            'id' => self::text($row['id']),
            'slug' => self::text($row['slug']),
            'title' => self::text($row['title']),
            'summary' => trim(self::text($row['summary'])),
            'category' => $row['topic'] === null ? '' : self::text($row['topic']),
            'cover' => $row['cover'] === null ? null : [
                'id' => self::text($row['cover']),
                'alt' => self::text($row['alt']),
                'width' => is_numeric($row['width']) ? (int) $row['width'] : 0,
                'height' => is_numeric($row['height']) ? (int) $row['height'] : 0,
            ],
        ], $rows);
    }

    /** @return list<array{slug: string, kind: string, locale: string}> */
    public function indexablePublications(): array
    {
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $seo = $config->table('content_revision_seo');
        $database = DatabaseConnection::open($config);
        try {
            $rows = $database->fetchAllAssociative(
                "SELECT t.slug, t.locale, i.content_type FROM $translations t JOIN $items i ON i.id = t.item_id
                 JOIN $revisions r ON r.translation_id = t.id AND r.id = t.published_revision_id
                 LEFT JOIN $trash x ON x.translation_id = t.id
                 LEFT JOIN $seo s ON s.revision_id = r.id
                 WHERE t.locale IN (?, ?) AND x.translation_id IS NULL AND COALESCE(s.allow_indexing, 1) = 1
                 ORDER BY t.id LIMIT 49997",
                [ContentLanguage::English->value, ContentLanguage::German->value],
            );

            if (count($rows) === 49997) {
                throw new UnexpectedValueException('Publications exceed the current sitemap capacity.');
            }

            return array_map(static fn (array $row): array => [
                'slug' => self::text($row['slug']),
                'kind' => self::text($row['content_type']),
                'locale' => self::text($row['locale']),
            ], $rows);
        } finally {
            $database->close();
        }
    }

    private static function isTrashed(Connection $session, string $trash, mixed $translation): bool
    {
        // The caller holds the translation lock shared by all page mutations.
        return $session->fetchOne("SELECT 1 FROM $trash WHERE translation_id = ?", [$translation]) !== false;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new UnexpectedValueException('Invalid content column.');
    }
}
