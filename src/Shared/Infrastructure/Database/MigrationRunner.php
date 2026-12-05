<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Database;

use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Comparator;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\MigrationFactory;
use Doctrine\Migrations\Version\Version;
use ReflectionClass;
use RuntimeException;
use SensitiveParameter;

final class MigrationRunner
{
    public function migrateRegistered(
        #[SensitiveParameter] DatabaseConfig $config,
        string $registryPath,
    ): int {
        $registry = require $registryPath;
        if (!is_array($registry)) {
            throw new RuntimeException('Invalid migration registry.');
        }

        $versions = [];
        foreach ($registry as $version => $checksum) {
            if (
                !is_string($version)
                || !is_subclass_of($version, AbstractMigration::class)
                || !is_string($checksum)
                || !preg_match('/\A[a-f0-9]{64}\z/', $checksum)
            ) {
                throw new RuntimeException('Invalid migration version.');
            }
            $versions[$version] = $checksum;
        }


        return $this->migrate($config, $versions);
    }

    /** @param array<class-string<AbstractMigration>, string> $versions */
    public function migrate(#[SensitiveParameter] DatabaseConfig $config, array $versions): int
    {
        foreach ($versions as $version => $checksum) {
            $file = new ReflectionClass($version)->getFileName();
            $actual = $file === false ? false : hash_file('sha256', $file);
            if ($actual === false || !hash_equals($checksum, $actual)) {
                throw new RuntimeException('Migration artifact checksum mismatch.');
            }
        }

        $connection = DatabaseConnection::open($config);

        try {
            // Held by the same nonpersistent session that performs DDL and records migrations.
            $database = (string) $connection->getDatabase();
            $lock = 'dusk:' . substr(hash('sha256', $database . ':' . $config->prefix), 0, 59);
            $acquired = $connection->fetchOne('SELECT GET_LOCK(?, 0)', [$lock]);
            if (!in_array($acquired, [1, '1'], true)) {
                throw new RuntimeException('Could not acquire the database migration lock.');
            }

            $factory = DependencyFactory::fromConnection(
                new ConfigurationArray([
                    'table_storage' => ['table_name' => $config->table('schema_migrations')],
                    'migrations' => array_keys($versions),
                    'all_or_nothing' => false,
                ]),
                new ExistingConnection($connection),
            );
            $factory->setDefinition(
                MigrationFactory::class,
                static fn (DependencyFactory $dependencies) => new ConfiguredMigrationFactory(
                    $connection,
                    $dependencies->getLogger(),
                    $config,
                ),
            );
            $comparator = new class (array_keys($versions)) implements Comparator {
                /** @var array<string, int> */
                private readonly array $order;

                /** @param list<string> $versions */
                public function __construct(array $versions)
                {
                    $this->order = array_flip($versions);
                }

                public function compare(Version $a, Version $b): int
                {
                    $rank = ($this->order[(string) $a] ?? PHP_INT_MAX) <=> ($this->order[(string) $b] ?? PHP_INT_MAX);

                    return $rank ?: strcmp((string) $a, (string) $b);
                }
            };
            $factory->setDefinition(Comparator::class, static fn () => $comparator);
            $factory->getMetadataStorage()->ensureInitialized();
            $status = $factory->getMigrationStatusCalculator();
            if (count($status->getExecutedUnavailableMigrations()) !== 0) {
                throw new RuntimeException('The database contains unknown migration versions.');
            }

            $pending = array_map(
                static fn (AvailableMigration $migration) => $migration->getVersion(),
                $status->getNewMigrations()->getItems(),
            );
            if ($pending === []) {
                return 0;
            }

            $plan = $factory->getMigrationPlanCalculator()->getPlanForVersions($pending, Direction::UP);
            $factory->getMigrator()->migrate($plan, new MigratorConfiguration());

            return count($plan);
        } finally {
            // Disconnect even on failure. Both servers release named locks on session close.
            $connection->close();
        }
    }
}
