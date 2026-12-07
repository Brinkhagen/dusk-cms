<?php

declare(strict_types=1);

namespace Dusk\Extension\Domain;

use InvalidArgumentException;
use ZipArchive;

/**
 * Data-only verifier shared by the offline release builder and the application.
 * No PHP contained in the archive is loaded by verification.
 */
final class ReviewedPhpPackage
{
    /** @var array<string, int> */
    private const array LIMITS = ['dusk.json' => 4096, 'LICENSE.txt' => 49152, 'extension.php' => 65536];

    public const int MAX_ARCHIVE_BYTES = 131072;
    public const int HOST_API = 1;
    public const int PACKAGE_LIMIT = 16;

    /**
     * @return array{id: string, name: string, version: string, api: int, phpMin: int, phpMax: int,
     *     archive: string, publisher: string, reviewer: string, files: array<string, string>}
     */
    public function verify(
        string $path,
        string $publisherKey,
        string $publisherSignature,
        string $reviewKey,
        string $reviewSignature,
    ): array {
        if (hash_equals($publisherKey, $reviewKey)) {
            throw new InvalidArgumentException('Publisher and reviewer keys must be distinct.');
        }
        $bytes = is_file($path) && !is_link($path)
            ? file_get_contents($path, length: self::MAX_ARCHIVE_BYTES + 1) : false;
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_ARCHIVE_BYTES) {
            throw new InvalidArgumentException('Invalid reviewed archive.');
        }
        $this->checkSignature($publisherKey, $publisherSignature, "DUSK-Trusted-PHP-publisher-v1\n" . $bytes);
        $reviewMessage = "DUSK-Trusted-PHP-review-v1\n" . $publisherKey . "\n" . $bytes;
        $this->checkSignature($reviewKey, $reviewSignature, $reviewMessage);

        $snapshot = tmpfile();
        if ($snapshot === false) {
            throw new InvalidArgumentException('Could not snapshot the signed archive.');
        }
        try {
            if (fwrite($snapshot, $bytes) !== strlen($bytes) || !fflush($snapshot)) {
                throw new InvalidArgumentException('Could not snapshot the signed archive.');
            }
            $snapshotPath = stream_get_meta_data($snapshot)['uri'] ?? null;
            if (!is_string($snapshotPath)) {
                throw new InvalidArgumentException('Could not locate the archive snapshot.');
            }
            $files = $this->readArchive($snapshotPath);
        } finally {
            fclose($snapshot);
        }
        $manifest = $this->manifest($files['dusk.json']);
        if (trim($files['LICENSE.txt']) === '' || !mb_check_encoding($files['LICENSE.txt'], 'UTF-8')) {
            throw new InvalidArgumentException('The package must carry a readable license.');
        }

        return $manifest + [
            'archive' => hash('sha256', $bytes),
            'publisher' => hash('sha256', (string) hex2bin($publisherKey)),
            'reviewer' => hash('sha256', (string) hex2bin($reviewKey)),
            'files' => $files,
        ];
    }

    /** @return array{id: string, name: string, version: string, api: int, phpMin: int, phpMax: int} */
    public function manifest(string $source): array
    {
        $data = json_decode($source, true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($data) || count($data) !== 10
            || ($data['schema'] ?? null) !== 1 || ($data['kind'] ?? null) !== 'trusted-php'
            || ($data['entry'] ?? null) !== 'extension.php'
            || ($data['capabilities'] ?? null) !== ['theme.public_credit']
            || !is_string($id = $data['id'] ?? null) || !RestrictedManifest::validId($id)
            || str_starts_with($id, 'brinkhagen.')
            || !is_string($name = $data['name'] ?? null) || trim($name) === ''
            || mb_strlen($name, 'UTF-8') > 80 || preg_match('/\p{C}/u', $name) !== 0
            || !is_string($version = $data['version'] ?? null) || !RestrictedManifest::validVersion($version)
            || !is_int($api = $data['api'] ?? null) || $api < 1 || $api > 999
            || !is_int($phpMin = $data['phpMin'] ?? null) || $phpMin < 80500
            || !is_int($phpMax = $data['phpMax'] ?? null) || $phpMax < $phpMin || $phpMax > 89999
        ) {
            throw new InvalidArgumentException('Invalid trusted PHP package manifest.');
        }

        return compact('id', 'name', 'version', 'api', 'phpMin', 'phpMax');
    }

    private function checkSignature(string $key, string $signature, string $message): void
    {
        if (
            preg_match('/\A[0-9a-f]{64}\z/', $key) !== 1
            || preg_match('/\A[0-9a-f]{128}\z/', $signature) !== 1
        ) {
            throw new InvalidArgumentException('Trusted package signature has invalid encoding.');
        }
        $public = hex2bin($key);
        $signed = hex2bin($signature);
        if (
            $public === false || $public === '' || $signed === false || $signed === ''
            || !sodium_crypto_sign_verify_detached($signed, $message, $public)
        ) {
            throw new InvalidArgumentException('Trusted package signature could not be verified.');
        }
    }

    /** @return array{'dusk.json': string, 'LICENSE.txt': string, 'extension.php': string} */
    private function readArchive(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('Invalid package ZIP.');
        }
        try {
            if ($zip->numFiles !== count(self::LIMITS)) {
                throw new InvalidArgumentException('Unexpected package entries.');
            }
            $files = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);
                if ($entry === false || !isset(self::LIMITS[$name = $entry['name']]) || isset($files[$name])) {
                    throw new InvalidArgumentException('Unexpected or duplicate package path.');
                }
                $limit = self::LIMITS[$name];
                if (
                    $entry['size'] < 1 || $entry['size'] > $limit || $entry['encryption_method'] !== ZipArchive::EM_NONE
                    || !in_array($entry['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
                    || !$zip->getExternalAttributesIndex($index, $system, $attributes)
                    || !is_int($system) || !is_int($attributes) || ($attributes & 0x10) !== 0
                    || ($system === ZipArchive::OPSYS_UNIX
                        && !in_array(($attributes >> 16) & 0170000, [0, 0100000], true))
                ) {
                    throw new InvalidArgumentException('Invalid package entry format.');
                }
                $content = $zip->getFromIndex($index, $limit + 1);
                if ($content === false || strlen($content) !== $entry['size']) {
                    throw new InvalidArgumentException('Package entry could not be read.');
                }
                $files[$name] = $content;
            }

            if (!isset($files['dusk.json'], $files['LICENSE.txt'], $files['extension.php'])) {
                throw new InvalidArgumentException('Missing required package entries.');
            }

            return [
                'dusk.json' => $files['dusk.json'],
                'LICENSE.txt' => $files['LICENSE.txt'],
                'extension.php' => $files['extension.php'],
            ];
        } finally {
            $zip->close();
        }
    }
}
