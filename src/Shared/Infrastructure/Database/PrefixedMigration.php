<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Database;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

abstract class PrefixedMigration extends AbstractMigration
{
    final public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        #[SensitiveParameter]
        private readonly DatabaseConfig $config,
    ) {
        parent::__construct($connection, $logger);
    }

    final protected function table(string $logicalName): string
    {
        return $this->config->table($logicalName);
    }
}
