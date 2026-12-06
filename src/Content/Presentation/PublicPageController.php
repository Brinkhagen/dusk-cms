<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\PostTerms;
use Dusk\Content\Infrastructure\Pages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Throwable;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final readonly class PublicPageController
{
    public function __construct(private Pages $pages)
    {
    }

    public function __invoke(Request $request, ContentKind $kind, ?string $slug = null): Response
    {
        try {
            if ($slug === null) {
                return $this->posts($request);
            }
            $page = $this->pages->published($slug, $kind);

            return $page === null
                ? new Response('Page not found', 404, ['Cache-Control' => 'no-store'])
                : $this->render('page.html.twig', $page);
        } catch (Throwable) {
            return new Response('Page unavailable', 503, ['Cache-Control' => 'no-store']);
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

        return $this->render('posts.html.twig', [
            'posts' => array_slice($posts, 0, 50),
            'category' => $category,
            'tag' => $tag,
            'earlier' => count($posts) > 50
                ? http_build_query(['before' => $posts[49]['id'], 'category' => $category, 'tag' => $tag])
                : null,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function render(string $template, array $data): Response
    {
        $twig = new Environment(
            new FilesystemLoader(__DIR__ . '/templates'),
            ['autoescape' => 'html', 'strict_variables' => true],
        );

        return new Response(
            $twig->render($template, $data),
            headers: ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'],
        );
    }
}
