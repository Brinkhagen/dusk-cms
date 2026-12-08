<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Audit\Infrastructure\AuditLog;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;

final readonly class SessionRegistry
{
    public const int IDLE_SECONDS = 1800;
    public const int ABSOLUTE_SECONDS = 28800;

    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    public function register(string $account, int $now): string
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        $table = $config->table('admin_sessions');
        try {
            $connection->executeStatement("DELETE FROM $table WHERE expires <= ? ORDER BY expires LIMIT 100", [$now]);
            $id = bin2hex(random_bytes(16));
            $connection->insert($table, [
                'id' => $id, 'account' => $account, 'started' => $now, 'expires' => $now + self::IDLE_SECONDS,
            ]);

            return $id;
        } finally {
            $connection->close();
        }
    }

    public function resume(string $account, string $id, int $started, int $now): bool
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        $table = $config->table('admin_sessions');
        $expires = min($started + self::ABSOLUTE_SECONDS, $now + self::IDLE_SECONDS);
        try {
            $updated = $connection->executeStatement(
                "UPDATE $table SET expires = GREATEST(expires, ?) WHERE id = ? AND account = ? AND expires > ?",
                [$expires, $id, $account, $now],
            );
            if ((int) $updated === 1) {
                return true;
            }

            // A successful update within the same second can leave the row unchanged.
            return $connection->fetchOne(
                "SELECT 1 FROM $table WHERE id = ? AND account = ? AND expires > ?",
                [$id, $account, $now],
            ) !== false;
        } finally {
            $connection->close();
        }
    }

    /** @return list<array{id: string, started: int, expires: int}> */
    public function active(string $account, int $now): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        $table = $config->table('admin_sessions');
        try {
            $rows = $connection->fetchAllAssociative(
                "SELECT id, started, expires FROM $table WHERE account = ? AND expires > ?"
                . ' ORDER BY started DESC, id LIMIT 100',
                [$account, $now],
            );

            $sessions = [];
            foreach ($rows as $row) {
                if (is_string($row['id']) && is_numeric($row['started']) && is_numeric($row['expires'])) {
                    $sessions[] = [
                        'id' => $row['id'], 'started' => (int) $row['started'], 'expires' => (int) $row['expires'],
                    ];
                }
            }

            return $sessions;
        } finally {
            $connection->close();
        }
    }

    public function revoke(string $account, string $id, bool $audit): bool
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->transactional(static function (Connection $transaction) use (
                $config,
                $account,
                $id,
                $audit,
            ): bool {
                $criteria = ['account' => $account, 'id' => $id];
                if ((int) $transaction->delete($config->table('admin_sessions'), $criteria) !== 1) {
                    return false;
                }
                if ($audit) {
                    AuditLog::record($transaction, $config, AuditLog::SESSION_REVOKED, $account, $account);
                }

                return true;
            });
        } finally {
            $connection->close();
        }
    }
}
