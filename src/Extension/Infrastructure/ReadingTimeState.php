<?php

declare(strict_types=1);

namespace Dusk\Extension\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Audit\Infrastructure\AuditLog;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use RuntimeException;
use Throwable;

final readonly class ReadingTimeState
{
    private const string ID = 'brinkhagen.reading-time';

    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return array{enabled: bool, revision: int} */
    public function current(): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $table = $config->table('extension_state');
            $row = $connection->fetchAssociative(
                "SELECT enabled, revision FROM $table WHERE extension_id = ?",
                [self::ID],
            );
            if (
                $row === false || !in_array($row['enabled'], [0, 1, '0', '1'], true)
                || !is_numeric($row['revision']) || (int) $row['revision'] < 0
            ) {
                throw new RuntimeException('Invalid extension state.');
            }

            return ['enabled' => (int) $row['enabled'] === 1, 'revision' => (int) $row['revision']];
        } finally {
            $connection->close();
        }
    }

    public function permitsRendering(): bool
    {
        try {
            return $this->current()['enabled'];
        } catch (Throwable) {
            // An optional contribution fails closed without taking the document offline.
            return false;
        }
    }

    public function save(int $revision, bool $enabled, string $owner): bool
    {
        $config = $this->configuration->resolve();
        $table = $config->table('extension_state');
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->transactional(static function (Connection $session) use (
                $config,
                $table,
                $revision,
                $enabled,
                $owner,
            ): bool {
                $changed = $session->executeStatement(
                    "UPDATE $table SET enabled = ?, revision = revision + 1 WHERE extension_id = ? AND revision = ?",
                    [(int) $enabled, self::ID, $revision],
                );
                if ($changed !== 1) {
                    return false;
                }

                AuditLog::record(
                    $session,
                    $config,
                    $enabled ? 'extension.enabled' : 'extension.disabled',
                    $owner,
                    self::ID,
                );

                return true;
            });
        } finally {
            $connection->close();
        }
    }
}
