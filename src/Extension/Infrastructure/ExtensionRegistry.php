<?php

declare(strict_types=1);

namespace Dusk\Extension\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Audit\Infrastructure\AuditLog;
use Dusk\Extension\Domain\RestrictedCatalog;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use RuntimeException;
use Throwable;

final readonly class ExtensionRegistry
{
    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return array{revision: int, packages: list<array<string,mixed>>} */
    public function listing(): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            [$revision, $catalog] = $this->read($connection, $config->table('extension_catalog'));

            return ['revision' => $revision, 'packages' => $catalog->listing()];
        } finally {
            $connection->close();
        }
    }

    /** @return list<string> */
    public function notices(): array
    {
        try {
            $config = $this->configuration->resolve();
            $connection = DatabaseConnection::open($config);
            try {
                [, $catalog] = $this->read($connection, $config->table('extension_catalog'));

                return $catalog->notices();
            } finally {
                $connection->close();
            }
        } catch (Throwable) {
            return [];
        }
    }

    /** @param callable(RestrictedCatalog): void $mutate */
    public function update(int $revision, string $actor, string $target, string $event, callable $mutate): bool
    {
        $config = $this->configuration->resolve();
        $table = $config->table('extension_catalog');
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->transactional(function (Connection $session) use (
                $config,
                $table,
                $revision,
                $actor,
                $target,
                $event,
                $mutate,
            ): bool {
                [$current, $catalog] = $this->read($session, $table, lock: true);
                if ($current !== $revision) {
                    return false;
                }
                $mutate($catalog);
                $session->update($table, ['revision' => $revision + 1, 'packages' => $catalog->encode()], ['id' => 1]);
                AuditLog::record($session, $config, $event, $actor, $target);

                return true;
            });
        } finally {
            $connection->close();
        }
    }

    /** @return array{int, RestrictedCatalog} */
    private function read(Connection $connection, string $table, bool $lock = false): array
    {
        $row = $connection->fetchAssociative("SELECT revision, packages FROM $table WHERE id = 1"
            . ($lock ? ' FOR UPDATE' : ''));
        if ($row === false || !is_numeric($row['revision']) || !is_string($row['packages'])) {
            throw new RuntimeException('Extension catalog is unavailable.');
        }

        return [(int) $row['revision'], RestrictedCatalog::decode($row['packages'])];
    }
}
