<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Database;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Version\MigrationFactory;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

final readonly class ConfiguredMigrationFactory implements MigrationFactory
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
        #[SensitiveParameter]
        private DatabaseConfig $config,
    ) {
    }

    public function createVersion(string $migrationClassName): AbstractMigration
    {
        if (is_subclass_of($migrationClassName, PrefixedMigration::class)) {
            return new $migrationClassName($this->connection, $this->logger, $this->config);
        }
        if (!is_subclass_of($migrationClassName, AbstractMigration::class)) {
            throw new InvalidArgumentException('Invalid migration class.');
        }

        return new $migrationClassName($this->connection, $this->logger);
    }
}
