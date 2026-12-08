<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Infrastructure;

use Closure;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

final readonly class PublicHtmlCache
{
    private const int MAX_BYTES = 262144;

    public function __construct(private string $cacheDirectory)
    {
    }

    /** @param Closure(): string $render
     *  @return array{html: string, hit: bool}
     */
    public function render(string $route, string $fingerprint, Closure $render): array
    {
        // A fixed number of slots bounds disk use. The full view fingerprint prevents stale output on a collision.
        $path = $this->cacheDirectory . '/public-html/' . substr(hash('sha256', $route), 0, 2);
        $entry = @file_get_contents($path, length: self::MAX_BYTES + 66);
        if (
            is_string($entry) && strlen($entry) <= self::MAX_BYTES + 65
            && str_starts_with($entry, $fingerprint . "\n")
        ) {
            return ['html' => substr($entry, 65), 'hit' => true];
        }

        $html = $render();
        if (strlen($html) <= self::MAX_BYTES) {
            $mask = umask(0077);
            try {
                new Filesystem()->dumpFile($path, $fingerprint . "\n" . $html);
            } catch (Throwable) {
                // A failed cache write may not interrupt the actual response.
            } finally {
                umask($mask);
            }
        }

        return ['html' => $html, 'hit' => false];
    }
}
