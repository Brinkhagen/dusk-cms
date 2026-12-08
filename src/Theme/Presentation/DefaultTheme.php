<?php

declare(strict_types=1);

namespace Dusk\Theme\Presentation;

use Dusk\Extension\Infrastructure\ExtensionRegistry;
use Dusk\Extension\Infrastructure\ReviewedPhpExtensions;
use Dusk\Extension\Infrastructure\TrustedReference;
use Dusk\Theme\Domain\BundledThemeManifest;
use Dusk\Theme\Domain\ThemeView;
use Dusk\Theme\Infrastructure\Navigation;
use Dusk\Theme\Infrastructure\SiteIdentity;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Twig\Cache\FilesystemCache;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final readonly class DefaultTheme
{
    public function __construct(
        private Navigation $navigation,
        private ExtensionRegistry $extensions,
        private TrustedReference $trustedReference,
        private ReviewedPhpExtensions $reviewedExtensions,
        private SiteIdentity $identity,
        private string $cacheDirectory,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function render(ThemeView $view, array $data, string $path): Response
    {
        $manifestFile = __DIR__ . '/dusk.json';
        $source = is_readable($manifestFile) ? file_get_contents($manifestFile, length: 4097) : false;
        if ($source === false) {
            throw new RuntimeException('The bundled theme manifest is unavailable.');
        }
        $manifest = BundledThemeManifest::fromJson($source);
        // A packaged release has an immutable source revision in its cache directory.
        $cache = preg_match('/\A[0-9a-f]{40}\z/', basename($this->cacheDirectory)) === 1
            ? new FilesystemCache($this->cacheDirectory . '/twig', FilesystemCache::FORCE_BYTECODE_INVALIDATION)
            : false;
        $twig = new Environment(
            new FilesystemLoader(__DIR__ . '/templates'),
            ['autoescape' => 'html', 'strict_variables' => true, 'cache' => $cache],
        );

        $appearance = $this->extensions->publicAppearance();
        $metadata = $data['metadata'] ?? null;
        $index = is_array($metadata) && ($metadata['index'] ?? false) === true;

        return new Response(
            $twig->render($manifest->template($view), [
                'stylesheet' => $manifest->stylesheet,
                'siteAppearance' => $this->identity->appearance(),
                'navigation' => $this->navigation->menu(),
                'currentPath' => $path,
                'extensionNotices' => $appearance['notices'],
                'themeProfile' => $appearance['profile']?->value,
                'trustedCredit' => $this->trustedReference->credit(),
                'reviewedCredits' => $this->reviewedExtensions->credits(),
            ] + $data),
            headers: [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store',
                'X-Robots-Tag' => $index ? 'index, follow' : 'noindex, follow',
                'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'self';"
                    . " frame-ancestors 'none'; base-uri 'none'",
            ],
        );
    }
}
