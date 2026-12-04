<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit\Installer;

use Dusk\Installer\Infrastructure\HostingPreflight;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;

final class HostingPreflightTest extends TestCase
{
    private string $site;

    protected function setUp(): void
    {
        $this->site = sys_get_temp_dir() . '/dusk-hosting-' . bin2hex(random_bytes(8));
        (new Filesystem())->mkdir([
            $this->site . '/public',
            $this->site . '/public/uploads',
            $this->site . '/var',
        ], 0700);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->site);
    }

    public function testValidPathsAreDistinguishedFromWritableCode(): void
    {
        $preflight = new HostingPreflight($this->site);

        self::assertSame(['writable_code'], $preflight->failures(
            $this->request($this->site . '/public'),
            $this->site . '/var',
        ));
    }

    public function testAForwardedHeaderDoesNotUpgradeAnUntrustedHttpRequest(): void
    {
        $request = Request::create('http://dusk.example/setup', server: [
            'DOCUMENT_ROOT' => $this->site . '/public',
            'REMOTE_ADDR' => '192.0.2.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        self::assertContains('https_required', (new HostingPreflight($this->site))->failures(
            $request,
            $this->site . '/var',
        ));
    }

    public function testRejectsWrongDocumentRootAndPublicStorage(): void
    {
        $preflight = new HostingPreflight($this->site);

        self::assertSame(['invalid_document_root', 'unsafe_private_storage', 'writable_code'], $preflight->failures(
            $this->request($this->site),
            $this->site . '/public/uploads',
        ));
    }

    public function testRejectsSymlinkedPrivateStorage(): void
    {
        symlink($this->site . '/var', $this->site . '/linked');

        self::assertContains('unsafe_private_storage', (new HostingPreflight($this->site))->failures(
            $this->request($this->site . '/public'),
            $this->site . '/linked',
        ));
    }

    private function request(string $documentRoot): Request
    {
        return Request::create('https://dusk.example/setup', server: ['DOCUMENT_ROOT' => $documentRoot]);
    }
}
