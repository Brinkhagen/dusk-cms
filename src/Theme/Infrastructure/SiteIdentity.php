<?php

declare(strict_types=1);

namespace Dusk\Theme\Infrastructure;

use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Theme\Domain\SiteAppearance;
use RuntimeException;
use Throwable;

final readonly class SiteIdentity
{
    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return array{revision: int, appearance: SiteAppearance} */
    public function current(): array
    {
        $config = $this->configuration->resolve();
        $table = $config->table('theme_identity');
        $db = DatabaseConnection::open($config);
        try {
            $row = $db->fetchAssociative("SELECT revision, settings FROM $table WHERE id = 1");
            if ($row === false || !is_numeric($row['revision']) || !is_string($row['settings'])) {
                throw new RuntimeException('Invalid site identity record.');
            }
            $data = json_decode($row['settings'], true, depth: 3, flags: JSON_THROW_ON_ERROR);

            return [
                'revision' => (int) $row['revision'],
                'appearance' => $data === [] ? new SiteAppearance() : SiteAppearance::parse($data),
            ];
        } finally {
            $db->close();
        }
    }

    public function appearance(): SiteAppearance
    {
        try {
            return $this->current()['appearance'];
        } catch (Throwable) {
            return new SiteAppearance();
        }
    }

    public function save(int $revision, SiteAppearance $appearance): bool
    {
        $config = $this->configuration->resolve();
        $table = $config->table('theme_identity');
        $db = DatabaseConnection::open($config);
        try {
            return $db->executeStatement(
                "UPDATE $table SET settings = ?, revision = revision + 1 WHERE id = 1 AND revision = ?",
                [json_encode($appearance, JSON_THROW_ON_ERROR), $revision],
            ) === 1;
        } finally {
            $db->close();
        }
    }
}
