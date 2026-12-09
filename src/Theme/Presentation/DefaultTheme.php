<?php

declare(strict_types=1);

namespace Dusk\Theme\Presentation;

use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Extension\Infrastructure\ExtensionRegistry;
use Dusk\Extension\Infrastructure\ReviewedPhpExtensions;
use Dusk\Extension\Infrastructure\TrustedReference;
use Dusk\Maintenance\Infrastructure\PublicHtmlCache;
use Dusk\Theme\Domain\BundledThemeManifest;
use Dusk\Theme\Domain\StandardTheme;
use Dusk\Theme\Domain\ThemeView;
use Dusk\Theme\Infrastructure\Navigation;
use Dusk\Theme\Infrastructure\SiteIdentity;
use Dusk\Theme\Infrastructure\StandardThemeSettings;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Twig\Cache\FilesystemCache;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final readonly class DefaultTheme
{
    public function __construct(
        private Navigation $navigation,
        private Pages $pages,
        private ExtensionRegistry $extensions,
        private TrustedReference $trustedReference,
        private ReviewedPhpExtensions $reviewedExtensions,
        private SiteIdentity $identity,
        private StandardThemeSettings $themes,
        private string $cacheDirectory,
        private PublicHtmlCache $publicHtml,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function render(
        ThemeView $view,
        array $data,
        string $path,
        ?StandardTheme $preview = null,
        ContentLanguage $language = ContentLanguage::English,
        bool $cacheHtml = false,
        int $status = 200,
        bool $draftPreview = false,
    ): Response {
        $manifestFile = __DIR__ . '/dusk.json';
        $source = is_readable($manifestFile) ? file_get_contents($manifestFile, length: 4097) : false;
        if ($source === false) {
            throw new RuntimeException('The bundled theme manifest is unavailable.');
        }
        $manifest = BundledThemeManifest::fromJson($source);
        // A packaged release has an immutable source revision in its cache directory.
        $packaged = preg_match('/\A[0-9a-f]{40}\z/', basename($this->cacheDirectory)) === 1;
        $cache = $packaged
            ? new FilesystemCache($this->cacheDirectory . '/twig', FilesystemCache::FORCE_BYTECODE_INVALIDATION)
            : false;
        $twig = new Environment(
            new FilesystemLoader(__DIR__ . '/templates'),
            ['autoescape' => 'html', 'strict_variables' => true, 'cache' => $cache],
        );

        $identity = $this->identity->appearance();
        [$theme, $siteAppearance] = $this->themes->select($identity, $preview);
        $profileStylesheet = $theme->stylesheet();
        $profileView = $theme->view($view);
        if (
            ($profileStylesheet !== null && !is_file(dirname(__DIR__, 3) . '/public' . $profileStylesheet))
            || ($profileView !== null && !is_file(__DIR__ . '/templates/' . $profileView))
        ) {
            $theme = StandardTheme::Default;
            $siteAppearance = $identity;
            $profileStylesheet = null;
            $profileView = null;
        }
        $demo = getenv('DUSK_DEMO_ID', true);
        $publicOrigin = getenv('DUSK_PUBLIC_ORIGIN', true);
        $demoWebsite = is_string($demo) && preg_match('/\A[a-f0-9]{32}\z/', $demo) === 1
            && is_string($publicOrigin) && str_starts_with($publicOrigin, 'https://' . $demo . '.');
        $appearance = $this->extensions->publicAppearance();
        $metadata = $data['metadata'] ?? null;
        $index = is_array($metadata) && ($metadata['index'] ?? false) === true;
        $showcase = $theme === StandardTheme::Default && $siteAppearance->layout === 'showcase';
        $product = $theme === StandardTheme::Default && $siteAppearance->layout === 'product';
        if ($showcase && $view === ThemeView::Posts && is_array($metadata)) {
            $labels = $this->labels($language);
            $metadata['title'] = ($data['category'] ?? null) === 'work'
                ? $labels['showcaseWork'] : $labels['showcaseJournal'];
            $data['metadata'] = $metadata;
        }
        $menu = $this->navigation->menu($language);
        $landingPages = ($showcase || $product) && $view === ThemeView::Home && $status === 200
            ? $this->showcasePages($menu, $language) : [];

        $context = [
            'stylesheet' => $manifest->stylesheet,
            'siteAppearance' => $siteAppearance,
            'standardTheme' => $theme->value,
            'profileStylesheet' => $profileStylesheet,
            'navigation' => $menu,
            'showcase' => $showcase,
            'product' => $product,
            'landing' => $landingPages[0] ?? null,
            'services' => $landingPages[1] ?? null,
            'productContent' => $product ? $this->productContent($landingPages[0]['blocks'] ?? []) : [],
            'locale' => $language->value,
            'homePath' => $language->prefix() . '/',
            'postsPath' => $language->prefix() . '/posts',
            'labels' => $this->labels($language),
            'currentPath' => $path,
            'extensionNotices' => $appearance['notices'],
            'themeProfile' => $appearance['profile']?->value,
            'trustedCredit' => $preview === null && !$draftPreview && $status === 200
                ? $this->trustedReference->credit() : null,
            'reviewedCredits' => $preview === null && !$draftPreview && $status === 200
                ? $this->reviewedExtensions->credits() : [],
            'draftMediaPath' => $draftPreview ? '/admin/media/' : '/media/',
            'draftPreview' => $draftPreview,
            'demoWebsite' => $demoWebsite && !$draftPreview && $preview === null && $status === 200,
            'demoDashboard' => $language === ContentLanguage::German ? 'Dashboard öffnen' : 'Open dashboard',
        ] + $data;
        $template = $status === 200 ? ($profileView ?? $manifest->template($view)) : 'error.html.twig';
        $render = static fn (): string => $twig->render($template, $context);
        $headers = [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => $draftPreview ? 'no-store, private' : 'no-store',
            'X-Robots-Tag' => $draftPreview ? 'noindex, nofollow'
                : ($status === 200 && $index ? 'index, follow' : 'noindex, follow'),
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'self';"
                . ($product ? " script-src 'self';" : '')
                . ($draftPreview ? " frame-ancestors 'self';" : " frame-ancestors 'none';") . " base-uri 'none'",
        ];

        if ($cacheHtml && $packaged && !$draftPreview && $preview === null && $status === 200) {
            $fingerprint = hash('sha256', serialize([$template, $context]));
            $result = $this->publicHtml->render($path, $fingerprint, $render);
            $headers['X-Dusk-Render-Cache'] = $result['hit'] ? 'hit' : 'miss';

            return new Response($result['html'], headers: $headers);
        }

        return new Response($render(), $status, $headers);
    }

    /**
     * @param list<array{id: string, title: string, url: string}> $menu
     * @return list<array{title: string, body: string, url: string,
     *     blocks: list<array{type: string, value: string, alt: string}>}>
     */
    private function showcasePages(array $menu, ContentLanguage $language): array
    {
        $prefix = $language->prefix() . '/pages/';
        $sections = [];
        foreach ($menu as $item) {
            if (!str_starts_with($item['url'], $prefix)) {
                continue;
            }
            $page = $this->pages->published(substr($item['url'], strlen($prefix)), ContentKind::Page, $language);
            if ($page !== null) {
                $sections[] = [
                    'title' => $page['title'],
                    'body' => $page['body'],
                    'url' => $item['url'],
                    'blocks' => $page['blocks'],
                ];
            }
            if (count($sections) === 2) {
                break;
            }
        }

        return $sections;
    }

    /**
     * @param list<array{type: string, value: string, alt: string}> $blocks
     * @return array{hero: list<array{type: string, value: string, alt: string}>,
     *     sections: list<array{title: string, items: list<array{type: string, value: string, alt: string}>}>}
     */
    private function productContent(array $blocks): array
    {
        $hero = [];
        $sections = [];
        $title = null;
        $items = [];
        foreach (($blocks[0]['type'] ?? null) === 'hero' ? array_slice($blocks, 1) : $blocks as $block) {
            if ($block['type'] === 'heading') {
                if ($title !== null) {
                    $sections[] = ['title' => $title, 'items' => $items];
                }
                $title = $block['value'];
                $items = [];
            } elseif ($title === null) {
                $hero[] = $block;
            } else {
                $items[] = $block;
            }
        }
        if ($title !== null) {
            $sections[] = ['title' => $title, 'items' => $items];
        }

        return ['hero' => $hero, 'sections' => $sections];
    }

    /** @return array<string, string> */
    private function labels(ContentLanguage $language): array
    {
        return $language === ContentLanguage::German ? [
            'home' => 'Startseite', 'posts' => 'Beiträge', 'skip' => 'Zum Inhalt springen',
            'navigation' => 'Hauptnavigation', 'menu' => 'Menü', 'notice' => 'Hinweis zur Website',
            'recent' => 'Neueste Beiträge',
            'category' => 'Kategorie', 'tag' => 'Schlagwort', 'tags' => 'Schlagwörter', 'all' => 'Alle Beiträge',
            'none' => 'Es wurden noch keine Beiträge veröffentlicht.', 'older' => 'Ältere Beiträge',
            'reading' => 'Min. Lesezeit', 'alternate' => 'English', 'projects' => 'Arbeiten und Beiträge',
            'explore' => 'Weitere Seiten', 'moreStories' => 'Weitere Beiträge',
            'showcaseWork' => 'Ausgewählte Projekte', 'showcaseAllWork' => 'Alle Projekte',
            'showcaseJournal' => 'Journal',
            'showcaseRead' => 'Mehr erfahren', 'showcaseProjects' => 'Projekte',
            'productDevelopment' => 'DUSK befindet sich in Entwicklung.',
            'productProgress' => 'Fortschritt ansehen',
            'productWorkspace' => 'DUSK-Administration',
            'productAppearance' => 'Darstellung', 'productLight' => 'Hell', 'productDark' => 'Dunkel',
            'productSystem' => 'System',
        ] : [
            'home' => 'Home', 'posts' => 'Posts', 'skip' => 'Skip to content',
            'navigation' => 'Primary navigation', 'menu' => 'Menu', 'notice' => 'Site notice',
            'recent' => 'Recent posts',
            'category' => 'Category', 'tag' => 'Tag', 'tags' => 'Tags', 'all' => 'All posts',
            'none' => 'No posts have been published.', 'older' => 'Older posts',
            'reading' => 'min read', 'alternate' => 'Deutsch', 'projects' => 'Work and stories',
            'explore' => 'Explore more', 'moreStories' => 'More stories',
            'showcaseWork' => 'Selected work', 'showcaseAllWork' => 'All work', 'showcaseJournal' => 'Journal',
            'showcaseRead' => 'Read more', 'showcaseProjects' => 'Work',
            'productDevelopment' => 'DUSK is currently in development.',
            'productProgress' => 'Follow our progress',
            'productWorkspace' => 'DUSK administration',
            'productAppearance' => 'Appearance', 'productLight' => 'Light', 'productDark' => 'Dark',
            'productSystem' => 'System',
        ];
    }
}
