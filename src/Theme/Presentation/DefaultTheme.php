<?php

declare(strict_types=1);

namespace Dusk\Theme\Presentation;

use Dusk\Theme\Infrastructure\Navigation;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final readonly class DefaultTheme
{
    public function __construct(private Navigation $navigation)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data, string $path): Response
    {
        $twig = new Environment(
            new FilesystemLoader(__DIR__ . '/templates'),
            ['autoescape' => 'html', 'strict_variables' => true],
        );

        return new Response(
            $twig->render($template, $data + ['navigation' => $this->navigation->menu(), 'currentPath' => $path]),
            headers: [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store',
                'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'self';"
                    . " frame-ancestors 'none'; base-uri 'none'",
            ],
        );
    }
}
