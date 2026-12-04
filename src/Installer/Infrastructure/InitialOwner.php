<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\Uid\Uuid;

final class InitialOwner
{
    public function create(
        #[SensitiveParameter]
        DatabaseConfig $config,
        #[SensitiveParameter]
        string $email,
        #[SensitiveParameter]
        string $password,
        string $attempt,
    ): string {
        self::validate($email, $password);
        $publicId = Uuid::v7()->toRfc4122();
        $hash = new NativePasswordHasher(algorithm: PASSWORD_ARGON2ID)->hash($password);
        $connection = DatabaseConnection::open($config);
        try {
            $connection->transactional(
                static function (Connection $session) use ($config, $publicId, $email, $hash, $attempt): void {
                    $session->executeStatement(
                        'INSERT INTO ' . $config->table('users')
                        . ' (public_id, email, password_hash, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP(6))',
                        [$publicId, strtolower($email), $hash],
                    );
                    $session->insert($config->table('installation_owner'), [
                        'singleton_id' => 1,
                        'attempt' => $attempt,
                        'user_id' => $session->lastInsertId(),
                    ]);
                },
            );
        } catch (Exception) {
            throw new RuntimeException('Could not create the initial owner.');
        } finally {
            $connection->close();
        }

        return $publicId;
    }

    public static function validate(
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): void {
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid owner email is required.');
        }
        if (
            strlen($password) > 1024 || !mb_check_encoding($password, 'UTF-8')
            || mb_strlen($password, 'UTF-8') < 12 || str_contains($password, "\0")
        ) {
            throw new InvalidArgumentException('The owner password must have at least 12 UTF-8 characters.');
        }
    }
}
