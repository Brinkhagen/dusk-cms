<?php

declare(strict_types=1);

namespace Dusk\Extension\Infrastructure;

use Dusk\Extension\Domain\ReviewedPhpPackage;
use RuntimeException;
use Throwable;

/**
 * @phpstan-type Package array{id: string, name: string, version: string, api: int, phpMin: int, phpMax: int,
 *     archive: string, publisher: string, reviewer: string, fingerprint: string, compatible: bool, entry: string}
 */
final readonly class ReviewedDeployment
{
    /** @var array<string, int> */
    private const array LIMITS = ['dusk.json' => 4096, 'LICENSE.txt' => 49152, 'extension.php' => 65536];

    public function __construct(private string $root)
    {
    }

    /** @return list<Package> */
    public function inventory(): array
    {
        if (!is_dir($this->root)) {
            return [];
        }
        $paths = scandir($this->root);
        if ($paths === false || count($paths) > ReviewedPhpPackage::PACKAGE_LIMIT + 2) {
            return [];
        }
        $packages = [];
        foreach ($paths as $path) {
            $package = $this->lookup($path);
            if ($package !== null) {
                $packages[] = $package;
            }
        }

        return $packages;
    }

    /** @return Package|null */
    public function lookup(string $archive): ?array
    {
        try {
            if (!self::isDigest($archive) || realpath($this->root) !== $this->root) {
                return null;
            }
            $package = $this->root . '/' . $archive;
            if (!is_dir($package) || realpath($package) !== $package) {
                return null;
            }
            $entries = scandir($package);
            if ($entries !== ['.', '..', 'LICENSE.txt', 'dusk.json', 'extension.php', 'review.json']) {
                return null;
            }
            $review = $this->read($package, 'review.json', 4096);
            $metadata = json_decode($review, true, depth: 5, flags: JSON_THROW_ON_ERROR);
            if (
                !is_array($metadata) || ($metadata['archive'] ?? null) !== $archive
                || !is_string($publisher = $metadata['publisher'] ?? null) || !self::isDigest($publisher)
                || !is_string($reviewer = $metadata['reviewer'] ?? null) || !self::isDigest($reviewer)
                || $publisher === $reviewer
                || !is_array($hashes = $metadata['hashes'] ?? null) || count($hashes) !== count(self::LIMITS)
            ) {
                return null;
            }
            $manifest = $this->read($package, 'dusk.json', self::LIMITS['dusk.json']);
            foreach (self::LIMITS as $name => $limit) {
                $file = $name === 'dusk.json' ? $manifest : $this->read($package, $name, $limit);
                if (($hashes[$name] ?? null) !== hash('sha256', $file)) {
                    return null;
                }
            }
            $contract = new ReviewedPhpPackage()->manifest($manifest);

            return $contract + [
                'archive' => $archive,
                'publisher' => $publisher,
                'reviewer' => $reviewer,
                'fingerprint' => hash('sha256', $review),
                'compatible' => $contract['api'] === ReviewedPhpPackage::HOST_API
                    && PHP_VERSION_ID >= $contract['phpMin'] && PHP_VERSION_ID <= $contract['phpMax'],
                'entry' => $package . '/extension.php',
            ];
        } catch (Throwable) {
            return null;
        }
    }

    public static function isDigest(string $value): bool
    {
        return preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
    }

    /** @param positive-int $limit */
    private function read(string $directory, string $name, int $limit): string
    {
        $path = $directory . '/' . $name;
        $content = is_file($path) && !is_link($path) && is_readable($path)
            ? file_get_contents($path, length: $limit + 1) : false;
        if ($content === false || $content === '' || strlen($content) > $limit) {
            throw new RuntimeException('Invalid reviewed package file.');
        }

        return $content;
    }
}
