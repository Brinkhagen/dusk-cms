<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Closure;
use RuntimeException;
use SensitiveParameter;

/** Stores only a verifier and a setup phase in an operator-owned directory. */
final readonly class SetupAuthorization
{
    public function __construct(private string $directory)
    {
    }

    public function issue(): string
    {
        return $this->locked(function (): string {
            $state = $this->read();
            if (is_string($state) || (is_array($state) && $state['expires'] >= time())) {
                throw new RuntimeException('An installation attempt already exists.');
            }

            $token = bin2hex(random_bytes(32));
            $this->write('enabled ' . hash('sha256', $token) . ' ' . (time() + 900));

            return $token;
        });
    }

    public function claim(#[SensitiveParameter] string $token): ?string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return null;
        }

        return $this->locked(function () use ($token): ?string {
            $state = $this->read();
            if (
                !is_array($state)
                || $state['expires'] < time()
                || !hash_equals($state['verifier'], hash('sha256', $token))
            ) {
                return null;
            }

            $attempt = bin2hex(random_bytes(32));
            $this->write('in_progress ' . $attempt);

            return $attempt;
        });
    }

    public function isEnabled(): bool
    {
        return $this->locked(function (): bool {
            $state = $this->read();

            return is_array($state) && $state['expires'] >= time();
        });
    }

    public function pendingAttempt(): ?string
    {
        return $this->attemptForPhase('in_progress');
    }

    public function installedAttempt(): ?string
    {
        return $this->attemptForPhase('installed');
    }

    /** @param 'in_progress'|'installed' $phase */
    private function attemptForPhase(string $phase): ?string
    {
        return $this->locked(function () use ($phase): ?string {
            $state = $this->read();
            $prefix = $phase . ' ';

            return is_string($state) && str_starts_with($state, $prefix) ? substr($state, strlen($prefix)) : null;
        });
    }

    public function markFlagshipInstallation(): void
    {
        $this->locked(function (): void {
            $this->write('flagship', 'theme-policy');
        });
    }

    public function hasFlagshipThemePolicy(): bool
    {
        return $this->locked(function (): bool {
            $path = $this->directory . '/theme-policy';

            return $this->checkFile($path) && file_get_contents($path, length: 10) === 'flagship';
        });
    }

    public function complete(string $attempt): void
    {
        $this->locked(function () use ($attempt): void {
            if ($this->read() !== 'in_progress ' . $attempt) {
                throw new RuntimeException('There is no matching setup attempt to complete.');
            }

            $this->write('installed ' . $attempt);
        });
    }

    /**
     * @template T
     * @param Closure(): T $operation
     * @return T
     */
    private function locked(Closure $operation): mixed
    {
        if (
            realpath($this->directory) !== $this->directory
            || !is_dir($this->directory)
            || ((int) fileperms($this->directory) & 0777) !== 0700
        ) {
            throw new RuntimeException('Setup requires a canonical private directory with mode 0700.');
        }

        $path = $this->directory . '/lock';
        $this->checkFile($path);
        $mask = umask(0077);
        try {
            $lock = @fopen($path, 'c+b');
        } finally {
            umask($mask);
        }

        if ($lock === false) {
            throw new RuntimeException('Cannot open the setup lock.');
        }

        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another setup operation is running.');
            }

            return $operation();
        } finally {
            fclose($lock);
        }
    }

    /** @return array{verifier: string, expires: int}|string|null */
    private function read(): array|string|null
    {
        $path = $this->directory . '/state';
        if (!$this->checkFile($path)) {
            return null;
        }

        $data = @file_get_contents($path, false, null, 0, 256);
        if ($data !== false && preg_match('/\A(?:in_progress|installed) [a-f0-9]{64}\z/', $data)) {
            return $data;
        }
        if ($data === false || !preg_match('/\Aenabled ([a-f0-9]{64}) ([0-9]{1,12})\z/', $data, $matches)) {
            throw new RuntimeException('Setup state requires operator recovery.');
        }

        return ['verifier' => $matches[1], 'expires' => (int) $matches[2]];
    }

    private function checkFile(string $path): bool
    {
        clearstatcache(true, $path);
        if (!file_exists($path) && !is_link($path)) {
            return false;
        }
        $info = lstat($path);
        if (
            $info === false || ($info['mode'] & 0177777) !== 0100600
            || $info['nlink'] !== 1 || $info['uid'] !== fileowner($this->directory)
        ) {
            throw new RuntimeException('Setup state or lock is unsafe.');
        }

        return true;
    }

    private function write(string $state, string $target = 'state'): void
    {
        $source = $this->directory . '/state.' . bin2hex(random_bytes(16));
        $mask = umask(0077);
        try {
            $file = @fopen($source, 'xb');
        } finally {
            umask($mask);
        }
        if ($file === false) {
            throw new RuntimeException('Cannot stage setup state.');
        }

        try {
            try {
                if (fwrite($file, $state) !== strlen($state) || !fflush($file) || !fsync($file)) {
                    throw new RuntimeException('Cannot persist setup state.');
                }
            } finally {
                fclose($file);
            }

            if (!@rename($source, $this->directory . '/' . $target)) {
                throw new RuntimeException('Cannot publish setup state.');
            }
        } finally {
            if (is_file($source)) {
                unlink($source);
            }
        }
    }
}
