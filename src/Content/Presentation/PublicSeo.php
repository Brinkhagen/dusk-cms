<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Domain\SeoFields;
use Dusk\Content\Infrastructure\Pages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class PublicSeo
{
    public function __construct(private Pages $pages)
    {
    }

    /**
     * @return array{canonical: ?string, alternate: ?string, title: string, description: string, index: bool,
     *     article: bool, schema: string, image: ?string, imageAlt: string}
     */
    public function metadata(
        string $path,
        string $title,
        SeoFields $fields,
        bool $article,
        bool $listVariant,
        ?string $alternatePath = null,
        ?string $coverId = null,
        string $coverAlt = '',
    ): array {
        $origin = $this->origin();
        $canonical = $origin === null || $listVariant ? null : $origin . $path;

        return [
            'canonical' => $canonical,
            'alternate' => $canonical !== null && $alternatePath !== null ? $origin . $alternatePath : null,
            'title' => $fields->title === '' ? $title : $fields->title,
            'description' => $fields->description,
            'index' => $origin !== null && $this->indexingEnabled() && $fields->index && !$listVariant,
            'article' => $article,
            'image' => $origin !== null && $coverId !== null && Uuid::isValid($coverId, Uuid::FORMAT_RFC_4122)
                ? $origin . '/media/' . $coverId : null,
            'imageAlt' => $coverAlt,
            'schema' => $article ? 'https://schema.org/Article' : 'https://schema.org/WebPage',
        ];
    }

    public function __invoke(Request $request): Response
    {
        $origin = $this->origin();
        $allow = $origin !== null && $this->indexingEnabled();
        $headers = ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->attributes->get('_route') === 'public_robots') {
            $rules = $allow
                ? "Disallow: /admin\nDisallow: /setup\nSitemap: $origin/sitemap.xml\n"
                : "Disallow: /\n";

            return new Response("User-agent: *\n" . $rules, headers: $headers + [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }
        try {
            $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
            if ($allow) {
                foreach (['/', '/posts', '/de/', '/de/posts'] as $path) {
                    $xml .= $this->location($origin . $path);
                }
                foreach ($this->pages->indexablePublications() as $publication) {
                    $language = ContentLanguage::from($publication['locale']);
                    $path = $language->documentPath(ContentKind::from($publication['kind']), $publication['slug']);
                    $xml .= $this->location($origin . $path);
                }
            }

            return new Response($xml . "</urlset>\n", headers: $headers + [
                'Content-Type' => 'application/xml; charset=UTF-8',
            ]);
        } catch (Throwable) {
            return new Response('Sitemap unavailable', 503, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    private function origin(): ?string
    {
        $origin = getenv('DUSK_PUBLIC_ORIGIN', true);
        if ($origin === false) {
            $origin = getenv('DUSK_ADMIN_ORIGIN', true);
        }

        return is_string($origin) && preg_match('~\Ahttps://[a-z0-9][a-z0-9.-]*(?::[0-9]{1,5})?\z~i', $origin) === 1
            && filter_var($origin, FILTER_VALIDATE_URL) !== false ? $origin : null;
    }

    private function indexingEnabled(): bool
    {
        return getenv('DUSK_ALLOW_INDEXING', true) === '1';
    }

    private function location(string $url): string
    {
        return '  <url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc></url>\n";
    }
}
