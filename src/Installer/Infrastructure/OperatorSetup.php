<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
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

        if (!$this->authorization->claim($token)) {
            throw new RuntimeException('Setup authorization failed.');
        }

        // Every failure after this point leaves a durable marker for explicit operator recovery.
        new MigrationRunner()->migrateRegistered($config, $this->registryPath);
        new InitialOwner()->create($config, $email, $password);
        $this->authorization->complete();
    }
}
