<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use SensitiveParameter;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;

final readonly class OwnerCredentials
{
    // Match the native Argon2id cost for unknown accounts. The random dummy password was discarded.
    private const string DUMMY_HASH =
        '$argon2id$v=19$m=65536,t=4,p=1$UzBENkM1czJ3a2U1RkhZQQ$ARShfm49GwOohSxHHOQ9gjSf0FIp8Js6aTi8oJC72bA';

    public function __construct(private SetupAuthorization $setup)
    {
    }

    public function verify(
        #[SensitiveParameter] DatabaseConfig $config,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): ?string {
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) > 1024) {
            return null;
        }

        $attempt = $this->setup->installedAttempt();
        if ($attempt === null) {
            return null;
        }

        $connection = DatabaseConnection::open($config);
        try {
            $owner = $connection->fetchAssociative(
                'SELECT account.public_id, account.password_hash FROM '
                . $config->table('installation_owner') . ' ownership'
                . ' INNER JOIN ' . $config->table('users') . ' account ON account.id = ownership.user_id'
                . ' WHERE ownership.singleton_id = ? AND ownership.attempt = ? AND account.email = ?',
                [1, $attempt, strtolower($email)],
            );
        } finally {
            $connection->close();
        }

        $hash = $owner['password_hash'] ?? null;
        $valid = new NativePasswordHasher(algorithm: PASSWORD_ARGON2ID)
            ->verify(is_string($hash) ? $hash : self::DUMMY_HASH, $password);
        $publicId = $owner['public_id'] ?? null;

        return $valid && is_string($hash) && is_string($publicId) ? $publicId : null;
    }

    public function isCurrent(#[SensitiveParameter] DatabaseConfig $config, string $publicId): bool
    {
        $attempt = $this->setup->installedAttempt();
        if ($attempt === null) {
            return false;
        }

        $connection = DatabaseConnection::open($config);
        try {
            return $connection->fetchOne(
                'SELECT account.public_id FROM ' . $config->table('installation_owner') . ' ownership'
                . ' INNER JOIN ' . $config->table('users') . ' account ON account.id = ownership.user_id'
                . ' WHERE ownership.singleton_id = ? AND ownership.attempt = ? AND account.public_id = ?',
                [1, $attempt, $publicId],
            ) === $publicId;
        } finally {
            $connection->close();
        }
    }
}
