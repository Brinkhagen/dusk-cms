<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Infrastructure;

use Dusk\Maintenance\Domain\PerformanceOptions;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Throwable;

final readonly class PerformanceSettings
{
    private string $folder;

    public function __construct(string $projectDirectory)
    {
        $this->folder = $projectDirectory . '/var/performance';
    }

    public function current(): PerformanceOptions
    {
        $file = $this->folder . '/options.json';
        if (!is_file($file) && !is_link($file)) {
            return new PerformanceOptions(
                0,
                false,
                getenv('DUSK_PUBLIC_REVALIDATION', true) === '1',
                getenv('DUSK_MEASURE_PUBLIC_REQUESTS', true) === '1',
            );
        }
        if (realpath($file) !== $file || ((int) fileperms($file) & 0777) !== 0600) {
            throw new RuntimeException('Invalid performance settings storage.');
        }

        $contents = file_get_contents($file, length: 1025);
        if (!is_string($contents) || strlen($contents) > 1024) {
            throw new RuntimeException('Unavailable performance settings.');
        }

        return PerformanceOptions::read(json_decode($contents, true, depth: 3, flags: JSON_THROW_ON_ERROR));
    }

    public function effective(): PerformanceOptions
    {
        try {
            return $this->current();
        } catch (Throwable) {
            return new PerformanceOptions(0, false, false, false);
        }
    }

    public function save(PerformanceOptions $requested): bool
    {
        $storage = new Filesystem();
        $storage->mkdir($this->folder, 0700);
        if (realpath($this->folder) !== $this->folder || ((int) fileperms($this->folder) & 0777) !== 0700) {
            throw new RuntimeException('Performance settings require private storage.');
        }
        $lock = new LockFactory(new FlockStore($this->folder))->createLock('dusk-performance-options');
        if (!$lock->acquire()) {
            return false;
        }
        try {
            if ($this->current()->revision !== $requested->revision) {
                return false;
            }
            $updated = new PerformanceOptions(
                $requested->revision + 1,
                $requested->renderCache,
                $requested->revalidation,
                $requested->timing,
            );
            $mask = umask(0077);
            try {
                $storage->dumpFile($this->folder . '/options.json', json_encode($updated, JSON_THROW_ON_ERROR));
            } finally {
                umask($mask);
            }

            return true;
        } finally {
            $lock->release();
        }
    }
}
