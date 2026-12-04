<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

#[WithEnvironmentVariable('DUSK_DB_HOST', null)]
#[WithEnvironmentVariable('DUSK_DB_PORT', null)]
#[WithEnvironmentVariable('DUSK_DB_NAME', null)]
#[WithEnvironmentVariable('DUSK_DB_USER', null)]
#[WithEnvironmentVariable('DUSK_DB_PASSWORD', null)]
#[WithEnvironmentVariable('DUSK_DB_PREFIX', null)]
#[WithEnvironmentVariable('DUSK_DB_TLS_CA', null)]
final class DatabaseConfigFileTest extends TestCase
{
    private string $site;

    protected function setUp(): void
    {
        $this->site = sys_get_temp_dir() . '/dusk-db-config-' . bin2hex(random_bytes(10));
        mkdir($this->site . '/var/setup', 0700, true);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->site);
    }

    public function testRoundTripUsesOwnerOnlyPermissionsAndCannotOverwrite(): void
    {
        $file = new DatabaseConfigFile($this->site);
        $config = $this->config();
        $file->save($config);

        self::assertEquals($config, $file->resolve());
        self::assertSame(0600, (int) fileperms($this->site . '/var/setup/database.json') & 0777);
        $this->expectExceptionMessage('Unable to publish private database configuration.');
        $file->save($config);
    }

    public function testRejectsPermissiveFileInsteadOfUsingCredentials(): void
    {
        $file = new DatabaseConfigFile($this->site);
        $file->save($this->config());
        chmod($this->site . '/var/setup/database.json', 0640);

        $this->expectExceptionMessage('Private database configuration is missing or unsafe.');
        $file->resolve();
    }

    public function testRejectsFileSymlinks(): void
    {
        $target = $this->site . '/var/setup/placeholder';
        file_put_contents($target, '{}');
        chmod($target, 0600);
        symlink($target, $this->site . '/var/setup/database.json');

        $this->expectExceptionMessage('Private database configuration is missing or unsafe.');
        new DatabaseConfigFile($this->site)->resolve();
    }

    public function testPartialEnvironmentCannotSilentlyUseStoredCredentials(): void
    {
        $file = new DatabaseConfigFile($this->site);
        $file->save($this->config());
        putenv('DUSK_DB_PORT=3307');

        try {
            $this->expectException(InvalidArgumentException::class);
            $file->resolve();
        } finally {
            putenv('DUSK_DB_PORT');
        }
    }

    private function config(): DatabaseConfig
    {
        return new DatabaseConfig('localhost', 3306, 'dusk_test', 'fixture', 'fixture-password');
    }
}
