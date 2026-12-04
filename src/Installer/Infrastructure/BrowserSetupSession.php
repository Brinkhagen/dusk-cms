<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\StrictSessionHandler;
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
            !$request->isSecure() || session_status() !== PHP_SESSION_NONE || headers_sent()
            || realpath($path) !== $path || !is_dir($path)
            || ((int) fileperms($path) & 0777) !== 0700 || !is_writable($path)
        ) {
            throw new RuntimeException('An HTTPS request and private session storage are required.');
        }

        $options = [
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
        ];
        // PHP cannot validate IDs through a wrapped file handler without this Symfony adapter.
        $handler = new StrictSessionHandler(new NativeFileSessionHandler($path));
        $storage = new NativeSessionStorage($options, $handler);
        foreach ($options as $name => $value) {
            if (ini_get('session.' . $name) !== (string) $value) {
                throw new RuntimeException('The host cannot enforce setup session settings.');
            }
        }
        if (ini_get('session.save_path') !== $path) {
            throw new RuntimeException('The host cannot enforce private setup session storage.');
        }

        return new Session($storage);
    }
}
