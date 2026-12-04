<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Shared\Infrastructure\Database\MigrationRunner;
use RuntimeException;
use SensitiveParameter;

/** Coordinates the shell-only setup path. It must not be exposed as an HTTP controller. */
final readonly class OperatorSetup
{
    public function __construct(private SetupAuthorization $authorization, private string $registryPath)
    {
    }

    public function install(
        #[SensitiveParameter] DatabaseConfig $config,
        #[SensitiveParameter] string $token,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): void {
        InitialOwner::validate($email, $password);
        if (new DatabasePreflight()->failures($config) !== []) {
            throw new RuntimeException('Database preflight failed.');
        }

        $attempt = $this->authorization->claim($token);
        if ($attempt === null) {
            throw new RuntimeException('Setup authorization failed.');
        }

        // Every failure after this point leaves a durable marker for explicit operator recovery.
        new MigrationRunner()->migrateRegistered($config, $this->registryPath);
        new InitialOwner()->create($config, $email, $password, $attempt);
        $this->authorization->complete($attempt);
    }

    public function recover(#[SensitiveParameter] DatabaseConfig $config): void
    {
        $attempt = $this->authorization->pendingAttempt();
        if ($attempt === null) {
            throw new RuntimeException('There is no setup attempt to recover.');
        }

        $connection = DatabaseConnection::open($config);
        try {
            $matched = $connection->fetchOne(
                'SELECT 1 FROM ' . $config->table('installation_owner')
                . ' WHERE singleton_id = ? AND attempt = ?',
                [1, $attempt],
            );
            if (!in_array($matched, [1, '1'], true)) {
                throw new RuntimeException('No matching owner transaction was found.');
            }
        } finally {
            $connection->close();
        }

        $this->authorization->complete($attempt);
    }
}
