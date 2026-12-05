<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Dusk\Content\Infrastructure\Pages;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final readonly class PublicPageController
{
    public function __construct(private Pages $pages)
    {
    }

    public function __invoke(string $slug): Response
    {
        try {
            $page = $this->pages->published($slug);
            if ($page === null) {
                return new Response('Page not found', 404, ['Cache-Control' => 'no-store']);
            }
            $twig = new Environment(
                new FilesystemLoader(__DIR__ . '/templates'),
                ['autoescape' => 'html', 'strict_variables' => true],
            );

            return new Response(
                $twig->render('page.html.twig', $page),
                headers: ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'],
            );
        } catch (Throwable) {
            return new Response('Page unavailable', 503, ['Cache-Control' => 'no-store']);
        }
    }
}
