<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

final readonly class BrowserSetupSession
{
    public function __construct(private string $projectDirectory)
    {
    }

    public function create(Request $request): Session
    {
        $path = $this->projectDirectory . '/var/setup/sessions';
        if (
            !$request->isSecure() || realpath($path) !== $path || !is_dir($path)
            || ((int) fileperms($path) & 0777) !== 0700 || !is_writable($path)
        ) {
            throw new RuntimeException('An HTTPS request and private session storage are required.');
        }

        return new Session(new NativeSessionStorage([
            'name' => '__Host-DuskSetup',
            'cookie_secure' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'cookie_path' => '/',
            'cookie_domain' => '',
            'cookie_lifetime' => 0,
            'use_cookies' => true,
            'use_only_cookies' => true,
            'use_strict_mode' => true,
            'use_trans_sid' => false,
            'gc_maxlifetime' => 300,
            'cache_limiter' => 'nocache',
        ], new NativeFileSessionHandler($path)));
    }
}
