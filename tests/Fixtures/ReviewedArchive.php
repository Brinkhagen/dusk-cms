<?php

declare(strict_types=1);

namespace Dusk\Tests\Fixtures;

use RuntimeException;
use ZipArchive;

/** Generates disposable keys and packages for isolated tests. */
final class ReviewedArchive
{
    /** @param array<string, string> $files */
    public static function zip(string $path, array $files, ?string $link = null): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Fixture ZIP could not be opened.');
        }
        foreach ($files as $name => $data) {
            if (!$zip->addFromString($name, $data)) {
                throw new RuntimeException('Fixture entry could not be added.');
            }
        }
        if ($link !== null && !$zip->setExternalAttributesName($link, ZipArchive::OPSYS_UNIX, 0120777 << 16)) {
            throw new RuntimeException('Fixture link could not be added.');
        }
        if (!$zip->close()) {
            throw new RuntimeException('Fixture ZIP could not be closed.');
        }
    }

    /** @return array{string, string, string, string} */
    public static function sign(string $path, string $publisher, string $reviewer): array
    {
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Fixture ZIP could not be read.');
        }
        $publisherKey = bin2hex(sodium_crypto_sign_publickey($publisher));
        $reviewKey = bin2hex(sodium_crypto_sign_publickey($reviewer));
        $publisherSig = sodium_crypto_sign_detached(
            "DUSK-Trusted-PHP-publisher-v1\n" . $bytes,
            sodium_crypto_sign_secretkey($publisher),
        );
        $reviewSig = sodium_crypto_sign_detached(
            "DUSK-Trusted-PHP-review-v1\n" . $publisherKey . "\n" . $bytes,
            sodium_crypto_sign_secretkey($reviewer),
        );

        return [$publisherKey, bin2hex($publisherSig), $reviewKey, bin2hex($reviewSig)];
    }
}
