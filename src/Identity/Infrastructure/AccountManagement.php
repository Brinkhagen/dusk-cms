<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use Doctrine\DBAL\Connection;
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
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): string {
        AccountInput::validate($email, $password);
        $config = $this->database->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $hash = new NativePasswordHasher(algorithm: PASSWORD_ARGON2ID)->hash($password);
            $id = Uuid::v7()->toRfc4122();
            $connection->transactional(static function (Connection $session) use ($config, $email, $hash, $id): void {
                $session->executeStatement(
                    'INSERT INTO ' . $config->table('users')
                    . ' (public_id, email, password_hash, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP(6))',
                    [$id, strtolower($email), $hash],
                );
                $session->insert($config->table('user_access'), [
                    'user_id' => $session->lastInsertId(), 'enabled' => 1,
                ]);
            });

            return $id;
        } finally {
            $connection->close();
        }
    }

    public function disable(string $id): bool
    {
        $config = $this->database->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            return (int) $connection->executeStatement(
                'UPDATE ' . $config->table('user_access')
                . ' delegated JOIN ' . $config->table('users') . ' account ON account.id = delegated.user_id'
                . ' LEFT JOIN ' . $config->table('installation_owner') . ' owner ON owner.user_id = account.id'
                . ' SET delegated.enabled = 0'
                . ' WHERE account.public_id = ? AND delegated.enabled = 1 AND owner.user_id IS NULL',
                [$id],
            ) === 1;
        } finally {
            $connection->close();
        }
    }
}
