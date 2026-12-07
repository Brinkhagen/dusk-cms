<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\PostTerms;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Extension\Infrastructure\ReadingTimeExtension;
use Dusk\Extension\Infrastructure\ReadingTimeState;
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
    ) {
    }

    public function __invoke(Request $request, ContentKind $kind, ?string $slug = null): Response
    {
        try {
            if ($slug === null) {
                return $kind === ContentKind::Post ? $this->posts($request) : $this->home();
            }
            $page = $this->pages->published($slug, $kind);

            if ($page === null) {
                return new Response('Page not found', 404, ['Cache-Control' => 'no-store']);
            }
            if ($kind === ContentKind::Post && $this->readingTime->permitsRendering()) {
                // Pass a presentation projection of the current publication, excluding media and metadata.
                $text = [$page['body']];
                foreach ($page['blocks'] as $block) {
                    if ($block['type'] === 'heading' || $block['type'] === 'paragraph') {
                        $text[] = $block['value'];
                    }
                }
                $page['readingMinutes'] = $this->readingTimeExtension->minutes($text);
            }

            return $this->theme->render(ThemeView::Document, $page, $request->getPathInfo());
        } catch (Throwable) {
            return new Response('Page unavailable', 503, ['Cache-Control' => 'no-store']);
        }
    }

    private function home(): Response
    {
        try {
            $recent = $this->pages->publishedPosts('', '', '');

            return $this->theme->render(ThemeView::Home, ['posts' => array_slice($recent, 0, 10)], '/');
        } catch (Throwable) {
            return new Response('Home unavailable', 404, ['Cache-Control' => 'no-store']);
        }
    }

    private function posts(Request $request): Response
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
            return new Response('Page not found', 404, ['Cache-Control' => 'no-store']);
        }
        $posts = $this->pages->publishedPosts($before, $category, $tag);

        return $this->theme->render(ThemeView::Posts, [
            'posts' => array_slice($posts, 0, 50),
            'category' => $category,
            'tag' => $tag,
            'earlier' => count($posts) > 50
                ? http_build_query(['before' => $posts[49]['id'], 'category' => $category, 'tag' => $tag])
                : null,
        ], $request->getPathInfo());
    }
}
