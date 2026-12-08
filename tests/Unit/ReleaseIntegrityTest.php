<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Maintenance\Infrastructure\ReleaseIntegrity;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ReleaseIntegrityTest extends TestCase
{
    private string $site;

    protected function setUp(): void
    {
        $base = tempnam(sys_get_temp_dir(), 'dusk-integrity-');
        self::assertIsString($base);
        unlink($base);
        $this->site = $base;
        mkdir($base, 0700);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->site);
    }

    public function testReportsChangesAndUnexpectedFilesWithoutDisclosingTheirNames(): void
    {
        $scan = new ReleaseIntegrity($this->site);
        self::assertSame('unavailable', $scan->check()['state']);
        $this->manifest();
        self::assertSame('verified', $scan->check()['state']);
        file_put_contents($this->site . '/public/index.php', 'xxxxxxx');
        file_put_contents($this->site . '/public/local-config.txt', 'Local value');
        $result = $scan->check();
        self::assertSame('changed', $result['state']);
        self::assertSame(3, $result['checked']);
        self::assertSame(1, $result['mismatches']);
        self::assertSame(1, $result['unexpectedPublic']);
        self::assertSame(['public/index.php'], $result['paths']);
        unlink($this->site . '/public/index.php');
        symlink($this->site . '/vendor/autoload.php', $this->site . '/public/index.php');
        self::assertSame(1, $scan->check()['mismatches']);
    }

    public function testRejectsAnInvalidInventoryBeforeHashingAnyFiles(): void
    {
        $this->manifest(['public/../external.php' => [0, str_repeat('a', 64)]]);
        $result = new ReleaseIntegrity($this->site)->check();
        self::assertSame('unavailable', $result['state']);
        self::assertSame(0, $result['checked']);
    }

    /** @param array<string, array{int, string}> $extra */
    private function manifest(array $extra = []): void
    {
        $files = [];
        foreach (['public/index.php', 'config/services.php', 'vendor/autoload.php'] as $name) {
            mkdir(dirname($this->site . '/' . $name));
            file_put_contents($this->site . '/' . $name, 'fixture');
            $files[$name] = [7, hash('sha256', 'fixture')];
        }
        file_put_contents(
            $this->site . '/RELEASE-INTEGRITY.json',
            json_encode(['schema' => 1, 'files' => $files + $extra], JSON_THROW_ON_ERROR),
        );
    }
}
