<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Shared\Infrastructure\Database\MigrationRunner;
use Dusk\Tests\Database\Version20261204000100;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseConfigTest extends TestCase
{
    /** @return iterable<string, array{string, int, string, string, string, string, ?string}> */
    public static function invalidSettings(): iterable
    {
        yield 'DSN delimiters' => ['localhost;dbname=other', 3306, 'dusk', 'user', 'fixture', 'dusk_', null];
        yield 'invalid database' => ['localhost', 3306, 'dusk;other', 'user', 'fixture', 'dusk_', null];
        yield 'invalid port' => ['localhost', 0, 'dusk', 'user', 'fixture', 'dusk_', null];
        yield 'empty user' => ['localhost', 3306, 'dusk', '', 'fixture', 'dusk_', null];
        yield 'empty password' => ['localhost', 3306, 'dusk', 'user', '', 'dusk_', null];
        yield 'invalid prefix' => ['localhost', 3306, 'dusk', 'user', 'fixture', 'dusk`_', null];
        yield 'oversized prefix' => ['localhost', 3306, 'dusk', 'user', 'fixture', str_repeat('d', 32) . '_', null];
        yield 'remote without TLS' => ['db.example.invalid', 3306, 'dusk', 'user', 'fixture', 'dusk_', null];
        yield 'unreadable CA' => ['localhost', 3306, 'dusk', 'user', 'fixture', 'dusk_', '/missing-dusk-ca.pem'];
    }

    #[DataProvider('invalidSettings')]
    public function testRejectsInvalidSettings(
        string $host,
        int $port,
        string $name,
        string $user,
        string $password,
        string $prefix,
        ?string $ca,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        new DatabaseConfig($host, $port, $name, $user, $password, $prefix, $ca);
    }

    public function testPrefixAndLogicalTableNameAreValidated(): void
    {
        $config = new DatabaseConfig('localhost', 3306, 'dusk', 'user', 'fixture', 'site_');
        self::assertSame('site_schema_migrations', $config->table('schema_migrations'));
        $this->expectException(InvalidArgumentException::class);
        $config->table('external.table');
    }

    public function testChangedMigrationIsRejectedBeforeConnecting(): void
    {
        $config = new DatabaseConfig('127.0.0.1', 1, 'private_db', 'private_user', 'fixture-secret');
        $this->expectExceptionMessage('Migration artifact checksum mismatch.');
        new MigrationRunner()->migrate($config, [Version20261204000100::class => str_repeat('0', 64)]);
    }

    public function testUnavailableDatabaseProducesASafeException(): void
    {
        $config = new DatabaseConfig('127.0.0.1', 1, 'private_db', 'private_user', 'fixture-secret');

        try {
            DatabaseConnection::open($config);
            self::fail('No database should be listening on the reserved port.');
        } catch (RuntimeException $error) {
            self::assertSame('Database connection or session initialization failed.', $error->getMessage());
            self::assertNull($error->getPrevious());
        }
    }
}
