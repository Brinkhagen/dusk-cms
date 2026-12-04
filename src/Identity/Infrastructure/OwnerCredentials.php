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
    ): ?OwnerAccount {
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) > 1024) {
            return null;
        }

        $attempt = $this->setup->installedAttempt();
        if ($attempt === null) {
            return null;
        }

        $connection = DatabaseConnection::open($config);
        $users = $config->table('users');
        $access = $config->table('user_access');
        $owners = $config->table('installation_owner');
        try {
            $owner = $connection->fetchAssociative(
                "SELECT account.public_id, account.password_hash, account.id = ownership.user_id AS is_owner"
                . " FROM $owners ownership CROSS JOIN $users account"
                . " LEFT JOIN $access delegated ON delegated.user_id = account.id"
                . ' WHERE ownership.singleton_id = ? AND ownership.attempt = ? AND account.email = ?'
                . ' AND (account.id = ownership.user_id OR delegated.enabled = 1)',
                [1, $attempt, strtolower($email)],
            );
            $hash = $owner['password_hash'] ?? null;
            $publicId = $owner['public_id'] ?? null;
            $hasher = new NativePasswordHasher(algorithm: PASSWORD_ARGON2ID);
            $valid = $hasher->verify(is_string($hash) ? $hash : self::DUMMY_HASH, $password);
            if (!$valid || !is_string($hash) || !is_string($publicId)) {
                return null;
            }

            if ($hasher->needsRehash($hash)) {
                $replacement = $hasher->hash($password);
                $changed = $connection->executeStatement(
                    "UPDATE $users account CROSS JOIN $owners ownership"
                    . " LEFT JOIN $access delegated ON delegated.user_id = account.id"
                    . ' SET account.password_hash = ?'
                    . ' WHERE ownership.singleton_id = ? AND ownership.attempt = ?'
                    . ' AND account.public_id = ? AND account.password_hash = ?'
                    . ' AND (account.id = ownership.user_id OR delegated.enabled = 1)',
                    [$replacement, 1, $attempt, $publicId, $hash],
                );
                if ((int) $changed !== 1) {
                    return null;
                }
                $hash = $replacement;
            }

            $isOwner = in_array($owner['is_owner'] ?? null, [1, '1'], true);
            return new OwnerAccount($publicId, hash('sha256', $hash), $isOwner);
        } finally {
            $connection->close();
        }
    }

    public function current(#[SensitiveParameter] DatabaseConfig $config, string $publicId): ?OwnerAccount
    {
        $attempt = $this->setup->installedAttempt();
        if ($attempt === null) {
            return null;
        }

        $connection = DatabaseConnection::open($config);
        try {
            $row = $connection->fetchAssociative(
                'SELECT account.password_hash, account.id = ownership.user_id AS is_owner FROM '
                . $config->table('installation_owner') . ' ownership CROSS JOIN ' . $config->table('users') . ' account'
                . ' LEFT JOIN ' . $config->table('user_access') . ' delegated ON delegated.user_id = account.id'
                . ' WHERE ownership.singleton_id = ? AND ownership.attempt = ? AND account.public_id = ?'
                . ' AND (account.id = ownership.user_id OR delegated.enabled = 1)',
                [1, $attempt, $publicId],
            );

            $hash = $row['password_hash'] ?? null;

            $isOwner = in_array($row['is_owner'] ?? null, [1, '1'], true);

            return is_string($hash) ? new OwnerAccount($publicId, hash('sha256', $hash), $isOwner) : null;
        } finally {
            $connection->close();
        }
    }
}
