<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Audit\Infrastructure\AuditLog;
use Dusk\Identity\Domain\AccountInput;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use SensitiveParameter;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\Uid\Uuid;

final readonly class AccountManagement
{
    public function __construct(private DatabaseConfigFile $database)
    {
    }

    /** @return list<array<string, mixed>> */
    public function list(string $after): array
    {
        $config = $this->database->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->fetchAllAssociative(
                'SELECT account.public_id AS id, account.email, delegated.enabled FROM '
                . $config->table('user_access') . ' delegated JOIN ' . $config->table('users')
                . ' account ON account.id = delegated.user_id'
                . ' WHERE account.public_id > ? ORDER BY account.public_id LIMIT 51',
                [$after],
            );
        } finally {
            $connection->close();
        }
    }

    public function create(
        string $actor,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): string {
        AccountInput::validate($email, $password);
        $config = $this->database->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $hash = new NativePasswordHasher(algorithm: PASSWORD_ARGON2ID)->hash($password);
            $id = Uuid::v7()->toRfc4122();
            $connection->transactional(static function (Connection $session) use (
                $config,
                $email,
                $hash,
                $id,
                $actor,
            ): void {
                $session->executeStatement(
                    'INSERT INTO ' . $config->table('users')
                    . ' (public_id, email, password_hash, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP(6))',
                    [$id, strtolower($email), $hash],
                );
                $session->insert($config->table('user_access'), [
                    'user_id' => $session->lastInsertId(), 'enabled' => 1,
                ]);
                AuditLog::record($session, $config, AuditLog::CREATED, $actor, $id);
            });

            return $id;
        } finally {
            $connection->close();
        }
    }

    public function changePassword(
        string $id,
        #[SensitiveParameter] string $current,
        #[SensitiveParameter] string $replacement,
    ): bool {
        AccountInput::validatePassword($replacement);
        if (strlen($current) > 1024) {
            return false;
        }

        $config = $this->database->resolve();
        $connection = DatabaseConnection::open($config);
        $users = $config->table('users');
        $owners = $config->table('installation_owner');
        $access = $config->table('user_access');
        $active = " LEFT JOIN $owners owner ON owner.user_id = account.id"
            . " LEFT JOIN $access delegated ON delegated.user_id = account.id";
        try {
            $hash = $connection->fetchOne(
                "SELECT account.password_hash FROM $users account" . $active
                . ' WHERE account.public_id = ? AND (owner.user_id IS NOT NULL OR delegated.enabled = 1)',
                [$id],
            );
            $hasher = new NativePasswordHasher(algorithm: PASSWORD_ARGON2ID);
            if (!is_string($hash) || !$hasher->verify($hash, $current)) {
                return false;
            }

            $newHash = $hasher->hash($replacement);

            return $connection->transactional(
                static function (Connection $session) use ($config, $users, $active, $newHash, $id, $hash): bool {
                    $changed = $session->executeStatement(
                        "UPDATE $users account" . $active . ' SET account.password_hash = ?'
                        . ' WHERE account.public_id = ? AND account.password_hash = ?'
                        . ' AND (owner.user_id IS NOT NULL OR delegated.enabled = 1)',
                        [$newHash, $id, $hash],
                    );
                    if ((int) $changed !== 1) {
                        return false;
                    }
                    $session->delete($config->table('admin_sessions'), ['account' => $id]);
                    AuditLog::record($session, $config, AuditLog::PASSWORD_CHANGED, $id, $id);

                    return true;
                },
            );
        } finally {
            $connection->close();
        }
    }

    public function disable(string $actor, string $id): bool
    {
        $config = $this->database->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->transactional(static function (Connection $session) use ($config, $actor, $id): bool {
                $changed = $session->executeStatement(
                    'UPDATE ' . $config->table('user_access')
                    . ' delegated JOIN ' . $config->table('users') . ' account ON account.id = delegated.user_id'
                    . ' LEFT JOIN ' . $config->table('installation_owner') . ' owner ON owner.user_id = account.id'
                    . ' SET delegated.enabled = 0'
                    . ' WHERE account.public_id = ? AND delegated.enabled = 1 AND owner.user_id IS NULL',
                    [$id],
                );
                if ((int) $changed !== 1) {
                    return false;
                }
                $session->delete($config->table('admin_sessions'), ['account' => $id]);
                AuditLog::record($session, $config, AuditLog::DISABLED, $actor, $id);

                return true;
            });
        } finally {
            $connection->close();
        }
    }
}
