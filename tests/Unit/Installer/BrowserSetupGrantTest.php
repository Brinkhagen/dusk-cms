<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit\Installer;

use Dusk\Installer\Infrastructure\BrowserSetupGrant;
use Dusk\Installer\Infrastructure\BrowserSetupRateLimit;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;

final class BrowserSetupGrantTest extends TestCase
{
    private const string ORIGIN = 'https://setup.dusk.example';
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/dusk-browser-grant-' . bin2hex(random_bytes(10));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testRequiresHttpsAndSameOriginAndRotatesBeforeOneTimeMutation(): void
    {
        $authorization = new SetupAuthorization($this->directory);
        $secret = $authorization->issue();
        $session = new Session(new MockArraySessionStorage());
        $requests = new RequestStack();
        $csrf = new CsrfTokenManager(null, new SessionTokenStorage($requests), 'dusk-setup');
        $guard = new BrowserSetupGrant(
            $authorization,
            $csrf,
            new BrowserSetupRateLimit($this->directory),
            self::ORIGIN,
        );

        $valid = $this->request($session);
        $requests->push($valid);
        $activate = $csrf->getToken(BrowserSetupGrant::ACTIVATE)->getValue();
        $oldSession = $session->getId();

        $insecure = $this->request($session, url: 'http://setup.dusk.example/setup');
        $insecure->headers->set('X-Forwarded-Proto', 'https');
        self::assertFalse($guard->activate($insecure, $secret, $activate));
        $foreign = $this->request($session, origin: 'https://other.example');
        self::assertFalse($guard->activate($foreign, $secret, $activate));
        self::assertFalse($guard->activate($this->request($session, method: 'GET'), $secret, $activate));
        self::assertFalse($guard->activate($valid, $secret, 'wrong-csrf-token'));
        self::assertNull($authorization->pendingAttempt());

        self::assertTrue($guard->activate($valid, $secret, $activate));
        self::assertNotSame($oldSession, $session->getId());
        self::assertFalse($guard->activate($valid, $secret, $activate));

        $install = $csrf->getToken(BrowserSetupGrant::INSTALL)->getValue();
        self::assertNull($guard->takeMutation($valid, 'wrong-csrf-token'));
        self::assertSame($authorization->pendingAttempt(), $guard->takeMutation($valid, $install));
        self::assertNull($guard->takeMutation($valid, $install));
    }

    public function testThePerAddressLimitPersistsAcrossRequestsAndNormalizesIpv6(): void
    {
        $short = Request::create(self::ORIGIN, server: ['REMOTE_ADDR' => '2001:db8::1']);
        $long = Request::create(self::ORIGIN, server: ['REMOTE_ADDR' => '2001:0db8:0:0:0:0:0:1']);
        $other = Request::create(self::ORIGIN, server: ['REMOTE_ADDR' => '2001:db8::2']);
        for ($count = 0; $count < 8; ++$count) {
            self::assertTrue(new BrowserSetupRateLimit($this->directory)->accepts($short));
        }

        self::assertFalse(new BrowserSetupRateLimit($this->directory)->accepts($long));
        self::assertTrue(new BrowserSetupRateLimit($this->directory)->accepts($other));
    }

    private function request(
        Session $session,
        string $origin = self::ORIGIN,
        string $url = self::ORIGIN . '/setup',
        string $method = 'POST',
    ): Request {
        $request = Request::create($url, $method, server: ['HTTP_ORIGIN' => $origin]);
        $request->setSession($session);

        return $request;
    }
}
