<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Dusk\Identity\Domain\AccountInput;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Shared\Infrastructure\Database\MigrationRunner;
use RuntimeException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;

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
        AccountInput::validate($email, $password);
        if (new DatabasePreflight()->failures($config) !== []) {
            throw new RuntimeException('Database preflight failed.');
        }

        $attempt = $this->authorization->claim($token);
        if ($attempt === null) {
            throw new RuntimeException('Setup authorization failed.');
        }

        $this->installAttempt($config, $attempt, $email, $password);
    }

    /** Internal entry point for a browser grant. No HTTP route is registered here. */
    public function installFromBrowser(
        Request $request,
        BrowserSetupGrant $grant,
        DatabaseConfigFile $files,
        #[SensitiveParameter] DatabaseConfig $config,
        #[SensitiveParameter] string $csrfToken,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): void {
        AccountInput::validate($email, $password);
        $attempt = $grant->takeMutation($request, $csrfToken);
        if ($attempt === null) {
            throw new RuntimeException('Setup authorization failed.');
        }
        if (new DatabasePreflight()->failures($config) !== []) {
            throw new RuntimeException('Database preflight failed.');
        }

        $files->stage($attempt, $config);
        $this->installAttempt($config, $attempt, $email, $password, $files);
    }

    private function installAttempt(
        #[SensitiveParameter] DatabaseConfig $config,
        string $attempt,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
        ?DatabaseConfigFile $files = null,
    ): void {
        // Every failure after this point leaves a durable marker for explicit operator recovery.
        new MigrationRunner()->migrateRegistered($config, $this->registryPath);
        $this->authorization->markFlagshipInstallation();
        new InitialOwner()->create($config, $email, $password, $attempt);
        $files?->publish($attempt);
        $this->authorization->complete($attempt);
    }

    public function recover(#[SensitiveParameter] DatabaseConfig|DatabaseConfigFile $configuration): void
    {
        $attempt = $this->authorization->pendingAttempt();
        if ($attempt === null) {
            throw new RuntimeException('There is no setup attempt to recover.');
        }

        $staged = $configuration instanceof DatabaseConfigFile ? $configuration->staged($attempt) : null;
        $config = $configuration instanceof DatabaseConfigFile
            ? ($staged ?? $configuration->published() ?? $configuration->resolve())
            : $configuration;
        if (!$this->hasCommittedOwner($config, $attempt)) {
            throw new RuntimeException('No matching owner transaction was found.');
        }

        if ($staged !== null) {
            $configuration->publish($attempt);
        }
        $this->authorization->complete($attempt);
    }

    public function verifyInstalled(#[SensitiveParameter] DatabaseConfig $config): bool
    {
        $attempt = $this->authorization->installedAttempt();

        return $attempt !== null && $this->hasCommittedOwner($config, $attempt);
    }

    private function hasCommittedOwner(#[SensitiveParameter] DatabaseConfig $config, string $attempt): bool
    {
        $connection = DatabaseConnection::open($config);
        try {
            $stored = $connection->fetchOne(
                'SELECT owner.attempt FROM ' . $config->table('installation_owner') . ' owner'
                . ' INNER JOIN ' . $config->table('users') . ' account ON account.id = owner.user_id'
                . ' WHERE owner.singleton_id = ?',
                [1],
            );

            return is_string($stored) && hash_equals($attempt, $stored);
        } catch (TableNotFoundException) {
            return false;
        } finally {
            $connection->close();
        }
    }
}
