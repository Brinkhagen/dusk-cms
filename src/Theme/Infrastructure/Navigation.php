<?php

declare(strict_types=1);

namespace Dusk\Theme\Infrastructure;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;
use UnexpectedValueException;

final readonly class Navigation
{
    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return array{revision: int, ids: list<string>} */
    public function current(): array
    {
        $config = $this->configuration->resolve();
        $navigation = $config->table('theme_navigation');
        $row = DatabaseConnection::open($config)->fetchAssociative(
            "SELECT revision, destinations FROM $navigation WHERE id = 1",
        );
        if ($row === false || !is_string($row['destinations']) || !is_numeric($row['revision'])) {
            throw new UnexpectedValueException('Invalid navigation state.');
        }

        return [
            'revision' => (int) $row['revision'],
            'ids' => self::ids(json_decode($row['destinations'], true, depth: 3, flags: JSON_THROW_ON_ERROR)),
        ];
    }

    public function save(int $revision, mixed $destinations): bool
    {
        $ids = self::ids($destinations);
        $current = $this->current();
        if ($current['revision'] !== $revision) {
            return false;
        }
        $available = array_column($this->published($ids), 'id');
        if (array_diff($ids, $available, $current['ids']) !== []) {
            throw new InvalidArgumentException('Unknown published destination.');
        }
        $config = $this->configuration->resolve();
        $navigation = $config->table('theme_navigation');

        return DatabaseConnection::open($config)->executeStatement(
            "UPDATE $navigation SET destinations = ?, revision = revision + 1 WHERE id = 1 AND revision = ?",
            [json_encode($ids, JSON_THROW_ON_ERROR), $revision],
        ) === 1;
    }

    /** @return list<array{id: string, title: string, url: string}> */
    public function menu(ContentLanguage $language = ContentLanguage::English): array
    {
        $ids = $this->current()['ids'];
        $available = array_column($this->published($ids, language: $language), null, 'id');
        $menu = [];
        foreach ($ids as $id) {
            if (isset($available[$id])) {
                $menu[] = $available[$id];
            }
        }

        return $menu;
    }

    /** @param list<string>|null $ids
     *  @return list<array{id: string, title: string, url: string}>
     */
    public function published(
        ?array $ids = null,
        string $before = '',
        ?ContentLanguage $language = null,
    ): array {
        if ($ids === []) {
            return [];
        }
        $config = $this->configuration->resolve();
        $items = $config->table('content_items');
        $translations = $config->table('content_translations');
        $revisions = $config->table('content_revisions');
        $trash = $config->table('content_trash');
        $condition = $ids === null ? 'i.public_id < ?' : 'i.public_id IN (?)';
        $locale = $language === null ? "(
                t.locale = 'en' OR (t.locale = 'de' AND NOT EXISTS (
                    SELECT 1 FROM $translations preferred
                    JOIN $revisions source ON source.translation_id = preferred.id
                                           AND source.id = preferred.published_revision_id
                    WHERE preferred.item_id = i.id AND preferred.locale = 'en'
                      AND NOT EXISTS (SELECT 1 FROM $trash hidden WHERE hidden.translation_id = preferred.id)
                ))
             )" : 't.locale = ?';
        $parameters = [$ids ?? ($before === '' ? '~' : $before)];
        $types = [$ids === null ? ParameterType::STRING : ArrayParameterType::STRING];
        if ($language !== null) {
            array_unshift($parameters, $language->value);
            array_unshift($types, ParameterType::STRING);
        }
        $rows = DatabaseConnection::open($config)->fetchAllAssociative(
            "SELECT i.public_id id, i.content_type, t.locale, t.slug, r.title FROM $items i
             JOIN $translations t ON t.item_id = i.id
             JOIN $revisions r ON r.translation_id = t.id AND r.id = t.published_revision_id
             LEFT JOIN $trash x ON x.translation_id = t.id
             WHERE $locale AND i.content_type IN ('page', 'post') AND x.translation_id IS NULL
               AND $condition
             ORDER BY i.public_id DESC LIMIT 51",
            $parameters,
            $types,
        );

        return array_map(static function (array $row): array {
            if (
                !is_string($row['id']) || !is_string($row['slug']) || !is_string($row['title'])
                || !is_string($row['locale']) || !is_string($row['content_type'])
            ) {
                throw new UnexpectedValueException('Invalid published destination.');
            }

            $language = ContentLanguage::from($row['locale']);

            return [
                'id' => $row['id'],
                'title' => $row['title'],
                'url' => $language->documentPath(ContentKind::from($row['content_type']), $row['slug']),
            ];
        }, $rows);
    }

    /** @return list<string> */
    private static function ids(mixed $input): array
    {
        if (!is_array($input) || !array_is_list($input) || count($input) > 16) {
            throw new InvalidArgumentException('Invalid navigation destinations.');
        }
        $ids = [];
        foreach ($input as $id) {
            if (!is_string($id) || !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || in_array($id, $ids, true)) {
                throw new InvalidArgumentException('Invalid navigation destination.');
            }
            $ids[] = $id;
        }

        return $ids;
    }
}
