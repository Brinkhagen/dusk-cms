<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Backup;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

final readonly class BackupSchedule
{
    private string $path;

    public function __construct(string $project, private BackupService $backups)
    {
        $this->path = $project . '/var/backup-schedule.json';
    }

    /** @return array{interval: int, last: int, failed: bool} */
    public function summary(): array
    {
        $state = $this->read();

        return ['interval' => $state['interval'], 'last' => $state['last'], 'failed' => $state['failed']];
    }

    public function configure(int $hours): ?string
    {
        if (!in_array($hours, [0, 24, 168], true)) {
            throw new InvalidArgumentException('Unsupported backup interval.');
        }
        $token = $hours === 0 ? null : bin2hex(random_bytes(32));
        $this->write([
            'interval' => $hours,
            'digest' => $token === null ? '' : hash('sha256', $token),
            'last' => 0,
            'failed' => false,
        ]);

        return $token;
    }

    public function accepts(string $authorization): bool
    {
        $state = $this->read();

        return $state['interval'] > 0
            && preg_match('/\ABearer ([a-f0-9]{64})\z/', $authorization, $parts) === 1
            && hash_equals($state['digest'], hash('sha256', $parts[1]));
    }

    public function run(string $authorization): bool
    {
        // Recheck the token after obtaining the exclusive request lease.
        if (!$this->accepts($authorization)) {
            return false;
        }
        $state = $this->read();
        $now = time();
        if ($now - $state['last'] < ($state['failed'] ? 3600 : $state['interval'] * 3600)) {
            return true;
        }

        $state['last'] = $now;
        try {
            $this->backups->create();
        } catch (Throwable $failure) {
            $state['failed'] = true;
            $this->write($state);
            throw $failure;
        }
        $state['failed'] = false;
        $this->write($state);

        return true;
    }

    /** @return array{interval: int, digest: string, last: int, failed: bool} */
    private function read(): array
    {
        if (!file_exists($this->path) && !is_link($this->path)) {
            return ['interval' => 0, 'digest' => '', 'last' => 0, 'failed' => false];
        }
        $json = realpath($this->path) === $this->path && (fileperms($this->path) & 0777) === 0600
            ? file_get_contents($this->path, length: 1025) : false;
        $state = is_string($json) ? json_decode($json, true, depth: 3, flags: JSON_THROW_ON_ERROR) : null;
        if (
            !is_array($state) || !is_int($hours = $state['interval'] ?? null) || !in_array($hours, [0, 24, 168], true)
            || !is_int($last = $state['last'] ?? null) || $last < 0
            || !is_bool($failed = $state['failed'] ?? null) || !is_string($digest = $state['digest'] ?? null)
            || ($hours > 0 && preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1)
        ) {
            throw new RuntimeException('Invalid backup schedule.');
        }

        return ['interval' => $hours, 'digest' => $digest, 'last' => $last, 'failed' => $failed];
    }

    /** @param array{interval: int, digest: string, last: int, failed: bool} $state */
    private function write(array $state): void
    {
        $mask = umask(0077);
        try {
            new Filesystem()->dumpFile($this->path, json_encode($state, JSON_THROW_ON_ERROR));
        } finally {
            umask($mask);
        }
    }
}
