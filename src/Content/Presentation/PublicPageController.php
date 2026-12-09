<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Domain\PostTerms;
use Dusk\Content\Domain\SeoFields;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Extension\Infrastructure\ReadingTimeExtension;
use Dusk\Extension\Infrastructure\ReadingTimeState;
use Dusk\Maintenance\Infrastructure\PerformanceSettings;
use Dusk\Theme\Domain\ThemeView;
use Dusk\Theme\Presentation\DefaultTheme;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class PublicPageController
{
    public function __construct(
        private Pages $pages,
        private DefaultTheme $theme,
        private ReadingTimeState $readingTime,
        private ReadingTimeExtension $readingTimeExtension,
        private PublicSeo $seo,
        private PublicResponsePerformance $performance,
        private PerformanceSettings $settings,
    ) {
    }

    public function __invoke(
        Request $request,
        ContentKind $kind,
        ?string $slug = null,
        ContentLanguage $language = ContentLanguage::English,
    ): Response {
        $started = hrtime(true);
        $options = $this->settings->effective();
        $eligible = $this->performance->eligible($request);
        $response = $this->render($request, $kind, $slug, $language, $eligible && $options->renderCache);

        return $this->performance->finalize($request, $response, $started, $options, $eligible);
    }

    private function render(
        Request $request,
        ContentKind $kind,
        ?string $slug,
        ContentLanguage $language,
        bool $cache,
    ): Response {
        try {
            if ($slug === null) {
                if ($kind === ContentKind::Post) {
                    return $this->posts($request, $language, $cache);
                }
                try {
                    return $this->home($language, $cache);
                } catch (Throwable) {
                    return $this->error($language, 404);
                }
            }
            $page = $this->pages->published($slug, $kind, $language);

            if ($page === null) {
                return $this->error($language, 404);
            }
            if ($kind === ContentKind::Post && $this->readingTime->permitsRendering()) {
                // Pass a presentation projection of the current publication, excluding media and metadata.
                $text = [$page['body']];
                foreach ($page['blocks'] as $block) {
                    if (in_array($block['type'], ['hero', 'heading', 'subheading', 'paragraph'], true)) {
                        $text[] = $block['value'];
                    }
                }
                $page['readingMinutes'] = $this->readingTimeExtension->minutes($text);
            }

            $path = $language->documentPath($kind, $slug);
            $page['alternatePath'] = $page['alternateSlug'] === null
                ? null : $language->other()->documentPath($kind, $page['alternateSlug']);
            $cover = $kind === ContentKind::Post
                ? array_find($page['blocks'], static fn (array $block): bool => $block['type'] === 'image')
                : null;
            $page['metadata'] = $this->seo->metadata(
                $path,
                $page['title'],
                $page['seo'],
                $kind === ContentKind::Post,
                false,
                $page['alternatePath'],
                $cover['value'] ?? null,
                $cover['alt'] ?? '',
            );
            unset($page['seo'], $page['alternateSlug']);

            return $this->theme->render(ThemeView::Document, $page, $path, language: $language, cacheHtml: $cache);
        } catch (Throwable) {
            return $this->error($language, 503);
        }
    }

    private function home(ContentLanguage $language, bool $cache): Response
    {
        $recent = $this->pages->publishedPosts('', '', '', $language);
        $path = $language->prefix() . '/';
        $alternatePath = $language->other()->prefix() . '/';

        return $this->theme->render(ThemeView::Home, [
            'posts' => array_slice($recent, 0, 10),
            'metadata' => $this->seo->metadata(
                $path,
                $language === ContentLanguage::German ? 'Startseite' : 'Home',
                new SeoFields(),
                false,
                false,
                $alternatePath,
            ),
            'alternatePath' => $alternatePath,
        ], $path, language: $language, cacheHtml: $cache);
    }

    private function posts(Request $request, ContentLanguage $language, bool $cache): Response
    {
        $query = $request->query->all();
        $before = $query['before'] ?? '';
        $category = $query['category'] ?? '';
        $tag = $query['tag'] ?? '';
        if (
            !is_string($before) || ($before !== '' && !Uuid::isValid($before, Uuid::FORMAT_RFC_4122))
            || !is_string($category) || ($category !== '' && !PostTerms::validSlug($category))
            || !is_string($tag) || ($tag !== '' && !PostTerms::validSlug($tag))
        ) {
            return $this->error($language, 404);
        }
        $posts = $this->pages->publishedPosts($before, $category, $tag, $language);
        $alternatePath = $language->other()->prefix() . '/posts';

        return $this->theme->render(ThemeView::Posts, [
            'posts' => array_slice($posts, 0, 50),
            'metadata' => $this->seo->metadata(
                $language->prefix() . '/posts',
                $language === ContentLanguage::German ? 'Beiträge' : 'Posts',
                new SeoFields(),
                false,
                $before !== '' || $category !== '' || $tag !== '',
                $alternatePath,
            ),
            'alternatePath' => $alternatePath,
            'category' => $category,
            'tag' => $tag,
            'earlier' => count($posts) > 50
                ? http_build_query(['before' => $posts[49]['id'], 'category' => $category, 'tag' => $tag])
                : null,
        ], $request->getPathInfo(), language: $language, cacheHtml: $cache);
    }

    private function error(ContentLanguage $language, int $status): Response
    {
        $message = match ([$language, $status]) {
            [ContentLanguage::German, 404] => 'Seite nicht gefunden',
            [ContentLanguage::German, 503] => 'Seite nicht verfügbar',
            [ContentLanguage::English, 404] => 'Page not found',
            default => 'Page unavailable',
        };

        try {
            return $this->theme->render(
                ThemeView::Document,
                ['message' => $message],
                '',
                language: $language,
                status: $status,
            );
        } catch (Throwable) {
            return new Response($message, $status, [
                'Cache-Control' => 'no-store',
                'X-Robots-Tag' => 'noindex',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }
    }
}
