<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Database;

use RuntimeException;
use SensitiveParameter;

final readonly class DatabaseConfigFile
{
    private string $directory;

    public function __construct(string $projectDirectory)
    {
        $this->directory = $projectDirectory . '/var/setup';
    }

    public function resolve(): DatabaseConfig
    {
        foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASSWORD', 'PREFIX', 'TLS_CA'] as $setting) {
            if (getenv('DUSK_DB_' . $setting, true) !== false) {
                return DatabaseConfig::fromEnvironment();
            }
        }

        return $this->read($this->directory . '/database.json');
    }

    public function save(#[SensitiveParameter] DatabaseConfig $config): void
    {
        $this->write($this->directory . '/database.json', $config);
    }

    public function stage(string $attempt, #[SensitiveParameter] DatabaseConfig $config): void
    {
        $path = $this->stagedPath($attempt);
        if (@lstat($this->directory . '/database.json') !== false) {
            throw new RuntimeException('An active database configuration already exists.');
        }
        $this->write($path, $config);
    }

    public function staged(string $attempt): ?DatabaseConfig
    {
        $path = $this->stagedPath($attempt);
        $this->checkDirectory();
        clearstatcache(true, $path);
        if (@lstat($path) === false) {
            return null;
        }

        return $this->read($path, $this->directory . '/database.json');
    }

    public function published(): ?DatabaseConfig
    {
        $path = $this->directory . '/database.json';
        $this->checkDirectory();
        clearstatcache(true, $path);

        return @lstat($path) === false ? null : $this->read($path);
    }

    public function publish(string $attempt): void
    {
        $source = $this->stagedPath($attempt);
        $target = $this->directory . '/database.json';
        $this->read($source, $target);

        // A crash between linking and unlinking can leave both names on the same inode.
        if (!@link($source, $target) && !$this->isSameFile($source, $target)) {
            throw new RuntimeException('Unable to publish staged database configuration.');
        }
        if (!@unlink($source)) {
            throw new RuntimeException('Unable to remove the published configuration staging link.');
        }
    }

    private function stagedPath(string $attempt): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $attempt) !== 1) {
            throw new RuntimeException('Invalid database configuration setup attempt.');
        }

        return $this->directory . '/database.pending.' . $attempt . '.json';
    }

    private function write(string $target, #[SensitiveParameter] DatabaseConfig $config): void
    {
        $this->checkDirectory();
        $temporary = $this->directory . '/database.' . bin2hex(random_bytes(16));
        $serialized = json_encode([
            'host' => $config->host,
            'port' => $config->port,
            'name' => $config->name,
            'user' => $config->user,
            'password' => $config->password,
            'prefix' => $config->prefix,
            'tls_ca' => $config->tlsCa,
        ], JSON_THROW_ON_ERROR);

        if (strlen($serialized) > 8192) {
            throw new RuntimeException('Private database configuration exceeds its size limit.');
        }

        $mask = umask(0077);
        try {
            $file = @fopen($temporary, 'xb');
        } finally {
            umask($mask);
        }
        if ($file === false) {
            throw new RuntimeException('Unable to stage private database configuration.');
        }

        try {
            try {
                if (fwrite($file, $serialized) !== strlen($serialized) || !fflush($file) || !fsync($file)) {
                    throw new RuntimeException('Unable to persist private database configuration.');
                }
            } finally {
                fclose($file);
            }

            // Publish atomically without changing any existing file or following a target symlink.
            if (!@link($temporary, $target)) {
                throw new RuntimeException('Unable to publish private database configuration.');
            }
        } finally {
            unlink($temporary);
        }
    }

    private function read(string $path, ?string $publishTarget = null): DatabaseConfig
    {
        $this->checkDirectory();
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (
            $stat === false || ($stat['mode'] & 0177777) !== 0100600
            || $stat['uid'] !== fileowner($this->directory) || $stat['size'] > 8192
            || ($stat['nlink'] !== 1 && (
                $stat['nlink'] !== 2 || $publishTarget === null || !$this->isSameFile($path, $publishTarget)
            ))
        ) {
            throw new RuntimeException('Private database configuration is missing or unsafe.');
        }

        $raw = @file_get_contents($path, false, null, 0, 8193);
        if ($raw === false || strlen($raw) > 8192) {
            throw new RuntimeException('Unable to read private database configuration.');
        }

        $data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($data)
            || !is_string($data['host'] ?? null) || !is_int($data['port'] ?? null)
            || !is_string($data['name'] ?? null) || !is_string($data['user'] ?? null)
            || !is_string($data['password'] ?? null) || !is_string($data['prefix'] ?? null)
            || !array_key_exists('tls_ca', $data) || ($data['tls_ca'] !== null && !is_string($data['tls_ca']))
        ) {
            throw new RuntimeException('Private database configuration is invalid.');
        }

        return new DatabaseConfig(
            $data['host'],
            $data['port'],
            $data['name'],
            $data['user'],
            $data['password'],
            $data['prefix'],
            $data['tls_ca'],
        );
    }

    private function isSameFile(string $left, string $right): bool
    {
        clearstatcache(true, $left);
        clearstatcache(true, $right);
        $source = @lstat($left);
        $target = @lstat($right);

        return $source !== false && $target !== false
            && $source['dev'] === $target['dev'] && $source['ino'] === $target['ino'];
    }

    private function checkDirectory(): void
    {
        if (
            realpath($this->directory) !== $this->directory || !is_dir($this->directory)
            || ((int) fileperms($this->directory) & 0777) !== 0700
        ) {
            throw new RuntimeException('Database configuration requires a canonical private setup directory.');
        }
    }
}
