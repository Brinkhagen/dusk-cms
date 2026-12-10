<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Http;

use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\StrictSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

final readonly class PrivateHttpsSession
{
    public function __construct(private string $path, private string $cookie, private int $ttl)
    {
    }

    public function create(Request $request): Session
    {
        $path = $this->path;
        if (
            !$request->isSecure() || session_status() !== PHP_SESSION_NONE || headers_sent()
            || realpath($path) !== $path || !is_dir($path)
            || ((int) fileperms($path) & 0777) !== 0700 || !is_writable($path)
        ) {
            throw new RuntimeException('An HTTPS request and private session storage are required.');
        }

        $options = [
            'name' => $this->cookie,
            'cookie_secure' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'cookie_path' => '/',
            'cookie_domain' => '',
            'cookie_lifetime' => 0,
            'use_cookies' => true,
            'use_strict_mode' => true,
            'gc_maxlifetime' => $this->ttl,
            'cache_limiter' => 'nocache',
        ];
        // PHP cannot validate IDs through a wrapped file handler without this Symfony adapter.
        $handler = new StrictSessionHandler(new NativeFileSessionHandler($path));
        $storage = new NativeSessionStorage($options, $handler);
        // Keep URL-based sessions disabled independently of Symfony's session option allowlist.
        foreach (['session.use_only_cookies' => true, 'session.use_trans_sid' => false] as $setting => $expected) {
            $current = self::booleanSetting($setting);
            if ($current === $expected) {
                continue;
            }

            ini_set($setting, $expected ? '1' : '0');
            if (self::booleanSetting($setting) !== $expected) {
                throw new RuntimeException('The host cannot enforce cookie-only private sessions.');
            }
        }
        foreach ($options as $name => $value) {
            if (ini_get('session.' . $name) !== (string) $value) {
                throw new RuntimeException('The host cannot enforce private session settings.');
            }
        }
        if (ini_get('session.save_path') !== $path) {
            throw new RuntimeException('The host cannot enforce private session storage.');
        }

        return new Session($storage);
    }

    private static function booleanSetting(string $setting): ?bool
    {
        $current = ini_get($setting);

        return $current === false ? null : filter_var($current, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
