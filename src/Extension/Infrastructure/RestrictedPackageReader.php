<?php

declare(strict_types=1);

namespace Dusk\Extension\Infrastructure;

use Dusk\Extension\Domain\RestrictedManifest;
use Dusk\Extension\Domain\TrustedPackageRequiresReview;
use InvalidArgumentException;
use JsonException;
use ZipArchive;

final class RestrictedPackageReader
{
    public const int MAX_BYTES = 65536;

    /** @return array{manifest: RestrictedManifest, licenseText: string, digest: string} */
    public function read(string $path): array
    {
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Invalid extension archive size.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('Invalid extension archive.');
        }

        try {
            if ($zip->numFiles < 2 || $zip->numFiles > 32) {
                throw new InvalidArgumentException('Invalid extension archive structure.');
            }
            $manifestSource = $this->readEntry($zip, 'dusk.json', 4096);
            try {
                $data = json_decode($manifestSource, true, depth: 8, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                throw new InvalidArgumentException('Invalid extension manifest.', previous: $error);
            }
            if (is_array($data) && ($data['kind'] ?? null) === 'trusted-php') {
                throw new TrustedPackageRequiresReview('Trusted PHP is outside the restricted installation path.');
            }
            if ($zip->numFiles !== 2) {
                throw new InvalidArgumentException('Restricted archives must contain only the manifest and license.');
            }
            $manifest = RestrictedManifest::fromFields($data);
            $license = $this->readEntry($zip, 'LICENSE.txt', 49152);
            if (
                trim($license) === '' || !mb_check_encoding($license, 'UTF-8')
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $license) !== 0
            ) {
                throw new InvalidArgumentException('The extension license must be readable text.');
            }
            $digest = hash_file('sha256', $path);
            if ($digest === false) {
                throw new InvalidArgumentException('Extension archive could not be read.');
            }

            return ['manifest' => $manifest, 'licenseText' => $license, 'digest' => $digest];
        } finally {
            $zip->close();
        }
    }

    private function readEntry(ZipArchive $zip, string $name, int $limit): string
    {
        $entry = $zip->statName($name);
        if (
            $entry === false || $entry['size'] < 1 || $entry['size'] > $limit
            || $entry['encryption_method'] !== ZipArchive::EM_NONE
            || !in_array($entry['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
        ) {
            throw new InvalidArgumentException('Invalid extension archive entry.');
        }
        if (
            !$zip->getExternalAttributesIndex($entry['index'], $system, $attributes)
            || !is_int($system) || !is_int($attributes)
        ) {
            throw new InvalidArgumentException('Missing extension entry attributes.');
        }
        if (
            ($system === ZipArchive::OPSYS_UNIX && !in_array(($attributes >> 16) & 0170000, [0, 0100000], true))
            || ($attributes & 0x10) !== 0
        ) {
            throw new InvalidArgumentException('Extension entries must be regular files.');
        }
        $content = $zip->getFromIndex($entry['index'], $limit + 1);
        if ($content === false || strlen($content) !== $entry['size']) {
            throw new InvalidArgumentException('Extension archive entry could not be read.');
        }

        return $content;
    }
}
