<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Backup;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

final readonly class BackupVault
{
    public const int LIMIT = 12 * 1024 * 1024;
    private const string MAGIC = "DUSK-SNAPSHOT-1\n";
    private string $folder;

    public function __construct(string $project)
    {
        $this->folder = $project . '/var/backups';
    }

    public function write(string $payload, bool $recovery): string
    {
        if (strlen($payload) > self::LIMIT) {
            throw new InvalidArgumentException('Snapshot exceeds the configured capacity.');
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $key = $this->key(create: true);
        try {
            $archive = self::MAGIC . $nonce . sodium_crypto_secretbox($payload, $nonce, $key);
        } finally {
            sodium_memzero($key);
        }

        $id = ($recovery ? 'r-' : 'b-') . gmdate('YmdHis') . '-' . bin2hex(random_bytes(8));
        $this->writePrivate($this->path($id), $archive);

        return $id;
    }

    public function open(string $archive): string
    {
        $key = $this->key();
        try {
            return self::openWithKey($archive, $key);
        } finally {
            sodium_memzero($key);
        }
    }

    public static function openWithKey(string $archive, #[\SensitiveParameter] string $key): string
    {
        $header = strlen(self::MAGIC);
        if (
            strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES
            || !str_starts_with($archive, self::MAGIC) || strlen($archive) > self::LIMIT + 64
        ) {
            throw new InvalidArgumentException('Invalid backup format.');
        }
        if (strlen($archive) <= $header + SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new InvalidArgumentException('Truncated backup.');
        }
        $nonce = substr($archive, $header, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($archive, $header + strlen($nonce)), $nonce, $key);
        if ($plain === false) {
            throw new InvalidArgumentException('Backup integrity check failed.');
        }

        return $plain;
    }

    public function bytes(string $id): string
    {
        $path = $this->path($id);
        if (realpath($path) !== $path || !is_file($path) || (fileperms($path) & 0777) !== 0600) {
            throw new InvalidArgumentException('Backup is unavailable.');
        }
        $data = file_get_contents($path, length: self::LIMIT + 65);
        if ($data === false || strlen($data) > self::LIMIT + 64) {
            throw new InvalidArgumentException('Backup is unavailable.');
        }

        return $data;
    }

    /** @return list<array{id: string, created: string, bytes: int, recovery: bool}> */
    public function list(): array
    {
        if (!is_dir($this->folder)) {
            return [];
        }
        $this->ensure();
        $files = new \FilesystemIterator($this->folder, \FilesystemIterator::SKIP_DOTS);
        $backups = [];
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }
            $id = $file->getBasename('.dusk');
            if ($file->isLink() || !$file->isFile() || !self::valid($id) || $file->getExtension() !== 'dusk') {
                continue;
            }
            $backups[] = [
                'id' => $id,
                'created' => gmdate(DATE_ATOM, $file->getMTime()),
                'bytes' => $file->getSize(),
                'recovery' => $id[0] === 'r',
            ];
        }
        usort($backups, static fn (array $a, array $b): int => [$b['created'], $b['id']] <=> [$a['created'], $a['id']]);

        return $backups;
    }

    public function trim(string $newest, int $keep, bool $recovery = false): void
    {
        $remaining = $keep - 1;
        foreach ($this->list() as $item) {
            if ($item['id'] === $newest || $item['recovery'] !== $recovery) {
                continue;
            }
            if ($remaining-- <= 0) {
                $this->delete($item['id']);
            }
        }
    }

    public function delete(string $id): void
    {
        $path = $this->path($id);
        if (realpath($path) === $path && is_file($path)) {
            new Filesystem()->remove($path);
        }
    }

    public function key(bool $create = false): string
    {
        $this->ensure();
        $path = $this->folder . '/snapshot.key';
        if (!file_exists($path) && !is_link($path) && $create) {
            $this->writePrivate($path, random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        }
        $key = realpath($path) === $path && (fileperms($path) & 0777) === 0600
            ? file_get_contents($path, length: SODIUM_CRYPTO_SECRETBOX_KEYBYTES + 1) : false;
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Backup recovery key is unavailable.');
        }

        return $key;
    }

    public function settings(): int
    {
        $path = $this->folder . '/retention';
        if (!file_exists($path)) {
            return 3;
        }
        $value = realpath($path) === $path ? file_get_contents($path, length: 3) : false;
        if (!is_string($value) || preg_match('/\A[1-8]\z/', $value) !== 1) {
            throw new RuntimeException('Invalid backup retention.');
        }

        return (int) $value;
    }

    public function retention(int $count): void
    {
        if ($count < 1 || $count > 8) {
            throw new InvalidArgumentException('Invalid backup retention.');
        }
        $this->ensure();
        $this->writePrivate($this->folder . '/retention', (string) $count);
    }

    private function path(string $id): string
    {
        if (!self::valid($id)) {
            throw new InvalidArgumentException('Invalid backup ID.');
        }

        return $this->folder . '/' . $id . '.dusk';
    }

    private static function valid(string $id): bool
    {
        return preg_match('/\A[br]-[0-9]{14}-[a-f0-9]{16}\z/', $id) === 1;
    }

    private function ensure(): void
    {
        new Filesystem()->mkdir($this->folder, 0700);
        if (realpath($this->folder) !== $this->folder || (fileperms($this->folder) & 0777) !== 0700) {
            throw new RuntimeException('Private backup storage is unavailable.');
        }
    }

    private function writePrivate(string $path, string $data): void
    {
        $mask = umask(0077);
        try {
            new Filesystem()->dumpFile($path, $data);
        } finally {
            umask($mask);
        }
    }
}
