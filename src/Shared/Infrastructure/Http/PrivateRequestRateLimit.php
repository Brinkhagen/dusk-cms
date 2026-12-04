<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Http;

use Psr\Cache\CacheItemInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

final readonly class PrivateRequestRateLimit
{
    private RateLimiterFactory $factory;

    public function __construct(string $directory, string $namespace)
    {
        if (
            realpath($directory) !== $directory || !is_dir($directory) || !is_writable($directory)
            || ((int) fileperms($directory) & 0777) !== 0700
        ) {
            throw new RuntimeException('The request limiter requires private writable storage.');
        }

        $pool = new class ($namespace, directory: $directory) extends FilesystemAdapter {
            public function save(CacheItemInterface $item): bool
            {
                if (!parent::save($item)) {
                    throw new RuntimeException('Unable to persist the request limiter state.');
                }

                return true;
            }
        };

        $this->factory = new RateLimiterFactory(
            ['id' => $namespace, 'policy' => 'sliding_window', 'limit' => 8, 'interval' => '5 minutes'],
            new CacheStorage($pool),
            new LockFactory(new FlockStore($directory)),
        );
    }

    public function accepts(Request $request): bool
    {
        $ip = $request->getClientIp();
        if ($ip === null || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        $address = inet_pton($ip);
        if ($address === false) {
            return false;
        }

        return $this->factory->create(hash('sha256', $address))->consume()->isAccepted();
    }
}
