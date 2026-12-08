<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Infrastructure;

use FilesystemIterator;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use UnexpectedValueException;

final readonly class ReleaseIntegrity
{
    private const int MAX_FILES = 8192;
    private const int MAX_BYTES = 64 * 1024 * 1024;
    private const int MANIFEST_BYTES = 1024 * 1024;
    private const string MANIFEST = 'RELEASE-INTEGRITY.json';

    public function __construct(private string $root)
    {
    }

    /** @return array{state: string, checked: int, mismatches: int, paths: list<string>, unexpectedPublic: int} */
    public function check(): array
    {
        $manifest = $this->root . '/' . self::MANIFEST;
        if (@lstat($manifest) === false) {
            return $this->result('unavailable');
        }

        try {
            if (!is_file($manifest) || is_link($manifest)) {
                return $this->result('unavailable');
            }
            $source = @file_get_contents($manifest, length: self::MANIFEST_BYTES + 1);
            if ($source === false || strlen($source) > self::MANIFEST_BYTES) {
                return $this->result('unavailable');
            }
            $files = $this->entries(json_decode($source, true, depth: 6, flags: JSON_THROW_ON_ERROR));
            $mismatches = 0;
            $paths = [];
            foreach ($files as $path => [$size, $digest]) {
                if (!$this->matches($path, $size, $digest)) {
                    $mismatches++;
                    if (count($paths) < 20) {
                        $paths[] = $path;
                    }
                }
            }
            $unexpected = $this->unexpectedPublic($files);

            return $this->result(
                $mismatches === 0 && $unexpected === 0 ? 'verified' : 'changed',
                count($files),
                $mismatches,
                $paths,
                $unexpected,
            );
        } catch (JsonException | RuntimeException) {
            return $this->result('unavailable');
        }
    }

    /** @return array<string, array{int, string}> */
    private function entries(mixed $value): array
    {
        if (
            !is_array($value) || count($value) !== 2 || ($value['schema'] ?? null) !== 1
            || !is_array($files = $value['files'] ?? null) || count($files) > self::MAX_FILES
            || !isset($files['public/index.php'], $files['vendor/autoload.php'], $files['config/services.php'])
        ) {
            throw new RuntimeException('Invalid integrity inventory.');
        }
        $entries = [];
        $total = 0;
        foreach ($files as $name => $record) {
            if (
                !is_string($name) || strlen($name) > 250
                || preg_match(
                    '~\A(?:bin|config|migrations|public|src|vendor|licenses)/[A-Za-z0-9._+/-]+\z~',
                    $name,
                ) !== 1 && !in_array($name, ['LICENSE', 'composer.json', 'composer.lock'], true)
                || array_intersect(['.', '..', ''], explode('/', $name)) !== []
                || !is_array($record) || !array_is_list($record) || count($record) !== 2
                || !is_int($size = $record[0]) || $size < 0 || $size > self::MAX_BYTES
                || !is_string($digest = $record[1]) || preg_match('/\A[0-9a-f]{64}\z/', $digest) !== 1
            ) {
                throw new RuntimeException('Invalid integrity inventory entry.');
            }
            $total += $size;
            if ($total > self::MAX_BYTES) {
                throw new RuntimeException('Integrity inventory exceeds the verification budget.');
            }
            $entries[$name] = [$size, $digest];
        }

        return $entries;
    }

    private function matches(string $relative, int $size, string $digest): bool
    {
        $path = $this->root . '/' . $relative;
        clearstatcache(true, $path);
        if (realpath($path) !== $path || !is_file($path) || @filesize($path) !== $size) {
            return false;
        }
        $source = @fopen($path, 'rb');
        if ($source === false) {
            return false;
        }
        try {
            $hash = hash_init('sha256');

            return hash_update_stream($hash, $source, $size + 1) === $size && hash_equals($digest, hash_final($hash));
        } finally {
            fclose($source);
        }
    }

    /** @param array<string, array{int, string}> $files */
    private function unexpectedPublic(array $files): int
    {
        $public = $this->root . '/public';
        if (realpath($public) !== $public || !is_dir($public)) {
            return 0; // Listed public files already failed verification.
        }
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($public, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        $unexpected = 0;
        $visited = 0;
        foreach ($entries as $file) {
            if (!$file instanceof SplFileInfo || ++$visited > self::MAX_FILES) {
                throw new UnexpectedValueException('Public directory exceeds the verification budget.');
            }
            $relative = substr($file->getPathname(), strlen($this->root) + 1);
            if ($file->isLink() || !$file->isDir() && !isset($files[$relative])) {
                $unexpected++;
            }
        }

        return $unexpected;
    }

    /** @param list<string> $paths
     *  @return array{state: string, checked: int, mismatches: int, paths: list<string>, unexpectedPublic: int}
     */
    private function result(
        string $state,
        int $checked = 0,
        int $mismatches = 0,
        array $paths = [],
        int $unexpectedPublic = 0,
    ): array {
        return compact('state', 'checked', 'mismatches', 'paths', 'unexpectedPublic');
    }
}
