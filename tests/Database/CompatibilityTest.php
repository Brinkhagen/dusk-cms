<?php

declare(strict_types=1);

namespace Dusk\Tests\Database;

use Doctrine\DBAL\Connection;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Shared\Infrastructure\Database\MigrationRunner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CompatibilityTest extends TestCase
{
    private const array VERSIONS = [
        Version20261204000100::class => 'ee004815c926ec331fe4c0cc9c6eb15e69b9c1e4c8574ed94914c5c00d9045b5',
    ];

    private DatabaseConfig $config;
    private ?Connection $connection = null;

    protected function setUp(): void
    {
        $this->config = DatabaseConfig::fromEnvironment();
        $engine = getenv('DUSK_DB_TEST_ENGINE', true);
        self::assertContains($engine, ['mariadb', 'mysql']);
        self::assertSame('dusk_test', $this->config->name);
        self::assertSame('dusk_test', $this->config->user);
        self::assertSame('dusk_test_', $this->config->prefix);
        self::assertSame('127.0.0.1', $this->config->host);

        $connection = DatabaseConnection::open($this->config);
        $version = $connection->fetchOne('SELECT VERSION()');
        self::assertIsString($version);
        self::assertMatchesRegularExpression(
            $engine === 'mariadb' ? '/^11\.4\..*MariaDB/' : '/^8\.4\./',
            $version,
        );

        $this->connection = $connection;
        $this->clearFixture();
    }

    protected function tearDown(): void
    {
        try {
            $this->clearFixture();
        } finally {
            $this->connection?->close();
        }
    }

    public function testSessionAndVersionedMigrationAreRepeatable(): void
    {
        $connection = $this->connection();
        self::assertSame('utf8mb4', $connection->fetchOne('SELECT @@character_set_connection'));
        self::assertSame('utf8mb4_unicode_ci', $connection->fetchOne('SELECT @@collation_connection'));
        self::assertSame('+00:00', $connection->fetchOne('SELECT @@session.time_zone'));

        $runner = new MigrationRunner();
        self::assertSame(1, $runner->migrate($this->config, self::VERSIONS));
        self::assertSame(0, $runner->migrate($this->config, self::VERSIONS));
        self::assertSame(
            Version20261204000100::class,
            $connection->fetchOne('SELECT version FROM dusk_test_schema_migrations'),
        );
    }

    public function testBoundUnicodeAndTransactionCommitAndRollback(): void
    {
        $connection = $this->connection();
        new MigrationRunner()->migrate($this->config, self::VERSIONS);

        $label = "Café 🌒 — 漢字 '";
        $connection->beginTransaction();
        $connection->insert('dusk_test_fixture', ['id' => 1, 'label' => $label]);
        $connection->commit();

        $reader = DatabaseConnection::open($this->config);
        try {
            $connection->beginTransaction();
            $connection->insert('dusk_test_fixture', ['id' => 2, 'label' => 'rolled back']);
            $connection->rollBack();

            self::assertSame($label, $reader->fetchOne('SELECT label FROM dusk_test_fixture WHERE id = ?', [1]));
            self::assertContains($reader->fetchOne(
                'SELECT COUNT(*) FROM dusk_test_fixture WHERE label = ?',
                ["CAFE 🌒 — 漢字 '"],
            ), [1, '1']);
            self::assertFalse($reader->fetchOne('SELECT id FROM dusk_test_fixture WHERE id = ?', [2]));
            self::assertContains($reader->fetchOne(
                'SELECT COUNT(*) FROM dusk_test_fixture WHERE occurred_at <= UTC_TIMESTAMP(6)',
            ), [1, '1']);
        } finally {
            $reader->close();
        }
    }

    public function testRecoversAfterDdlCommittedBeforeVersionWasRecorded(): void
    {
        $connection = $this->connection();
        $connection->executeStatement(Version20261204000100::CREATE_FIXTURE);
        $connection->insert('dusk_test_fixture', ['id' => 1, 'label' => 'retained fixture']);

        $runner = new MigrationRunner();
        self::assertSame(1, $runner->migrate($this->config, self::VERSIONS));
        self::assertSame(0, $runner->migrate($this->config, self::VERSIONS));
        self::assertSame('retained fixture', $connection->fetchOne('SELECT label FROM dusk_test_fixture'));
    }

    public function testConcurrentRunnerFailsAndCanRetryAfterLockRelease(): void
    {
        $connection = $this->connection();
        $lock = 'dusk:' . substr(hash('sha256', 'dusk_test:dusk_test_'), 0, 59);
        self::assertContains($connection->fetchOne('SELECT GET_LOCK(?, 0)', [$lock]), [1, '1']);

        $runner = new MigrationRunner();
        try {
            try {
                $runner->migrate($this->config, self::VERSIONS);
                self::fail('The second connection must not acquire the migration lock.');
            } catch (RuntimeException $error) {
                self::assertSame('Could not acquire the database migration lock.', $error->getMessage());
            }
            self::assertFalse($connection->createSchemaManager()->tablesExist(['dusk_test_schema_migrations']));
        } finally {
            $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }

        self::assertSame(1, $runner->migrate($this->config, self::VERSIONS));
    }

    public function testUnknownHistoryBlocksMigration(): void
    {
        $runner = new MigrationRunner();
        $runner->migrate($this->config, []);
        $this->connection()->insert('dusk_test_schema_migrations', ['version' => 'unknown-version']);

        $this->expectExceptionMessage('The database contains unknown migration versions.');
        $runner->migrate($this->config, self::VERSIONS);
    }

    private function connection(): Connection
    {
        return $this->connection ?? throw new RuntimeException('The fixture connection is unavailable.');
    }

    private function clearFixture(): void
    {
        $this->connection?->executeStatement('DROP TABLE IF EXISTS dusk_test_fixture, dusk_test_schema_migrations');
    }
}
