<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit\Installer;

use Dusk\Installer\Infrastructure\SetupAuthorization;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SetupAuthorizationTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/dusk-setup-' . bin2hex(random_bytes(10));
        self::assertTrue(mkdir($this->directory, 0700));
    }

    protected function tearDown(): void
    {
        foreach (['state', 'lock'] as $name) {
            $path = $this->directory . '/' . $name;
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        rmdir($this->directory);
    }

    public function testWrongTokenDoesNotConsumeTheAuthorizedAttempt(): void
    {
        $setup = new SetupAuthorization($this->directory);
        self::assertNull($setup->claim(str_repeat('1', 64)));
        $token = $setup->issue();
        self::assertNull($setup->claim(str_repeat('1', 64)));

        $file = $this->directory . '/state';
        $stored = file_get_contents($file);
        self::assertIsString($stored);
        self::assertStringNotContainsString($token, $stored);
        self::assertSame(0600, (int) fileperms($file) & 0777);
        self::assertNotNull($setup->claim($token));
        self::assertNull($setup->claim($token));
        self::assertMatchesRegularExpression('/^in_progress [a-f0-9]{64}$/', (string) file_get_contents($file));

        $this->expectException(RuntimeException::class);
        $setup->issue();
    }

    public function testExpiredTokenCanBeReplacedByOperator(): void
    {
        $path = $this->directory . '/state';
        $old = str_repeat('2', 64);
        file_put_contents($path, 'enabled ' . hash('sha256', $old) . ' 1');
        chmod($path, 0600);
        $setup = new SetupAuthorization($this->directory);
        self::assertNull($setup->claim($old));
        self::assertNotNull($setup->claim($setup->issue()));
    }

    public function testConcurrentLockFailsWithoutReplacingState(): void
    {
        $setup = new SetupAuthorization($this->directory);
        $token = $setup->issue();
        $lock = fopen($this->directory . '/lock', 'rb');
        self::assertIsResource($lock);
        self::assertTrue(flock($lock, LOCK_EX));

        try {
            $setup->claim($token);
            self::fail('Concurrent claim was accepted.');
        } catch (RuntimeException $exception) {
            self::assertSame('Another setup operation is running.', $exception->getMessage());
        } finally {
            fclose($lock);
        }

        self::assertNotNull($setup->claim($token));
    }

    public function testCorruptStateCannotBeReplaced(): void
    {
        $path = $this->directory . '/state';
        file_put_contents($path, 'unexpected state');
        chmod($path, 0600);
        $this->expectExceptionMessage('Setup state requires operator recovery.');
        new SetupAuthorization($this->directory)->issue();
    }

    public function testSymlinkStateCannotBeUsed(): void
    {
        symlink($this->directory . '/absent', $this->directory . '/state');
        $this->expectExceptionMessage('Setup state or lock is unsafe.');
        new SetupAuthorization($this->directory)->issue();
    }
}
