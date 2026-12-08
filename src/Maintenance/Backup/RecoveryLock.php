<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Backup;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;

final class RecoveryLock
{
    /** @var resource|null */
    private $lock = null;

    public function __construct(private readonly string $project)
    {
    }

    public function enter(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !is_dir($this->project . '/var')) {
            return;
        }

        $path = $this->project . '/var/.recovery.lock';
        $new = !file_exists($path) && !is_link($path);
        $mask = umask(0077);
        try {
            $handle = is_link($path) ? false : @fopen($path, 'c+b');
        } finally {
            umask($mask);
        }
        if ($new && $handle !== false && realpath($path) === $path) {
            // A hosting ACL can assign permissions even while umask is restricted.
            @chmod($path, 0600);
            clearstatcache(true, $path);
        }
        if (
            $handle !== false && realpath($path) === $path
            && (fileperms($path) & 0777) === 0600 && flock($handle, LOCK_SH | LOCK_NB)
        ) {
            $this->lock = $handle;

            return;
        }
        if ($handle !== false) {
            fclose($handle);
        }

        $event->setResponse(new Response('Temporarily unavailable', 503, [
            'Cache-Control' => 'no-store', 'Retry-After' => '3',
        ]));
    }

    public function exclusive(): bool
    {
        return $this->lock !== null && flock($this->lock, LOCK_EX | LOCK_NB);
    }

    public function leave(FinishRequestEvent $event): void
    {
        if ($event->isMainRequest() && $this->lock !== null) {
            fclose($this->lock);
            $this->lock = null;
        }
    }
}
