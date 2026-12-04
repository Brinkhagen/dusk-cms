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

        return $this->read();
    }

    public function save(#[SensitiveParameter] DatabaseConfig $config): void
    {
        $this->checkDirectory();
        $target = $this->directory . '/database.json';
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

    private function read(): DatabaseConfig
    {
        $this->checkDirectory();
        $path = $this->directory . '/database.json';
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (
            $stat === false || ($stat['mode'] & 0177777) !== 0100600
            || $stat['uid'] !== fileowner($this->directory) || $stat['nlink'] !== 1 || $stat['size'] > 8192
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
